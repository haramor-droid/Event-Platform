<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Helpers/format.php';
require_once __DIR__ . '/../src/Models/Activity.php';

$user = require_role($pdo, 'admin');

$filter = get_str('type');
if (!isset(ACTIVITY_FILTERS[$filter])) {
  $filter = 'all';
}
$limit   = max(10, min(200, (int) get_str('limit')));
$feed   = admin_activity($pdo, $filter, $limit + 1);
$hasMore = count($feed) > $limit;
$feed   = array_slice($feed, 0, $limit);

function activity_url(string $type, int $limit): string {
  $p = [];
  if ($type !== 'all') { $p['type'] = $type; }
  if ($limit > 10)     { $p['limit'] = $limit; }
  return 'admin_activity.php' . ($p ? '?' . http_build_query($p) : '');
}

$pageTitle = 'Activity';
require __DIR__ . '/../src/Views/header.php';
?>
<h1 class="h3 mb-3">Activity</h1>

<nav aria-label="Filter activity" class="d-flex flex-wrap gap-2 mb-3">
  <?php foreach (ACTIVITY_FILTERS as $key => $label): $active = $key === $filter; ?>
    <a class="btn btn-sm <?= $active ? 'btn-dark' : 'btn-outline-dark' ?>"
       href="<?= htmlspecialchars(activity_url($key, 10)) ?>"<?= $active ? ' aria-current="true"' : '' ?>><?= $label ?></a>
  <?php endforeach; ?>
</nav>

<?php if (!$feed): ?>
  <p class="text-muted">Nothing here yet.</p>
<?php endif; ?>

<?php foreach ($feed as $it): ?>
  <div class="card mb-2 position-relative"><div class="card-body">
    <div class="d-flex justify-content-between gap-2">
      <h2 class="h6 mb-1">
        <a class="stretched-link text-reset text-decoration-none" href="<?= htmlspecialchars($it['url']) ?>">
          <?= htmlspecialchars($it['label']) ?> | <?= htmlspecialchars($it['title']) ?>
        </a>
      </h2>
      <span class="small text-muted text-nowrap"><?= htmlspecialchars(time_ago($it['at'])) ?></span>
    </div>
    <div class="small"><?= htmlspecialchars($it['line']) ?></div>
    <div class="small text-muted mt-1"><?= $it['kind'] === 'account' ? 'Tap to open the account' : 'Tap to open the event' ?></div>
  </div></div>
<?php endforeach; ?>

<?php if ($hasMore): ?>
  <p class="text-end"><a href="<?= htmlspecialchars(activity_url($filter, $limit + 10)) ?>">Load more →</a></p>
<?php endif; ?>

<?php require __DIR__ . '/../src/Views/footer.php'; ?>