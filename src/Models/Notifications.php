<?php
function notifications_for_user(PDO $pdo, int $userId, int $limit): array {
  $stmt = $pdo->prepare(
    'SELECT notification_id, event_id, notification_type, message, is_read, created_at
     FROM notifications WHERE user_id = ?
     ORDER BY created_at DESC, notification_id DESC LIMIT ' . (int) $limit
  );
  $stmt->execute([$userId]);
  return $stmt->fetchAll();
}

function notification_unread_count(PDO $pdo, int $userId): int {
  $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
  $stmt->execute([$userId]);
  return (int) $stmt->fetchColumn();
}

// Marks it read and says where to go. Returns null if it is not this person's.
function notification_open(PDO $pdo, int $userId, int $id): ?array {
  $stmt = $pdo->prepare(
    'SELECT n.event_id, e.status
     FROM notifications n LEFT JOIN events e ON e.event_id = n.event_id
     WHERE n.notification_id = ? AND n.user_id = ?'
  );
  $stmt->execute([$id, $userId]);
  $n = $stmt->fetch();
  if (!$n) {
    return null;
  }
  $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?')
      ->execute([$id, $userId]);

  return [
    'event_id' => $n['event_id'] === null ? null : (int) $n['event_id'],
    'public'   => in_array($n['status'], ['published', 'cancelled', 'archived'], true),
  ];
}

function notifications_mark_all_read(PDO $pdo, int $userId): void {
  $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')->execute([$userId]);
}