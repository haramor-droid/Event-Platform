<?php
require_once __DIR__ . '/auth.php';

// Where to come back to after a button press (save_action.php only accepts our own pages)
function current_back(): string {
  $file  = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
  $query = $_SERVER['QUERY_STRING'] ?? '';
  return $file . ($query !== '' ? '?' . $query : '');
}

// The Save and Add to calendar buttons. Guests get a link to the login page, admins get nothing.
function toggle_button(string $kind, int $eventId, bool $on, ?array $viewer,
                       string $back, bool $removeCard = false): string {
  if ($viewer !== null && $viewer['role'] === 'admin') {
    return '';
  }

  $cfg = [
    'save'     => ['bi-bookmark', 'bi-bookmark-fill', 'Save event', 'Remove from saved events', 'save', 'unsave'],
    'calendar' => ['bi-calendar-plus', 'bi-calendar-check', 'Add to calendar', 'Remove from calendar', 'calendar_add', 'calendar_remove'],
  ][$kind] ?? null;
  if ($cfg === null) {
    return '';
  }
  [$iconOff, $iconOn, $labelOff, $labelOn, $doOff, $doOn] = $cfg;

  if ($viewer === null) {
    $hint = 'Log in to ' . strtolower($labelOff);
    return '<a class="btn btn-outline-dark btn-sm" href="login.php" aria-label="' . htmlspecialchars($hint)
         . '" title="' . htmlspecialchars($hint) . '"><i class="bi ' . $iconOff . '" aria-hidden="true"></i></a>';
  }

  ob_start(); ?>
  <form method="post" action="save_action.php" class="d-inline toggle-form"
        data-do-on="<?= $doOn ?>" data-do-off="<?= $doOff ?>"
        data-icon-on="<?= $iconOn ?>" data-icon-off="<?= $iconOff ?>"
        data-title-on="<?= htmlspecialchars($labelOn) ?>" data-title-off="<?= htmlspecialchars($labelOff) ?>"
        <?= $removeCard ? 'data-remove-card="1"' : '' ?>>
    <?= csrf_field() ?>
    <input type="hidden" name="event_id" value="<?= $eventId ?>">
    <input type="hidden" name="do" value="<?= $on ? $doOn : $doOff ?>">
    <input type="hidden" name="back" value="<?= htmlspecialchars($back) ?>">
    <button class="btn btn-sm <?= $on ? 'btn-dark' : 'btn-outline-dark' ?>"
            aria-pressed="<?= $on ? 'true' : 'false' ?>" aria-label="<?= htmlspecialchars($labelOff) ?>"
            title="<?= htmlspecialchars($on ? $labelOn : $labelOff) ?>">
      <i class="bi <?= $on ? $iconOn : $iconOff ?>" aria-hidden="true"></i>
    </button>
  </form>
  <?php
  return ob_get_clean();
}