<?php
// Link back to the Users page with the current search, filter and size
function users_url(string $filter, string $q, int $limit, int $confirm = 0): string {
  $p = [];
  if ($filter !== 'all') { $p['status'] = $filter; }
  if ($q !== '')         { $p['q'] = $q; }
  if ($limit > 10)       { $p['limit'] = $limit; }
  if ($confirm > 0)      { $p['confirm'] = $confirm; }
  return 'admin_users.php' . ($p ? '?' . http_build_query($p) : '');
}

// Admin accounts are never listed or counted (AR-07 covers user and organiser accounts)
function admin_user_counts(PDO $pdo): array {
  $row = $pdo->query(
    "SELECT COUNT(*) AS total,
            SUM(role = 'attendee') AS attendees,
            SUM(role = 'organiser') AS organisers,
            SUM(account_status = 'suspended') AS suspended
     FROM users WHERE role <> 'admin'"
  )->fetch();
  return [
    'all'       => (int) $row['total'],
    'attendee'  => (int) $row['attendees'],
    'organiser' => (int) $row['organisers'],
    'suspended' => (int) $row['suspended'],
  ];
}

function admin_users_list(PDO $pdo, string $filter, string $q, int $limit): array {
  $sql = "SELECT u.user_id, u.full_name, u.email, u.role, u.account_status, o.org_name
          FROM users u
          LEFT JOIN organiser_profiles o ON o.user_id = u.user_id
          WHERE u.role <> 'admin'";
  $params = [];

  if ($filter === 'attendee' || $filter === 'organiser') {
    $sql .= ' AND u.role = ?';
    $params[] = $filter;
  } elseif ($filter === 'suspended') {
    $sql .= " AND u.account_status = 'suspended'";
  }
  if ($q !== '') {
    $sql .= ' AND (u.full_name LIKE ? OR u.email LIKE ? OR o.org_name LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like, $like);
  }
  $sql .= ' ORDER BY u.created_at DESC, u.user_id DESC LIMIT ' . (int) $limit;

  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  return $stmt->fetchAll();
}

// $to is 'suspended' or 'active'. Admin accounts can never be changed here. Returns [ok, message].
function admin_set_account_status(PDO $pdo, int $userId, string $to): array {
  if (!in_array($to, ['active', 'suspended'], true)) {
    return [false, 'Unknown action.'];
  }

  $stmt = $pdo->prepare(
    'SELECT u.full_name, u.role, o.org_name
     FROM users u LEFT JOIN organiser_profiles o ON o.user_id = u.user_id
     WHERE u.user_id = ?'
  );
  $stmt->execute([$userId]);
  $u = $stmt->fetch();
  if (!$u || $u['role'] === 'admin') {
    return [false, 'That account cannot be changed here.'];
  }
  $name = $u['org_name'] ?: $u['full_name'];
  $from = $to === 'suspended' ? 'active' : 'suspended';

  $up = $pdo->prepare(
    "UPDATE users SET account_status = ? WHERE user_id = ? AND role <> 'admin' AND account_status = ?"
  );
  $up->execute([$to, $userId, $from]);
  if ($up->rowCount() === 0) {
    return [false, $name . ' is already ' . ($to === 'suspended' ? 'suspended.' : 'active.')];
  }
  return [true, $to === 'suspended'
    ? $name . ' was suspended and can no longer log in.'
    : $name . ' was reactivated.'];
}