
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Models/Saved.php';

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

$result = user_toggle($pdo, (int) $user['user_id'], (int) post_str('event_id'), post_str('do'));

// The buttons call this page in the background and read the answer
if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {
  header('Content-Type: application/json');
  echo json_encode($result);
  exit;
}

// Without JavaScript: go back to the page the button was on (our own pages only)
$back = post_str('back');
if (!preg_match('#^(index|event|saved|calendar)\.php(\?[A-Za-z0-9_=&%.+\-]*)?$#', $back)) {
  $back = 'index.php';
}
redirect($back);