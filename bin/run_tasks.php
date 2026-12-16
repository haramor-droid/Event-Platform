<?php
// SYS-08: background tasks. Archives events that have ended and creates due reminder notifications.
// Run by hand, or every few minutes from Windows Task Scheduler:
//   schtasks /Create /SC MINUTE /MO 5 /TN "EventPlatformTasks" /TR "C:\xampp\php\php.exe C:\xampp\htdocs\Event-Platform\bin\run_tasks.php"
// The pages also run these tasks when they load, so this script only makes them happen on time.

if (PHP_SAPI !== 'cli') {
  http_response_code(403);
  exit('Run this from the command line.');
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Models/Event.php';
require_once __DIR__ . '/../src/Models/Discovery.php';
require_once __DIR__ . '/../src/Models/Reminders.php';

try {
  $count  = fn() => (int) $pdo->query("SELECT COUNT(*) FROM events WHERE status = 'archived'")->fetchColumn();
  $before = $count();
  archive_due_events($pdo);
  $archived = max(0, $count() - $before);

  $reminders = process_reminders($pdo, null, 500);

  echo date('Y-m-d H:i:s') . "  archived: {$archived}  reminders sent: {$reminders}\n";
} catch (Throwable $e) {
  error_log('run_tasks failed: ' . $e->getMessage());
  fwrite(STDERR, 'Failed: ' . $e->getMessage() . "\n");
  exit(1);
}