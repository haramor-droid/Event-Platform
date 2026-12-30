<?php
/**
 * Discovery & public catalogue model.
 *
 * Handles:
 * - automatic archiving of ended events (SYS-01)
 * - visibility rules for public discovery (published + temporarily visible cancelled)
 * - date range filtering
 * - browse/search queries
 * - top weekly events ranking
 * - similar events and public event detail
 * - organiser links, user interests
 * - deduplicated view counting (SYS-09)
 */
require_once __DIR__ . '/Event.php';

/**
 * Archive published/cancelled events whose end date has already passed.
 * Runs on page loads (and via bin/run_tasks.php) so old events leave discovery (SYS-01, BR-02).
 */
function archive_due_events(PDO $pdo): void {
  $todayStart = (new DateTimeImmutable('today', new DateTimeZone('Africa/Windhoek')))->format('Y-m-d H:i:s');
  $stmt = $pdo->prepare(
    "UPDATE events SET status = 'archived'
     WHERE status IN ('published', 'cancelled') AND end_datetime < ?"
  );
  $stmt->execute([$todayStart]);
}

/**
 * Read how many hours a cancelled event stays in the discovery feed (BR-09).
 * Comes from app_settings.cancelled_feed_hours, clamped to 1..168, default 24.
 */
function cancelled_feed_hours(PDO $pdo): int {
  $stmt = $pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'cancelled_feed_hours'");
  $v = (int) $stmt->fetchColumn();
  return $v > 0 ? min($v, 168) : 24;
}

/**
 * Build the SQL visibility rule for public discovery.
 *
 * Allowed rows:
 * 1. Published events that have not ended yet.
 * 2. Cancelled events that:
 *    - have not ended yet,
 *    - were cancelled within the last N hours (cancelled_feed_hours), and
 *    - have not reached the start of their event date yet.
 *
 * Expects the events table to be aliased as `e`.
 * Returns [sql_fragment, params].
 */
function discovery_clause(PDO $pdo, string $now): array {
  $hours = cancelled_feed_hours($pdo);
  $sql = "e.end_datetime >= ?
          AND (e.status = 'published'
               OR (e.status = 'cancelled' AND e.cancelled_at IS NOT NULL
                   AND e.cancelled_at + INTERVAL {$hours} HOUR > ?
                   AND ? < TIMESTAMP(DATE(e.start_datetime))))";
  return [$sql, [$now, $now, $now]];
}

/**
 * Convert a date filter key into a [start, end] DateTimeImmutable range.
 * Supported keys: today, week (today to Sunday), weekend (Sat–Sun), date (specific Y-m-d).
 * Returns null if the key/date is invalid.
 */
function date_filter_range(string $key, string $date): ?array {
  $tz    = new DateTimeZone('Africa/Windhoek');
  $today = (new DateTimeImmutable('now', $tz))->setTime(0, 0, 0);
  $dow   = (int) $today->format('N'); // 1 = Monday ... 7 = Sunday

  switch ($key) {
    case 'today':
      return [$today, $today->setTime(23, 59, 59)];
    case 'week': // today until Sunday
      return [$today, $today->modify('+' . (7 - $dow) . ' days')->setTime(23, 59, 59)];
    case 'weekend': // Saturday and Sunday
      $start = $dow >= 6 ? $today : $today->modify('+' . (6 - $dow) . ' days');
      $end   = $start->format('N') === '7' ? $start : $start->modify('+1 day');
      return [$start, $end->setTime(23, 59, 59)];
    case 'date':
      $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tz);
      if ($d && $d->format('Y-m-d') === $date) {
        return [$d, $d->setTime(23, 59, 59)];
      }
      return null;
  }
  return null;
}

/**
 * Public browse/search query with filters:
 *   q        : text search on title, venue, organiser or description
 *   category : category_id (0 = any)
 *   town     : town name ('' = any)
 *   free     : true = only free events
 *   pmin/pmax: numeric price range (range-overlap matching; Free = N$0)
 *   range    : [start, end] DateTimeImmutable for date filtering
 *
 * Always applies discovery_clause() so drafts/private/old events never appear.
 */
function browse_events(PDO $pdo, array $flt, int $limit): array {
  [$where, $params] = discovery_clause($pdo, event_now());

  $sql = 'SELECT e.event_id, e.title, e.poster_path, e.town, e.status, e.start_datetime,
                 e.end_datetime, e.price_type, e.price_min, e.price_max, e.category_id, o.org_name
          FROM events e
          JOIN organiser_profiles o ON o.organiser_id = e.organiser_id
          WHERE ' . $where;

  if ($flt['q'] !== '') {
    $sql .= ' AND (e.title LIKE ? OR e.venue_name LIKE ? OR o.org_name LIKE ? OR e.description LIKE ?)';
    $like = '%' . addcslashes($flt['q'], '%_\\') . '%';
    array_push($params, $like, $like, $like, $like);
  }
  if ($flt['category'] > 0) {
    $sql .= ' AND e.category_id = ?';
    $params[] = $flt['category'];
  }
  if ($flt['town'] !== '') {
    $sql .= ' AND e.town = ?';
    $params[] = $flt['town'];
  }
  if (!empty($flt['free'])) {
    $sql .= " AND e.price_type = 'free'";
  } else {
    // An event matches when any of its prices falls inside the requested range.
    // Free events are treated as N$0, so they only match if the minimum is empty or 0.
    if ($flt['pmin'] !== null) {
      $sql .= ' AND COALESCE(e.price_max, e.price_min, 0) >= ?';
      $params[] = $flt['pmin'];
    }
    if ($flt['pmax'] !== null) {
      $sql .= ' AND COALESCE(e.price_min, 0) <= ?';
      $params[] = $flt['pmax'];
    }
  }
  if ($flt['range']) {
    $sql .= ' AND e.start_datetime <= ? AND e.end_datetime >= ?';
    $params[] = $flt['range'][1]->format('Y-m-d H:i:s');
    $params[] = $flt['range'][0]->format('Y-m-d H:i:s');
  }

  $sql .= ' ORDER BY e.start_datetime ASC, e.event_id ASC LIMIT ' . (int) $limit;
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  return $stmt->fetchAll();
}

/**
 * Top 3 published events starting within the next 7 days.
 * Ranked by recent saves + calendar adds in the last 6 days.
 * Only includes events that have a poster (needed for the carousel).
 */
function top_weekly_events(PDO $pdo): array {
  $tz   = new DateTimeZone('Africa/Windhoek');
  $now  = new DateTimeImmutable('now', $tz);
  [$where, $whereParams] = discovery_clause($pdo, $now->format('Y-m-d H:i:s'));

  $sql = "SELECT e.event_id, e.title, e.poster_path, e.town, e.start_datetime,
                 e.price_type, e.price_min, e.price_max,
                 COALESCE(s.cal, 0) AS cal, COALESCE(s.score, 0) AS score
          FROM events e
          LEFT JOIN (SELECT event_id, SUM(saves + calendar_adds) AS score, SUM(calendar_adds) AS cal
                     FROM event_stats_daily WHERE stat_date >= ? GROUP BY event_id) s
                 ON s.event_id = e.event_id
          WHERE {$where} AND e.status = 'published' AND e.poster_path IS NOT NULL
                AND e.start_datetime <= ?
          ORDER BY score DESC, e.start_datetime ASC, e.event_id ASC
          LIMIT 3";
  $params = array_merge(
    [$now->modify('-6 days')->format('Y-m-d')],
    $whereParams,
    [$now->modify('+7 days')->format('Y-m-d H:i:s')]
  );
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  return $stmt->fetchAll();
}

/**
 * Up to $limit other public events in the same category, excluding the current event.
 */
function similar_events(PDO $pdo, int $categoryId, int $excludeId, int $limit = 3): array {
  [$where, $params] = discovery_clause($pdo, event_now());
  $sql = "SELECT e.event_id, e.title, e.poster_path, e.town, e.status, e.start_datetime,
                 e.price_type, e.price_min, e.price_max
          FROM events e
          WHERE {$where} AND e.category_id = ? AND e.event_id <> ?
          ORDER BY e.start_datetime ASC, e.event_id ASC
          LIMIT " . (int) $limit;
  $params[] = $categoryId;
  $params[] = $excludeId;
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  return $stmt->fetchAll();
}

/**
 * Fetch full event details for the public/private event page.
 * Includes category name, organiser contact details and owner_user_id (for permission checks).
 */
function event_public_detail(PDO $pdo, int $eventId): ?array {
  $stmt = $pdo->prepare(
    'SELECT e.*, c.name AS category_name,
            o.org_name, o.contact_email, o.contact_phone, o.user_id AS owner_user_id
     FROM events e
     JOIN categories c ON c.category_id = e.category_id
     JOIN organiser_profiles o ON o.organiser_id = e.organiser_id
     WHERE e.event_id = ?'
  );
  $stmt->execute([$eventId]);
  return $stmt->fetch() ?: null;
}

/**
 * Fetch an organiser's social links in insertion order.
 */
function organiser_links(PDO $pdo, int $organiserId): array {
  $stmt = $pdo->prepare('SELECT platform, url FROM organiser_social_links WHERE organiser_id = ? ORDER BY link_id');
  $stmt->execute([$organiserId]);
  return $stmt->fetchAll();
}

/**
 * Return the category IDs this attendee selected as interests.
 */
function user_interest_ids(PDO $pdo, int $userId): array {
  $stmt = $pdo->prepare('SELECT category_id FROM user_interests WHERE user_id = ?');
  $stmt->execute([$userId]);
  return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Count one view per visitor per event (SYS-09).
 *
 * Uses a cookie `seen_events` listing recent event IDs so refreshes/openings do not inflate views.
 * The cookie lasts 1 hour and keeps the last 30 event IDs.
 * Must be called before any HTML output (uses setcookie()).
 * Increments today's event_stats_daily.views row atomically with ON DUPLICATE KEY UPDATE.
 */
function count_view(PDO $pdo, int $eventId): void {
  $raw  = is_string($_COOKIE['seen_events'] ?? null) ? $_COOKIE['seen_events'] : '';
  $seen = array_values(array_filter(explode(',', $raw), 'ctype_digit'));
  if (in_array((string) $eventId, $seen, true)) {
    return;
  }

  $today = (new DateTimeImmutable('now', new DateTimeZone('Africa/Windhoek')))->format('Y-m-d');
  $stmt = $pdo->prepare(
    'INSERT INTO event_stats_daily (event_id, stat_date, views) VALUES (?, ?, 1)
     ON DUPLICATE KEY UPDATE views = views + 1'
  );
  $stmt->execute([$eventId, $today]);

  $seen[] = (string) $eventId;
  setcookie('seen_events', implode(',', array_slice($seen, -30)), [
    'expires'  => time() + 3600,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
  ]);
}