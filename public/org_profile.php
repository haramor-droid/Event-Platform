<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Helpers/format.php';
require_once __DIR__ . '/../src/Helpers/events.php';

const SOCIAL_PLATFORMS  = ['Instagram', 'Facebook', 'TikTok', 'X', 'WhatsApp', 'YouTube', 'LinkedIn', 'Website'];
const MAX_SOCIAL_LINKS  = 6;

$user        = require_role($pdo, 'organiser');
$userId      = (int) $user['user_id'];
$organiserId = current_organiser_id($pdo, $userId);
if ($organiserId === null) {
  http_response_code(404);
  exit('Organisation profile not found.');
}

$stmt = $pdo->prepare('SELECT org_name, description, contact_email, contact_phone FROM organiser_profiles WHERE organiser_id = ?');
$stmt->execute([$organiserId]);
$p = $stmt->fetch();

$orgName     = (string) $p['org_name'];
$description = (string) ($p['description'] ?? '');
$email       = (string) ($p['contact_email'] ?? '');
$phone       = (string) ($p['contact_phone'] ?? '');
$linkPlatform = '';
$linkUrl      = '';
$errors = ['organisation' => '', 'password' => '', 'links' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $section = post_str('section');

  if ($section === 'organisation') {
    $orgName     = trim(post_str('org_name'));
    $description = trim(post_str('description'));
    $email       = trim(post_str('contact_email'));
    $phone       = trim(post_str('contact_phone'));

    if ($orgName === '' || mb_strlen($orgName) > 150) {
      $errors['organisation'] = 'Please enter your organisation name (up to 150 characters).';
    } elseif (mb_strlen($description) > 2000) {
      $errors['organisation'] = 'The description is too long. Please use 2000 characters or fewer.';
    } elseif ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255)) {
      $errors['organisation'] = 'Please enter a valid contact email, or leave it blank.';
    } elseif ($phone !== '' && preg_match('/^\+?[0-9][0-9 ()-]{5,28}$/', $phone) !== 1) {
      $errors['organisation'] = 'Please enter a valid phone number, or leave it blank.';
    } else {
      $pdo->prepare(
        'UPDATE organiser_profiles SET org_name = ?, description = ?, contact_email = ?, contact_phone = ?
         WHERE organiser_id = ?'
      )->execute([
        $orgName,
        $description === '' ? null : $description,
        $email === '' ? null : $email,
        $phone === '' ? null : $phone,
        $organiserId,
      ]);
      flash_set('organisation', 'Organisation details saved.');
      redirect('org_profile.php');
    }

  } elseif ($section === 'password') {
    $errors['password'] = change_password(
      $pdo, $userId,
      post_str('current_password'), post_str('new_password'), post_str('confirm_password')
    );
    if ($errors['password'] === '') {
      flash_set('password', 'Password changed.');
      redirect('org_profile.php');
    }

  } elseif ($section === 'add_link') {
    $linkPlatform = post_str('platform');
    $linkUrl      = trim(post_str('url'));
    $count = $pdo->prepare('SELECT COUNT(*) FROM organiser_social_links WHERE organiser_id = ?');
    $count->execute([$organiserId]);

    if (!in_array($linkPlatform, SOCIAL_PLATFORMS, true)) {
      $errors['links'] = 'Please choose a platform.';
    } elseif (!valid_http_url($linkUrl)) {
      $errors['links'] = 'Please enter a full link starting with https://';
    } elseif ((int) $count->fetchColumn() >= MAX_SOCIAL_LINKS) {
      $errors['links'] = 'You can add up to ' . MAX_SOCIAL_LINKS . ' links.';
    } else {
      $pdo->prepare('INSERT INTO organiser_social_links (organiser_id, platform, url) VALUES (?, ?, ?)')
          ->execute([$organiserId, $linkPlatform, $linkUrl]);
      flash_set('links', 'Link added.');
      redirect('org_profile.php');
    }

  } elseif ($section === 'remove_link') {
    // Only this organiser's own links can be removed
    $pdo->prepare('DELETE FROM organiser_social_links WHERE link_id = ? AND organiser_id = ?')
        ->execute([(int) post_str('link_id'), $organiserId]);
    flash_set('links', 'Link removed.');
    redirect('org_profile.php');
  }
}

$ls = $pdo->prepare('SELECT link_id, platform, url FROM organiser_social_links WHERE organiser_id = ? ORDER BY link_id');
$ls->execute([$organiserId]);
$links = $ls->fetchAll();

$ok = [
  'organisation' => flash_take('organisation'),
  'password'     => flash_take('password'),
  'links'        => flash_take('links'),
];

$pageTitle = 'Organisation profile';
require __DIR__ . '/../src/Views/header.php';
?>
<h1 class="h3 mb-3">Organisation profile</h1>

<section class="card mb-3"><div class="card-body">
  <h2 class="h5">Organisation</h2>
  <?php if ($errors['organisation']): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($errors['organisation']) ?></div>
  <?php elseif ($ok['organisation']): ?><div class="alert alert-success" role="status"><?= htmlspecialchars($ok['organisation']) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="section" value="organisation">
    <div class="mb-3">
      <label for="org_name" class="form-label">Organisation name</label>
      <input type="text" class="form-control" id="org_name" name="org_name" maxlength="150" required
             value="<?= htmlspecialchars($orgName) ?>">
    </div>
    <div class="mb-3">
      <label for="description" class="form-label">Description <small>(optional)</small></label>
      <textarea class="form-control" id="description" name="description" rows="4" maxlength="2000"><?= htmlspecialchars($description) ?></textarea>
    </div>
    <p class="small text-muted mb-2">Shown to attendees:</p>
    <div class="mb-3">
      <label for="contact_email" class="form-label">Contact email <small>(optional)</small></label>
      <input type="email" class="form-control" id="contact_email" name="contact_email" maxlength="255"
             value="<?= htmlspecialchars($email) ?>">
    </div>
    <div class="mb-3">
      <label for="contact_phone" class="form-label">Contact phone number <small>(optional)</small></label>
      <input type="tel" class="form-control" id="contact_phone" name="contact_phone" maxlength="30"
             value="<?= htmlspecialchars($phone) ?>">
    </div>
    <button class="btn btn-dark w-100">Save</button>
  </form>
</div></section>

<section class="card mb-3"><div class="card-body">
  <h2 class="h5">Password</h2>
  <?php if ($errors['password']): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($errors['password']) ?></div>
  <?php elseif ($ok['password']): ?><div class="alert alert-success" role="status"><?= htmlspecialchars($ok['password']) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="section" value="password">
    <div class="mb-3">
      <label for="current_password" class="form-label">Current password</label>
      <input type="password" class="form-control" id="current_password" name="current_password"
             maxlength="72" autocomplete="current-password" required>
    </div>
    <div class="mb-3">
      <label for="new_password" class="form-label">New password <small>(minimum 8 characters)</small></label>
      <input type="password" class="form-control" id="new_password" name="new_password"
             minlength="8" maxlength="72" autocomplete="new-password" required>
    </div>
    <div class="mb-3">
      <label for="confirm_password" class="form-label">Confirm new password</label>
      <input type="password" class="form-control" id="confirm_password" name="confirm_password"
             minlength="8" maxlength="72" autocomplete="new-password" required>
    </div>
    <button class="btn btn-dark w-100">Change password</button>
  </form>
</div></section>

<section class="card mb-3"><div class="card-body">
  <h2 class="h5">Social links <small class="text-muted">(optional)</small></h2>
  <?php if ($errors['links']): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($errors['links']) ?></div>
  <?php elseif ($ok['links']): ?><div class="alert alert-success" role="status"><?= htmlspecialchars($ok['links']) ?></div><?php endif; ?>

  <?php foreach ($links as $l): ?>
    <form method="post" class="d-flex align-items-center gap-2 mb-2">
      <?= csrf_field() ?>
      <input type="hidden" name="section" value="remove_link">
      <input type="hidden" name="link_id" value="<?= (int) $l['link_id'] ?>">
      <span class="flex-grow-1 text-break">
        <strong><?= htmlspecialchars($l['platform']) ?></strong>
        <a href="<?= htmlspecialchars(safe_url($l['url'])) ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars($l['url']) ?></a>
      </span>
      <button class="btn btn-outline-dark btn-sm" aria-label="Remove <?= htmlspecialchars($l['platform']) ?> link">Remove</button>
    </form>
  <?php endforeach; ?>

  <?php if (count($links) < MAX_SOCIAL_LINKS): ?>
    <form method="post" class="row g-2 mt-1">
      <?= csrf_field() ?>
      <input type="hidden" name="section" value="add_link">
      <div class="col-12 col-sm-4">
        <label for="platform" class="visually-hidden">Platform</label>
        <select class="form-select" id="platform" name="platform" required>
          <option value="">Platform</option>
          <?php foreach (SOCIAL_PLATFORMS as $pf): ?>
            <option value="<?= $pf ?>"<?= $pf === $linkPlatform ? ' selected' : '' ?>><?= $pf ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-sm-8">
        <label for="url" class="visually-hidden">Link</label>
        <input type="url" class="form-control" id="url" name="url" maxlength="500" placeholder="https://"
               required value="<?= htmlspecialchars($linkUrl) ?>">
      </div>
      <div class="col-12"><button class="btn btn-dark w-100">Add link</button></div>
    </form>
  <?php endif; ?>
</div></section>

<?php require __DIR__ . '/../src/Views/footer.php'; ?>