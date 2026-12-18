<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Helpers/format.php';
require_once __DIR__ . '/../src/Helpers/events.php';
require_once __DIR__ . '/../src/Helpers/ui.php';
require_once __DIR__ . '/../src/Models/Discovery.php';
require_once __DIR__ . '/../src/Models/Saved.php';
require_once __DIR__ . '/../src/Models/Reminders.php';

$user = require_login($pdo);
if ($user['role'] === 'admin') {
  http_response_code(403);
  exit('Access denied.');
}
archive_due_events($pdo);

$limit   = max(20, min(200, (int) get_str('limit')));
$rows    = calendar_events_for_user($pdo, (int) $user['user_id'], $limit + 1);
$hasMore = count($rows) > $limit;
$rows    = array_slice($rows, 0, $limit);
$back    = current_back();

$rem = reminders_for_user($pdo, (int) $user['user_id'], array_map('intval', array_column($rows, 'event_id')));
$now = event_now();
$ok  = flash_take('cal_ok');
$err = flash_take('cal_error');

$pageTitle = 'My calendar';
require __DIR__ . '/../src/Views/header.php';
?>
<h1 class="h3 mb-3">My calendar</h1>

<?php if ($ok): ?><div class="alert alert-success" role="status"><?= htmlspecialchars($ok) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<?php if (!$rows): ?>
  <div class="text-center border rounded p-4">
    <p class="mb-2">No events in your calendar yet.</p>
    <a href="index.php" class="btn btn-dark btn-sm">Browse events</a>
  </div>
<?php endif; ?>

<?php
  $lastDay = '';
  foreach ($rows as $r):
    $id        = (int) $r['event_id'];
    $day       = substr($r['start_datetime'], 0, 10);
    $cancelled = $r['status'] === 'cancelled';
    $cur       = $rem[$id] ?? null;
    if ($day !== $lastDay): $lastDay = $day;
?>
  <h2 class="h6 text-muted mt-3 mb-2"><?= fmt_day($r['start_datetime']) ?></h2>
<?php endif; ?>
  <div class="card mb-2 position-relative <?= $cancelled ? 'bg-secondary-subtle' : '' ?>" data-card>
    <div class="card-body">
      <div class="d-flex justify-content-between gap-2">
        <h3 class="h6 mb-1">
          <a class="stretched-link text-reset text-decoration-none" href="event.php?id=<?= $id ?>">
            <?= htmlspecialchars($r['title']) ?>
          </a>
        </h3>
        <?php if ($cancelled): ?><span class="badge text-bg-dark align-self-start">Cancelled</span><?php endif; ?>
      </div>
      <div class="small"><?= fmt_time($r['start_datetime']) ?> · <?= htmlspecialchars($r['town']) ?></div>

      <?php if (!$cancelled): ?>
        <form method="post" action="reminder_action.php" class="position-relative mt-2" style="z-index:2">
          <?= csrf_field() ?>
          <input type="hidden" name="event_id" value="<?= $id ?>">
          <div class="d-flex flex-wrap align-items-center gap-1" role="group"
               aria-label="Reminder for <?= htmlspecialchars($r['title']) ?>">
            <span class="small text-muted me-1">Remind me</span>
            <?php foreach (REMINDER_LEADS as $min => $label):
              $selected = $cur && $cur['lead'] === $min;
              $tooLate  = !$selected && reminder_time($r['start_datetime'], $min) <= $now;
            ?>
              <button class="btn btn-sm <?= $selected ? 'btn-dark' : 'btn-outline-dark' ?>"
                      name="lead" value="<?= $min ?>" aria-pressed="<?= $selected ? 'true' : 'false' ?>"
                      <?= $tooLate ? 'disabled title="Too late for this reminder"' : '' ?>><?= $label ?></button>
            <?php endforeach; ?>
            <button class="btn btn-sm <?= !$cur ? 'btn-dark' : 'btn-outline-dark' ?>"
                    name="lead" value="none" aria-pressed="<?= !$cur ? 'true' : 'false' ?>">None</button>
            <?php if ($cur && $cur['status'] === 'sent'): ?><span class="small text-muted ms-1">Reminder sent</span><?php endif; ?>
          </div>
        </form>
      <?php endif; ?>

      <div class="d-flex justify-content-between align-items-end mt-2">
        <span class="badge text-bg-dark"><?= htmlspecialchars(price_label($r['price_type'], $r['price_min'], $r['price_max'])) ?></span>
        <span class="position-relative" style="z-index:2">
          <?= toggle_button('calendar', $id, true, $user, $back, true) ?>
        </span>
      </div>
    </div>
  </div>
<?php endforeach; ?>

<?php if ($hasMore): ?>
  <p class="text-end"><a href="calendar.php?limit=<?= $limit + 20 ?>">Load more →</a></p>
<?php endif; ?>

<?php require __DIR__ . '/../src/Views/footer.php'; ?>