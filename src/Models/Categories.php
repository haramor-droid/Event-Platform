<?php
// AR-06: the admin manages the list of event categories.
// Every function that changes data returns [ok, message].

function categories_with_counts(PDO $pdo): array {
  return $pdo->query(
    'SELECT c.category_id, c.name, c.is_active, COUNT(e.event_id) AS events
     FROM categories c LEFT JOIN events e ON e.category_id = c.category_id
     GROUP BY c.category_id, c.name, c.is_active
     ORDER BY c.category_id'
  )->fetchAll();
}

function category_clean_name(string $name): string {
  return trim((string) preg_replace('/\s+/u', ' ', $name));
}

function category_add(PDO $pdo, string $name): array {
  $name = category_clean_name($name);
  if ($name === '' || mb_strlen($name) > 100) {
    return [false, 'Please enter a category name of up to 100 characters.'];
  }
  try {
    $pdo->prepare('INSERT INTO categories (name) VALUES (?)')->execute([$name]);
  } catch (PDOException $e) {
    if ((int) $e->errorInfo[1] === 1062) {
      return [false, 'A category called "' . $name . '" already exists.'];
    }
    throw $e;
  }
  return [true, 'Added "' . $name . '".'];
}

function category_rename(PDO $pdo, int $id, string $name): array {
  $name = category_clean_name($name);
  if ($name === '' || mb_strlen($name) > 100) {
    return [false, 'Please enter a category name of up to 100 characters.'];
  }
  $stmt = $pdo->prepare('SELECT name FROM categories WHERE category_id = ?');
  $stmt->execute([$id]);
  $old = $stmt->fetchColumn();
  if ($old === false) {
    return [false, 'That category could not be found.'];
  }
  if ($old === $name) {
    return [true, 'No change.'];
  }
  try {
    $pdo->prepare('UPDATE categories SET name = ? WHERE category_id = ?')->execute([$name, $id]);
  } catch (PDOException $e) {
    if ((int) $e->errorInfo[1] === 1062) {
      return [false, 'A category called "' . $name . '" already exists.'];
    }
    throw $e;
  }
  return [true, 'Renamed "' . $old . '" to "' . $name . '".'];
}

// Hidden categories leave browse, the forms and the interest lists, but events keep them.
// At least one category must always stay visible.
function category_set_active(PDO $pdo, int $id, bool $active): array {
  try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT name, is_active FROM categories WHERE category_id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
      $pdo->rollBack();
      return [false, 'That category could not be found.'];
    }
    if ((bool) $row['is_active'] === $active) {
      $pdo->rollBack();
      return [false, '"' . $row['name'] . '" is already ' . ($active ? 'visible.' : 'hidden.')];
    }
    if (!$active) {
      $visible = (int) $pdo->query('SELECT COUNT(*) FROM categories WHERE is_active = 1 FOR UPDATE')->fetchColumn();
      if ($visible <= 1) {
        $pdo->rollBack();
        return [false, 'At least one category must stay visible.'];
      }
    }
    $pdo->prepare('UPDATE categories SET is_active = ? WHERE category_id = ?')->execute([$active ? 1 : 0, $id]);
    $pdo->commit();
  } catch (PDOException $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $e;
  }
  return [true, '"' . $row['name'] . '" is now ' . ($active ? 'visible.' : 'hidden.')];
}