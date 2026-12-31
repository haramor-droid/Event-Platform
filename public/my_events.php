<?php
/**
 * Organiser "My events" dashboard (public/my_events.php).
 *
 * Route: logged-in organiser only.
 *
 * Shows:
 * - weekly engagement totals (views, saves, calendar adds)
 * - status filter chips (Active, All, Draft, Pending, Published, Rejected, Cancelled, Removed, Archived)
 * - paginated list of the organiser's events with status-specific details and actions
 * - links to Create Event, Edit Event, and profile completion prompt
 *
 * Also runs due-event archiving on page load (SYS-01).
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Helpers/format.php';
require_once __DIR__ . '/../src/Helpers/events.php';
require_once __DIR__ . '/../src/Models/Event.php';
require_once __DIR__ . '/../src/Models/Discovery.php';

// Archive published/cancelled events whose end date has passed (SYS-01 / BR-02).
archive_due_events($pdo);

// Only organisers may access this dashboard.
$user        = require_role($pdo, 'organiser');
$organiserId = current_organiser_id($pdo, (int) $user['user_id']);
if ($organiserId === null) {
  http_response_code(404);
  exit('Organisation profile not found.');
}

// Allowed status filters. 'active' means everything except archived (default).
$statuses = ['draft', 'pending', 'published', 'rejected', 'cancelled', 'removed', 'archived'];
$filter   = $_GET['status'] ?? 'active';
if (!is_string($filter) || !in_array($filter, array_merge(['all', 'active'], $statuses), true)) {
  $filter = 'active';
}
$limit = max(10, min(200, (int) ($_GET['limit'] ?? 10)));

// Status counts for chip labels and total count.
$counts  = event_status_counts($pdo, $organiserId);
$total   = array_sum($counts);

// Fetch limit + 1 rows to detect whether a "Load more" link is needed.
// 'all' passes null to include archived; otherwise the selected status (or 'active') is passed.
$rows    = events_for_organiser($pdo, $organiserId, $filter === 'all' ? null : $filter, $limit + 1);
$hasMore = count($rows) > $limit;
$rows    = array_slice($rows, 0, $limit);

// Weekly stats, organiser name, and profile completion status.
$stats = organiser_week_stats($pdo, $organiserId);
$org   = organiser_summary($pdo, $organiserId);
$profileIncomplete = !organisation_profile_complete($pdo, $organiserId);

$now = event_now();
$ok  = flash_take('event');
$err = flash_take('event_error');

// Badge label and Bootstrap colour for each status.
$badge = [
  'draft'     => ['Draft',     'text-bg-secondary'],
  'pending'   => ['Pending',   'text-bg-warning'],
  'published' => ['Published', 'text-bg-success'],
  'rejected'  => ['Rejected',  'text-bg-danger'],
  'cancelled' => ['Cancelled', 'text-bg-dark'],
  'removed'   => ['Removed',   'text-bg-danger'],
  'archived'  => ['Archived',  'text-bg-light border'],
];

/**
 * Render a small inline POST form for lifecycle actions (delete, cancel, undo, reuse).
 * Includes CSRF token, event_id, action, and an optional JS confirm prompt.
 */
function action_form(int $id, string $action, string $label, string $confirm = ''): void { ?>
  <form method="post" action="event_action.php" class="d-inline"
        <?= $confirm !== '' ? 'onsubmit="return confirm(' . htmlspecialchars(json_encode($confirm), ENT_QUOTES) . ')"' : '' ?>>
    <?= csrf_field() ?>
    <input type="hidden" name="event_id" value="<?= $id ?>">
    <input type="hidden" name="action" value="<?= htmlspecialchars($action) ?>">
    <button class="btn btn-dark btn-sm"><?= htmlspecialchars($label) ?></button>
  </form>
<?php }

$pageTitle = 'My events';
require __DIR__ . '/../src/Views/header.php';
?>
<div class="mb-3">
  <h1 class="h3 mb-0">My events</h1>
  <div class="text-muted"><?= htmlspecialchars($org['org_name'] ?? '') ?></div>
</div>

<?php if ($ok): ?><div class="alert alert-success" role="status"><?= htmlspecialchars($ok) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<!-- Weekly engagement stats (OR-16) -->
<div class="row g-2 mb-3 text-center">
  <div class="col-4"><div class="border rounded p-2">
    <div class="h5 mb-0"><?= (int) $stats['views'] ?></div><div class="small text-muted">views this week</div></div></div>
  <div class="col-4"><div class="border rounded p-2">
    <div class="h5 mb-0"><?= (int) $stats['saves'] ?></div><div class="small text-muted">saves</div></div></div>
  <div class="col-4"><div class="border rounded p-2">
    <div class="h5 mb-0"><?= (int) $stats['calendar_adds'] ?></div><div class="small text-muted">calendar adds</div></div></div>
</div>

<!-- Status filter chips: Active first, then All, then each status -->
<nav aria-label="Filter events by status" class="d-flex flex-wrap gap-2 mb-3">
  <?php
    $chips = ['active' => 'Active (' . ($total - (int) ($counts['archived'] ?? 0)) . ')',
              'all' => 'All (' . $total . ')'];
    foreach ($statuses as $s) {
      $chips[$s] = ucfirst($s) . ' (' . (int) ($counts[$s] ?? 0) . ')';
    }
    foreach ($chips as $key => $label):
      $active = $key === $filter;
  ?>
    <a class="btn btn-sm <?= $active ? 'btn-dark' : 'btn-outline-dark' ?>"
       href="my_events.php?status=<?= urlencode($key) ?>"<?= $active ? ' aria-current="true"' : '' ?>>
      <?= htmlspecialchars($label) ?>
    </a>
  <?php endforeach; ?>
</nav>

<?php if (!$rows): ?>
  <p class="text-muted"><?= $total === 0 ? "You haven't created an event yet." : 'No events with this status.' ?></p>
<?php endif; ?>

<!-- One card per event -->
<?php foreach ($rows as $r):
  $id = (int) $r['event_id'];
  [$label, $cls] = $badge[$r['status']];
?>
  <div class="card mb-2"><div class="card-body d-flex gap-3">
    <?php if ($r['poster_path']): ?>
      <img src="uploads/<?= htmlspecialchars($r['poster_path']) ?>"
           alt="Poster for <?= htmlspecialchars($r['title']) ?>" width="64" height="64"
           class="rounded flex-shrink-0" style="object-fit:cover" loading="lazy">
    <?php else: ?>
      <div class="border rounded d-flex align-items-center justify-content-center text-muted small flex-shrink-0"
           style="width:64px;height:64px">No poster</div>
    <?php endif; ?>

    <div class="flex-grow-1">
      <div class="d-flex justify-content-between gap-2">
        <h2 class="h6 mb-1"><?= htmlspecialchars($r['title']) ?></h2>
        <span class="badge <?= $cls ?> align-self-start"><?= $label ?></span>
      </div>
      <div class="small">
        <?= fmt_date($r['start_datetime']) ?> · <?= fmt_time($r['start_datetime']) ?> · <?= htmlspecialchars($r['town']) ?>
      </div>

      <!-- Status-specific information line -->
      <div class="small text-muted mb-2">
        <?php switch ($r['status']):
          case 'draft':     echo 'Not submitted yet'; break;
          case 'pending':   echo $r['submitted_at']
                              ? 'Submitted ' . htmlspecialchars(time_ago($r['submitted_at'])) . ' · we aim to review it within 24 hours'
                              : 'Waiting for review'; break;
          case 'published': echo (int) $r['views'] . ' views · ' . (int) $r['saves'] . ' saves · '
                              . (int) $r['calendar_adds'] . ' calendar adds'; break;
          case 'rejected':  echo 'Reason: ' . htmlspecialchars($r['reason'] ?? 'No reason recorded.'); break;
          case 'removed':   echo 'Removed. Reason: ' . htmlspecialchars($r['reason'] ?? 'No reason recorded.'); break;
          case 'cancelled': echo $r['cancelled_at'] ? 'Cancelled on ' . fmt_date($r['cancelled_at']) : 'Cancelled'; break;
          case 'archived':  echo 'Archived'; break;
        endswitch; ?>
      </div>

      <!-- Status-specific action buttons -->
      <div class="d-flex flex-wrap gap-2">
        <?php switch ($r['status']):
          case 'draft': ?>
            <a class="btn btn-dark btn-sm" href="edit_event.php?id=<?= $id ?>">Edit</a>
            <?php action_form($id, 'delete', 'Delete draft', 'Delete this draft? This cannot be undone.'); break;
          case 'pending': ?>
            <a class="btn btn-dark btn-sm" href="event.php?id=<?= $id ?>">View</a>
            <a class="btn btn-dark btn-sm" href="edit_event.php?id=<?= $id ?>">Edit</a>
            <?php break;
          case 'published': ?>
            <a class="btn btn-dark btn-sm" href="event.php?id=<?= $id ?>">View</a>
            <a class="btn btn-dark btn-sm" href="edit_event.php?id=<?= $id ?>">Edit</a>
            <?php action_form($id, 'cancel', 'Cancel event', 'Cancel this event? People who saved it will be notified.'); break;
          case 'rejected':
          case 'removed': ?>
            <a class="btn btn-dark btn-sm" href="edit_event.php?id=<?= $id ?>">Edit and resubmit</a>
            <?php break;
          case 'cancelled': ?>
            <a class="btn btn-dark btn-sm" href="event.php?id=<?= $id ?>">View</a>
            <?php if ($r['end_datetime'] >= $now) { action_form($id, 'undo', 'Undo cancellation'); } break;
          case 'archived': ?>
            <a class="btn btn-dark btn-sm" href="event.php?id=<?= $id ?>">View</a>
            <?php action_form($id, 'reuse', 'Reuse as new draft', 'Create a new draft from this event?'); ?>
            <?php break;
        endswitch; ?>
      </div>
    </div>
  </div></div>
<?php endforeach; ?>

<?php if ($hasMore): ?>
  <p class="text-end">
    <a href="my_events.php?status=<?= urlencode($filter) ?>&amp;limit=<?= $limit + 10 ?>">Load more →</a>
  </p>
<?php endif; ?>

<a class="btn btn-dark w-100 mt-3" href="create_event.php">Create event</a>

<?php if ($profileIncomplete): ?>
  <div class="alert alert-secondary mt-3 mb-0">
    <a href="org_profile.php">Complete your organisation profile</a>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../src/Views/footer.php'; ?>