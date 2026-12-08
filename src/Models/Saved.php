<?php
require_once __DIR__ . '/Event.php';

// Count one new action for an event today (SYS-09). $col must be one of the three counters.
function bump_stat(PDO $pdo, int $eventId, string $col): void {
  if (!in_array($col, ['views', 'saves', 'calendar_adds'], true)) {
    return;
  }
  $today = (new DateTimeImmutable('now', new DateTimeZone('Africa/Windhoek')))->format('Y-m-d');
  $stmt = $pdo->prepare(
    "INSERT INTO event_stats_daily (event_id, stat_date, $col) VALUES (?, ?, 1)
     ON DUPLICATE KEY UPDATE $col = $col + 1"
  );
  $stmt->execute([$eventId, $today]);
}

// Only published events that have not ended can be saved or added to a calendar
function event_open_for_saving(PDO $pdo, int $eventId): bool {
  $stmt = $pdo->prepare("SELECT 1 FROM events WHERE event_id = ? AND status = 'published' AND end_datetime >= ?");
  $stmt->execute([$eventId, event_now()]);
  return (bool) $stmt->fetchColumn();
}

// save, unsave, calendar_add or calendar_remove. Returns ['ok' => bool, 'on' => bool, 'message' => string].
function user_toggle(PDO $pdo, int $userId, int $eventId, string $do): array {
  switch ($do) {
    case 'save':
    case 'calendar_add':
      $table = $do === 'save' ? 'saved_events' : 'calendar_entries';
      $col   = $do === 'save' ? 'saves' : 'calendar_adds';

      $has = $pdo->prepare("SELECT 1 FROM $table WHERE user_id = ? AND event_id = ?");
      $has->execute([$userId, $eventId]);
      if ($has->fetchColumn()) {
        return ['ok' => true, 'on' => true, 'message' => ''];       // already there
      }
      if (!event_open_for_saving($pdo, $eventId)) {
        return ['ok' => false, 'on' => false, 'message' => 'This event is no longer available.'];
      }
      $ins = $pdo->prepare("INSERT IGNORE INTO $table (user_id, event_id) VALUES (?, ?)");
      $ins->execute([$userId, $eventId]);
      if ($ins->rowCount() === 1) {                                  // a double press counts once
        bump_stat($pdo, $eventId, $col);
      }
      return ['ok' => true, 'on' => true,
              'message' => $do === 'save' ? 'Saved.' : 'Added to your calendar.'];

    case 'unsave':
    case 'calendar_remove':
      $table = $do === 'unsave' ? 'saved_events' : 'calendar_entries';
      $del = $pdo->prepare("DELETE FROM $table WHERE user_id = ? AND event_id = ?");
      $del->execute([$userId, $eventId]);
      return ['ok' => true, 'on' => false,
              'message' => $do === 'unsave' ? 'Removed from saved events.' : 'Removed from your calendar.'];
  }
  return ['ok' => false, 'on' => false, 'message' => 'Unknown action.'];
}

// Which of these events has the user saved, or added to their calendar?
function user_flags(PDO $pdo, int $userId, array $eventIds): array {
  $out = ['saved' => [], 'cal' => []];
  if (!$eventIds) {
    return $out;
  }
  $in     = implode(',', array_fill(0, count($eventIds), '?'));
  $params = array_merge([$userId], $eventIds);

  $s = $pdo->prepare("SELECT event_id FROM saved_events WHERE user_id = ? AND event_id IN ($in)");
  $s->execute($params);
  $out['saved'] = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));

  $c = $pdo->prepare("SELECT event_id FROM calendar_entries WHERE user_id = ? AND event_id IN ($in)");
  $c->execute($params);
  $out['cal'] = array_map('intval', $c->fetchAll(PDO::FETCH_COLUMN));
  return $out;
}

// Saved events: published or cancelled ones stay (BR-09), archived ones drop off
function saved_events_for_user(PDO $pdo, int $userId, int $limit): array {
  $stmt = $pdo->prepare(
    "SELECT e.event_id, e.title, e.town, e.status, e.start_datetime, e.end_datetime,
            e.price_type, e.price_min, e.price_max
     FROM saved_events s
     JOIN events e ON e.event_id = s.event_id
     WHERE s.user_id = ? AND e.status IN ('published', 'cancelled')
     ORDER BY e.start_datetime ASC, e.event_id ASC
     LIMIT " . (int) $limit
  );
  $stmt->execute([$userId]);
  return $stmt->fetchAll();
}

function calendar_events_for_user(PDO $pdo, int $userId, int $limit): array {
  $stmt = $pdo->prepare(
    "SELECT e.event_id, e.title, e.town, e.status, e.start_datetime, e.end_datetime,
            e.price_type, e.price_min, e.price_max
     FROM calendar_entries c
     JOIN events e ON e.event_id = c.event_id
     WHERE c.user_id = ? AND e.status IN ('published', 'cancelled')
     ORDER BY e.start_datetime ASC, e.event_id ASC
     LIMIT " . (int) $limit
  );
  $stmt->execute([$userId]);
  return $stmt->fetchAll();
}