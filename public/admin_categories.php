<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Helpers/auth.php';
require_once __DIR__ . '/../src/Models/Categories.php';

$user = require_role($pdo, 'admin');

// Add, rename, hide or show a category (AR-06)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $do   = post_str('do');
  $id   = (int) post_str('category_id');
  $name = post_str('name');

  switch ($do) {
    case 'add':    [$done, $text] = category_add($pdo, $name); break;
    case 'rename': [$done, $text] = category_rename($pdo, $id, $name); break;
    case 'hide':   [$done, $text] = category_set_active($pdo, $id, false); break;
    case 'show':   [$done, $text] = category_set_active($pdo, $id, true); break;
    default:       [$done, $text] = [false, 'Unknown action.'];
  }
  flash_set($done ? 'admin_ok' : 'admin_error', $text);
  redirect('admin_categories.php');
}

$categories = categories_with_counts($pdo);
$ok  = flash_take('admin_ok');
$err = flash_take('admin_error');

$pageTitle = 'Categories';
require __DIR__ . '/../src/Views/header.php';
?>
<h1 class="h3 mb-3">Categories</h1>

<?php if ($ok): ?><div class="alert alert-success" role="status"><?= htmlspecialchars($ok) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<section class="card mb-3"><div class="card-body">
  <h2 class="h5">Add a category</h2>
  <form method="post" class="d-flex gap-2">
    <?= csrf_field() ?>
    <input type="hidden" name="do" value="add">
    <label for="new_name" class="visually-hidden">Category name</label>
    <input id="new_name" name="name" class="form-control" maxlength="100" required placeholder="Category name">
    <button class="btn btn-dark">Add</button>
  </form>
</div></section>

<p class="small text-muted">
  A hidden category leaves browse, the forms and the interest lists. Events that already use it keep it.
</p>

<?php foreach ($categories as $c):
  $id     = (int) $c['category_id'];
  $active = (bool) $c['is_active'];
?>
  <div class="card mb-2<?= $active ? '' : ' bg-light' ?>"><div class="card-body">
    <div class="d-flex justify-content-between align-items-start mb-2">
      <div>
        <h2 class="h6 mb-0"><?= htmlspecialchars($c['name']) ?></h2>
        <div class="small text-muted"><?= (int) $c['events'] ?> event<?= (int) $c['events'] === 1 ? '' : 's' ?></div>
      </div>
      <span class="badge <?= $active ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $active ? 'Visible' : 'Hidden' ?></span>
    </div>

    <form method="post" class="d-flex gap-2 mb-2">
      <?= csrf_field() ?>
      <input type="hidden" name="do" value="rename">
      <input type="hidden" name="category_id" value="<?= $id ?>">
      <label for="name<?= $id ?>" class="visually-hidden">Rename <?= htmlspecialchars($c['name']) ?></label>
      <input id="name<?= $id ?>" name="name" class="form-control form-control-sm" maxlength="100" required
             value="<?= htmlspecialchars($c['name']) ?>">
      <button class="btn btn-outline-dark btn-sm">Rename</button>
    </form>

    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="do" value="<?= $active ? 'hide' : 'show' ?>">
      <input type="hidden" name="category_id" value="<?= $id ?>">
      <button class="btn btn-dark btn-sm"><?= $active ? 'Hide' : 'Show' ?></button>
    </form>
  </div></div>
<?php endforeach; ?>

<?php require __DIR__ . '/../src/Views/footer.php'; ?>