<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';

// A link or the address bar does nothing: logging out needs the button's POST and its CSRF token
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  redirect('index.php');
}

start_secure_session();
$sent = post_str('csrf');
if ($sent !== '' && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent)) {
  end_session();
}
redirect('login.php?loggedout=1');