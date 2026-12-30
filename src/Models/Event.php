<?php
/**
 * Event model.
 *
 * Core database operations for events:
 * - creating drafts and submitting for approval
 * - deleting drafts safely
 * - cancelling and undoing cancellation (with notifications)
 * - listing events with stats and moderation reasons
 * - weekly organiser statistics
 * - reusing an archived event as a new draft
 */
require_once __DIR__ . '/../Helpers/uploads.php';

/**
 * Current date/time in Africa/Windhoek (CAT, UTC+2) formatted for MySQL DATETIME.
 */
function event_now(): string {
  return (new DateTimeImmutable('now', new DateTimeZone('Africa/Windhoek')))->format('Y-m-d H:i:s');
}

/**
 * Low-level insert for a new event row.
 * Converts empty optional strings to NULL so DB nullable columns stay clean.
 * Returns the new event_id.
 */
function event_insert(PDO $pdo, int $organiserId, array $f, ?string $poster,
                      string $status, ?string $submittedAt): int {
  $stmt = $pdo->prepare(
    'INSERT INTO events
       (organiser_id, category_id, title, description, poster_path, video_url,
        venue_name, address, town, price_type, price_min, price_max,
        ticket_url, ticket_note, start_datetime, end_datetime, status, submitted_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
  );
  $stmt->execute([
    $organiserId, $f['category_id'], $f['title'], $f['description'], $poster,
    $f['video_url'] === '' ? null : $f['video_url'],
    $f['venue_name'], $f['address'], $f['town'],
    $f['price_type'], $f['price_min_db'], $f['price_max_db'],
    $f['ticket_url'] === '' ? null : $f['ticket_url'],
    $f['ticket_note'] === '' ? null : $f['ticket_note'],
    $f['start_datetime'], $f['end_datetime'],
    $status, $submittedAt,
  ]);
  return (int) $pdo->lastInsertId();
}

/**
 * Save a new event as a draft.
 * Poster is optional and submitted_at stays NULL until submitted.
 */
function event_save_draft(PDO $pdo, int $organiserId, array $f, ?string $poster): int {
  return event_insert($pdo, $organiserId, $f, $poster, 'draft', null);
}

/**
 * Submit a new event for admin approval.
 * Poster is required; submitted_at is recorded now for SLA/waiting time.
 */
function event_submit(PDO $pdo, int $organiserId, array $f, string $poster): int {
  return event_insert($pdo, $organiserId, $f, $poster, 'pending', event_now());
}

/**
 * Delete an organiser's own DRAFT only (BR-02).
 * Pending/published/etc. cannot be deleted here.
 * Also removes the poster file from disk after the row is deleted.
 * Returns false if the row was not found, not owned, or not a draft.
 */
function event_delete_draft(PDO $pdo, int $eventId, int $organiserId): bool {
  $stmt = $pdo->prepare(
    "SELECT poster_path FROM events WHERE event_id = ? AND organiser_id = ? AND status = 'draft'"
  );
  $stmt->execute([$eventId, $organiserId]);
  $poster = $stmt->fetchColumn();

  $del = $pdo->prepare(
    "DELETE FROM events WHERE event_id = ? AND organiser_id = ? AND status = 'draft'"
  );
  $del->execute([$eventId, $organiserId]);
  if ($del->rowCount() === 0) {
    return false;
  }
  if ($poster) {
    delete_poster($poster);
  }
  return true;
}

/**
 * Insert in-platform notifications for every user who saved or calendared this event.
 * Uses UNION so a user who both saved and calendared gets only one notification row.
 * Message is capped to 500 chars to match the notifications.message column.
 */
function event_notify_savers(PDO $pdo, int $eventId, string $type, string $message): void {
  $stmt = $pdo->prepare(
    'SELECT user_id FROM saved_events WHERE event_id = ?
     UNION
     SELECT user_id FROM calendar_entries WHERE event_id = ?'
  );
  $stmt->execute([$eventId, $eventId]);

  $ins = $pdo->prepare(
    'INSERT INTO notifications (user_id, event_id, notification_type, message) VALUES (?, ?, ?, ?)'
  );
  foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $userId) {
    $ins->execute([(int) $userId, $eventId, $type, mb_substr($message, 0, 500)]);
  }
}

/**
 * Cancel a published event (OR-09, BR-09).
 * Only allowed if the event belongs to this organiser and has not ended.
 * Wrapped in a transaction so status update + saver notifications commit together.
 */
function event_cancel(PDO $pdo, int $eventId, int $organiserId, string $now): bool {
  $stmt = $pdo->prepare(
    "SELECT title FROM events
     WHERE event_id = ? AND organiser_id = ? AND status = 'published' AND end_datetime >= ?"
  );
  $stmt->execute([$eventId, $organiserId, $now]);
  $title = $stmt->fetchColumn();
  if ($title === false) {
    return false;
  }

  try {
    $pdo->beginTransaction();
    $up = $pdo->prepare(
      "UPDATE events SET status = 'cancelled', cancelled_at = ?
       WHERE event_id = ? AND organiser_id = ? AND status = 'published'"
    );
    $up->execute([$now, $eventId, $organiserId]);
    if ($up->rowCount() === 0) {
      $pdo->rollBack();
      return false;
    }
    event_notify_savers($pdo, $eventId, 'cancelled', $title . ' was cancelled.');
    $pdo->commit();
    return true;
  } catch (PDOException $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $e;
  }
}

/**
 * Undo a cancellation (BR-14, OR-20).
 * Returns the event to Published without needing fresh admin approval,
 * because no locked field changed. Savers are notified that it is back on.
 */
function event_undo_cancel(PDO $pdo, int $eventId, int $organiserId, string $now): bool {
  $stmt = $pdo->prepare(
    "SELECT title FROM events
     WHERE event_id = ? AND organiser_id = ? AND status = 'cancelled' AND end_datetime >= ?"
  );
  $stmt->execute([$eventId, $organiserId, $now]);
  $title = $stmt->fetchColumn();
  if ($title === false) {
    return false;
  }

  try {
    $pdo->beginTransaction();
    $up = $pdo->prepare(
      "UPDATE events SET status = 'published', cancelled_at = NULL
       WHERE event_id = ? AND organiser_id = ? AND status = 'cancelled'"
    );
    $up->execute([$eventId, $organiserId]);
    if ($up->rowCount() === 0) {
      $pdo->rollBack();
      return false;
    }
    event_notify_savers($pdo, $eventId, 'back_on', $title . ' is back on.');
    $pdo->commit();
    return true;
  } catch (PDOException $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $e;
  }
}

// ---- Reading for the My events page ----

/**
 * Count how many events the organiser has in each status.
 * Returns an associative array: [status => count].
 */
function event_status_counts(PDO $pdo, int $organiserId): array {
  $stmt = $pdo->prepare('SELECT status, COUNT(*) FROM events WHERE organiser_id = ? GROUP BY status');
  $stmt->execute([$organiserId]);
  return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

/**
 * List events for one organiser with lifetime engagement stats and latest moderation reason.
 *
 * $status:
 *   - null      -> all statuses
 *   - 'active'  -> everything except archived
 *   - other     -> exact status match (draft, pending, published, etc.)
 *
 * The stats come from a LEFT JOIN on an aggregated event_stats_daily subquery.
 * The latest reject/remove reason comes from a correlated subquery on moderation_actions.
 */
function events_for_organiser(PDO $pdo, int $organiserId, ?string $status, int $limit): array {
  $sql =
    "SELECT e.event_id, e.title, e.poster_path, e.town, e.status,
            e.start_datetime, e.end_datetime, e.submitted_at, e.cancelled_at,
            COALESCE(st.views, 0) AS views,
            COALESCE(st.saves, 0) AS saves,
            COALESCE(st.calendar_adds, 0) AS calendar_adds,
            (SELECT m.reason FROM moderation_actions m
              WHERE m.event_id = e.event_id AND m.action_type IN ('reject', 'remove')
              ORDER BY m.created_at DESC, m.action_id DESC LIMIT 1) AS reason
     FROM events e
     LEFT JOIN (SELECT event_id, SUM(views) AS views, SUM(saves) AS saves,
                       SUM(calendar_adds) AS calendar_adds
                FROM event_stats_daily GROUP BY event_id) st ON st.event_id = e.event_id
     WHERE e.organiser_id = ?"
    . ($status === 'active' ? " AND e.status <> 'archived'" : ($status !== null ? ' AND e.status = ?' : ''))
    . ' ORDER BY e.start_datetime ' . ($status === 'archived' ? 'DESC' : 'ASC')
    . ', e.event_id ASC LIMIT ' . (int) $limit;

  $params = [$organiserId];
  if ($status !== null && $status !== 'active') {
    $params[] = $status;
  }
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  return $stmt->fetchAll();
}

/**
 * Totals of views, saves and calendar adds over the last 7 days (including today)
 * across all of this organiser's events (OR-16).
 */
function organiser_week_stats(PDO $pdo, int $organiserId): array {
  $since = (new DateTimeImmutable('-6 days', new DateTimeZone('Africa/Windhoek')))->format('Y-m-d');
  $stmt = $pdo->prepare(
    'SELECT COALESCE(SUM(s.views), 0) AS views,
            COALESCE(SUM(s.saves), 0) AS saves,
            COALESCE(SUM(s.calendar_adds), 0) AS calendar_adds
     FROM event_stats_daily s
     JOIN events e ON e.event_id = s.event_id
     WHERE e.organiser_id = ? AND s.stat_date >= ?'
  );
  $stmt->execute([$organiserId, $since]);
  return $stmt->fetch();
}

/**
 * Fetch the organiser's profile summary for the My Events header.
 */
function organiser_summary(PDO $pdo, int $organiserId): array {
  $stmt = $pdo->prepare(
    'SELECT org_name, description, contact_email, contact_phone
     FROM organiser_profiles WHERE organiser_id = ?'
  );
  $stmt->execute([$organiserId]);
  return $stmt->fetch() ?: [];
}

/**
 * Duplicate an ARCHIVED event into a new DRAFT (OR-18).
 *
 * Copies the event fields and creates its own copy of the poster file with a new random name
 * so editing/deleting the new draft cannot affect the original archived record.
 * Returns the new event_id, or null if the event was not found/owned/archived.
 */
function event_reuse_archived(PDO $pdo, int $eventId, int $organiserId): ?int {
  $stmt = $pdo->prepare("SELECT * FROM events WHERE event_id = ? AND organiser_id = ? AND status = 'archived'");
  $stmt->execute([$eventId, $organiserId]);
  $old = $stmt->fetch();
  if (!$old) { return null; }

  // Copy the poster under a fresh random filename if the original file exists.
  $poster = null;
  if ($old['poster_path']) {
    $src = poster_dir() . '/' . $old['poster_path'];
    if (is_file($src)) {
      $poster = bin2hex(random_bytes(16)) . '.' . pathinfo($src, PATHINFO_EXTENSION);
      if (!copy($src, poster_dir() . '/' . $poster)) { $poster = null; }
    }
  }

  // Insert a new draft row with the copied fields.
  $ins = $pdo->prepare(
    "INSERT INTO events (organiser_id, category_id, title, description, poster_path, video_url,
       venue_name, address, town, price_type, price_min, price_max, ticket_url, ticket_note,
       start_datetime, end_datetime, status)
     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'draft')"
  );
  $ins->execute([$organiserId, $old['category_id'], $old['title'], $old['description'], $poster,
    $old['video_url'], $old['venue_name'], $old['address'], $old['town'], $old['price_type'],
    $old['price_min'], $old['price_max'], $old['ticket_url'], $old['ticket_note'],
    $old['start_datetime'], $old['end_datetime']]);
  return (int) $pdo->lastInsertId();
}