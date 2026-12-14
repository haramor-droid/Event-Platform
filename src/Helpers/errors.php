<?php
// Shows an error page in the site layout, then stops.
function render_error(int $code, string $title, string $text): never {
  if (!headers_sent()) {
    http_response_code($code);
  }
  global $pdo;

  if (isset($pdo) && $pdo instanceof PDO) {
    $pageTitle  = $title;
    $errorTitle = $title;
    $errorText  = $text;
    require __DIR__ . '/../Views/error.php';
    exit;
  }

  // No database (for example it is down): a plain page that needs nothing else
  echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
     . '<meta name="viewport" content="width=device-width, initial-scale=1">'
     . '<title>' . htmlspecialchars($title) . '</title>'
     . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">'
     . '</head><body><main class="container py-5"><h1 class="h3">' . htmlspecialchars($title) . '</h1>'
     . '<p>' . htmlspecialchars($text) . '</p>'
     . '<a class="btn btn-dark" href="index.php">Back to events</a></main></body></html>';
  exit;
}