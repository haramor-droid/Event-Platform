<?php
// AR-08: a feed of recent submissions, edits, removals and new accounts for the admin.

const ACTIVITY_FILTERS = [
  'all'         => 'All',
  'submissions' => 'Submissions',
  'edits'       => 'Edits',
  'removals'    => 'Removals',
  'accounts'    => 'New accounts',
];

const ACTIVITY_FIELD_LABELS = [
  'venue_name'     => 'Venue',
  'address'        => 'Address',
  'town'           => 'Town',
  'start_datetime' => 'Start',
  'end_datetime'   => 'End',
  'price'          => 'Price',
  'ticket_url'     => 'Ticket link',
  'ticket_note'    => 'Ticket note',
  'video_url'      => 'Video link',
];

// Fields whose old and new values are short enough to show on the card
const ACTIVITY_SHOW_VALUES = ['venue_name', 'town', 'price', 'start_datetime', 'end_datetime'];

function activity_edit_line(string $fieldsCsv, ?string $old, ?string $new): string {
  $fields = explode(',', $fieldsCsv);
  $labels = array_map(fn($f) => ACTIVITY_FIELD_LABELS[$f] ?? $f, $fields);

  if (count($fields) === 1 && in_array($fields[0], ACTIVITY_SHOW_VALUES, true)) {
    $f = $fields[0];
    if ($f === 'start_datetime' || $f === 'end_datetime') {
      $old = ($old ?? '') !== '' ? fmt_date($old) . ' ' . fmt_time($old) : 'none';
      $new = ($new ?? '') !== '' ? fmt_date($new) . ' ' . fmt_time($new) : 'none';
    } else {
      $old = ($old ?? '') !== '' ? $old : 'none';
      $new = ($new ?? '') !== '' ? $new : 'none';
    }
    return $labels[0] . ': ' . $old . ' to ' . $new;
  }
  return implode(', ', $labels) . ' changed';
}

// Newest first. Each item: kind, label, title, line, at, url.
function admin_activity(PDO $pdo, string $filter, int $limit): array {
  $limit = max(1, $limit);
  $items = [];

  if ($filter === 'all' || $filter === 'submissions') {
    $rows = $pdo->query(
      'SELECT e.event_id, e.title, e.submitted_at AS at, o.org_name
       FROM events e JOIN organiser_profiles o ON o.organiser_id = e.organiser_id
       WHERE e.submitted_at IS NOT NULL
       ORDER BY e.submitted_at DESC, e.event_id DESC LIMIT ' . $limit
    )->fetchAll();
    foreach ($rows as $r) {
      $items[] = ['kind' => 'submission', 'label' => 'Submission', 'title' => $r['title'],
                  'line' => $r['org_name'], 'at' => $r['at'], 'url' => 'admin_review.php?id=' . (int) $r['event_id']];
    }
  }

  if ($filter === 'all' || $filter === 'edits') {
    // Fields saved together are one edit (rows written within the same 5 seconds by the same person)
    $rows = $pdo->query(
      'SELECT l.event_id, e.title, o.org_name, MAX(l.changed_at) AS at,
              GROUP_CONCAT(l.field_name ORDER BY l.log_id SEPARATOR \',\') AS fields,
              MIN(l.old_value) AS old_value, MIN(l.new_value) AS new_value
       FROM event_change_log l
       JOIN events e ON e.event_id = l.event_id
       JOIN organiser_profiles o ON o.organiser_id = e.organiser_id
       GROUP BY l.event_id, e.title, o.org_name, l.changed_by, UNIX_TIMESTAMP(l.changed_at) DIV 5
       ORDER BY at DESC LIMIT ' . $limit
    )->fetchAll();
    foreach ($rows as $r) {
      $items[] = ['kind' => 'edit', 'label' => 'Edit', 'title' => $r['title'],
                  'line' => activity_edit_line($r['fields'], $r['old_value'], $r['new_value']) . ' | by ' . $r['org_name'],
                  'at' => $r['at'], 'url' => 'admin_review.php?id=' . (int) $r['event_id']];
    }
  }

  if ($filter === 'all' || $filter === 'removals') {
    $rows = $pdo->query(
      "SELECT m.event_id, e.title, m.created_at AS at, m.reason, u.full_name AS admin_name
       FROM moderation_actions m
       JOIN events e ON e.event_id = m.event_id
       JOIN users u ON u.user_id = m.admin_id
       WHERE m.action_type = 'remove'
       ORDER BY m.created_at DESC, m.action_id DESC LIMIT " . $limit
    )->fetchAll();
    foreach ($rows as $r) {
      $reason = trim((string) $r['reason']);
      $items[] = ['kind' => 'removal', 'label' => 'Removed', 'title' => $r['title'],
                  'line' => 'By ' . $r['admin_name'] . ($reason !== '' ? ' | ' . $reason : ''),
                  'at' => $r['at'], 'url' => 'admin_review.php?id=' . (int) $r['event_id']];
    }
  }

  if ($filter === 'all' || $filter === 'accounts') {
    $rows = $pdo->query(
      "SELECT u.full_name, u.email, u.role, u.created_at AS at, o.org_name
       FROM users u LEFT JOIN organiser_profiles o ON o.user_id = u.user_id
       WHERE u.role <> 'admin'
       ORDER BY u.created_at DESC, u.user_id DESC LIMIT " . $limit
    )->fetchAll();
    foreach ($rows as $r) {
      $items[] = ['kind' => 'account', 'label' => $r['role'] === 'organiser' ? 'New organiser' : 'New attendee',
                  'title' => $r['org_name'] ?: $r['full_name'], 'line' => $r['email'], 'at' => $r['at'],
                  'url' => 'admin_users.php?q=' . urlencode($r['email'])];
    }
  }

  usort($items, fn($a, $b) => strcmp($b['at'], $a['at']));
  return array_slice($items, 0, $limit);
}