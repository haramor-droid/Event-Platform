<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Models/Notifications.php';

$user = require_login($pdo);
if ($user['role'] === 'admin') {
  http_response_code(403);
  exit('Access denied.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  exit('Method not allowed.');
}
csrf_check();

$userId = (int) $user['user_id'];

switch (post_str('action')) {
  case 'read_all':
    notifications_mark_all_read($pdo, $userId);
    flash_set('notif_ok', 'All notifications marked as read.');
    redirect('notifications.php');

  case 'open':
    // Marks it read, then goes to the event if it can still be viewed
    $target = notification_open($pdo, $userId, (int) post_str('id'));
    if ($target === null) {
      flash_set('notif_error', 'That notification was not found.');
      redirect('notifications.php');
    }
    if ($target['event_id'] !== null && $target['public']) {
      redirect('event.php?id=' . $target['event_id']);
    }
    flash_set('notif_error', 'That event is no longer available.');
    redirect('notifications.php');

  default:
    http_response_code(400);
    exit('Unknown action.');
}