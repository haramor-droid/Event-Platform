<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Helpers/format.php';
require_once __DIR__ . '/../src/Models/Users.php';

$user = require_role($pdo, 'admin');

$filters = ['all' => 'All', 'attendee' => 'Attendees', 'organiser' => 'Organisers', 'suspended' => 'Suspended'];
$filter  = get_str('status');
if (!isset($filters[$filter])) {
  $filter = 'all';
}
$q       = mb_substr(trim(get_str('q')), 0, 100);
$limit   = max(10, min(200, (int) get_str('limit')));
$confirm = (int) get_str('confirm');

// Suspend or reactivate (AR-07)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $do = post_str('do');
  $to = $do === 'suspend' ? 'suspended' : ($do === 'reactivate' ? 'active' : '');
  if ($to === '') {
    [$done, $text] = [false, 'Unknown action.'];
  } else {
    [$done, $text] = admin_set_account_status($pdo, (int) post_str('user_id'), $to, (int) $user['user_id']);
  }
  flash_set($done ? 'admin_ok' : 'admin_error', $text);
  redirect(users_url($filter, $q, $limit));
}

$counts  = admin_user_counts($pdo);
$rows    = admin_users_list($pdo, $filter, $q, $limit + 1);
$hasMore = count($rows) > $limit;
$rows    = array_slice($rows, 0, $limit);

$ok  = flash_take('admin_ok');
$err = flash_take('admin_error');

$pageTitle = 'Users';
require __DIR__ . '/../src/Views/header.php';
?>
<h1 class="h3 mb-3">Users</h1>

<?php if ($ok): ?><div class="alert alert-success" role="status"><?= htmlspecialchars($ok) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<form method="get" action="admin_users.php" class="mb-3" role="search">
  <input type="hidden" name="status" value="<?= htmlspecialchars($filter) ?>">
  <label for="uq" class="visually-hidden">Search name or email</label>
  <input id="uq" name="q" type="search" class="form-control" maxlength="100"
         placeholder="Search name or email" value="<?= htmlspecialchars($q) ?>">
</form>

<nav aria-label="Filter users" class="d-flex flex-wrap gap-2 mb-3">
  <?php foreach ($filters as $key => $label): $active = $key === $filter; ?>
    <a class="btn btn-sm <?= $active ? 'btn-dark' : 'btn-outline-dark' ?>"
       href="<?= htmlspecialchars(users_url($key, $q, 10)) ?>"<?= $active ? ' aria-current="true"' : '' ?>>
      <?= $label ?> (<?= (int) $counts[$key] ?>)
    </a>
  <?php endforeach; ?>
</nav>

<?php if (!$rows): ?>
  <p class="text-muted"><?= $q !== '' ? 'No users match your search.' : 'Nothing here.' ?></p>
<?php endif; ?>

<?php foreach ($rows as $r):
  $id        = (int) $r['user_id'];
  $suspended = $r['account_status'] === 'suspended';
  $isOrg     = $r['role'] === 'organiser';
  $title     = $isOrg && $r['org_name'] ? $r['org_name'] : $r['full_name'];
  $action    = users_url($filter, $q, $limit);
?>
  <?php if ($confirm === $id && !$suspended): ?>
    <div class="card border-dark mb-2"><div class="card-body">
      <h2 class="h6">Suspend <?= htmlspecialchars($title) ?>?</h2>
      <p class="small mb-3">
        They will not be able to log in.<?= $isOrg ? ' Their published events will be archived.' : '' ?>
      </p>
      <form method="post" action="<?= htmlspecialchars($action) ?>" class="d-flex gap-2">
        <?= csrf_field() ?>
        <input type="hidden" name="user_id" value="<?= $id ?>">
        <input type="hidden" name="do" value="suspend">
        <button class="btn btn-dark btn-sm">Suspend</button>
        <a class="btn btn-outline-dark btn-sm" href="<?= htmlspecialchars($action) ?>">Cancel</a>
      </form>
    </div></div>
  <?php else: ?>
    <div class="card mb-2<?= $suspended ? ' border-dark' : '' ?>"><div class="card-body">
      <div class="d-flex justify-content-between gap-2">
        <div>
          <h2 class="h6 mb-0"><?= htmlspecialchars($title) ?></h2>
          <?php if ($isOrg && $r['org_name']): ?>
            <div class="small"><?= htmlspecialchars($r['full_name']) ?></div>
          <?php endif; ?>
          <div class="small text-muted"><?= htmlspecialchars($r['email']) ?></div>
        </div>
        <span class="badge text-bg-secondary align-self-start"><?= $isOrg ? 'Organiser' : 'Attendee' ?></span>
      </div>
      <div class="d-flex justify-content-between align-items-center mt-2">
        <span class="small"><?= $suspended ? 'Suspended' : 'Active' ?></span>
        <?php if ($suspended): ?>
          <form method="post" action="<?= htmlspecialchars($action) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="user_id" value="<?= $id ?>">
            <input type="hidden" name="do" value="reactivate">
            <button class="btn btn-outline-dark btn-sm">Reactivate</button>
          </form>
        <?php else: ?>
          <a class="btn btn-dark btn-sm" href="<?= htmlspecialchars(users_url($filter, $q, $limit, $id)) ?>">Suspend</a>
        <?php endif; ?>
      </div>
    </div></div>
  <?php endif; ?>
<?php endforeach; ?>

<?php if ($hasMore): ?>
  <p class="text-end"><a href="<?= htmlspecialchars(users_url($filter, $q, $limit + 10)) ?>">Load more →</a></p>
<?php endif; ?>

<?php require __DIR__ . '/../src/Views/footer.php'; ?>