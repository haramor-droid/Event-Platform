<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
start_secure_session();

// Already logged in? Go to the right home page
$current = current_user($pdo);
if ($current && $current['account_status'] === 'active') {
  redirect(home_url($current['role']));
}

$message = '';
$email   = '';

if (isset($_GET['registered'])) { $message = 'Registered! You can now log in.'; }
if (isset($_GET['loggedout']))  { $message = 'You have been logged out.'; }
if (isset($_GET['suspended']))  { $message = 'This account is not available.'; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();

  $email    = trim(post_str('email'));
  $password = post_str('password');

  $stmt = $pdo->prepare(
    'SELECT user_id, password_hash, account_status, role FROM users WHERE email = ?'
  );
  $stmt->execute([$email]);
  $user = $stmt->fetch();

  if ($user && password_verify($password, $user['password_hash'])) {
    if ($user['account_status'] !== 'active') {
      $message = 'This account is not available.';
    } else {
      session_regenerate_id(true);                  // prevents session fixation
      $_SESSION['user_id'] = (int) $user['user_id'];
      redirect(home_url($user['role']));
    }
  } else {
    $message = 'Invalid email or password.';
  }
}

$pageTitle = 'Log in';
require __DIR__ . '/../src/Views/header.php';
?>

<h1 class="h3 mb-3">Log in</h1>

<?php if ($message): ?>
  <div class="alert alert-info" role="status"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="post">
  <?= csrf_field() ?>
  <div class="mb-3">
    <label for="email" class="form-label">Email</label>
    <input type="email" class="form-control" id="email" name="email" maxlength="100"
           autocomplete="email" required value="<?= htmlspecialchars($email) ?>">
  </div>

  <div class="mb-3">
    <label for="password" class="form-label">Password</label>
    <input type="password" class="form-control" id="password" name="password"
           maxlength="72" autocomplete="current-password" required>
  </div>

  <button class="btn btn-dark w-100">Log in</button>
</form>

<p class="mt-3">No account? <a href="register.php">Register</a></p>

<?php require __DIR__ . '/../src/Views/footer.php'; ?>