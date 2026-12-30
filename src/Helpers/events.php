<?php
/**
 * Event helper functions.
 *
 * Handles event form defaults, input sanitising, server-side validation,
 * database formatting, status/change comparison, editable vs locked fields,
 * and profile-completeness/error-field helpers.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/towns.php';

/**
 * Empty form values used when creating a new event or resetting the form.
 */
function event_defaults(): array {
  return [
    'title' => '', 'category_id' => 0, 'description' => '',
    'video_url' => '', 'ticket_url' => '', 'ticket_note' => '',
    'venue_name' => '', 'address' => '', 'town' => '',
    'start_date' => '', 'start_time' => '', 'end_date' => '', 'end_time' => '',
    'price_type' => '', 'price_min' => '', 'price_max' => '',
  ];
}

/**
 * Read and trim all expected event form fields from $_POST.
 * Uses post_str() to avoid notices if a field is missing.
 */
function event_input_from_post(): array {
  return [
    'title'       => trim(post_str('title')),
    'category_id' => (int) post_str('category_id'),
    'description' => trim(post_str('description')),
    'video_url'   => trim(post_str('video_url')),
    'ticket_url'  => trim(post_str('ticket_url')),
    'ticket_note' => trim(post_str('ticket_note')),
    'venue_name'  => trim(post_str('venue_name')),
    'address'     => trim(post_str('address')),
    'town'        => post_str('town'),
    'start_date'  => post_str('start_date'),
    'start_time'  => post_str('start_time'),
    'end_date'    => post_str('end_date'),
    'end_time'    => post_str('end_time'),
    'price_type'  => post_str('price_type'),
    'price_min'   => trim(post_str('price_min')),
    'price_max'   => trim(post_str('price_max')),
  ];
}

/**
 * Check that a URL is at most 500 chars, starts with http:// or https://,
 * and passes PHP's URL filter (prevents javascript: or malformed links).
 */
function valid_http_url(string $u): bool {
  return mb_strlen($u) <= 500
    && preg_match('#^https?://#i', $u) === 1
    && filter_var($u, FILTER_VALIDATE_URL) !== false;
}

/**
 * Normalise a money input into DECIMAL(10,2) format.
 * Accepts "80", "80.5" or "80,50" and returns "80.00" / "80.50".
 * Returns null if the value is not a valid non-negative amount.
 */
function parse_money(string $s): ?string {
  $s = str_replace([' ', ','], ['', '.'], trim($s));
  if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $s)) {
    return null;
  }
  return number_format((float) $s, 2, '.', '');
}

/**
 * Validate an event form submission against business rules.
 *
 * On success, adds derived DB-ready values to $f:
 *   - start_datetime / end_datetime (Y-m-d H:i:00 in Africa/Windhoek)
 *   - price_min_db / price_max_db (null or decimal string)
 *
 * $originalStart allows an existing event's unchanged past start date when editing.
 *
 * @return string Empty string if valid, otherwise the first error message.
 */
function validate_event(array &$f, array $validCategoryIds, ?string $originalStart = null): string {
  if ($f['title'] === '' || mb_strlen($f['title']) > 200) {
    return 'Please enter a title (max 200 characters).';
  }
  if (!in_array($f['category_id'], $validCategoryIds, true)) {
    return 'Please choose a category.';
  }
  if ($f['description'] === '' || mb_strlen($f['description']) > 5000) {
    return 'Please enter a description (max 5000 characters).';
  }
  if ($f['venue_name'] === '' || mb_strlen($f['venue_name']) > 200) {
    return 'Please enter the venue name (max 200 characters).';
  }
  if ($f['address'] === '' || mb_strlen($f['address']) > 300) {
    return 'Please enter the full address (max 300 characters).';
  }
  if (!in_array($f['town'], TOWNS, true)) {
    return 'Please choose a town from the list.';
  }
  if ($f['video_url'] !== '' && !valid_http_url($f['video_url'])) {
    return 'The video link must start with http:// or https://.';
  }
  if ($f['ticket_url'] !== '' && !valid_http_url($f['ticket_url'])) {
    return 'The ticket link must start with http:// or https://.';
  }
  if (mb_strlen($f['ticket_note']) > 300) {
    return 'The ticket note is too long (max 300 characters).';
  }

  // Dates and times are interpreted in Namibia time (Africa/Windhoek, BR-13).
  $tz        = new DateTimeZone('Africa/Windhoek');
  $startText = $f['start_date'] . ' ' . $f['start_time'];
  $endText   = $f['end_date'] . ' ' . $f['end_time'];
  $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $startText, $tz);
  $end   = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $endText, $tz);

  // Ensure both dates parsed properly and match the exact format expected.
  if (!$start || !$end
      || $start->format('Y-m-d H:i') !== $startText
      || $end->format('Y-m-d H:i') !== $endText) {
    return 'Please enter valid start and end dates and times.';
  }

  // Compare candidate start with original when editing so an unchanged past date is allowed.
  $candidate = $start->format('Y-m-d H:i:00');

  if ($start < new DateTimeImmutable('now', $tz) && $candidate !== $originalStart) {
    return 'The start date and time cannot be in the past.';
  }
  if ($end < $start) {
    return 'The event cannot end before it starts.';
  }
  $f['start_datetime'] = $start->format('Y-m-d H:i:00');
  $f['end_datetime']   = $end->format('Y-m-d H:i:00');

  // Price rules (BR-20) must match the DB CHECK constraint:
  //   free   -> both null
  //   amount -> min only (> 0), max null
  //   range  -> both present, max >= min
  $min = parse_money($f['price_min']);
  $max = parse_money($f['price_max']);

  switch ($f['price_type']) {
    case 'free':
      $min = $max = null;
      break;
    case 'amount':
      if ($min === null) return 'Please enter a valid price, for example 80 or 80.50.';
      if ((float) $min <= 0) return 'Please enter a price above 0, or choose Free.';
      $max = null;
      break;
    case 'range':
      if ($min === null || $max === null) return 'Please enter both ends of the price range, for example 50 and 120.';
      if ((float) $max < (float) $min) return 'The highest price cannot be lower than the lowest price.';
      break;
    default:
      return 'Please choose a price: Free, Amount or Range.';
  }
  $f['price_min_db'] = $min;
  $f['price_max_db'] = $max;

  return '';
}

/**
 * Convert a database event row into the values expected by event_form.php.
 * Splits DATETIME columns into separate date (YYYY-MM-DD) and time (HH:MM) strings.
 */
function event_form_values(array $row): array {
  return [
    'title'       => (string) $row['title'],
    'category_id' => (int) $row['category_id'],
    'description' => (string) $row['description'],
    'video_url'   => (string) ($row['video_url'] ?? ''),
    'ticket_url'  => (string) ($row['ticket_url'] ?? ''),
    'ticket_note' => (string) ($row['ticket_note'] ?? ''),
    'venue_name'  => (string) $row['venue_name'],
    'address'     => (string) $row['address'],
    'town'        => (string) $row['town'],
    'start_date'  => substr($row['start_datetime'], 0, 10),
    'start_time'  => substr($row['start_datetime'], 11, 5),
    'end_date'    => substr($row['end_datetime'], 0, 10),
    'end_time'    => substr($row['end_datetime'], 11, 5),
    'price_type'  => (string) $row['price_type'],
    'price_min'   => (string) ($row['price_min'] ?? ''),
    'price_max'   => (string) ($row['price_max'] ?? ''),
  ];
}

/**
 * Human-readable price label: "Free", "N$80.00", or "N$50.00 to N$120.00".
 */
function price_label(string $type, $min, $max): string {
  if ($type === 'free') return 'Free';
  $lo = 'N$' . number_format((float) $min, 2, '.', '');
  if ($type === 'amount') return $lo;
  return $lo . ' to N$' . number_format((float) $max, 2, '.', '');
}

/**
 * Fetch one event only if it belongs to the given organiser (prevents IDOR edits).
 */
function event_get_for_organiser(PDO $pdo, int $eventId, int $organiserId): ?array {
  $stmt = $pdo->prepare('SELECT * FROM events WHERE event_id = ? AND organiser_id = ?');
  $stmt->execute([$eventId, $organiserId]);
  return $stmt->fetch() ?: null;
}

/**
 * Fetch the approved baseline of the four locked fields for an event (SYS-02).
 */
function event_snapshot(PDO $pdo, int $eventId): ?array {
  $stmt = $pdo->prepare(
    'SELECT title, category_id, description, poster_path
     FROM event_approved_versions WHERE event_id = ?'
  );
  $stmt->execute([$eventId]);
  return $stmt->fetch() ?: null;
}

/**
 * Return the latest rejection/removal reason recorded by an admin, if any.
 */
function event_latest_reason(PDO $pdo, int $eventId): ?string {
  $stmt = $pdo->prepare(
    "SELECT reason FROM moderation_actions
     WHERE event_id = ? AND action_type IN ('reject', 'remove')
     ORDER BY created_at DESC, action_id DESC LIMIT 1"
  );
  $stmt->execute([$eventId]);
  $reason = $stmt->fetchColumn();
  return ($reason === false || $reason === null || $reason === '')
    ? null
    : (string) $reason;
}

/**
 * Determine whether an edit touched any locked field (poster, title, category, description).
 * If true, the published event must return to Pending Approval (BR-07).
 */
function event_locked_changed(array $baseline, array $f, ?string $newPoster): bool {
  return $newPoster !== null
    || (string) $baseline['title'] !== $f['title']
    || (int) $baseline['category_id'] !== (int) $f['category_id']
    || (string) $baseline['description'] !== $f['description'];
}

/**
 * Compare old vs new editable fields and return changed fields as:
 *   field_name => [old_value, new_value]
 * Used for event_change_log and saver notifications (BR-06, BR-08, SYS-03).
 */
function event_editable_changes(array $old, array $f): array {
  $new = [
    'venue_name'     => $f['venue_name'],
    'address'        => $f['address'],
    'town'           => $f['town'],
    'start_datetime' => $f['start_datetime'],
    'end_datetime'   => $f['end_datetime'],
    'price'          => price_label($f['price_type'], $f['price_min_db'], $f['price_max_db']),
    'ticket_url'     => $f['ticket_url'],
    'ticket_note'    => $f['ticket_note'],
    'video_url'      => $f['video_url'],
  ];
  $cur = [
    'venue_name'     => (string) $old['venue_name'],
    'address'        => (string) $old['address'],
    'town'           => (string) $old['town'],
    'start_datetime' => (string) $old['start_datetime'],
    'end_datetime'   => (string) $old['end_datetime'],
    'price'          => price_label($old['price_type'], $old['price_min'], $old['price_max']),
    'ticket_url'     => (string) ($old['ticket_url'] ?? ''),
    'ticket_note'    => (string) ($old['ticket_note'] ?? ''),
    'video_url'      => (string) ($old['video_url'] ?? ''),
  ];

  $changes = [];
  foreach ($new as $field => $value) {
    if ($cur[$field] !== (string) $value) {
      $changes[$field] = [$cur[$field], (string) $value];
    }
  }
  return $changes;
}

/**
 * Save an event edit, applying state rules, row locking, audit logging,
 * saver notifications, and old poster cleanup.
 *
 * $action: draft | submit | resubmit | save
 * Returns [bool ok, string message].
 */
function event_update(PDO $pdo, array $old, array $f, ?string $newPoster, string $action, int $userId): array {
  $eventId     = (int) $old['event_id'];
  $organiserId = (int) $old['organiser_id'];
  $oldStatus   = (string) $old['status'];
  $now         = event_now();
  $snapshot    = event_snapshot($pdo, $eventId);
  $baseline    = $snapshot ?? $old;

  $status      = $oldStatus;
  $submittedAt = $old['submitted_at'];
  $text        = 'Changes saved.';
  $lockedHit   = false;

  // Decide the resulting status and message from the requested action.
  switch ($action) {
    case 'draft':
      $status = 'draft';
      $text = 'Draft saved.';
      break;
    case 'submit':
    case 'resubmit':
      $status = 'pending';
      $submittedAt = $now;
      $text = 'Submitted for approval. We aim to review it within 24 hours.';
      break;
    case 'save':
      if ($oldStatus === 'published') {
        $lockedHit = event_locked_changed($baseline, $f, $newPoster);
        if ($lockedHit) {
          // Locked field changed -> hide from public and send back for review.
          $status = 'pending';
          $submittedAt = $now;
          $text = 'Saved. You changed the title, category, description or poster, so the event is '
                . 'back in review and hidden until it is approved.';
        } else {
          $text = 'Changes saved. They are live now.';
        }
      }
      break;
    default:
      return [false, 'Unknown action.'];
  }

  // Only published edits are diffed/logged/notified (BR-08).
  $changes = $oldStatus === 'published' ? event_editable_changes($old, $f) : [];
  if ($oldStatus === 'published' && !$lockedHit && !$changes) {
    return [true, 'No changes were made.'];
  }

  try {
    $pdo->beginTransaction();

    // Lock the row and ensure status didn't change while the organiser was editing.
    $lock = $pdo->prepare('SELECT status FROM events WHERE event_id = ? AND organiser_id = ? FOR UPDATE');
    $lock->execute([$eventId, $organiserId]);
    if ($lock->fetchColumn() !== $oldStatus) {
      $pdo->rollBack();
      return [false, 'This event was changed while you were editing it. Please open it again.'];
    }

    // Update the event record.
    $up = $pdo->prepare(
      'UPDATE events SET category_id = ?, title = ?, description = ?, poster_path = ?,
              video_url = ?, venue_name = ?, address = ?, town = ?,
              price_type = ?, price_min = ?, price_max = ?, ticket_url = ?, ticket_note = ?,
              start_datetime = ?, end_datetime = ?, status = ?, submitted_at = ?
       WHERE event_id = ? AND organiser_id = ?'
    );
    $up->execute([
      $f['category_id'], $f['title'], $f['description'], $newPoster ?? $old['poster_path'],
      $f['video_url'] === '' ? null : $f['video_url'],
      $f['venue_name'], $f['address'], $f['town'],
      $f['price_type'], $f['price_min_db'], $f['price_max_db'],
      $f['ticket_url'] === '' ? null : $f['ticket_url'],
      $f['ticket_note'] === '' ? null : $f['ticket_note'],
      $f['start_datetime'], $f['end_datetime'], $status, $submittedAt,
      $eventId, $organiserId,
    ]);

    // Write one log row per changed editable field (SYS-03).
    if ($changes) {
      $log = $pdo->prepare(
        'INSERT INTO event_change_log (event_id, changed_by, field_name, old_value, new_value)
         VALUES (?, ?, ?, ?, ?)'
      );
      foreach ($changes as $field => [$was, $now_]) {
        $log->execute([$eventId, $userId, $field, $was, $now_]);
      }
    }

    // Notify savers/calendar users only for location or date/time changes on published events.
    if ($status === 'published' && $changes) {
      $parts = [];
      if (array_intersect_key($changes, array_flip(['venue_name', 'address', 'town']))) {
        $parts[] = 'location';
      }
      if (array_intersect_key($changes, array_flip(['start_datetime', 'end_datetime']))) {
        $parts[] = 'date or time';
      }
      if ($parts) {
        event_notify_savers($pdo, $eventId, 'changed', $f['title'] . ': ' . implode(' and ', $parts) . ' changed.');
      }
    }

    $pdo->commit();
  } catch (PDOException $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $e;
  }

  // Delete the old poster if replaced, unless it is still the approved snapshot.
  if ($newPoster !== null && $old['poster_path'] && $old['poster_path'] !== ($snapshot['poster_path'] ?? null)) {
    delete_poster($old['poster_path']);
  }

  return [true, $text];
}

/**
 * Organisation profile completeness check.
 * Organisers must fill in a description and contact email before submitting events.
 */
function organisation_profile_complete(PDO $pdo, int $organiserId): bool {
  $stmt = $pdo->prepare('SELECT description, contact_email FROM organiser_profiles WHERE organiser_id = ?');
  $stmt->execute([$organiserId]);
  $r = $stmt->fetch();
  return $r && trim((string) $r['description']) !== '' && trim((string) $r['contact_email']) !== '';
}

const PROFILE_INCOMPLETE_MSG =
  'Please complete your organisation profile (description and contact email) before submitting an event.';

/**
 * Map a validation error message back to the HTML input ID it belongs to.
 * Lets the form highlight the specific field that failed validation.
 */
function event_error_field(string $message): string {
  $map = [
    'ticket link' => 'ticket_url', 'video' => 'video_url', 'note' => 'ticket_note',
    'title' => 'title', 'category' => 'category_id', 'description' => 'description',
    'poster' => 'poster', 'venue' => 'venue_name', 'address' => 'address', 'town' => 'town',
    'valid start' => 'start_date', 'in the past' => 'start_date', 'cannot end' => 'end_date',
    'price' => 'price_min', 'amount' => 'price_min',
  ];
  foreach ($map as $needle => $id) {
    if (stripos($message, $needle) !== false) {
      return $id;
    }
  }
  return '';
}