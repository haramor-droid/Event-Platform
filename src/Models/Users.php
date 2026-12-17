<?php
require_once __DIR__ . '/Event.php';

// Link back to the Users page with the current search, filter and size
function users_url(string $filter, string $q, int $limit, int $confirm = 0): string {
  $p = [];
  if ($filter !== 'all') { $p['status'] = $filter; }
  if ($q !== '')         { $p['q'] = $q; }
  if ($limit > 10)       { $p['limit'] = $limit; }
  if ($confirm > 0)      { $p['confirm'] = $confirm; }
  return 'admin_users.php' . ($p ? '?' . http_build_query($p) : '');
}

// Admin accounts are never listed or counted (AR-07 covers user and organiser accounts)
function admin_user_counts(PDO $pdo): array {
  $row = $pdo->query(
    "SELECT COUNT(*) AS total,
            SUM(role = 'attendee') AS attendees,
            SUM(role = 'organiser') AS organisers,
            SUM(account_status = 'suspended') AS suspended
     FROM users WHERE role <> 'admin'"
  )->fetch();
  return [
    'all'       => (int) $row['total'],
    'attendee'  => (int) $row['attendees'],
    'organiser' => (int) $row['organisers'],
    'suspended' => (int) $row['suspended'],
  ];
}

function admin_users_list(PDO $pdo, string $filter, string $q, int $limit): array {
  $sql = "SELECT u.user_id, u.full_name, u.email, u.role, u.account_status, o.org_name
          FROM users u
          LEFT JOIN organiser_profiles o ON o.user_id = u.user_id
          WHERE u.role <> 'admin'";
  $params = [];

  if ($filter === 'attendee' || $filter === 'organiser') {
    $sql .= ' AND u.role = ?';
    $params[] = $filter;
  } elseif ($filter === 'suspended') {
    $sql .= " AND u.account_status = 'suspended'";
  }
  if ($q !== '') {
    $sql .= ' AND (u.full_name LIKE ? OR u.email LIKE ? OR o.org_name LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like, $like);
  }
  $sql .= ' ORDER BY u.created_at DESC, u.user_id DESC LIMIT ' . (int) $limit;

  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  return $stmt->fetchAll();
}

// AR-07: suspending an organiser archives their Published events and remembers which ones.
// Returns how many events were archived. Call inside a transaction.
function suspension_archive_events(PDO $pdo, int $organiserId, int $adminId): int {
  $find = $pdo->prepare("SELECT event_id FROM events WHERE organiser_id = ? AND status = 'published' FOR UPDATE");
  $find->execute([$organiserId]);
  $ids = $find->fetchAll(PDO::FETCH_COLUMN);

  $up  = $pdo->prepare("UPDATE events SET status = 'archived', archived_by_suspension = 1
                        WHERE event_id = ? AND status = 'published'");
  $log = $pdo->prepare("INSERT INTO moderation_actions (event_id, admin_id, action_type, reason)
                        VALUES (?, ?, 'archive', 'Organiser account suspended')");
  $count = 0;
  foreach ($ids as $id) {
    $up->execute([(int) $id]);
    if ($up->rowCount() === 1) {
      $count++;
      if ($adminId > 0) {
        $log->execute([(int) $id, $adminId]);
      }
    }
  }
  return $count;
}

// Reactivating brings those events back to Published. Events that ended in the meantime stay archived.
// Returns how many events were published again. Call inside a transaction.
function suspension_restore_events(PDO $pdo, int $organiserId, int $adminId): int {
  $now  = event_now();
  $find = $pdo->prepare("SELECT event_id, end_datetime FROM events
                         WHERE organiser_id = ? AND archived_by_suspension = 1 AND status = 'archived' FOR UPDATE");
  $find->execute([$organiserId]);

  $up  = $pdo->prepare("UPDATE events SET status = 'published', archived_by_suspension = 0
                        WHERE event_id = ? AND status = 'archived'");
  $log = $pdo->prepare("INSERT INTO moderation_actions (event_id, admin_id, action_type, reason)
                        VALUES (?, ?, 'restore', 'Organiser account reactivated')");
  $count = 0;
  foreach ($find->fetchAll() as $r) {
    if ($r['end_datetime'] < $now) {
      continue;   // already over, it stays archived
    }
    $up->execute([(int) $r['event_id']]);
    if ($up->rowCount() === 1) {
      $count++;
      if ($adminId > 0) {
        $log->execute([(int) $r['event_id'], $adminId]);
      }
    }
  }
  // The marker has done its job for every event of this organiser
  $pdo->prepare('UPDATE events SET archived_by_suspension = 0 WHERE organiser_id = ? AND archived_by_suspension = 1')
      ->execute([$organiserId]);
  return $count;
}

// $to is 'suspended' or 'active'. Admin accounts can never be changed here. Returns [ok, message].
function admin_set_account_status(PDO $pdo, int $userId, string $to, int $adminId = 0): array {
  if (!in_array($to, ['active', 'suspended'], true)) {
    return [false, 'Unknown action.'];
  }

  $stmt = $pdo->prepare(
    'SELECT u.full_name, u.role, o.organiser_id, o.org_name
     FROM users u LEFT JOIN organiser_profiles o ON o.user_id = u.user_id
     WHERE u.user_id = ?'
  );
  $stmt->execute([$userId]);
  $u = $stmt->fetch();
  if (!$u || $u['role'] === 'admin') {
    return [false, 'That account cannot be changed here.'];
  }
  $name = $u['org_name'] ?: $u['full_name'];
  $from = $to === 'suspended' ? 'active' : 'suspended';

  $moved = 0;
  try {
    $pdo->beginTransaction();

    $up = $pdo->prepare(
      "UPDATE users SET account_status = ? WHERE user_id = ? AND role <> 'admin' AND account_status = ?"
    );
    $up->execute([$to, $userId, $from]);
    if ($up->rowCount() === 0) {
      $pdo->rollBack();
      return [false, $name . ' is already ' . ($to === 'suspended' ? 'suspended.' : 'active.')];
    }

    if ($u['role'] === 'organiser' && $u['organiser_id'] !== null) {
      $organiserId = (int) $u['organiser_id'];
      $moved = $to === 'suspended'
        ? suspension_archive_events($pdo, $organiserId, $adminId)
        : suspension_restore_events($pdo, $organiserId, $adminId);
    }
    $pdo->commit();
  } catch (PDOException $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $e;
  }

  if ($to === 'suspended') {
    return [true, $name . ' was suspended and can no longer log in.'
      . ($moved > 0 ? ' ' . $moved . ' published event' . ($moved === 1 ? ' was' : 's were') . ' archived.' : '')];
  }
  return [true, $name . ' was reactivated.'
    . ($moved > 0 ? ' ' . $moved . ' event' . ($moved === 1 ? ' is' : 's are') . ' published again.' : '')];
}