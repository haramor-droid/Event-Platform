<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Models/Event.php';
// take a look
$user = require_role($pdo, 'organiser');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  exit('Method not allowed.');
}
csrf_check();

$organiserId = current_organiser_id($pdo, (int) $user['user_id']) ?? 0;
$eventId     = (int) post_str('event_id');
$action      = post_str('action');
$now         = event_now();

switch ($action) {
  case 'delete':
    $done = event_delete_draft($pdo, $eventId, $organiserId);
    $text = 'Draft deleted.';
    break;
  case 'cancel':
    $done = event_cancel($pdo, $eventId, $organiserId, $now);
    $text = 'Event cancelled. People who saved it have been notified.';
    break;
  case 'undo':
    $done = event_undo_cancel($pdo, $eventId, $organiserId, $now);
    $text = 'Cancellation undone. The event is published again and people who saved it have been told.';
    break;
  default:
    http_response_code(400);
    exit('Unknown action.');
}

if ($done) {
  flash_set('event', $text);
} else {
  flash_set('event_error', 'That action is not available for this event.');
}
redirect('my_events.php');