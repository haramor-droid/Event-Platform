<?php
require_once __DIR__ . '/errors.php';

// Starts the session with safe cookie settings. Safe to call more than once.
function start_secure_session(): void {
  if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', '7200');     // stay logged in for 2 hours of inactivity
    session_set_cookie_params([
      'httponly' => true,
      'samesite' => 'Lax',
      'secure'   => !empty($_SERVER['HTTPS']),
      'path'     => '/',
    ]);
    session_start();
  }
}

// Logs out: clears the session data, deletes the cookie and ends the session
function end_session(): void {
  start_secure_session();
  $_SESSION = [];
  if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
      'expires'  => time() - 42000,
      'path'     => $p['path'],
      'domain'   => $p['domain'],
      'secure'   => $p['secure'],
      'httponly' => $p['httponly'],
      'samesite' => 'Lax',
    ]);
  }
  session_destroy();
}

function current_user(PDO $pdo): ?array {
  if (session_status() !== PHP_SESSION_ACTIVE && !isset($_COOKIE[session_name()])) {
    return null;                                    // no session yet, so nobody is logged in
  }
  start_secure_session();
  if (!isset($_SESSION['user_id'])) {
    return null;
  }

  $stmt = $pdo->prepare(
    'SELECT user_id, full_name, email, role, account_status FROM users WHERE user_id = ?'
  );
  $stmt->execute([$_SESSION['user_id']]);
  $user = $stmt->fetch();

  return $user ?: null;
}

function require_login(PDO $pdo): array {
  $user = current_user($pdo);

  if ($user === null) {
    redirect('login.php');
  }
  if ($user['account_status'] !== 'active') {       // suspended since logging in: end the session
    end_session();
    redirect('login.php?suspended=1');
  }
  return $user;
}

function require_role(PDO $pdo, string ...$roles): array {
  $user = require_login($pdo);

  if (!in_array($user['role'], $roles, true)) {
    render_error(403, 'Access denied', 'You do not have permission to open this page.');
  }
  return $user;
}

// Where each role lands after logging in
function home_url(string $role): string {
  return ['admin' => 'admin_events.php', 'organiser' => 'my_events.php'][$role] ?? 'index.php';
}

// events.organiser_id points at organiser_profiles.organiser_id, not users.user_id
function current_organiser_id(PDO $pdo, int $userId): ?int {
  $stmt = $pdo->prepare('SELECT organiser_id FROM organiser_profiles WHERE user_id = ?');
  $stmt->execute([$userId]);
  $id = $stmt->fetchColumn();
  return $id === false ? null : (int) $id;
}

function redirect(string $url): never {
  header('Location: ' . $url);
  exit;
}

function post_str(string $key): string {
  $v = $_POST[$key] ?? '';
  return is_string($v) ? $v : '';
}

function csrf_token(): string {
  start_secure_session();
  if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
  }
  return $_SESSION['csrf'];
}

function csrf_field(): string {
  return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token()) . '">';
}

function csrf_check(): void {
  start_secure_session();
  $sent = post_str('csrf');
  if ($sent === '' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
    render_error(400, 'This form has expired',
      'Your session may have timed out, or the page was open for too long. '
      . 'Go back, reload the page and try again.');
  }
}

// One-time messages that survive a redirect
function flash_set(string $section, string $text): void {
  start_secure_session();
  $_SESSION['flash'][$section] = $text;
}

function flash_take(string $section): string {
  start_secure_session();
  $text = $_SESSION['flash'][$section] ?? '';
  unset($_SESSION['flash'][$section]);
  return $text;
}

// Returns an error message, or '' when the password was changed
function change_password(PDO $pdo, int $userId, string $current, string $new, string $confirm): string {
  if (strlen($new) < 8) {
    return 'New password must be at least 8 characters.';
  }
  if (strlen($new) > 72) {
    return 'New password is too long. Please use 72 characters or fewer.';
  }
  if ($new !== $confirm) {
    return 'The new passwords do not match.';
  }

  $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = ?');
  $stmt->execute([$userId]);
  $hash = $stmt->fetchColumn();

  if (!$hash || !password_verify($current, $hash)) {
    return 'Your current password is not correct.';
  }

  $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?');
  $stmt->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
  session_regenerate_id(true);
  return '';
}