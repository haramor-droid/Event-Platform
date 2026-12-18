<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Helpers/events.php';
require_once __DIR__ . '/../src/Helpers/uploads.php';
require_once __DIR__ . '/../src/Models/Event.php';

$user        = require_role($pdo, 'organiser');
$userId      = (int) $user['user_id'];
$organiserId = current_organiser_id($pdo, $userId);
if ($organiserId === null) {
  http_response_code(404);
  exit('Organisation profile not found.');
}

// Someone else's event looks exactly like a missing one
$eventId = (int) ($_GET['id'] ?? 0);
$row     = event_get_for_organiser($pdo, $eventId, $organiserId);
if (!$row) {
  http_response_code(404);
  exit('Event not found.');
}
if (!in_array($row['status'], ['draft', 'pending', 'published', 'rejected', 'removed'], true)) {
  flash_set('event_error', 'This event cannot be edited.');
  redirect('my_events.php');
}

$categories = $pdo->query(
  'SELECT category_id, name FROM categories WHERE is_active = 1 ORDER BY category_id'
)->fetchAll();
$validIds = array_map('intval', array_column($categories, 'category_id'));

// A category the admin hid later must still work for events that already use it
if (!in_array((int) $row['category_id'], $validIds, true)) {
  $cur = $pdo->prepare('SELECT category_id, name FROM categories WHERE category_id = ?');
  $cur->execute([(int) $row['category_id']]);
  if ($hidden = $cur->fetch()) {
    $categories[] = $hidden;
    $validIds[]   = (int) $hidden['category_id'];
  }
}

// Buttons for the form, by status
$formButtons = [
  'draft'     => [['draft', 'Save draft', 'btn-outline-dark'], ['submit', 'Submit for approval', 'btn-dark']],
  'pending'   => [['save', 'Save changes', 'btn-dark']],
  'published' => [['save', 'Save changes', 'btn-dark']],
  'rejected'  => [['resubmit', 'Resubmit for approval', 'btn-dark']],
  'removed'   => [['resubmit', 'Resubmit for approval', 'btn-dark']],
][$row['status']];
$allowedActions = array_column($formButtons, 0);

$currentPoster   = $row['poster_path'];
$showLockedNotes = $row['status'] === 'published';
$dateMin         = min(date('Y-m-d'), substr($row['start_datetime'], 0, 10));

$f       = event_form_values($row);
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action  = post_str('action');
  $f       = event_input_from_post();
  $hasFile = ($_FILES['poster']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
  $strict  = false;

  if (!in_array($action, $allowedActions, true)) {
    $message = 'Please use one of the buttons on the form.';
  } else {
    // Submitting needs a future start date. A plain save keeps an unchanged start date as it is.
    $strict  = in_array($action, ['submit', 'resubmit'], true);
    $message = validate_event($f, $validIds, $strict ? null : $row['start_datetime']);
  }

  if ($message === '' && $strict && !$hasFile && !$row['poster_path']) {
    $message = 'Please upload a poster before submitting for approval. You can save a draft without one.';
  }

  $poster = null;
  if ($message === '' && $hasFile) {
    [$poster, $message] = save_poster($_FILES['poster']);
  }

  if ($message === '') {
    try {
      [$done, $text] = event_update($pdo, $row, $f, $poster, $action, $userId);
    } catch (PDOException $e) {
      delete_poster($poster);
      throw $e;
    }
    if ($done) {
      flash_set('event', $text);
      redirect('my_events.php');
    }
    delete_poster($poster);   // the save did not go through, so drop the new file
    $message = $text;
  }

  if ($message !== '' && $hasFile) {
    $message .= ' Please choose the poster again.';
  }
}

$reason = in_array($row['status'], ['rejected', 'removed'], true)
  ? (event_latest_reason($pdo, $eventId) ?? 'No reason was recorded.')
  : null;

$pageTitle = 'Edit event';
require __DIR__ . '/../src/Views/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Edit event</h1>
  <a href="my_events.php" class="btn btn-outline-secondary btn-sm">Cancel</a>
</div>

<?php if ($message): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>

<?php if ($row['status'] === 'published'): ?>
  <div class="alert alert-info">
    Venue, address, town, date, time, price and link changes go live straight away, and people who saved the
    event are told about location, date and time changes. If you change the title, category, description or
    poster, the event goes back for review and is hidden until it is approved.
  </div>
<?php elseif ($row['status'] === 'pending'): ?>
  <div class="alert alert-info">
    This event is waiting for review. Your changes go into the same submission, and it keeps its place in the queue.
  </div>
<?php elseif ($row['status'] === 'rejected'): ?>
  <div class="alert alert-warning" role="alert"">Rejected. Reason: <?= htmlspecialchars($reason) ?><br>Fix the points above and resubmit.</div>
<?php elseif ($row['status'] === 'removed'): ?>
  <div class="alert alert-warning" role="alert"">Removed. Reason: <?= htmlspecialchars($reason) ?><br>Correct the listing and resubmit it for approval.</div>
<?php endif; ?>

<?php require __DIR__ . '/../src/Views/event_form.php'; ?>
<?php require __DIR__ . '/../src/Views/footer.php'; ?>