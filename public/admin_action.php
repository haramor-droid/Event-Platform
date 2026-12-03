<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Models/Moderation.php';

$user = require_role($pdo, 'admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  exit('Method not allowed.');
}
csrf_check();

$eventId = (int) post_str('event_id');
$action  = post_str('action');
$reason  = post_str('reason');
$adminId = (int) $user['user_id'];

if ($action === 'delete') {
  $title = admin_delete_event($pdo, $eventId);
  if ($title !== null) {
    flash_set('admin_ok', 'Permanently deleted: "' . $title . '".');
  } else {
    flash_set('admin_error', 'That event could not be found.');
  }
  redirect('admin_events.php');
}

[$done, $text] = admin_decide($pdo, $eventId, $adminId, $action, $reason);

if ($done) {
  flash_set('admin_ok', $text);
  redirect('admin_events.php');
}
flash_set('admin_error', $text);
redirect('admin_review.php?id=' . $eventId);