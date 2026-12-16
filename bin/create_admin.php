<?php
// Creates the first administrator account. Run it once from the command line:
//   C:\xampp\php\php.exe bin\create_admin.php
// Admin accounts cannot be created on the website (NFR-05).

if (PHP_SAPI !== 'cli') {
  http_response_code(403);
  exit('Run this from the command line.');
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';

function ask(string $label, bool $hide = false): string {
  echo $label;
  $unix = DIRECTORY_SEPARATOR === '/';
  if ($hide && $unix) {
    system('stty -echo');
  }
  $value = trim((string) fgets(STDIN));
  if ($hide && $unix) {
    system('stty echo');
    echo "\n";
  }
  return $value;
}

$name  = ask('Full name: ');
$email = ask('Email: ');
$pass  = ask('Password (8 to 72 characters): ', true);
$again = ask('Repeat password: ', true);

if ($name === '' || mb_strlen($name) > 255) {
  exit("Please enter a full name of up to 255 characters.\n");
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) {
  exit("Please enter a valid email of up to 100 characters.\n");
}
if (strlen($pass) < 8 || strlen($pass) > 72) {
  exit("The password must be 8 to 72 characters.\n");
}
if ($pass !== $again) {
  exit("The passwords do not match.\n");
}

try {
  $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, 'admin')")
      ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
} catch (PDOException $e) {
  if ((int) $e->errorInfo[1] === 1062) {
    exit("That email is already registered.\n");
  }
  throw $e;
}
echo "Administrator created. You can now log in with {$email}.\n";