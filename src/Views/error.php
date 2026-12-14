<?php
/**
 * @var string $errorTitle
 * @var string $errorText
 */
require __DIR__ . '/header.php';
?>
<div class="text-center py-5">
  <h1 class="h3"><?= htmlspecialchars($errorTitle) ?></h1>
  <p class="text-muted"><?= htmlspecialchars($errorText) ?></p>
  <a href="index.php" class="btn btn-dark">Back to events</a>
</div>
<?php require __DIR__ . '/footer.php'; ?>