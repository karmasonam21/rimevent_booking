<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/notifications.php';

require_login();

header('Content-Type: application/json; charset=utf-8');

$action = (string) ($_GET['action'] ?? $_POST['action'] ?? 'list_unread');
$userId = current_user_id();
$userRole = current_user_role();

function notification_payload(array $notification, ?string $userRole): array
{
    return [
        'id' => (int) ($notification['id'] ?? 0),
        'title' => (string) ($notification['title'] ?? 'Notification'),
        'message' => (string) ($notification['message'] ?? ''),
        'type' => (string) ($notification['type'] ?? 'general'),
        'related_booking_id' => isset($notification['related_booking_id']) ? (int) $notification['related_booking_id'] : null,
        'is_read' => (int) ($notification['is_read'] ?? 0),
        'created_at' => (string) ($notification['created_at'] ?? ''),
        'age' => format_notification_age((string) ($notification['created_at'] ?? '')),
        'redirect_url' => notification_target_url($notification, $userRole),
    ];
}

if ($action === 'list_unread') {
    $notifications = fetch_user_notifications($pdo, $userId, $userRole, 8, true);
    echo json_encode([
        'success' => true,
        'unread_count' => count_unread_notifications($pdo, $userId, $userRole),
        'notifications' => array_map(fn (array $n): array => notification_payload($n, $userRole), $notifications),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'list_all') {
    $notifications = fetch_user_notifications($pdo, $userId, $userRole, 200, false);
    echo json_encode([
        'success' => true,
        'unread_count' => count_unread_notifications($pdo, $userId, $userRole),
        'notifications' => array_map(fn (array $n): array => notification_payload($n, $userRole), $notifications),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['success' => false, 'error' => 'Invalid action.']);
