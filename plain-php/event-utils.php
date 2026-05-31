<?php

declare(strict_types=1);

function event_h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function event_categories(): array
{
    return ['Academic', 'Cultural', 'Sports', 'Workshop', 'Meeting', 'Festival', 'Community', 'Seminar'];
}

function event_is_admin(): bool
{
    return is_logged_in() && in_array((string) current_user_role(), ['admin', 'admin_state_manager'], true);
}

function event_lifecycle_status(string $eventDate, ?string $startTime, ?string $endTime): string
{
    $start = strtotime($eventDate . ' ' . ($startTime ?: '00:00:00'));
    $end = strtotime($eventDate . ' ' . ($endTime ?: '23:59:59'));
    $now = time();

    if ($start === false || $end === false) {
        return 'Upcoming';
    }

    if ($now < $start) {
        return 'Upcoming';
    }

    if ($now <= $end) {
        return 'Ongoing';
    }

    return 'Past Event';
}

function event_status_class(string $status): string
{
    $status = strtolower($status);
    if (str_contains($status, 'ongoing')) {
        return 'ongoing';
    }
    if (str_contains($status, 'past') || str_contains($status, 'completed')) {
        return 'past';
    }

    return 'upcoming';
}

function event_ensure_images_table(PDO $pdo): void
{
    $createSql = 
        'CREATE TABLE IF NOT EXISTS event_images (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_id INT NOT NULL,
            image_path VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_event_images_event_order (event_id, sort_order, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

    $pdo->exec(
        $createSql
    );

    try {
        $pdo->query('SELECT 1 FROM event_images LIMIT 1');
    } catch (PDOException $e) {
        $message = strtolower($e->getMessage());
        $isMissingInEngine = str_contains($message, "doesn't exist in engine")
            || str_contains($message, 'base table or view not found');

        if (!$isMissingInEngine) {
            throw $e;
        }

        $pdo->exec('DROP TABLE IF EXISTS event_images');
        $pdo->exec($createSql);
    }
}

function event_uploaded_file_to_path(array $file, string $label, array &$errors): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $errors[] = $label . ' upload failed.';
        return null;
    }

    if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
        $errors[] = $label . ' must be 5MB or smaller.';
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file((string) $file['tmp_name']);
    $extension = match ($mime) {
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        default => '',
    };

    if ($extension === '') {
        $errors[] = $label . ' must be a JPG, PNG, or WEBP file.';
        return null;
    }

    $uploadDir = __DIR__ . '/uploads/events';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        $errors[] = 'Could not prepare the event image upload folder.';
        return null;
    }

    $filename = 'event_' . bin2hex(random_bytes(8)) . '.' . $extension;
    $destination = $uploadDir . '/' . $filename;
    if (!move_uploaded_file((string) $file['tmp_name'], $destination)) {
        $errors[] = 'Could not save ' . strtolower($label) . '.';
        return null;
    }

    return 'uploads/events/' . $filename;
}

function event_upload_images(string $fieldName, array &$errors): array
{
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        return [];
    }

    $files = $_FILES[$fieldName];
    if (is_array($files['name'] ?? null)) {
        $paths = [];
        foreach ($files['name'] as $index => $name) {
            if (($files['error'][$index] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $path = event_uploaded_file_to_path([
                'name' => $name,
                'type' => $files['type'][$index] ?? '',
                'tmp_name' => $files['tmp_name'][$index] ?? '',
                'error' => $files['error'][$index] ?? UPLOAD_ERR_OK,
                'size' => $files['size'][$index] ?? 0,
            ], 'Event image ' . (count($paths) + 1), $errors);

            if ($path !== null) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    if (($files['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [];
    }

    $path = event_uploaded_file_to_path($files, 'Event image', $errors);
    return $path !== null ? [$path] : [];
}

function event_upload_banner(string $fieldName, array &$errors): ?string
{
    $paths = event_upload_images($fieldName, $errors);
    return $paths[0] ?? null;
}

function event_save_images(PDO $pdo, int $eventId, array $imagePaths): void
{
    if (empty($imagePaths)) {
        return;
    }

    event_ensure_images_table($pdo);
    $orderStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), -1) FROM event_images WHERE event_id = :event_id');
    $orderStmt->execute([':event_id' => $eventId]);
    $sortOrder = (int) $orderStmt->fetchColumn() + 1;

    $insert = $pdo->prepare('INSERT INTO event_images (event_id, image_path, sort_order) VALUES (:event_id, :image_path, :sort_order)');
    foreach ($imagePaths as $imagePath) {
        $insert->execute([
            ':event_id' => $eventId,
            ':image_path' => $imagePath,
            ':sort_order' => $sortOrder,
        ]);
        $sortOrder++;
    }
}

function event_images_for_event(PDO $pdo, int $eventId, ?string $fallbackPath = null): array
{
    $imagesByEvent = event_images_for_events($pdo, [$eventId], [$eventId => $fallbackPath]);
    return $imagesByEvent[$eventId] ?? [];
}

function event_images_for_events(PDO $pdo, array $eventIds, array $fallbackPathsByEventId = []): array
{
    $eventIds = array_values(array_unique(array_filter(array_map('intval', $eventIds))));
    if (empty($eventIds)) {
        return [];
    }

    event_ensure_images_table($pdo);

    $imagesByEvent = array_fill_keys($eventIds, []);
    $placeholders = implode(',', array_fill(0, count($eventIds), '?'));
    $stmt = $pdo->prepare("SELECT event_id, image_path FROM event_images WHERE event_id IN ({$placeholders}) ORDER BY event_id, sort_order, id");
    foreach ($eventIds as $index => $eventId) {
        $stmt->bindValue($index + 1, $eventId, PDO::PARAM_INT);
    }
    $stmt->execute();

    foreach ($stmt->fetchAll() as $row) {
        $imagesByEvent[(int) $row['event_id']][] = (string) $row['image_path'];
    }

    foreach ($eventIds as $eventId) {
        $fallbackPath = trim((string) ($fallbackPathsByEventId[$eventId] ?? ''));
        if (empty($imagesByEvent[$eventId]) && $fallbackPath !== '') {
            $imagesByEvent[$eventId][] = $fallbackPath;
        }
    }

    return $imagesByEvent;
}

function event_validate_form(array $input): array
{
    $categories = event_categories();
    $data = [
        'title' => trim((string) ($input['title'] ?? '')),
        'description' => trim((string) ($input['description'] ?? '')),
        'event_date' => trim((string) ($input['event_date'] ?? '')),
        'start_time' => trim((string) ($input['start_time'] ?? '')),
        'end_time' => trim((string) ($input['end_time'] ?? '')),
        'location' => trim((string) ($input['location'] ?? '')),
        'category' => trim((string) ($input['category'] ?? 'Community')),
        'tags' => trim((string) ($input['tags'] ?? '')),
        'organizer_contact' => trim((string) ($input['organizer_contact'] ?? '')),
    ];
    $errors = [];

    if ($data['title'] === '' || strlen($data['title']) > 180) {
        $errors[] = 'Event title is required and must stay under 180 characters.';
    }
    if ($data['description'] === '') {
        $errors[] = 'Description is required.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['event_date'])) {
        $errors[] = 'A valid event date is required.';
    }
    if (!preg_match('/^\d{2}:\d{2}$/', $data['start_time'])) {
        $errors[] = 'A valid start time is required.';
    }
    if ($data['end_time'] !== '' && !preg_match('/^\d{2}:\d{2}$/', $data['end_time'])) {
        $errors[] = 'End time must be valid.';
    }
    if ($data['location'] === '') {
        $errors[] = 'Location is required.';
    }
    if (!in_array($data['category'], $categories, true)) {
        $errors[] = 'Please choose a valid category.';
    }

    $data['tags'] = substr($data['tags'], 0, 255);
    $data['organizer_contact'] = substr($data['organizer_contact'], 0, 255);

    return [$data, $errors];
}

function event_notify_admins(PDO $pdo, int $eventId, string $title): void
{
    require_once __DIR__ . '/notifications.php';
    create_role_notifications(
        $pdo,
        ['admin', 'admin_state_manager'],
        'New event post pending approval',
        '"' . $title . '" is waiting for admin review.',
        'admin-events.php?tab=pending&event_id=' . $eventId,
        'event_pending'
    );
}

function event_notify_user(PDO $pdo, int $userId, string $title, string $message, int $eventId, string $type): void
{
    require_once __DIR__ . '/notifications.php';
    create_notification($pdo, $userId, null, $title, $message, 'events-detail.php?id=' . $eventId, $type);
}

function event_excerpt(string $text, int $length = 160): string
{
    $clean = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    if (strlen($clean) <= $length) {
        return $clean;
    }

    return substr($clean, 0, $length - 1) . '...';
}
