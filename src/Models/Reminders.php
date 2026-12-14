<?php
require_once __DIR__ . '/Event.php';

// Minutes before the event starts => button label (UR-10)
const REMINDER_LEADS = [1440 => '24 h', 60 => '1 h'];

function lead_words(int $minutes): string {
  if ($minutes === 1440) return '24 hours';
  if ($minutes === 60)   return '1 hour';
  return $minutes . ' minutes';
}

// When a reminder with this lead time comes due
function reminder_time(string $startDatetime, int $lead): string {
  return (new DateTimeImmutable($startDatetime, new DateTimeZone('Africa/Windhoek')))
    ->modify('-' . $lead . ' minutes')->format('Y-m-d H:i:s');
}

// $lead = null removes the reminder. Returns [ok, message].
function set_reminder(PDO $pdo, int $userId, int $eventId, ?int $lead): array {
  if ($lead === null) {
    $pdo->prepare('DELETE FROM reminders WHERE user_id = ? AND event_id = ?')->execute([$userId, $eventId]);
    return [true, 'Reminder removed.'];
  }
  if (!isset(REMINDER_LEADS[$lead])) {
    return [false, 'Please choose one of the reminder times.'];
  }

  $now  = event_now();
  $stmt = $pdo->prepare(
    "SELECT e.start_datetime
     FROM calendar_entries c JOIN events e ON e.event_id = c.event_id
     WHERE c.user_id = ? AND c.event_id = ? AND e.status = 'published' AND e.end_datetime >= ?"
  );
  $stmt->execute([$userId, $eventId, $now]);
  $start = $stmt->fetchColumn();
  if ($start === false) {
    return [false, 'Reminders can only be set for upcoming events in your calendar.'];
  }

  $remindAt = reminder_time($start, $lead);
  if ($remindAt <= $now) {
    return [false, 'It is too late for that reminder.'];
  }

  try {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM reminders WHERE user_id = ? AND event_id = ?')->execute([$userId, $eventId]);
    $pdo->prepare(
      "INSERT INTO reminders (user_id, event_id, lead_minutes, remind_at, status) VALUES (?, ?, ?, ?, 'pending')"
    )->execute([$userId, $eventId, $lead, $remindAt]);
    $pdo->commit();
  } catch (PDOException $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $e;
  }
  return [true, 'Reminder set. We will notify you ' . lead_words($lead) . ' before it starts.'];
}

// event_id => ['lead' => minutes, 'status' => pending|sent]
function reminders_for_user(PDO $pdo, int $userId, array $eventIds): array {
  if (!$eventIds) {
    return [];
  }
  $in   = implode(',', array_fill(0, count($eventIds), '?'));
  $stmt = $pdo->prepare(
    "SELECT event_id, lead_minutes, status FROM reminders
     WHERE user_id = ? AND event_id IN ($in) ORDER BY reminder_id"
  );
  $stmt->execute(array_merge([$userId], $eventIds));

  $out = [];
  foreach ($stmt->fetchAll() as $r) {
    $out[(int) $r['event_id']] = ['lead' => (int) $r['lead_minutes'], 'status' => $r['status']];
  }
  return $out;
}

// Turns due reminders into notifications. One person's (page load) or everyone's (scheduled script).
// Returns how many notifications were created.
function process_reminders(PDO $pdo, ?int $userId = null, int $limit = 100): int {
  $now = event_now();
  $sql = "SELECT r.reminder_id, r.user_id, r.event_id, r.lead_minutes, r.remind_at,
                 e.title, e.status, e.start_datetime
          FROM reminders r JOIN events e ON e.event_id = r.event_id
          WHERE r.status = 'pending' AND r.remind_at <= ?"
       . ($userId !== null ? ' AND r.user_id = ?' : '')
       . ' ORDER BY r.remind_at ASC LIMIT ' . (int) $limit;
  $params = [$now];
  if ($userId !== null) {
    $params[] = $userId;
  }
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);

  $created = 0;
  foreach ($stmt->fetchAll() as $r) {
    try {
      $pdo->beginTransaction();

      // Only one run can win this update, so a reminder is never sent twice
      $mark = $pdo->prepare("UPDATE reminders SET status = 'sent' WHERE reminder_id = ? AND status = 'pending'");
      $mark->execute([(int) $r['reminder_id']]);

      if ($mark->rowCount() === 1 && $r['status'] === 'published' && $r['start_datetime'] > $now) {
        $pdo->prepare(
          "INSERT INTO notifications (user_id, event_id, notification_type, message, created_at)
           VALUES (?, ?, 'reminder', ?, ?)"
        )->execute([
          (int) $r['user_id'], (int) $r['event_id'],
          mb_substr($r['title'] . ' starts in ' . lead_words((int) $r['lead_minutes']) . '.', 0, 500),
          $r['remind_at'],
        ]);
        $created++;
      }
      $pdo->commit();
    } catch (PDOException $e) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      error_log('Reminder failed: ' . $e->getMessage());
    }
  }
  return $created;
}