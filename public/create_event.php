<?php
/**
 * Create event controller (public/create_event.php).
 *
 * Route: logged-in organiser only.
 * GET  : renders the empty event form.
 * POST : validates input, handles optional poster upload, and either saves a draft
 *        or submits the event for admin approval.
 *
 * Uses:
 * - auth.php       : role check and organiser lookup
 * - events.php     : form defaults, input collection and validation
 * - uploads.php    : secure poster saving / cleanup
 * - Event.php      : database insert (draft or pending)
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Helpers/events.php';
require_once __DIR__ . '/../src/Helpers/uploads.php';
require_once __DIR__ . '/../src/Models/Event.php';

// Only organisers may access this page.
$user        = require_role($pdo, 'organiser');
$organiserId = current_organiser_id($pdo, (int) $user['user_id']);
if ($organiserId === null) {
  http_response_code(404);
  exit('Organisation profile not found.');
}

// Active categories: used for the dropdown and to validate the submitted category_id.
$categories = $pdo->query(
  'SELECT category_id, name FROM categories WHERE is_active = 1 ORDER BY category_id'
)->fetchAll();
$validIds = array_map('intval', array_column($categories, 'category_id'));

$next    = 'my_events.php';          // Where to go after a successful save
$f       = event_defaults();         // Form values (empty on GET, repopulated on POST error)
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();

  $action  = post_str('action');
  $f       = event_input_from_post();
  $hasFile = ($_FILES['poster']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

  // 1. Only accept the two buttons rendered by event_form.php.
  if (!in_array($action, ['draft', 'submit'], true)) {
    $message = 'Please use the Save draft or Submit for approval button.';
  } else {
    // 2. Run all server-side validation. On success, $f gets DB-ready datetime/price fields.
    $message = validate_event($f, $validIds);
  }

  // 3. Submitting for approval requires a poster; drafts do not.
  if ($message === '' && $action === 'submit' && !$hasFile) {
    $message = 'Please upload a poster before submitting for approval. You can save a draft without one.';
  }

  // 4. Submitting also requires a complete organiser profile (description + contact email).
  if ($message === '' && $action === 'submit' && !organisation_profile_complete($pdo, $organiserId)) {
    $message = PROFILE_INCOMPLETE_MSG;
  }

  // 5. Only save the poster once all other validation has passed,
  //    so a failed form never leaves stray files in uploads/.
  $poster = null;
  if ($message === '' && $hasFile) {
    [$poster, $message] = save_poster($_FILES['poster']);
  }

  // 6. Everything is valid: insert as draft or pending.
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
      // If the database insert fails, remove the just-uploaded poster and rethrow.
      delete_poster($poster);
      throw $e;
    }
  } elseif ($hasFile) {
    // Browsers clear file inputs after a submit; warn the user to select it again.
    $message .= ' Please choose the poster again.';
  }
}

// Success flash message (set before redirect) for display on this page if needed.
$ok = flash_take('event');

$pageTitle = 'Create event';
require __DIR__ . '/../src/Views/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Create event</h1>
  <a href="my_events.php" class="btn btn-outline-secondary btn-sm">Cancel</a>
</div>

<?php if ($ok): ?>
  <div class="alert alert-success" role="status"><?= htmlspecialchars($ok) ?></div>
<?php endif; ?>

<?php if ($message): ?>
  <div class="alert alert-danger" role="alert"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<?php require __DIR__ . '/../src/Views/event_form.php'; ?>
<?php require __DIR__ . '/../src/Views/footer.php'; ?>