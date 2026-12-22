<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Helpers/format.php';

require_once __DIR__ . '/../src/Helpers/events.php';
require_once __DIR__ . '/../src/Models/Moderation.php';

$user    = require_role($pdo, 'admin');
$eventId = (int) ($_GET['id'] ?? 0);
$r       = admin_event_detail($pdo, $eventId);
if (!$r || $r['status'] === 'draft') {      // drafts belong to the organiser
  http_response_code(404);
  exit('Event not found.');
}

$changes = $r['status'] === 'pending' ? locked_changes($r) : [];
$links   = admin_social_links($pdo, (int) $r['organiser_id']);
$history = admin_history($pdo, $eventId);
[$label, $cls] = status_badge($r['status']);

$ok  = flash_take('admin_ok');
$err = flash_take('admin_error');

$actionNames = ['approve' => 'Approved', 'reject' => 'Rejected', 'remove' => 'Removed',
                'restore' => 'Restored', 'archive' => 'Archived'];

$pageTitle = 'Review event';
require __DIR__ . '/../src/Views/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <a href="admin_events.php?status=<?= urlencode($r['status']) ?>">← Back</a>
  <span class="badge <?= $cls ?>"><?= $label ?></span>
</div>

<?php if ($ok): ?><div class="alert alert-success" role="status"><?= htmlspecialchars($ok) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<?php if ($r['poster_path']): ?>
  <img src="uploads/<?= htmlspecialchars($r['poster_path']) ?>" alt="Poster for <?= htmlspecialchars($r['title']) ?>"
       class="img-fluid rounded mb-3">
<?php else: ?>
  <div class="border rounded p-4 text-center text-muted mb-3">No poster</div>
<?php endif; ?>

<h1 class="h4"><?= htmlspecialchars($r['title']) ?></h1>
<div class="d-flex flex-wrap gap-2 mb-3">
  <span class="badge text-bg-light border"><?= htmlspecialchars($r['category_name']) ?></span>
  <span class="badge text-bg-light border"><?= htmlspecialchars(price_label($r['price_type'], $r['price_min'], $r['price_max'])) ?></span>
</div>

<dl class="row small mb-3">
  <dt class="col-4">When</dt>
  <dd class="col-8"><?= fmt_date($r['start_datetime']) ?>, <?= fmt_time($r['start_datetime']) ?>
    to <?= fmt_date($r['end_datetime']) ?>, <?= fmt_time($r['end_datetime']) ?></dd>
  <dt class="col-4">Where</dt>
  <dd class="col-8"><?= htmlspecialchars($r['venue_name']) ?>, <?= htmlspecialchars($r['address']) ?>, <?= htmlspecialchars($r['town']) ?></dd>
  <dt class="col-4">Tickets</dt>
  <dd class="col-8">
    <?php if (safe_url($r['ticket_url'])): ?>
      <a href="<?= htmlspecialchars(safe_url($r['ticket_url'])) ?>" target="_blank" rel="noopener noreferrer">Ticket link</a>
    <?php endif; ?>
    <?= htmlspecialchars((string) $r['ticket_note']) ?>
    <?php if (!safe_url($r['ticket_url']) && !$r['ticket_note']): ?>None given<?php endif; ?>
  </dd>
  <dt class="col-4">Video</dt>
  <dd class="col-8">
    <?php if (safe_url($r['video_url'])): ?>
      <a href="<?= htmlspecialchars(safe_url($r['video_url'])) ?>" target="_blank" rel="noopener noreferrer">Video link</a>
    <?php else: ?>None<?php endif; ?>
  </dd>
</dl>

<h2 class="h6">Description</h2>
<p><?= nl2br(htmlspecialchars($r['description'])) ?></p>

<?php if ($changes): ?>
  <section class="card border-warning mb-3"><div class="card-body">
    <h2 class="h6">Changed since approved</h2>
    <?php foreach ($changes as $name => [$before, $after]): ?>
      <div class="mb-3">
        <div class="fw-semibold"><?= htmlspecialchars($name) ?></div>
        <?php if ($name === 'Poster'): ?>
          <div class="row g-2">
            <div class="col-6"><div class="small text-muted">Before</div>
              <?php if ($before): ?><img src="uploads/<?= htmlspecialchars($before) ?>" alt="Approved poster" class="img-fluid rounded"><?php endif; ?></div>
            <div class="col-6"><div class="small text-muted">After</div>
              <?php if ($after): ?><img src="uploads/<?= htmlspecialchars($after) ?>" alt="New poster" class="img-fluid rounded"><?php endif; ?></div>
          </div>
        <?php else: ?>
          <div class="small text-muted">Before</div>
          <div class="border rounded p-2 mb-1"><?= nl2br(htmlspecialchars((string) $before)) ?></div>
          <div class="small text-muted">After</div>
          <div class="border rounded p-2"><?= nl2br(htmlspecialchars((string) $after)) ?></div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div></section>
<?php endif; ?>

<section class="card mb-3"><div class="card-body">
  <h2 class="h6">Organiser <?= $r['is_trusted'] ? '<span class="badge text-bg-light border">Trusted</span>' : '' ?></h2>
  <div><?= htmlspecialchars($r['org_name']) ?></div>
  <div class="small text-muted">
    <?= htmlspecialchars($r['person_name']) ?> · <?= htmlspecialchars($r['login_email']) ?><br>
    Contact: <?= htmlspecialchars((string) ($r['contact_email'] ?: 'no email')) ?> ·
    <?= htmlspecialchars((string) ($r['contact_phone'] ?: 'no phone')) ?>
  </div>
  <?php foreach ($links as $l): if (!safe_url($l['url'])) continue; ?>
    <div class="small"><?= htmlspecialchars($l['platform']) ?>:
      <a href="<?= htmlspecialchars($l['url']) ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars($l['url']) ?></a></div>
  <?php endforeach; ?>
</div></section>

<?php if ($r['status'] === 'pending'): ?>
  <form method="post" action="admin_action.php" class="mb-3">
    <?= csrf_field() ?>
    <input type="hidden" name="event_id" value="<?= (int) $r['event_id'] ?>">
    <label for="reason" class="form-label">Reason <small>(required to reject, the organiser will read it)</small></label>
    <textarea id="reason" name="reason" class="form-control mb-2" rows="3" maxlength="1000"
              placeholder="Tell the organiser what to fix"></textarea>
    <div class="row g-2">
      <div class="col-6"><button class="btn btn-dark w-100" name="action" value="approve">Approve</button></div>
      <div class="col-6"><button class="btn btn-outline-dark w-100" name="action" value="reject">Reject</button></div>
    </div>
  </form>

<?php elseif ($r['status'] === 'published'): ?>
  <form method="post" action="admin_action.php" class="mb-3">
    <?= csrf_field() ?>
    <input type="hidden" name="event_id" value="<?= (int) $r['event_id'] ?>">
    <label for="reason" class="form-label">Reason <small>(required to remove, the organiser will read it)</small></label>
    <textarea id="reason" name="reason" class="form-control mb-2" rows="3" maxlength="1000"></textarea>
    <div class="row g-2">
      <div class="col-6"><button class="btn btn-outline-dark w-100" name="action" value="remove">Remove</button></div>
      <div class="col-6"><button class="btn btn-dark w-100" name="action" value="archive">Archive now</button></div>
    </div>
  </form>

<?php elseif ($r['status'] === 'removed'): ?>
  <form method="post" action="admin_action.php" class="mb-3">
    <?= csrf_field() ?>
    <input type="hidden" name="event_id" value="<?= (int) $r['event_id'] ?>">
    <div class="row g-2">
      <div class="col-6"><button class="btn btn-dark w-100" name="action" value="restore">Restore to Published</button></div>
      <div class="col-6"><button class="btn btn-outline-dark w-100" name="action" value="send_pending">Send to Pending</button></div>
    </div>
  </form>

<?php elseif ($r['status'] === 'cancelled'): ?>
  <form method="post" action="admin_action.php" class="mb-3">
    <?= csrf_field() ?>
    <input type="hidden" name="event_id" value="<?= (int) $r['event_id'] ?>">
    <button class="btn btn-dark w-100" name="action" value="archive">Archive now</button>
  </form>

<?php else: ?>
  <p class="text-muted">No actions are available for this status.</p>
<?php endif; ?>

<details class="mb-3">
  <summary>History</summary>
  <h3 class="h6 mt-3">Decisions</h3>
  <?php if (!$history['actions']): ?><p class="small text-muted">None yet.</p><?php endif; ?>
  <?php foreach ($history['actions'] as $a): ?>
    <div class="small border-bottom py-1">
      <strong><?= $actionNames[$a['action_type']] ?? htmlspecialchars($a['action_type']) ?></strong>
      by <?= htmlspecialchars($a['full_name']) ?>, <?= fmt_date($a['created_at']) ?> <?= fmt_time($a['created_at']) ?>
      <?php if ($a['reason']): ?><br><?= htmlspecialchars($a['reason']) ?><?php endif; ?>
    </div>
  <?php endforeach; ?>

  <h3 class="h6 mt-3">Edits to a published listing</h3>
  <?php if (!$history['edits']): ?><p class="small text-muted">None.</p><?php endif; ?>
  <?php foreach ($history['edits'] as $e): ?>
    <div class="small border-bottom py-1">
      <strong><?= htmlspecialchars($e['field_name']) ?></strong>:
      <?= htmlspecialchars((string) $e['old_value']) ?> → <?= htmlspecialchars((string) $e['new_value']) ?>
      <br><span class="text-muted">by <?= htmlspecialchars($e['full_name']) ?>, <?= fmt_date($e['changed_at']) ?> <?= fmt_time($e['changed_at']) ?></span>
    </div>
  <?php endforeach; ?>
</details>

<form method="post" action="admin_action.php" class="text-center mb-3"
      onsubmit="return confirm('Permanently delete this event? Use this only for duplicates or abusive uploads. This cannot be undone.')">
  <?= csrf_field() ?>
  <input type="hidden" name="event_id" value="<?= (int) $r['event_id'] ?>">
  <input type="hidden" name="action" value="delete">
  <button class="btn btn-outline-danger btn-sm">Delete permanently (junk only)</button>
</form>

<?php require __DIR__ . '/../src/Views/footer.php'; ?>