<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Models/Reminders.php';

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

$lead = post_str('lead');
[$ok, $message] = set_reminder(
  $pdo, (int) $user['user_id'], (int) post_str('event_id'),
  $lead === 'none' ? null : (int) $lead
);

flash_set($ok ? 'cal_ok' : 'cal_error', $message);
redirect('calendar.php');