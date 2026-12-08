<?php
// 22 Nov 2026

function fmt_date(string $dt): string {
    return (new DateTimeImmutable($dt))->format('j M Y');

}
// 7:00 PM

function fmt_time(string $dt): string {
    return (new DateTimeImmutable($dt))-> format('g:i A');
}

// in the future ,just now, 2 min ago , 3 hours ago, 4 days ago
function time_ago(string $dt): string {
 $diff = time() - (new DateTimeImmutable($dt))-> getTimestamp();
 // for any future events
 if ($diff < 0) return 'in the future'; 
 if ($diff < 60)   return 'just now';
 if ($diff <3600) return intdiv($diff, 60) . 'min ago';
 if($diff < 86400){$h = intdiv($diff, 3600);
 return $h .  ($h === 1 ? 'hour ago': 'hours agp');}
 $d = intdiv($diff, 86400);
 return $d . ($d === 1 ? 'day ago': 'days ago');
}

// Only http(s) links are ever shown as links
function safe_url(?string $u): string {
  $u = (string) $u;
  return preg_match('#^https?://#i', $u) === 1 ? $u : '';
}

// [label, badge class] for how long a listing has waited in the queue (BR-19: 24 hour target)
function waiting_label(?string $submittedAt): array {
  if (!$submittedAt) {
    return ['Waiting', 'text-bg-secondary'];
  }
  $diff = max(0, time() - (new DateTimeImmutable($submittedAt))->getTimestamp());
  $h    = intdiv($diff, 3600);
  $text = $diff < 3600 ? 'Waiting ' . intdiv($diff, 60) . ' min' : 'Waiting ' . $h . ' h';
  if ($h >= 24) return ['Overdue · ' . $text, 'text-bg-danger'];
  if ($h >= 20) return [$text, 'text-bg-warning'];
  return [$text, 'text-bg-dark'];
}

function status_badge(string $status): array {
  $map = [
    'draft'     => ['Draft',     'text-bg-secondary'],
    'pending'   => ['Pending',   'text-bg-warning'],
    'published' => ['Published', 'text-bg-success'],
    'rejected'  => ['Rejected',  'text-bg-danger'],
    'cancelled' => ['Cancelled', 'text-bg-dark'],
    'removed'   => ['Removed',   'text-bg-danger'],
    'archived'  => ['Archived',  'text-bg-light border'],
  ];
  return $map[$status] ?? [ucfirst($status), 'text-bg-secondary'];
}

// A GET value as a string (an array or missing value becomes '')
function get_str(string $key): string {
  $v = $_GET[$key] ?? '';
  return is_string($v) ? $v : '';
}

// "22 Nov 2026, 7:00 PM to 10:00 PM"
function fmt_range(string $start, string $end): string {
  $s = new DateTimeImmutable($start);
  $e = new DateTimeImmutable($end);
  if ($start === $end) {
    return $s->format('j M Y, g:i A');
  }
  if ($s->format('Y-m-d') === $e->format('Y-m-d')) {
    return $s->format('j M Y, g:i A') . ' to ' . $e->format('g:i A');
  }
  return $s->format('j M Y, g:i A') . ' to ' . $e->format('j M Y, g:i A');
}

// The address of the public folder, for share links
function base_url(): string {
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
  $dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
  return $scheme . '://' . $host . $dir;
}

// Sun 22 Nov 2026
function fmt_day(string $dt): string {
  return (new DateTimeImmutable($dt))->format('D j M Y');
}















?>