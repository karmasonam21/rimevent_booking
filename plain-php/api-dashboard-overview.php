<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/status.php';

header('Content-Type: application/json');

require_login();

if (!in_array((string) current_user_role(), ['dashboard', 'admin', 'admin_state_manager', 'director'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Forbidden']);
    exit;
}

try {
    $bookingPendingSql = status_sql_in(BOOKING_STATUS_PENDING);
    $bookingClosedSql = status_sql_in(BOOKING_STATUS_CANCELLED_REJECTED);
    $bookingApprovedSql = status_sql_in(BOOKING_STATUS_APPROVED);

    $statsStmt = $pdo->query(
        "SELECT
            (SELECT COUNT(*) FROM halls) AS total_halls,
            (SELECT COUNT(*) FROM bookings) AS total_bookings,
            (SELECT COUNT(*) FROM bookings WHERE status IN ({$bookingPendingSql})) AS pending_bookings,
            (SELECT COUNT(*) FROM bookings WHERE status IN ({$bookingApprovedSql})) AS approved_bookings,
            (SELECT COUNT(*) FROM bookings WHERE status IN ('completed', 'finished')) AS finished_bookings,
            (SELECT COUNT(*) FROM bookings WHERE status IN ({$bookingClosedSql})) AS rejected_bookings,
            (SELECT COUNT(*) FROM users) AS total_users,
            (SELECT COALESCE(SUM(total_price), 0) FROM bookings WHERE status IN ({$bookingApprovedSql})) AS total_revenue"
    );
    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $utilRows = $pdo->query(
        "SELECT h.name AS hall_name, h.status AS hall_status, COUNT(b.id) AS cnt
         FROM halls h
         LEFT JOIN bookings b ON b.hall_id = h.id
         GROUP BY h.id, h.name, h.status
         ORDER BY cnt DESC, h.name ASC
         LIMIT 6"
    )->fetchAll(PDO::FETCH_ASSOC);

    $recentBookings = $pdo->query(
        "SELECT b.id, b.event_name, h.name AS hall_name, h.status AS hall_status, u.name AS user_name, u.role, b.event_date, b.total_price, b.status
         FROM bookings b
         JOIN halls h ON b.hall_id = h.id
         JOIN users u ON b.user_id = u.id
         ORDER BY b.created_at DESC, b.id DESC
         LIMIT 7"
    )->fetchAll(PDO::FETCH_ASSOC);

    $finishedPrograms = $pdo->query(
        "SELECT b.id, b.event_name, h.name AS hall_name, b.program_completed_at
         FROM bookings b
         JOIN halls h ON b.hall_id = h.id
         WHERE b.status IN ('completed', 'finished') AND b.program_completed_at IS NOT NULL
         ORDER BY b.program_completed_at DESC, b.id DESC
         LIMIT 5"
    )->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'stats' => [
            'total_halls' => (int) ($stats['total_halls'] ?? 0),
            'total_bookings' => (int) ($stats['total_bookings'] ?? 0),
            'pending_bookings' => (int) ($stats['pending_bookings'] ?? 0),
            'approved_bookings' => (int) ($stats['approved_bookings'] ?? 0),
            'rejected_bookings' => (int) ($stats['rejected_bookings'] ?? 0),
            'total_users' => (int) ($stats['total_users'] ?? 0),
            'total_revenue' => (float) ($stats['total_revenue'] ?? 0),
            'finished_bookings' => (int) ($stats['finished_bookings'] ?? 0),
        ],
        'utilization' => array_map(static function (array $row): array {
            return [
                'hall_name' => (string) ($row['hall_name'] ?? ''),
                'hall_status' => (string) ($row['hall_status'] ?? 'available'),
                'count' => (int) ($row['cnt'] ?? 0),
            ];
        }, $utilRows),
        'recent_bookings' => array_map(static function (array $row): array {
            return [
                'id' => (int) ($row['id'] ?? 0),
                'event_name' => (string) ($row['event_name'] ?? ''),
                'hall_name' => (string) ($row['hall_name'] ?? ''),
                'hall_status' => (string) ($row['hall_status'] ?? 'available'),
                'user_name' => (string) ($row['user_name'] ?? ''),
                'role' => (string) ($row['role'] ?? ''),
                'event_date' => (string) ($row['event_date'] ?? ''),
                'total_price' => (float) ($row['total_price'] ?? 0),
                'status' => (string) ($row['status'] ?? ''),
            ];
        }, $recentBookings),
        'finished_programs' => array_map(static function (array $row): array {
            return [
                'id' => (int) ($row['id'] ?? 0),
                'event_name' => (string) ($row['event_name'] ?? ''),
                'hall_name' => (string) ($row['hall_name'] ?? ''),
                'completed_at' => (string) ($row['program_completed_at'] ?? ''),
            ];
        }, $finishedPrograms),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to load dashboard data.']);
}
