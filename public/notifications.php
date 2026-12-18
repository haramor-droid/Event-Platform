<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Helpers/format.php';
require_once __DIR__ . '/../src/Models/Notifications.php';

$user = require_login($pdo);
if ($user['role'] === 'admin') {
  http_response_code(403);
  exit('Access denied.');
}
$userId = (int) $user['user_id'];

$limit   = max(20, min(200, (int) get_str('limit')));
$rows    = notifications_for_user($pdo, $userId, $limit + 1);
$hasMore = count($rows) > $limit;
$rows    = array_slice($rows, 0, $limit);

$ok  = flash_take('notif_ok');
$err = flash_take('notif_error');

$labels = [
  'cancelled'     => ['Cancelled', 'text-bg-danger'],
  'changed'       => ['Changed',   'text-bg-warning'],
  'back_on'       => ['Back on',   'text-bg-success'],
  'reminder'      => ['Reminder',  'text-bg-primary'],
  'series_prompt' => ['Series',    'text-bg-secondary'],
  'approved'      => ['Approved',  'text-bg-success'],
  'rejected'      => ['Rejected',  'text-bg-danger'],
];

// The header may already have counted before this page changed anything, so count here
$unread = notification_unread_count($pdo, $userId);

$pageTitle = 'Notifications';
require __DIR__ . '/../src/Views/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Notifications<?= $unread > 0 ? ' (' . $unread . ')' : '' ?></h1>
  <?php if ($unread > 0): ?>
    <form method="post" action="notification_action.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="read_all">
      <button class="btn btn-outline-dark btn-sm">Mark all as read</button>
    </form>
  <?php endif; ?>
</div>

<?php if ($ok): ?><div class="alert alert-success" role="status"><?= htmlspecialchars($ok) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<?php if (!$rows): ?>
  <div class="text-center border rounded p-4">
    <p class="mb-2">No notifications yet.</p>
    <a href="index.php" class="btn btn-dark btn-sm">Browse events</a>
  </div>
<?php endif; ?>

<?php foreach ($rows as $n):
  $isUnread = !$n['is_read'];
  [$label, $cls] = $labels[$n['notification_type']] ?? [ucfirst($n['notification_type']), 'text-bg-secondary'];
?>
  <form method="post" action="notification_action.php" class="mb-2">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="open">
    <input type="hidden" name="id" value="<?= (int) $n['notification_id'] ?>">
    <button class="btn w-100 text-start border rounded p-3 <?= $isUnread ? 'bg-body border-dark' : 'bg-light text-muted' ?>">
      <span class="d-flex justify-content-between gap-2">
        <span>
          <?php if ($isUnread): ?>
            <span class="d-inline-block rounded-circle bg-primary align-middle me-1" style="width:9px;height:9px"></span>
            <span class="visually-hidden">Unread.</span>
          <?php endif; ?>
          <span class="badge <?= $cls ?>"><?= htmlspecialchars($label) ?></span>
        </span>
        <span class="small"><?= htmlspecialchars(time_ago($n['created_at'])) ?></span>
      </span>
      <span class="d-block mt-1 <?= $isUnread ? 'fw-semibold' : '' ?>"><?= htmlspecialchars($n['message']) ?></span>
      <?php if (!$isUnread): ?><span class="d-block small text-end">read</span><?php endif; ?>
    </button>
  </form>
<?php endforeach; ?>

<?php if ($hasMore): ?>
  <p class="text-end"><a href="notifications.php?limit=<?= $limit + 20 ?>">Load more →</a></p>
<?php endif; ?>

<?php require __DIR__ . '/../src/Views/footer.php'; ?>