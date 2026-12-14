<?php
date_default_timezone_set('Africa/Windhoek');                       // BR-13
$config = require __DIR__ . '/config.php';
require_once __DIR__ . '/../src/Helpers/errors.php';

error_reporting(E_ALL);
ini_set('display_errors', !empty($config['debug']) ? '1' : '0');   // errors on screen only while debugging
ini_set('log_errors', '1');

if (PHP_SAPI !== 'cli' && !headers_sent()) {
  header('X-Content-Type-Options: nosniff');
  header('X-Frame-Options: SAMEORIGIN');
  header('Referrer-Policy: strict-origin-when-cross-origin');
}

// On the live site (debug off), an uncaught error shows a friendly page and is logged
if (empty($config['debug'])) {
  set_exception_handler(function (Throwable $e): void {
    error_log('Uncaught ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    try {
      render_error(500, 'Something went wrong', 'Please try again later.');
    } catch (Throwable $inner) {
      echo 'Something went wrong. Please try again later.';
    }
  });
}

try {
  $pdo = new PDO(
    "mysql:host={$config['db_host']};dbname={$config['db_name']};charset=utf8mb4",
    $config['db_user'],
    $config['db_pass'],
    [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_EMULATE_PREPARES => false,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+02:00'",
    ]
  );
} catch (PDOException $e) {
  error_log('Database connection failed: ' . $e->getMessage());
  http_response_code(500);
  exit('Something went wrong. Please try again later.');
}