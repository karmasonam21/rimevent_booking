<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/notifications.php';

require_login();

header('Content-Type: application/json');

$action = (string) ($_POST['action'] ?? $_GET['action'] ?? '');
$userId = current_user_id();
$userRole = current_user_role();

if ($action === 'mark_all_as_read') {
    mark_all_notifications_as_read($pdo, $userId, $userRole);
    echo json_encode(['success' => true, 'message' => 'All notifications marked as read.']);
    exit;
}

if ($action === 'mark_notification_read') {
    $notificationId = (int) ($_POST['notification_id'] ?? 0);
    
    if ($notificationId > 0) {
        $notification = null;
        if (user_can_access_notification($pdo, $notificationId, $userId, $userRole)) {
            $selectStmt = $pdo->prepare(
                'SELECT id, title, message, type, related_booking_id, link_url, is_read, created_at
                 FROM notifications
                 WHERE id = :id
                 LIMIT 1'
            );
            $selectStmt->execute([':id' => $notificationId]);
            $notification = $selectStmt->fetch();
        }

        if (!$notification) {
            echo json_encode(['success' => false, 'error' => 'Notification not found.']);
            exit;
        }

        mark_notification_as_read($pdo, $notificationId, $userId, $userRole);

        // Get updated unread count
        $unreadCount = count_unread_notifications($pdo, $userId, $userRole);
        
        echo json_encode([
            'success' => true,
            'message' => 'Notification marked as read.',
            'unread_count' => $unreadCount,
            'redirect_url' => notification_target_url($notification, $userRole),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}

echo json_encode(['success' => false, 'error' => 'Invalid request.']);
?>
