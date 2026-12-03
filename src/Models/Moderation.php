<?php
require_once __DIR__ . '/Event.php';

function admin_status_counts(PDO $pdo): array {
  return $pdo->query("SELECT status, COUNT(*) FROM events WHERE status <> 'draft' GROUP BY status")
             ->fetchAll(PDO::FETCH_KEY_PAIR);
}

// The list for the Events page, with what the approved version looked like (for the tags)
function admin_events_list(PDO $pdo, string $status, string $q, int $limit): array {
  $sql =
    'SELECT e.event_id, e.title, e.status, e.start_datetime, e.town, e.submitted_at, e.updated_at,
            e.category_id, e.description, e.poster_path,
            c.name AS category_name, o.org_name, o.is_trusted,
            v.title AS a_title, v.category_id AS a_category_id,
            v.description AS a_description, v.poster_path AS a_poster,
            (v.event_id IS NOT NULL) AS has_snapshot
     FROM events e
     JOIN categories c ON c.category_id = e.category_id
     JOIN organiser_profiles o ON o.organiser_id = e.organiser_id
     LEFT JOIN event_approved_versions v ON v.event_id = e.event_id
     WHERE e.status = ?';
  $params = [$status];

  if ($q !== '') {
    $sql .= ' AND (e.title LIKE ? OR o.org_name LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $params[] = $like;
    $params[] = $like;
  }
  $sql .= $status === 'pending'
    ? ' ORDER BY e.submitted_at ASC, e.event_id ASC'
    : ' ORDER BY e.updated_at DESC, e.event_id DESC';
  $sql .= ' LIMIT ' . (int) $limit;

  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  return $stmt->fetchAll();
}

// Which of the four locked fields differ from the approved version: label => [before, after]
function locked_changes(array $r): array {
  if (empty($r['has_snapshot'])) {
    return [];
  }
  $out = [];
  if ((string) $r['title'] !== (string) $r['a_title']) {
    $out['Title'] = [$r['a_title'], $r['title']];
  }
  if ((int) $r['category_id'] !== (int) $r['a_category_id']) {
    $out['Category'] = [$r['a_category_name'] ?? $r['a_category_id'], $r['category_name'] ?? $r['category_id']];
  }
  if ((string) $r['description'] !== (string) $r['a_description']) {
    $out['Description'] = [$r['a_description'], $r['description']];
  }
  if ((string) $r['poster_path'] !== (string) $r['a_poster']) {
    $out['Poster'] = [$r['a_poster'], $r['poster_path']];
  }
  return $out;
}

function admin_event_detail(PDO $pdo, int $eventId): ?array {
  $stmt = $pdo->prepare(
    'SELECT e.*, c.name AS category_name,
            o.org_name, o.contact_email, o.contact_phone, o.is_trusted,
            u.full_name AS person_name, u.email AS login_email,
            v.title AS a_title, v.category_id AS a_category_id, v.description AS a_description,
            v.poster_path AS a_poster, ac.name AS a_category_name,
            (v.event_id IS NOT NULL) AS has_snapshot
     FROM events e
     JOIN categories c ON c.category_id = e.category_id
     JOIN organiser_profiles o ON o.organiser_id = e.organiser_id
     JOIN users u ON u.user_id = o.user_id
     LEFT JOIN event_approved_versions v ON v.event_id = e.event_id
     LEFT JOIN categories ac ON ac.category_id = v.category_id
     WHERE e.event_id = ?'
  );
  $stmt->execute([$eventId]);
  return $stmt->fetch() ?: null;
}

function admin_social_links(PDO $pdo, int $organiserId): array {
  $stmt = $pdo->prepare('SELECT platform, url FROM organiser_social_links WHERE organiser_id = ? ORDER BY link_id');
  $stmt->execute([$organiserId]);
  return $stmt->fetchAll();
}

function admin_history(PDO $pdo, int $eventId): array {
  $a = $pdo->prepare(
    'SELECT m.action_type, m.reason, m.created_at, u.full_name
     FROM moderation_actions m JOIN users u ON u.user_id = m.admin_id
     WHERE m.event_id = ? ORDER BY m.created_at DESC, m.action_id DESC'
  );
  $a->execute([$eventId]);

  $e = $pdo->prepare(
    'SELECT l.field_name, l.old_value, l.new_value, l.changed_at, u.full_name
     FROM event_change_log l JOIN users u ON u.user_id = l.changed_by
     WHERE l.event_id = ? ORDER BY l.changed_at DESC, l.log_id DESC'
  );
  $e->execute([$eventId]);

  return ['actions' => $a->fetchAll(), 'edits' => $e->fetchAll()];
}

// Approve, reject, remove, restore, send_pending or archive. Returns [ok, message].
function admin_decide(PDO $pdo, int $eventId, int $adminId, string $action, string $reason): array {
  // action => [allowed current statuses, new status, moderation_actions type]
  $rules = [
    'approve'      => [['pending'],                'published', 'approve'],
    'reject'       => [['pending'],                'rejected',  'reject'],
    'remove'       => [['published'],              'removed',   'remove'],
    'restore'      => [['removed'],                'published', 'restore'],
    'send_pending' => [['removed'],                'pending',   'restore'],
    'archive'      => [['published', 'cancelled'], 'archived',  'archive'],
  ];
  if (!isset($rules[$action])) {
    return [false, 'Unknown action.'];
  }
  [$from, $to, $logType] = $rules[$action];

  $reason = trim($reason);
  if (mb_strlen($reason) > 1000) {
    return [false, 'The reason is too long (max 1000 characters).'];
  }
  if (in_array($action, ['reject', 'remove'], true) && $reason === '') {
    return [false, 'Please give a reason. The organiser will read it.'];
  }

  $now       = event_now();
  $staleFile = null;

  try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT * FROM events WHERE event_id = ? FOR UPDATE');
    $stmt->execute([$eventId]);
    $e = $stmt->fetch();

    if (!$e || $e['status'] === 'draft') {
      $pdo->rollBack();
      return [false, 'Event not found.'];
    }
    if (!in_array($e['status'], $from, true)) {
      $pdo->rollBack();
      return [false, 'This event has changed since you opened it. Please check its current status.'];
    }

    if ($to === 'published') {
      if (!$e['poster_path']) {
        $pdo->rollBack();
        return [false, 'This event has no poster, so it cannot be published.'];
      }
      if ($e['end_datetime'] < $now) {
        $pdo->rollBack();
        return [false, 'This event has already ended, so it cannot be published.'];
      }

      // Save the approved version of the locked fields (SYS-02)
      $prev = $pdo->prepare('SELECT poster_path FROM event_approved_versions WHERE event_id = ?');
      $prev->execute([$eventId]);
      $prevPoster = $prev->fetchColumn();

      $snap = $pdo->prepare(
        'INSERT INTO event_approved_versions
           (event_id, title, category_id, description, poster_path, approved_by, approved_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE title = VALUES(title), category_id = VALUES(category_id),
           description = VALUES(description), poster_path = VALUES(poster_path),
           approved_by = VALUES(approved_by), approved_at = VALUES(approved_at)'
      );
      $snap->execute([$eventId, $e['title'], $e['category_id'], $e['description'],
                      $e['poster_path'], $adminId, $now]);

      if ($prevPoster && $prevPoster !== $e['poster_path']) {
        $staleFile = $prevPoster;
      }
    }

    $submittedAt = $action === 'send_pending' ? $now : $e['submitted_at'];
    $up = $pdo->prepare('UPDATE events SET status = ?, submitted_at = ? WHERE event_id = ?');
    $up->execute([$to, $submittedAt, $eventId]);

    $logReason = $action === 'approve' ? null : ($reason === '' ? null : $reason);
    if ($action === 'send_pending' && $logReason === null) {
      $logReason = 'Sent back to Pending Approval for a second look.';
    }
    $log = $pdo->prepare(
      'INSERT INTO moderation_actions (event_id, admin_id, action_type, reason) VALUES (?, ?, ?, ?)'
    );
    $log->execute([$eventId, $adminId, $logType, $logReason]);

    $pdo->commit();
  } catch (PDOException $ex) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $ex;
  }

  // The replaced approved poster is no longer needed once the new one is approved
  if ($staleFile !== null) {
    delete_poster($staleFile);
  }

  $title = $e['title'];
  $messages = [
    'approve'      => '"' . $title . '" is approved and published.',
    'reject'       => '"' . $title . '" was rejected. The organiser can see your reason.',
    'remove'       => '"' . $title . '" was removed. The organiser can see your reason.',
    'restore'      => '"' . $title . '" was restored and is published again.',
    'send_pending' => '"' . $title . '" was sent back to Pending.',
    'archive'      => '"' . $title . '" was archived.',
  ];
  return [true, $messages[$action]];
}

// Junk only (BR-02): removes the event, everything attached to it, and its image files
function admin_delete_event(PDO $pdo, int $eventId): ?string {
  $stmt = $pdo->prepare("SELECT title, poster_path FROM events WHERE event_id = ? AND status <> 'draft'");
  $stmt->execute([$eventId]);
  $e = $stmt->fetch();
  if (!$e) {
    return null;
  }

  $files = [$e['poster_path']];
  $s = $pdo->prepare('SELECT poster_path FROM event_approved_versions WHERE event_id = ?');
  $s->execute([$eventId]);
  $files = array_merge($files, $s->fetchAll(PDO::FETCH_COLUMN));
  $s = $pdo->prepare('SELECT image_path FROM event_images WHERE event_id = ?');
  $s->execute([$eventId]);
  $files = array_merge($files, $s->fetchAll(PDO::FETCH_COLUMN));

  $del = $pdo->prepare("DELETE FROM events WHERE event_id = ? AND status <> 'draft'");
  $del->execute([$eventId]);
  if ($del->rowCount() === 0) {
    return null;
  }
  foreach (array_unique(array_filter($files)) as $file) {
    delete_poster($file);
  }
  return $e['title'];
}