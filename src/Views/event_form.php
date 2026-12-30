<?php
/**
 * Event form partial (View).
 *
 * Included by create_event.php and edit_event.php.
 * Renders the shared create/edit event form and uses optional variables
 * to adapt labels, buttons, poster preview and locked-field warnings.
 *
 * @var array $f               Form values (see event_defaults())
 * @var array $categories      Active categories: rows with category_id and name
 * @var string|null $message   Optional server-side error message (used to highlight a field)
 *
 * Optional variables set before including:
 * @var array   $formButtons     Rows of [value, label, button class]
 * @var ?string $currentPoster   File name of the poster already saved
 * @var bool    $showLockedNotes Show re-approval warnings for locked fields
 * @var string  $dateMin         Earliest date the date pickers allow
 */

// Defaults so the form works on create and only changes when edit_event.php sets overrides.
$formButtons     = $formButtons     ?? [
  ['draft',  'Save draft',           'btn-outline-dark'],
  ['submit', 'Submit for approval',  'btn-dark'],
];
$currentPoster   = $currentPoster   ?? null;
$showLockedNotes = $showLockedNotes ?? false;
$dateMin         = $dateMin         ?? date('Y-m-d');
$lockNote        = 'Changes to this field are reviewed before they go live.';
?>
<form method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>

  <!-- Title (locked field once published) -->
  <div class="mb-3">
    <label for="title" class="form-label">Title</label>
    <input type="text" class="form-control" id="title" name="title" maxlength="200" required
           <?= $showLockedNotes ? 'aria-describedby="lock-title"' : '' ?>
           value="<?= htmlspecialchars($f['title']) ?>">
    <?php if ($showLockedNotes): ?><div id="lock-title" class="form-text"><?= $lockNote ?></div><?php endif; ?>
  </div>

  <!-- Category (locked field once published) -->
  <div class="mb-3">
    <label for="category_id" class="form-label">Category</label>
    <select class="form-select" id="category_id" name="category_id" required
            <?= $showLockedNotes ? 'aria-describedby="lock-category"' : '' ?>>
      <option value="">Choose a category</option>
      <?php foreach ($categories as $c): $id = (int) $c['category_id']; ?>
        <option value="<?= $id ?>" <?= $id === (int) $f['category_id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($c['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <?php if ($showLockedNotes): ?><div id="lock-category" class="form-text"><?= $lockNote ?></div><?php endif; ?>
  </div>

  <!-- Description (locked field once published) -->
  <div class="mb-3">
    <label for="description" class="form-label">Description</label>
    <textarea class="form-control" id="description" name="description" rows="5"
              maxlength="5000" required
              <?= $showLockedNotes ? 'aria-describedby="lock-description"' : '' ?>><?= htmlspecialchars($f['description']) ?></textarea>
    <?php if ($showLockedNotes): ?><div id="lock-description" class="form-text"><?= $lockNote ?></div><?php endif; ?>
  </div>

  <!-- Poster upload: optional for drafts, required to submit; shows current poster when editing -->
  <div class="mb-3">
    <label for="poster" class="form-label">
      <?= $currentPoster ? 'Replace poster (optional)' : 'Poster <small>(required to submit for approval)</small>' ?>
    </label>
    <?php if ($currentPoster): ?>
      <img src="uploads/<?= htmlspecialchars($currentPoster) ?>" alt="Current poster for this event"
           width="120" class="rounded d-block mb-2">
    <?php endif; ?>
    <input type="file" class="form-control" id="poster" name="poster"
           accept="image/jpeg,image/png,image/webp"
           aria-describedby="poster-help<?= $showLockedNotes ? ' lock-poster' : '' ?>">
    <div id="poster-help" class="form-text">JPG, PNG or WebP, up to 5MB.</div>
    <?php if ($showLockedNotes): ?><div id="lock-poster" class="form-text"><?= $lockNote ?></div><?php endif; ?>
  </div>

  <!-- Optional promotional video link -->
  <div class="mb-3">
    <label for="video_url" class="form-label">Video link (optional)</label>
    <input type="url" class="form-control" id="video_url" name="video_url" maxlength="500"
           value="<?= htmlspecialchars($f['video_url']) ?>">
  </div>

  <!-- Optional external ticket link -->
  <div class="mb-3">
    <label for="ticket_url" class="form-label">Ticket link (optional)</label>
    <input type="url" class="form-control" id="ticket_url" name="ticket_url" maxlength="500"
           value="<?= htmlspecialchars($f['ticket_url']) ?>">
  </div>

  <!-- Optional note for how to get tickets (e.g. pay at the door) -->
  <div class="mb-3">
    <label for="ticket_note" class="form-label">Ticket note (optional)</label>
    <input type="text" class="form-control" id="ticket_note" name="ticket_note" maxlength="300"
           aria-describedby="ticket-help" value="<?= htmlspecialchars($f['ticket_note']) ?>">
    <div id="ticket-help" class="form-text">For example: pay at the door.</div>
  </div>

  <!-- Venue name and street address -->
  <div class="mb-3">
    <label for="venue_name" class="form-label">Venue name</label>
    <input type="text" class="form-control" id="venue_name" name="venue_name" maxlength="200"
           required value="<?= htmlspecialchars($f['venue_name']) ?>">
  </div>

  <div class="mb-3">
    <label for="address" class="form-label">Address</label>
    <input type="text" class="form-control" id="address" name="address" maxlength="300"
           autocomplete="street-address" required value="<?= htmlspecialchars($f['address']) ?>">
  </div>

  <!-- Town dropdown: options come from the TOWNS constant -->
  <div class="mb-3">
    <label for="town" class="form-label">Town</label>
    <select class="form-select" id="town" name="town" required>
      <option value="">Choose a town</option>
      <?php foreach (TOWNS as $t): ?>
        <option <?= $t === $f['town'] ? 'selected' : '' ?>><?= htmlspecialchars($t) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <!-- Start and end date/time (split into date and time inputs) -->
  <div class="row g-2 mb-3">
    <div class="col-6">
      <label for="start_date" class="form-label">Start date</label>
      <input type="date" class="form-control" id="start_date" name="start_date"
             min="<?= htmlspecialchars($dateMin) ?>" required value="<?= htmlspecialchars($f['start_date']) ?>">
    </div>
    <div class="col-6">
      <label for="end_date" class="form-label">End date</label>
      <input type="date" class="form-control" id="end_date" name="end_date"
             min="<?= htmlspecialchars($dateMin) ?>" required value="<?= htmlspecialchars($f['end_date']) ?>">
    </div>
    <div class="col-6">
      <label for="start_time" class="form-label">Start time</label>
      <input type="time" class="form-control" id="start_time" name="start_time"
             required value="<?= htmlspecialchars($f['start_time']) ?>">
    </div>
    <div class="col-6">
      <label for="end_time" class="form-label">End time</label>
      <input type="time" class="form-control" id="end_time" name="end_time"
             required value="<?= htmlspecialchars($f['end_time']) ?>">
    </div>
  </div>

  <!-- Price: Free / Amount / Range (BR-20) -->
  <fieldset class="mb-3">
    <legend class="h6">Price</legend>
    <div class="btn-group mb-2" role="group" aria-label="Price type">
      <?php foreach (['free' => 'Free', 'amount' => 'Amount', 'range' => 'Range'] as $val => $label): ?>
        <input type="radio" class="btn-check" name="price_type" id="pt_<?= $val ?>"
               value="<?= $val ?>" autocomplete="off" required
               <?= $f['price_type'] === $val ? 'checked' : '' ?>>
        <label class="btn btn-outline-dark" for="pt_<?= $val ?>"><?= $label ?></label>
      <?php endforeach; ?>
    </div>
    <div id="price-min-box" class="mb-2" hidden>
      <label id="price-min-label" for="price_min" class="form-label">Amount (N$)</label>
      <input type="text" inputmode="decimal" class="form-control" id="price_min" name="price_min"
             maxlength="12" value="<?= htmlspecialchars($f['price_min']) ?>">
    </div>
    <div id="price-max-box" class="mb-2" hidden>
      <label for="price_max" class="form-label">To (N$)</label>
      <input type="text" inputmode="decimal" class="form-control" id="price_max" name="price_max"
             maxlength="12" value="<?= htmlspecialchars($f['price_max']) ?>">
    </div>
  </fieldset>

  <!-- Action buttons: the first button is the safe action (Save draft), so pressing Enter never submits for approval -->
  <div class="row g-2">
    <?php foreach ($formButtons as [$val, $label, $cls]): ?>
      <div class="col-<?= count($formButtons) === 1 ? '12' : '6' ?>">
        <button class="btn <?= htmlspecialchars($cls) ?> w-100" name="action"
                value="<?= htmlspecialchars($val) ?>"><?= htmlspecialchars($label) ?></button>
      </div>
    <?php endforeach; ?>
  </div>
</form>

<!-- Price-type toggle: shows the Amount/Range boxes only when needed -->
<script>
  (function () {
    var minBox = document.getElementById('price-min-box');
    var maxBox = document.getElementById('price-max-box');
    var minLabel = document.getElementById('price-min-label');

    function update() {
      var checked = document.querySelector('input[name="price_type"]:checked');
      var t = checked ? checked.value : '';
      minBox.hidden = !(t === 'amount' || t === 'range');
      maxBox.hidden = t !== 'range';
      minLabel.textContent = t === 'range' ? 'From (N$)' : 'Amount (N$)';
    }

    document.querySelectorAll('input[name="price_type"]').forEach(function (r) {
      r.addEventListener('change', update);
    });
    update();
  })();
</script>

<!-- Small helper styles for required asterisks and locked-field badges -->
<style>
  .req-star { color: #dc3545; font-weight: bold; }
  .reapprove-badge { font-size: .7rem; vertical-align: middle; }
</style>

<!-- Progressive enhancement:
     - marks required fields with *
     - adds "Needs re-approval" badges to locked fields when editing a published event
     - highlights empty required fields and server-returned error fields
     - asks for confirmation before saving locked-field changes on a published event -->
<script>
(function () {
  var form = document.getElementById('title').form;
  var showLocked = <?= !empty($showLockedNotes) ? 'true' : 'false' ?>;
  var errorId = <?= json_encode(event_error_field((string) ($message ?? ''))) ?>;

  var required = [
    'title','category_id','description','venue_name','address','town',
    'start_date','end_date','start_time','end_time'
  ];
  var locked = ['title','category_id','description','poster'];

  function label(id) { return form.querySelector('label[for="' + id + '"]'); }

  // Add * markers to required field labels and show a short legend above the form.
  required.forEach(function (id) {
    var l = label(id);
    if (l) { l.insertAdjacentHTML('beforeend', ' <span class="req-star" aria-hidden="true">*</span>'); }
  });
  form.insertAdjacentHTML('afterbegin',
    '<p class="small text-muted mb-2"><span class="req-star">*</span> Required. ' +
    (showLocked ? '<span class="badge text-bg-warning reapprove-badge">Needs re-approval</span> = changing it sends the event back for review.' : '') +
    '</p>');

  // Mark locked fields when editing a published event.
  if (showLocked) {
    locked.forEach(function (id) {
      var l = label(id);
      if (l) { l.insertAdjacentHTML('beforeend', ' <span class="badge text-bg-warning reapprove-badge">Needs re-approval</span>'); }
    });
  }

  // Simple client-side empty-field check (server-side validation is still authoritative).
  function check(el) {
    var bad = el.value.trim() === '';
    el.classList.toggle('is-invalid', bad);
    return !bad;
  }
  required.forEach(function (id) {
    var el = document.getElementById(id);
    if (!el) { return; }
    el.addEventListener('blur', function () { check(el); });
    el.addEventListener('input', function () { if (el.classList.contains('is-invalid')) { check(el); } });
  });

  // If the server returned an error message, highlight and scroll to the matching field.
  if (errorId && document.getElementById(errorId)) {
    var bad = document.getElementById(errorId);
    bad.classList.add('is-invalid');
    bad.scrollIntoView({ block: 'center' });
    bad.focus();
  }

  // On published events, confirm before submitting changes to locked fields.
  if (showLocked) {
    var orig = {};
    ['title','category_id','description'].forEach(function (id) {
      orig[id] = document.getElementById(id).value;
    });

    form.addEventListener('submit', function (e) {
      var changed = [];
      if (document.getElementById('title').value !== orig.title) { changed.push('title'); }
      if (document.getElementById('category_id').value !== orig.category_id) { changed.push('category'); }
      if (document.getElementById('description').value !== orig.description) { changed.push('description'); }

      var poster = document.getElementById('poster');
      if (poster && poster.value) { changed.push('poster'); }

      if (changed.length && !confirm('You changed the ' + changed.join(', ') +
          '. This will send the event back for approval before the change goes live. Continue?')) {
        e.preventDefault();
      }
    });
  }
})();
</script>