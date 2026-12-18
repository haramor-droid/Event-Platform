<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Helpers/events.php';
require_once __DIR__ . '/../src/Helpers/uploads.php';
require_once __DIR__ . '/../src/Models/Event.php';

$user        = require_role($pdo, 'organiser');
$organiserId = current_organiser_id($pdo, (int) $user['user_id']);
if ($organiserId === null) {
  http_response_code(404);
  exit('Organisation profile not found.');
}

$categories = $pdo->query(
  'SELECT category_id, name FROM categories WHERE is_active = 1 ORDER BY category_id'
)->fetchAll();
$validIds = array_map('intval', array_column($categories, 'category_id'));

$next    = 'my_events.php';
$f       = event_defaults();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action  = post_str('action');
  $f       = event_input_from_post();
  $hasFile = ($_FILES['poster']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

  if (!in_array($action, ['draft', 'submit'], true)) {
    $message = 'Please use the Save draft or Submit for approval button.';
  } else {
    $message = validate_event($f, $validIds);
  }

  if ($message === '' && $action === 'submit' && !$hasFile) {
    $message = 'Please upload a poster before submitting for approval. You can save a draft without one.';
  }

  // Only handle the file once everything else is valid, so failed forms leave no stray files
  $poster = null;
  if ($message === '' && $hasFile) {
    [$poster, $message] = save_poster($_FILES['poster']);
  }

  if ($message === '') {
    try {
      if ($action === 'submit') {
        event_submit($pdo, $organiserId, $f, $poster);
        flash_set('event', 'Submitted for approval. We aim to review it within 24 hours.');
      } else {
        event_save_draft($pdo, $organiserId, $f, $poster);
        flash_set('event', 'Draft saved.');
      }
      redirect($next);
    } catch (PDOException $e) {
      delete_poster($poster);
      throw $e;
    }
  } elseif ($hasFile) {
    $message .= ' Please choose the poster again.';
  }
}

$ok = flash_take('event');

$pageTitle = 'Create event';
require __DIR__ . '/../src/Views/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Create event</h1>
  <a href="my_events.php" class="btn btn-outline-secondary btn-sm">Cancel</a>
</div>

<?php if ($ok): ?><div class="alert alert-success" role="status"><?= htmlspecialchars($ok) ?></div><?php endif; ?>
<?php if ($message): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>

<?php require __DIR__ . '/../src/Views/event_form.php'; ?>
<?php require __DIR__ . '/../src/Views/footer.php'; ?>