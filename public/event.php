<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Helpers/events.php';
require_once __DIR__ . '/../src/Helpers/format.php';
require_once __DIR__ . '/../src/Helpers/uploads.php';
require_once __DIR__ . '/../src/Models/Discovery.php';
require_once __DIR__ . '/../src/Helpers/ui.php';
require_once __DIR__ . '/../src/Models/Saved.php';

archive_due_events($pdo);

$id = (int) get_str('id');
$e  = $id > 0 ? event_public_detail($pdo, $id) : null;
if (!$e) {
  http_response_code(404);
  exit('Event not found.');
}

$viewer  = current_user($pdo);
$isOwner = $viewer && (int) $viewer['user_id'] === (int) $e['owner_user_id'];
$isAdmin = $viewer && $viewer['role'] === 'admin';
$public  = in_array($e['status'], ['published', 'cancelled', 'archived'], true);

// Drafts, pending, rejected and removed events are private: a missing page for everyone else
if (!$public && !$isOwner && !$isAdmin) {
  http_response_code(404);
  exit('Event not found.');
}
if ($public && !$isOwner && !$isAdmin) {
  count_view($pdo, $id);
}

$links   = $public ? organiser_links($pdo, (int) $e['organiser_id']) : [];
$similar = $public ? similar_events($pdo, (int) $e['category_id'], $id) : [];

$canAct  = $viewer === null || $viewer['role'] !== 'admin';
$flags   = ($viewer && $canAct) ? user_flags($pdo, (int) $viewer['user_id'], [$id]) : ['saved' => [], 'cal' => []];
$isSaved = in_array($id, $flags['saved'], true);
$inCal   = in_array($id, $flags['cal'], true);
$open    = $e['status'] === 'published' && $e['end_datetime'] >= event_now();


$pageUrl   = base_url() . '/event.php?id=' . $id;
$priceText = price_label($e['price_type'], $e['price_min'], $e['price_max']);
$mapsUrl   = 'https://www.google.com/maps/search/?api=1&query='
           . rawurlencode($e['venue_name'] . ', ' . $e['address'] . ', ' . $e['town'] . ', Namibia');
$shareUrl  = 'https://wa.me/?text=' . rawurlencode($e['title'] . ' ' . $pageUrl);

if ($public) {   // title and poster shown when the link is shared (UR-18)
  $headExtra = '<meta property="og:type" content="website">'
    . '<meta property="og:title" content="' . htmlspecialchars($e['title']) . '">'
    . '<meta property="og:description" content="' . htmlspecialchars(mb_substr($e['description'], 0, 160)) . '">'
    . '<meta property="og:url" content="' . htmlspecialchars($pageUrl) . '">'
    . ($e['poster_path'] ? '<meta property="og:image" content="' . htmlspecialchars(base_url() . '/uploads/' . $e['poster_path']) . '">' : '');
}

$pageTitle = $e['title'];
require __DIR__ . '/../src/Views/header.php';
?>
<a href="index.php">← Back</a>

<?php if (!$public): ?>
  <div class="alert alert-warning" role="alert" mt-2" role="alert">
    <strong>Preview only.</strong> This event is <?= htmlspecialchars($e['status']) ?> and cannot be seen by the public.
  </div>
<?php elseif ($e['status'] === 'cancelled'): ?>
  <div class="alert alert-danger mt-2" role="alert"><strong>Cancelled.</strong> This event is not happening.</div>
<?php elseif ($e['status'] === 'archived'): ?>
  <div class="alert alert-secondary mt-2" role="alert"><strong>Archived.</strong> This event has ended.</div>
<?php endif; ?>

<h1 class="h3 mt-2"><?= htmlspecialchars($e['title']) ?></h1>

<?php if ($e['poster_path']): ?>
  <img src="uploads/<?= htmlspecialchars($e['poster_path']) ?>" alt="Poster for <?= htmlspecialchars($e['title']) ?>"
       class="img-fluid rounded mb-3">
<?php else: ?>
  <div class="border rounded p-5 text-center text-muted mb-3">No poster</div>
<?php endif; ?>

<div class="d-flex flex-wrap gap-2 mb-3">
  <span class="badge text-bg-dark fs-6"><?= htmlspecialchars($priceText) ?></span>
  <span class="badge text-bg-light border fs-6"><?= htmlspecialchars($e['category_name']) ?></span>
</div>

<dl class="row mb-3">
  <dt class="col-4 col-sm-3">When</dt>
  <dd class="col-8 col-sm-9"><?= htmlspecialchars(fmt_range($e['start_datetime'], $e['end_datetime'])) ?></dd>
  <dt class="col-4 col-sm-3">Where</dt>
  <dd class="col-8 col-sm-9">
    <?= htmlspecialchars($e['venue_name']) ?><br>
    <?= htmlspecialchars($e['address']) ?>, <?= htmlspecialchars($e['town']) ?>
  </dd>
</dl>

<div class="d-flex flex-wrap gap-2 mb-3">
  <?php if (safe_url($e['ticket_url'])): ?>
    <a class="btn btn-dark" href="<?= htmlspecialchars(safe_url($e['ticket_url'])) ?>"
       target="_blank" rel="noopener noreferrer">Purchase ticket</a>
  <?php endif; ?>
  <a class="btn btn-outline-dark" href="<?= htmlspecialchars($mapsUrl) ?>" target="_blank" rel="noopener noreferrer">
    <i class="bi bi-geo-alt" aria-hidden="true"></i> Open in maps</a>
  <?php if ($public): ?>
    <a class="btn btn-outline-dark" href="<?= htmlspecialchars($shareUrl) ?>" target="_blank" rel="noopener noreferrer">
      <i class="bi bi-share" aria-hidden="true"></i> Share</a>
  <?php endif; ?>

    <?php if ($canAct && $public && ($open || $isSaved)): ?>
    <?= toggle_button('save', $id, $isSaved, $viewer, current_back()) ?>
  <?php endif; ?>
  <?php if ($canAct && $public && ($open || $inCal)): ?>
    <?= toggle_button('calendar', $id, $inCal, $viewer, current_back()) ?>
  <?php endif; ?>

</div>

<?php if ($e['ticket_note']): ?>
  <p><strong>Tickets:</strong> <?= htmlspecialchars($e['ticket_note']) ?></p>
<?php endif; ?>
<?php if (safe_url($e['video_url'])): ?>
  <p><a href="<?= htmlspecialchars(safe_url($e['video_url'])) ?>" target="_blank" rel="noopener noreferrer">
    <i class="bi bi-play-circle" aria-hidden="true"></i> Watch the promotional video</a></p>
<?php endif; ?>

<h2 class="h5">About this event</h2>
<p><?= nl2br(htmlspecialchars($e['description'])) ?></p>

<section class="card mb-4"><div class="card-body">
  <h2 class="h6">By <?= htmlspecialchars($e['org_name']) ?></h2>
  <?php if ($e['contact_email'] || $e['contact_phone']): ?>
    <div class="small">
      <?php if ($e['contact_email']): ?>
        <a href="mailto:<?= htmlspecialchars($e['contact_email']) ?>"><?= htmlspecialchars($e['contact_email']) ?></a><br>
      <?php endif; ?>
      <?php if ($e['contact_phone']): ?>
        <a href="tel:<?= htmlspecialchars(preg_replace('/[^0-9+]/', '', $e['contact_phone'])) ?>"><?= htmlspecialchars($e['contact_phone']) ?></a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <?php foreach ($links as $l): if (!safe_url($l['url'])) continue; ?>
    <div class="small"><?= htmlspecialchars($l['platform']) ?>:
      <a href="<?= htmlspecialchars($l['url']) ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars($l['url']) ?></a></div>
  <?php endforeach; ?>
</div></section>

<?php if ($similar): ?>
  <section aria-label="Similar events" class="mb-4">
    <h2 class="h5">Similar events</h2>
    <div class="d-flex gap-3 overflow-auto pb-2">
      <?php foreach ($similar as $s): ?>
        <div class="card position-relative flex-shrink-0" style="width:200px">
          <div class="ratio ratio-4x3 bg-light">
            <?php if ($s['poster_path']): ?>
              <img src="uploads/<?= htmlspecialchars(poster_thumb($s['poster_path'])) ?>"
                   alt="Poster for <?= htmlspecialchars($s['title']) ?>" class="card-img-top object-fit-cover" loading="lazy">
            <?php endif; ?>
          </div>
          <div class="card-body p-2">
            <a class="stretched-link text-reset text-decoration-none fw-semibold small"
               href="event.php?id=<?= (int) $s['event_id'] ?>"><?= htmlspecialchars($s['title']) ?></a>
            <div class="small"><?= htmlspecialchars(price_label($s['price_type'], $s['price_min'], $s['price_max'])) ?></div>
            <div class="small text-muted"><?= fmt_date($s['start_datetime']) ?></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<?php require __DIR__ . '/../src/Views/footer.php'; ?>