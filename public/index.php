<?php
/**
 * Public discovery / browse page (public/index.php).
 *
 * Route: public (no login required).
 *
 * Shows:
 * - Top weekly events carousel (only when no filters are active and default limit is used)
 * - Category filter chips
 * - Search / price range / free-only / town / date filters
 * - Event cards with price, date, town, interest match, cancelled badge, save bookmark
 * - Load more pagination (limit-based)
 *
 * Also runs due-event archiving on page load (SYS-01).
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Helpers/events.php';
require_once __DIR__ . '/../src/Helpers/format.php';
require_once __DIR__ . '/../src/Helpers/uploads.php';
require_once __DIR__ . '/../src/Models/Discovery.php';
require_once __DIR__ . '/../src/Helpers/ui.php';     // toggle_button()
require_once __DIR__ . '/../src/Models/Saved.php';   // user_flags()

// Archive ended events before querying discovery.
archive_due_events($pdo);

// Active categories for chips and validation.
$categories = $pdo->query(
  'SELECT category_id, name FROM categories WHERE is_active = 1 ORDER BY category_id'
)->fetchAll();
$validIds = array_map('intval', array_column($categories, 'category_id'));

// Date filter options.
$dates = ['today' => 'Today', 'weekend' => 'This weekend', 'week' => 'This week', 'date' => 'Pick a date (any day)'];

// ---- Read and validate filter inputs from the query string ----

// Text search (max 100 chars).
$q = mb_substr(trim(get_str('q')), 0, 100);

// Category filter (must be an active category id, otherwise 0 = all).
$category = (int) get_str('category');
if (!in_array($category, $validIds, true)) {
  $category = 0;
}

// Town filter (must be one of TOWNS).
$town = in_array(get_str('town'), TOWNS, true) ? get_str('town') : '';

// Numeric price range (digits only, capped at 100000).
$pmin = ctype_digit(get_str('pmin')) ? min(100000, (int) get_str('pmin')) : null;
$pmax = ctype_digit(get_str('pmax')) ? min(100000, (int) get_str('pmax')) : null;
if ($pmin !== null && $pmax !== null && $pmin > $pmax) {
  [$pmin, $pmax] = [$pmax, $pmin]; // swap if reversed
}

// Free-only checkbox.
$freeOnly = get_str('free') === '1';

// Helper flag for UI wording ("Results" vs "Upcoming events").
$price = ($pmin !== null || $pmax !== null || $freeOnly) ? 'on' : '';

// Date filter key + optional specific date.
$dateKey = array_key_exists(get_str('date'), $dates) ? get_str('date') : '';
$onDate  = get_str('on');
$range   = $dateKey !== '' ? date_filter_range($dateKey, $onDate) : null;
if ($dateKey === 'date' && !$range) {
  $dateKey = ''; // invalid picked date -> ignore
}

$filtersOn = $q !== '' || $category > 0 || $town !== '' || $price !== '' || $dateKey !== '';
$limit     = max(12, min(120, (int) get_str('limit')));

// Current filter state passed around to build URLs that preserve filters.
$state = [
  'q' => $q, 'category' => $category ?: '', 'town' => $town,
  'pmin' => $pmin ?? '', 'pmax' => $pmax ?? '', 'free' => $freeOnly ? '1' : '',
  'date' => $dateKey, 'on' => $dateKey === 'date' ? $onDate : '',
];

/**
 * Build an index.php URL that keeps the current filters and optionally changes some values.
 */
function browse_url(array $state, array $change = []): string {
  $p = array_filter(array_merge($state, $change), fn($v) => $v !== '' && $v !== null);
  return 'index.php' . ($p ? '?' . http_build_query($p) : '');
}

// Fetch limit + 1 rows to know if "Load more" is needed.
$rows = browse_events($pdo, [
  'q' => $q, 'category' => $category, 'town' => $town,
  'pmin' => $pmin, 'pmax' => $pmax, 'free' => $freeOnly, 'range' => $range,
], $limit + 1);
$hasMore = count($rows) > $limit;
$rows    = array_slice($rows, 0, $limit);

// Show the Top this week carousel only on the unfiltered default view.
$top = (!$filtersOn && $limit === 12) ? top_weekly_events($pdo) : [];

// Logged-in viewer + interests + saved/calendar flags for the visible cards.
$viewer = current_user($pdo);
$mine   = ($viewer && $viewer['role'] === 'attendee')
  ? user_interest_ids($pdo, (int) $viewer['user_id']) : [];

// Admins cannot save; guests can click save (handled by toggle_button -> login redirect).
$canSave = $viewer === null || $viewer['role'] !== 'admin';

$flags = ($viewer && $canSave)
  ? user_flags($pdo, (int) $viewer['user_id'], array_map('intval', array_column($rows, 'event_id')))
  : ['saved' => [], 'cal' => []];

// Where to return after toggling save (preserves filters).
$back = current_back();

$pageTitle = 'Event'; // NOTE: consider changing to 'Events' for the browse page
require __DIR__ . '/../src/Views/header.php';
?>

<!-- Top weekly events carousel (unfiltered default view only) -->
<?php if ($top): ?>
<section aria-label="Top events this week" class="mb-4">
  <h2 class="h6 mb-2">Top this week</h2>
  <div id="topCarousel" class="carousel slide">
    <?php if (count($top) > 1): ?>
      <div class="carousel-indicators">
        <?php foreach ($top as $i => $t): ?>
          <button type="button" data-bs-target="#topCarousel" data-bs-slide-to="<?= $i ?>"
                  class="<?= $i === 0 ? 'active' : '' ?>" aria-label="Event <?= $i + 1 ?>"></button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <div class="carousel-inner rounded">
      <?php foreach ($top as $i => $t): ?>
        <div class="carousel-item <?= $i === 0 ? 'active' : '' ?>">
          <a href="event.php?id=<?= (int) $t['event_id'] ?>" class="d-block position-relative text-reset text-decoration-none">
            <img src="uploads/<?= htmlspecialchars($t['poster_path']) ?>" class="d-block w-100"
                 style="height:220px;object-fit:cover" alt="Poster for <?= htmlspecialchars($t['title']) ?>"
                 <?= $i > 0 ? 'loading="lazy"' : '' ?>>
            <div class="position-absolute bottom-0 start-0 end-0 bg-dark bg-opacity-75 text-white p-2">
              <div class="d-flex justify-content-between gap-2">
                <strong><?= htmlspecialchars($t['title']) ?></strong>
                <span class="badge text-bg-light"><?= htmlspecialchars(price_label($t['price_type'], $t['price_min'], $t['price_max'])) ?></span>
              </div>
              <div class="small"><?= fmt_date($t['start_datetime']) ?> · <?= fmt_time($t['start_datetime']) ?> · <?= htmlspecialchars($t['town']) ?>
                <?php if ((int) $t['cal'] > 0): ?> · <?= (int) $t['cal'] ?> saved to calendar<?php endif; ?></div>
            </div>
          </a>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if (count($top) > 1): ?>
      <button class="carousel-control-prev" type="button" data-bs-target="#topCarousel" data-bs-slide="prev">
        <span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Previous</span>
      </button>
      <button class="carousel-control-next" type="button" data-bs-target="#topCarousel" data-bs-slide="next">
        <span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Next</span>
      </button>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<!-- Category filter chips -->
<nav aria-label="Categories" class="d-flex gap-2 overflow-auto pb-2 mb-2">
  <a class="btn btn-sm rounded-pill text-nowrap <?= $category === 0 ? 'btn-dark' : 'btn-outline-dark' ?>"
     href="<?= htmlspecialchars(browse_url($state, ['category' => ''])) ?>">All</a>
  <?php foreach ($categories as $c): $id = (int) $c['category_id']; $on = $id === $category; ?>
    <a class="btn btn-sm rounded-pill text-nowrap <?= $on ? 'btn-dark' : 'btn-outline-dark' ?>"
       href="<?= htmlspecialchars(browse_url($state, ['category' => $on ? '' : $id])) ?>"
       <?= $on ? 'aria-current="true"' : '' ?>><?= htmlspecialchars($c['name']) ?></a>
  <?php endforeach; ?>
</nav>

<!-- Filter form: numeric price range, free-only, town, date -->
<form method="get" action="index.php" id="filters" class="row g-2 mb-3">
  <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>"><?php endif; ?>
  <?php if ($category > 0): ?><input type="hidden" name="category" value="<?= $category ?>"><?php endif; ?>

  <div class="col-12">
    <div class="input-group input-group-sm">
      <span class="input-group-text">N$</span>
      <input type="number" name="pmin" min="0" step="10" inputmode="numeric" class="form-control"
             placeholder="Min price" aria-label="Minimum price" value="<?= $pmin ?? '' ?>">
      <span class="input-group-text">to</span>
      <input type="number" name="pmax" min="0" step="10" inputmode="numeric" class="form-control"
             placeholder="Max price" aria-label="Maximum price" value="<?= $pmax ?? '' ?>">
      <button class="btn btn-dark">Apply</button>
    </div>
    <div class="form-check mt-1 small">
      <input class="form-check-input" type="checkbox" name="free" value="1" id="f-free" <?= $freeOnly ? 'checked' : '' ?>>
      <label class="form-check-label" for="f-free">Free events only</label>
    </div>
  </div>
  <div class="col-6">
    <label for="f-town" class="visually-hidden">Location</label>
    <select id="f-town" name="town" class="form-select form-select-sm">
      <option value="">All towns</option>
      <?php foreach (TOWNS as $t): ?>
        <option <?= $town === $t ? 'selected' : '' ?>><?= htmlspecialchars($t) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-6">
    <label for="f-date" class="visually-hidden">Date</label>
    <select id="f-date" name="date" class="form-select form-select-sm">
      <option value="">Any date</option>
      <?php foreach ($dates as $k => $label): ?>
        <option value="<?= $k ?>" <?= $dateKey === $k ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-12" id="on-box" hidden>
    <label for="f-on" class="form-label small mb-1">Choose a date</label>
    <input type="date" id="f-on" name="on" class="form-control form-control-sm"
           value="<?= htmlspecialchars($dateKey === 'date' ? $onDate : '') ?>">
  </div>
  <noscript><div class="col-12"><button class="btn btn-dark btn-sm">Apply filters</button></div></noscript>
</form>

<h2 class="h6 mb-3"><?= $filtersOn ? 'Results' : 'Upcoming events' ?></h2>

<!-- Empty state -->
<?php if (!$rows): ?>
  <div class="text-center border rounded p-4">
    <i class="bi bi-slash-circle fs-1" aria-hidden="true"></i>
    <p class="mb-2"><?= $filtersOn ? 'No events match your filters' : 'No upcoming events yet.' ?></p>
    <?php if ($filtersOn): ?><a href="index.php" class="btn btn-outline-dark btn-sm">Clear filters</a><?php endif; ?>
  </div>
<?php endif; ?>

<!-- Event cards grid -->
<div class="row g-3">
  <?php foreach ($rows as $r):
    $cancelled = $r['status'] === 'cancelled';
    $matches   = in_array((int) $r['category_id'], $mine, true);
  ?>
    <div class="col-12 col-md-6 col-lg-4">
      <div class="card h-100 position-relative <?= $cancelled ? 'opacity-75' : '' ?>">
        <div class="ratio ratio-4x3 bg-light">
          <?php if ($r['poster_path']): ?>
            <img src="uploads/<?= htmlspecialchars(poster_thumb($r['poster_path'])) ?>"
                 alt="Poster for <?= htmlspecialchars($r['title']) ?>" class="card-img-top object-fit-cover" loading="lazy">
          <?php else: ?>
            <div class="d-flex align-items-center justify-content-center text-muted">No poster</div>
          <?php endif; ?>
        </div>
        <div class="card-body">
          <div class="d-flex justify-content-between gap-2">
            <h3 class="h6 mb-1">
              <a class="stretched-link text-reset text-decoration-none" href="event.php?id=<?= (int) $r['event_id'] ?>">
                <?= htmlspecialchars($r['title']) ?>
              </a>
            </h3>
            <span class="badge text-bg-dark align-self-start"><?= htmlspecialchars(price_label($r['price_type'], $r['price_min'], $r['price_max'])) ?></span>
          </div>
          <div class="small"><?= fmt_date($r['start_datetime']) ?> · <?= fmt_time($r['start_datetime']) ?></div>
          <div class="small text-muted"><?= htmlspecialchars($r['town']) ?> · <?= htmlspecialchars($r['org_name']) ?></div>

          <!-- Cancelled / interest-match badges -->
          <?php if ($cancelled || $matches): ?>
            <div class="d-flex flex-wrap gap-1 mt-2">
              <?php if ($cancelled): ?><span class="badge text-bg-danger">Cancelled</span><?php endif; ?>
              <?php if ($matches): ?><span class="badge text-bg-light border">Matches your interests</span><?php endif; ?>
            </div>
          <?php endif; ?>

          <!-- Save bookmark (hidden for admins; hidden for cancelled unless already saved) -->
          <?php
            $rid     = (int) $r['event_id'];
            $isSaved = in_array($rid, $flags['saved'], true);
            if ($canSave && (!$cancelled || $isSaved)):
          ?>
            <div class="text-end mt-2 position-relative" style="z-index:2">
              <?= toggle_button('save', $rid, $isSaved, $viewer, $back) ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Load more keeps active filters -->
<?php if ($hasMore): ?>
  <p class="text-end mt-3">
    <a href="<?= htmlspecialchars(browse_url($state, ['limit' => $limit + 12])) ?>">Load more →</a>
  </p>
<?php endif; ?>

<!-- Filter auto-submit and date-box visibility -->
<script>
  (function () {
    var f = document.getElementById('filters');
    var d = document.getElementById('f-date');
    var box = document.getElementById('on-box');

    function showBox() { box.hidden = d.value !== 'date'; }

    f.querySelectorAll('select').forEach(function (s) {
      s.addEventListener('change', function () {
        showBox();
        if (!(s === d && d.value === 'date')) { f.submit(); } // wait for date pick
      });
    });

    document.getElementById('f-on').addEventListener('change', function () {
      // Chrome reports a date after the first year digit (0002), so wait for a real year
      var year = parseInt(this.value.slice(0, 4), 10);
      if (this.value && year >= 2000) { f.submit(); }
    });

    document.getElementById('f-free').addEventListener('change', function () { f.submit(); });

    showBox();
  })();
</script>
<?php require __DIR__ . '/../src/Views/footer.php'; ?>