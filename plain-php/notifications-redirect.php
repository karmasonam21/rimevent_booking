<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/notifications.php';

require_login();

$notificationId = (int) ($_GET['notification_id'] ?? 0);
$userId = current_user_id();
$userRole = current_user_role();
$target = 'notifications-page.php';

if ($notificationId > 0) {
    $notification = null;
    if (user_can_access_notification($pdo, $notificationId, $userId, $userRole)) {
        $stmt = $pdo->prepare(
            'SELECT id, title, message, type, related_booking_id, link_url, is_read, created_at
             FROM notifications
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $notificationId]);
        $notification = $stmt->fetch();
    }

    if ($notification) {
        mark_notification_as_read($pdo, $notificationId, $userId, $userRole);
        $target = notification_target_url($notification, $userRole);

        $separator = strpos($target, '?') !== false ? '&' : '?';
        $target .= $separator . 'unread_count=' . count_unread_notifications($pdo, $userId, $userRole);
    }
}

header('Location: ' . $target);
exit;
