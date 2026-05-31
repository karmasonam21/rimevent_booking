<?php

declare(strict_types=1);

function ensure_notifications_table(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            recipient_user_id INT NULL,
            recipient_role VARCHAR(64) NULL,
            title VARCHAR(180) NOT NULL,
            message TEXT NOT NULL,
            type VARCHAR(64) NULL,
            related_booking_id INT NULL,
            link_url VARCHAR(255) NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            is_completed TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_notifications_user_read (recipient_user_id, is_read),
            INDEX idx_notifications_role_read (recipient_role, is_read),
            INDEX idx_notifications_related_booking (related_booking_id),
            INDEX idx_notifications_completed (recipient_role, is_completed),
            INDEX idx_notifications_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $columns = [
        'type' => "ALTER TABLE notifications ADD COLUMN type VARCHAR(64) NULL AFTER message",
        'related_booking_id' => "ALTER TABLE notifications ADD COLUMN related_booking_id INT NULL AFTER type",
        'is_completed' => "ALTER TABLE notifications ADD COLUMN is_completed TINYINT(1) NOT NULL DEFAULT 0 AFTER is_read",
    ];

    foreach ($columns as $column => $alterSql) {
        $stmt = $pdo->query("SHOW COLUMNS FROM notifications LIKE " . $pdo->quote($column));
        if (!(bool) $stmt->fetch()) {
            $pdo->exec($alterSql);
        }
    }

    $indexStmt = $pdo->query("SHOW INDEX FROM notifications WHERE Key_name = 'idx_notifications_related_booking'");
    if (!$indexStmt->fetch()) {
        $pdo->exec("ALTER TABLE notifications ADD INDEX idx_notifications_related_booking (related_booking_id)");
    }
}

function infer_notification_type(string $title, string $message): string
{
    $text = strtolower($title . ' ' . $message);
    if (str_contains($text, 'reject') || str_contains($text, 'cancel')) {
        return 'rejected';
    }
    if (str_contains($text, 'payment') || str_contains($text, 'paid')) {
        return 'payment_confirmed';
    }
    if (str_contains($text, 'approve') || str_contains($text, 'confirmed')) {
        return 'approved';
    }
    if (str_contains($text, 'booking')) {
        return 'new_booking';
    }

    return 'general';
}

function infer_related_booking_id(?string $linkUrl, string $message): ?int
{
    $source = (string) $linkUrl . ' ' . $message;
    if (preg_match('/(?:highlight_booking|booking_id|id)=([0-9]+)/', $source, $matches)) {
        return (int) $matches[1];
    }
    if (preg_match('/booking\s*#\s*([0-9]+)/i', $source, $matches)) {
        return (int) $matches[1];
    }

    return null;
}

function notification_booking_requires_payment(PDO $pdo, int $bookingId): bool
{
    if ($bookingId <= 0) {
        return true;
    }

    $stmt = $pdo->prepare('SELECT COALESCE(total_price, 0) AS total_price FROM bookings WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $bookingId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return !$row || (float) ($row['total_price'] ?? 0) > 0;
}

function notification_is_payment_or_voucher_related(string $title, string $message, ?string $type = null, ?string $linkUrl = null): bool
{
    $text = strtolower($title . ' ' . $message . ' ' . (string) $type . ' ' . (string) $linkUrl);

    return str_contains($text, 'payment')
        || str_contains($text, 'paid')
        || str_contains($text, 'voucher')
        || str_contains($text, 'receipt')
        || str_contains($text, 'balance')
        || str_contains($text, 'refund');
}

function notification_payment_voucher_filter_sql(string $alias = 'n', string $bookingAlias = 'b'): string
{
    $textSql = "LOWER(CONCAT(COALESCE({$alias}.title, ''), ' ', COALESCE({$alias}.message, ''), ' ', COALESCE({$alias}.type, ''), ' ', COALESCE({$alias}.link_url, '')))";

    return "NOT (
        {$alias}.related_booking_id IS NOT NULL
        AND COALESCE({$bookingAlias}.total_price, 0) <= 0
        AND (
            {$textSql} LIKE '%payment%'
            OR {$textSql} LIKE '%paid%'
            OR {$textSql} LIKE '%voucher%'
            OR {$textSql} LIKE '%receipt%'
            OR {$textSql} LIKE '%balance%'
            OR {$textSql} LIKE '%refund%'
        )
    )";
}

function create_notification(
    PDO $pdo,
    ?int $recipientUserId,
    ?string $recipientRole,
    string $title,
    string $message,
    ?string $linkUrl = null,
    ?string $type = null,
    ?int $relatedBookingId = null
): void {
    ensure_notifications_table($pdo);

    $normalizedRole = $recipientRole !== null ? strtolower(trim($recipientRole)) : null;
    if ($normalizedRole === '') {
        $normalizedRole = null;
    }

    $notificationType = trim((string) ($type ?? ''));
    if ($notificationType === '') {
        $notificationType = infer_notification_type($title, $message);
    }

    $bookingId = $relatedBookingId ?? infer_related_booking_id($linkUrl, $message);

    if (
        $bookingId !== null
        && !notification_booking_requires_payment($pdo, (int) $bookingId)
        && notification_is_payment_or_voucher_related($title, $message, $notificationType, $linkUrl)
    ) {
        return;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO notifications (recipient_user_id, recipient_role, title, message, type, related_booking_id, link_url, is_read, is_completed, created_at)
         VALUES (:recipient_user_id, :recipient_role, :title, :message, :type, :related_booking_id, :link_url, 0, 0, NOW())'
    );
    $stmt->execute([
        ':recipient_user_id' => $recipientUserId,
        ':recipient_role' => $normalizedRole,
        ':title' => trim($title) !== '' ? trim($title) : 'Notification',
        ':message' => trim($message) !== '' ? trim($message) : 'You have a new update.',
        ':type' => $notificationType,
        ':related_booking_id' => $bookingId,
        ':link_url' => $linkUrl,
    ]);
}

function create_role_notifications(
    PDO $pdo,
    array $recipientRoles,
    string $title,
    string $message,
    ?string $linkUrl = null,
    ?string $type = null,
    ?int $relatedBookingId = null
): void {
    $uniqueRoles = [];
    foreach ($recipientRoles as $role) {
        $role = strtolower(trim((string) $role));
        if ($role !== '') {
            $uniqueRoles[$role] = true;
        }
    }

    foreach (array_keys($uniqueRoles) as $role) {
        create_notification($pdo, null, $role, $title, $message, $linkUrl, $type, $relatedBookingId);
    }
}

function fetch_user_notifications(PDO $pdo, ?int $userId, ?string $userRole, int $limit = 8, bool $unreadOnly = false): array
{
    ensure_notifications_table($pdo);

    $safeLimit = max(1, min(200, $limit));
    $normalizedRole = strtolower(trim((string) $userRole));
    $readFilter = $unreadOnly ? ' AND n.is_read = 0' : '';
    $paymentVoucherFilter = notification_payment_voucher_filter_sql('n', 'b');

    $stmt = $pdo->prepare(
        'SELECT n.id, n.title, n.message, n.type, n.related_booking_id, n.link_url, n.is_read, n.created_at
         FROM notifications n
         LEFT JOIN bookings b ON b.id = n.related_booking_id
         WHERE (
                (n.recipient_user_id IS NOT NULL AND n.recipient_user_id = :user_id)
                OR (:role <> "" AND n.recipient_role = :role)
         )' . $readFilter . '
           AND ' . $paymentVoucherFilter . '
         ORDER BY n.created_at DESC, n.id DESC
         LIMIT ' . $safeLimit
    );

    $stmt->bindValue(':user_id', (int) ($userId ?? 0), PDO::PARAM_INT);
    $stmt->bindValue(':role', $normalizedRole, PDO::PARAM_STR);
    $stmt->execute();

    return $stmt->fetchAll() ?: [];
}

function count_unread_notifications(PDO $pdo, ?int $userId, ?string $userRole): int
{
    ensure_notifications_table($pdo);

    $normalizedRole = strtolower(trim((string) $userRole));
    $paymentVoucherFilter = notification_payment_voucher_filter_sql('n', 'b');
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS unread_count
         FROM notifications n
         LEFT JOIN bookings b ON b.id = n.related_booking_id
         WHERE n.is_read = 0
           AND (
                (n.recipient_user_id IS NOT NULL AND n.recipient_user_id = :user_id)
                OR (:role <> "" AND n.recipient_role = :role)
           )'
           . ' AND ' . $paymentVoucherFilter
    );

    $stmt->bindValue(':user_id', (int) ($userId ?? 0), PDO::PARAM_INT);
    $stmt->bindValue(':role', $normalizedRole, PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch();

    return (int) ($row['unread_count'] ?? 0);
}

function user_can_access_notification(PDO $pdo, int $notificationId, ?int $userId, ?string $userRole): bool
{
    ensure_notifications_table($pdo);

    $paymentVoucherFilter = notification_payment_voucher_filter_sql('n', 'b');
    $stmt = $pdo->prepare(
        'SELECT n.id
         FROM notifications n
         LEFT JOIN bookings b ON b.id = n.related_booking_id
         WHERE n.id = :id
           AND (
                (n.recipient_user_id IS NOT NULL AND n.recipient_user_id = :user_id)
                OR (:role <> "" AND n.recipient_role = :role)
           )
           AND ' . $paymentVoucherFilter . '
         LIMIT 1'
    );
    $stmt->execute([
        ':id' => $notificationId,
        ':user_id' => (int) ($userId ?? 0),
        ':role' => strtolower(trim((string) $userRole)),
    ]);

    return (bool) $stmt->fetch();
}

function mark_notification_as_read(PDO $pdo, int $notificationId, ?int $userId, ?string $userRole): bool
{
    ensure_notifications_table($pdo);

    $stmt = $pdo->prepare(
        'UPDATE notifications
         SET is_read = 1
         WHERE id = :id
           AND (
                (recipient_user_id IS NOT NULL AND recipient_user_id = :user_id)
                OR (:role <> "" AND recipient_role = :role)
           )'
    );
    $stmt->execute([
        ':id' => $notificationId,
        ':user_id' => (int) ($userId ?? 0),
        ':role' => strtolower(trim((string) $userRole)),
    ]);

    return $stmt->rowCount() > 0 || user_can_access_notification($pdo, $notificationId, $userId, $userRole);
}

function mark_all_notifications_as_read(PDO $pdo, ?int $userId, ?string $userRole): void
{
    ensure_notifications_table($pdo);

    $normalizedRole = strtolower(trim((string) $userRole));
    $stmt = $pdo->prepare(
        'UPDATE notifications
         SET is_read = 1
         WHERE is_read = 0
           AND (
                (recipient_user_id IS NOT NULL AND recipient_user_id = :user_id)
                OR (:role <> "" AND recipient_role = :role)
           )'
    );

    $stmt->bindValue(':user_id', (int) ($userId ?? 0), PDO::PARAM_INT);
    $stmt->bindValue(':role', $normalizedRole, PDO::PARAM_STR);
    $stmt->execute();
}

function notification_target_url(array $notification, ?string $userRole): string
{
    $target = trim((string) ($notification['link_url'] ?? ''));
    $role = strtolower(trim((string) $userRole));
    $bookingId = (int) ($notification['related_booking_id'] ?? 0);

    if ($target === '') {
        if (in_array($role, ['admin', 'admin_state_manager'], true)) {
            $target = 'admin-manage-halls.php';
        } elseif ($role === 'accountant') {
            $target = 'payments.php';
        } elseif (in_array($role, ['guard', 'gured'], true)) {
            $target = 'guard-home.php';
        } else {
            $target = 'my-bookings.php';
        }
    }

    if ($bookingId > 0 && strpos($target, 'highlight_booking=') === false) {
        $separator = strpos($target, '?') !== false ? '&' : '?';
        $target .= $separator . 'highlight_booking=' . $bookingId;
    }

    return $target;
}

function notification_icon_class(?string $type): array
{
    $type = strtolower(trim((string) $type));
    if ($type === 'approved') {
        return ['bi-check-circle-fill', 'notif-icon-approved'];
    }
    if ($type === 'rejected') {
        return ['bi-x-circle-fill', 'notif-icon-rejected'];
    }
    if ($type === 'payment_confirmed') {
        return ['bi-credit-card-2-front-fill', 'notif-icon-payment'];
    }
    if ($type === 'new_booking') {
        return ['bi-calendar-plus-fill', 'notif-icon-booking'];
    }

    return ['bi-bell-fill', 'notif-icon-general'];
}

function format_notification_age(string $timestamp): string
{
    $createdTs = strtotime($timestamp);
    if ($createdTs === false) {
        return 'just now';
    }

    $diff = max(0, time() - $createdTs);
    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600) {
        $mins = (int) floor($diff / 60);
        return $mins . ' min' . ($mins === 1 ? '' : 's') . ' ago';
    }
    if ($diff < 86400) {
        $hours = (int) floor($diff / 3600);
        return $hours . ' hour' . ($hours === 1 ? '' : 's') . ' ago';
    }
    if ($diff < 604800) {
        $days = (int) floor($diff / 86400);
        return $days . ' day' . ($days === 1 ? '' : 's') . ' ago';
    }

    return date('M j, Y', $createdTs);
}
