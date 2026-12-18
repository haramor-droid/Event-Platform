<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Helpers/format.php';
require_once __DIR__ . '/../src/Models/Moderation.php';
require_once __DIR__ . '/../src/Models/Discovery.php';
archive_due_events($pdo);

$user = require_role($pdo, 'admin');

$statuses = ['pending', 'published', 'rejected', 'removed', 'cancelled', 'archived'];
$filter   = is_string($_GET['status'] ?? null) ? $_GET['status'] : 'pending';
if (!in_array($filter, $statuses, true)) {
  $filter = 'pending';
}
$q     = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
$limit = max(10, min(200, (int) ($_GET['limit'] ?? 10)));

$counts  = admin_status_counts($pdo);
$rows    = admin_events_list($pdo, $filter, $q, $limit + 1);
$hasMore = count($rows) > $limit;
$rows    = array_slice($rows, 0, $limit);

$ok  = flash_take('admin_ok');
$err = flash_take('admin_error');

// Links that keep the search text
function admin_url(array $params, string $q): string {
  if ($q !== '') {
    $params['q'] = $q;
  }
  return 'admin_events.php?' . http_build_query($params);
}

$pageTitle = 'Events';
require __DIR__ . '/../src/Views/header.php';
?>
<h1 class="h3 mb-3">Events</h1>

<?php if ($ok): ?><div class="alert alert-success" role="status"><?= htmlspecialchars($ok) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<form method="get" action="admin_events.php" class="mb-3" role="search">
  <input type="hidden" name="status" value="<?= htmlspecialchars($filter) ?>">
  <label for="aq" class="visually-hidden">Search title or organiser</label>
  <input id="aq" name="q" type="search" class="form-control" maxlength="100"
         placeholder="Search title or organiser" value="<?= htmlspecialchars($q) ?>">
</form>

<nav aria-label="Filter events by status" class="d-flex flex-wrap gap-2 mb-3">
  <?php foreach ($statuses as $s): $active = $s === $filter; ?>
    <a class="btn btn-sm <?= $active ? 'btn-dark' : 'btn-outline-dark' ?>"
       href="<?= htmlspecialchars(admin_url(['status' => $s], $q)) ?>"<?= $active ? ' aria-current="true"' : '' ?>>
      <?= ucfirst($s) ?> (<?= (int) ($counts[$s] ?? 0) ?>)
    </a>
  <?php endforeach; ?>
</nav>

<?php if ($filter === 'pending'): ?>
  <p class="small text-muted">Oldest first. Tap a card to review it.</p>
<?php endif; ?>

<?php if (!$rows): ?>
  <p class="text-muted"><?= $q !== '' ? 'No events match your search.' : 'Nothing here.' ?></p>
<?php endif; ?>

<?php foreach ($rows as $r):
  $id      = (int) $r['event_id'];
  $changes = $r['status'] === 'pending' ? locked_changes($r) : [];
  $edited  = $r['status'] === 'pending' && $r['submitted_at']
             && strtotime($r['updated_at']) - strtotime($r['submitted_at']) > 60;
  if ($r['status'] === 'pending') {
    [$badgeText, $badgeClass] = waiting_label($r['submitted_at']);
  } else {
    [$badgeText, $badgeClass] = status_badge($r['status']);
  }
?>
  <div class="card mb-2 position-relative"><div class="card-body">
    <div class="d-flex justify-content-between gap-2">
      <h2 class="h6 mb-1">
        <a class="stretched-link text-reset text-decoration-none" href="admin_review.php?id=<?= $id ?>">
          <?= htmlspecialchars($r['title']) ?>
        </a>
      </h2>
      <span class="badge <?= $badgeClass ?> align-self-start"><?= htmlspecialchars($badgeText) ?></span>
    </div>
    <div class="small text-muted"><?= htmlspecialchars($r['org_name']) ?> · <?= htmlspecialchars($r['category_name']) ?></div>
    <div class="small"><?= fmt_date($r['start_datetime']) ?> · <?= fmt_time($r['start_datetime']) ?> · <?= htmlspecialchars($r['town']) ?></div>

    <?php if ($r['is_trusted'] || $edited || $changes): ?>
      <div class="d-flex flex-wrap gap-1 mt-2">
        <?php if ($r['is_trusted']): ?><span class="badge text-bg-light border">Trusted</span><?php endif; ?>
        <?php if ($edited): ?><span class="badge text-bg-light border">Edited after submission</span><?php endif; ?>
        <?php if ($changes): ?>
          <span class="badge text-bg-light border">Re-approval: <?= htmlspecialchars(strtolower(implode(', ', array_keys($changes)))) ?> changed</span>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div></div>
<?php endforeach; ?>

<?php if ($hasMore): ?>
  <p class="text-end">
    <a href="<?= htmlspecialchars(admin_url(['status' => $filter, 'limit' => $limit + 10], $q)) ?>">Load more →</a>
  </p>
<?php endif; ?>

<?php require __DIR__ . '/../src/Views/footer.php'; ?>