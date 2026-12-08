<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Helpers/format.php';
require_once __DIR__ . '/../src/Helpers/events.php';
require_once __DIR__ . '/../src/Helpers/ui.php';
require_once __DIR__ . '/../src/Models/Discovery.php';
require_once __DIR__ . '/../src/Models/Saved.php';

$user = require_login($pdo);
if ($user['role'] === 'admin') {
  http_response_code(403);
  exit('Access denied.');
}
archive_due_events($pdo);

$limit   = max(20, min(200, (int) get_str('limit')));
$rows    = saved_events_for_user($pdo, (int) $user['user_id'], $limit + 1);
$hasMore = count($rows) > $limit;
$rows    = array_slice($rows, 0, $limit);
$back    = current_back();

$pageTitle = 'Saved events';
require __DIR__ . '/../src/Views/header.php';
?>
<h1 class="h3 mb-3">Saved events</h1>

<?php if (!$rows): ?>
  <div class="text-center border rounded p-4">
    <p class="mb-2">Nothing saved yet.</p>
    <a href="index.php" class="btn btn-dark btn-sm">Browse events</a>
  </div>
<?php endif; ?>

<?php foreach ($rows as $r):
  $id        = (int) $r['event_id'];
  $cancelled = $r['status'] === 'cancelled';
?>
  <div class="card mb-2 position-relative <?= $cancelled ? 'bg-secondary-subtle' : '' ?>" data-card>
    <div class="card-body">
      <div class="d-flex justify-content-between gap-2">
        <h2 class="h6 mb-1">
          <a class="stretched-link text-reset text-decoration-none" href="event.php?id=<?= $id ?>">
            <?= htmlspecialchars($r['title']) ?>
          </a>
        </h2>
        <?php if ($cancelled): ?><span class="badge text-bg-dark align-self-start">Cancelled</span><?php endif; ?>
      </div>
      <div class="small"><?= fmt_date($r['start_datetime']) ?> · <?= fmt_time($r['start_datetime']) ?> · <?= htmlspecialchars($r['town']) ?></div>
      <div class="d-flex justify-content-between align-items-end mt-2">
        <span class="badge text-bg-dark"><?= htmlspecialchars(price_label($r['price_type'], $r['price_min'], $r['price_max'])) ?></span>
        <span class="position-relative" style="z-index:2">
          <?= toggle_button('save', $id, true, $user, $back, true) ?>
        </span>
      </div>
    </div>
  </div>
<?php endforeach; ?>

<?php if ($hasMore): ?>
  <p class="text-end"><a href="saved.php?limit=<?= $limit + 20 ?>">Load more →</a></p>
<?php endif; ?>

<?php require __DIR__ . '/../src/Views/footer.php'; ?>