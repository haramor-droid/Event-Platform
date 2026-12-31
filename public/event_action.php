<?php
/**
 * Organiser event actions controller (public/event_action.php).
 *
 * Route: logged-in organiser only, POST requests only.
 * Handles quick lifecycle actions submitted from My Events:
 * - delete : remove an organiser's own draft (BR-02)
 * - cancel : cancel a published event (OR-09, BR-09)
 * - undo   : undo a cancellation (OR-20, BR-14)
 * - reuse  : copy an archived event into a new draft (OR-18)
 *
 * Each action delegates database rules and ownership checks to the Event model,
 * then sets a flash message and redirects back to My Events (or the edit form).
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Models/Event.php';

// Only organisers may perform these actions.
$user = require_role($pdo, 'organiser');

// Actions must be submitted via POST (buttons/forms with CSRF protection).
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  exit('Method not allowed.');
}
csrf_check();

// Resolve the organiser's own organiser_id and read the submitted target/action.
$organiserId = current_organiser_id($pdo, (int) $user['user_id']) ?? 0;
$eventId     = (int) post_str('event_id');
$action      = post_str('action');
$now         = event_now();

switch ($action) {
  case 'delete':
    // Drafts only, and only if owned by this organiser.
    $done = event_delete_draft($pdo, $eventId, $organiserId);
    $text = 'Draft deleted.';
    break;

  case 'cancel':
    // Published events that have not ended yet; notifies savers/calendar users.
    $done = event_cancel($pdo, $eventId, $organiserId, $now);
    $text = 'Event cancelled. People who saved it have been notified.';
    break;

  case 'undo':
    // Cancelled events not yet ended; returns to Published and notifies savers.
    $done = event_undo_cancel($pdo, $eventId, $organiserId, $now);
    $text = 'Cancellation undone. The event is published again and people who saved it have been told.';
    break;

  case 'reuse':
    // Archived events only: duplicate into a fresh draft (with copied poster) and open editor.
    $newId = event_reuse_archived($pdo, $eventId, $organiserId);
    if ($newId !== null) {
      flash_set('event', 'A new draft was created from this event. Change the dates, then submit it.');
      redirect('edit_event.php?id=' . $newId);
    }
    // Not found, not owned, or not archived -> fall through to error handling below.
    $done = false;
    $text = '';
    break;

  default:
    // Reject unknown action values.
    http_response_code(400);
    exit('Unknown action.');
}

// Flash a success message if the model action succeeded; otherwise a generic refusal message.
if ($done) {
  flash_set('event', $text);
} else {
  flash_set('event_error', 'That action is not available for this event.');
}
redirect('my_events.php');