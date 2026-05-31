<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

require_login();

$userId = current_user_id();
$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');
// Determine dashboard URL for this user (used in navbar)
$dashboardUrl = 'user-dashboard.php';
if (is_logged_in()) {
    $role = (string) current_user_role();
    $dashboardRoutes = [
        'student_staff_faculty' => 'user-dashboard.php',
        'student' => 'user-dashboard.php',
        'staff' => 'user-dashboard.php',
        'faculty' => 'user-dashboard.php',
        'accountant' => 'dashboard.php',
        'guard' => 'guard-dashboard.php',
        'gured' => 'guard-dashboard.php',
        'other' => 'user-dashboard.php',
        'others' => 'user-dashboard.php',
        'admin' => 'dashboard-index.php',
        'admin_state_manager' => 'dashboard-index.php',
        'director' => 'dashboard-index.php',
    ];
    $dashboardUrl = $dashboardRoutes[$role] ?? 'user-dashboard.php';
}

// fetch current user early so POST handling can use existing values
$userStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = :id LIMIT 1');
$userStmt->execute([':id' => $userId]);
$user = $userStmt->fetch();

$timeFilter = $_GET['filter'] ?? 'yearly';
if (!in_array($timeFilter, ['weekly', 'monthly', 'yearly'], true)) {
    $timeFilter = 'yearly';
}

$statusFilter = $_GET['status'] ?? 'all';
if (!in_array($statusFilter, ['all', 'cancelled'], true)) {
    $statusFilter = 'all';
}

$dateFrom = new DateTime();
$dateTo = new DateTime();

switch ($timeFilter) {
    case 'weekly':
        $dateFrom->modify('monday this week');
        $dateFrom->setTime(0, 0, 0);
        $dateTo->modify('sunday this week');
        $dateTo->setTime(23, 59, 59);
        break;
    case 'monthly':
        $dateFrom->setDate((int)$dateFrom->format('Y'), (int)$dateFrom->format('m'), 1);
        $dateFrom->setTime(0, 0, 0);
        $dateTo->setDate((int)$dateTo->format('Y'), (int)$dateTo->format('m'), (int)$dateTo->format('t'));
        $dateTo->setTime(23, 59, 59);
        break;
    case 'yearly':
    default:
        $dateFrom->setDate((int)$dateFrom->format('Y'), 1, 1);
        $dateFrom->setTime(0, 0, 0);
        $dateTo->setDate((int)$dateTo->format('Y'), 12, 31);
        $dateTo->setTime(23, 59, 59);
        break;
}

$dateFromStr = $dateFrom->format('Y-m-d');
$dateToStr = $dateTo->format('Y-m-d');
$displayFrom = $dateFrom->format('d/m/Y');
$displayTo = $dateTo->format('d/m/Y');

$canViewAll = is_logged_in() && in_array((string) current_user_role(), ['admin', 'admin_state_manager', 'accountant'], true);

// Build query

$query = "SELECT r.id, r.booking_id, r.hall_name, COALESCE(h.status, 'unknown') AS hall_status, r.booking_date, r.booking_time, r.payment_status, r.booking_status, r.created_at, COALESCE(b.total_price, 0) AS total_price
          FROM reports r
          LEFT JOIN bookings b ON r.booking_id = b.id
          LEFT JOIN halls h ON b.hall_id = h.id
          WHERE r.booking_date BETWEEN :date_from AND :date_to";

$params = [':date_from' => $dateFromStr, ':date_to' => $dateToStr];

if (!$canViewAll) {
    $query .= " AND r.user_id = :user_id";
    $params[':user_id'] = $userId;
}

if ($statusFilter === 'cancelled') {
    $query .= " AND LOWER(r.booking_status) IN ('cancelled', 'canceled', 'rejected', 'refunded')";
}

$query .= " ORDER BY b.created_at DESC, b.id DESC";

$bookingsStmt = $pdo->prepare($query);
$bookingsStmt->execute($params);
$bookings = $bookingsStmt->fetchAll() ?: [];

// Stats
$statsQuery = "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN LOWER(booking_status) IN ('cancelled', 'canceled', 'rejected', 'refunded') THEN 1 ELSE 0 END) AS cancelled,
                SUM(CASE WHEN LOWER(booking_status) = 'pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN LOWER(booking_status) IN ('approved', 'confirmed', 'paid', 'payment_confirmed') THEN 1 ELSE 0 END) AS approved
              FROM reports
              WHERE booking_date BETWEEN :date_from AND :date_to";

if (!$canViewAll) {
    $statsQuery .= " AND user_id = :user_id";
}

$statsStmt = $pdo->prepare($statsQuery);
$statsParams = [':date_from' => $dateFromStr, ':date_to' => $dateToStr];
if (!$canViewAll) {
    $statsParams[':user_id'] = $userId;
}
$statsStmt->execute($statsParams);
$stats = $statsStmt->fetch();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Report | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.min.css">
    <?php if (is_logged_in() && (string) current_user_role() === 'accountant'): ?>
        <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <?php endif; ?>
    <link rel="stylesheet" href="navbar.css">
    <style>
        body { font-family: "Times New Roman", Times, serif; background: #f3f4f6; margin: 0; color: #111827; min-height: 100vh; }
        .page-wrap { padding: 7.2rem 0 0; }
        .report-container { width: 100%; max-width: none; margin: 0; background: #fff; border-radius: 0; padding: 2rem; min-height: calc(100vh - 7.2rem); box-shadow: none; }
        .report-header { display: flex; justify-content: space-between; align-items: start; margin-bottom: 2rem; gap: 1rem; flex-wrap: wrap; }
        .report-title-group h1 { margin: 0 0 0.5rem; font-size: 1.8rem; color: #111827; }
        .report-title-group p { margin: 0; color: #6b7280; font-size: 0.9rem; }
        .report-actions { display: flex; gap: 0.75rem; }
        .report-btn { background: #58b947; color: #fff; border: 0; padding: 0.6rem 1.2rem; border-radius: 6px; font-size: 0.85rem; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; }
        .report-btn:hover { background: #51963f; color: #fff; }
        .report-btn.print { background: #6b7280; }
        .report-btn.print:hover { background: #4b5563; }
        .report-filters { display: flex; gap: 1.5rem; align-items: center; margin-bottom: 2rem; flex-wrap: wrap; }
        .filter-group { display: flex; gap: 0.5rem; }
        .filter-btn { background: #e5e7eb; border: 0; padding: 0.5rem 1rem; border-radius: 6px; font-size: 0.85rem; cursor: pointer; color: #374151; transition: all 0.2s; }
        .filter-btn.active { background: #58b947; color: #fff; }
        .filter-btn:hover { background: #d1d5db; }
        .filter-btn.active:hover { background: #51963f; }
        .stats-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 2rem; }
        .stat-card { background: #fff; border: 1px solid #e5e7eb; border-left: 4px solid #58b947; border-radius: 12px; padding: 1.5rem; }
        .stat-label { text-transform: uppercase; color: #6b7280; font-size: 0.72rem; letter-spacing: 0.06em; margin-bottom: 0.5rem; }
        .stat-value { font-size: 2rem; font-weight: 600; color: #111827; margin: 0; }
        .bookings-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(350px, 1fr)); gap: 1.5rem; }
        .booking-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 1.5rem; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05); transition: all 0.2s; }
        .booking-card:hover { box-shadow: 0 8px 20px rgba(15, 23, 42, 0.1); }
        .booking-card-hall { font-size: 1.1rem; font-weight: 600; color: #111827; margin-bottom: 0.5rem; }
        .booking-card-info { display: flex; flex-direction: column; gap: 0.75rem; margin-bottom: 1rem; font-size: 0.9rem; }
        .booking-card-info-item { display: flex; justify-content: space-between; align-items: center; }
        .booking-card-info-label { color: #6b7280; font-size: 0.85rem; }
        .booking-card-info-value { color: #111827; font-weight: 500; }
        .status-badge { display: inline-block; padding: 0.3rem 0.75rem; border-radius: 4px; font-size: 0.75rem; font-weight: 600; text-transform: uppercase; }
        .status-cancelled { background: #fee2e2; color: #991b1b; }
        .status-pending { background: #fef9c3; color: #854d0e; }
        .status-approved { background: #dcfce7; color: #166534; }
        .status-paid { background: #dbeafe; color: #1d4ed8; }
        .status-refunded { background: #fee2e2; color: #991b1b; }
        .status-none { background: #e5e7eb; color: #475569; }
        .status-hall-available { background: #dcfce7; color: #166534; }
        .status-hall-unavailable { background: #fee2e2; color: #991b1b; }
        .status-hall-unknown { background: #e2e8f0; color: #374151; }
        .report-table { background: #ffffff; border-radius: 16px; overflow: hidden; }
        .report-table th { background: #f8fafc; text-transform: uppercase; letter-spacing: 0.08em; font-size: 0.72rem; color: #64748b; }
        .report-table td { vertical-align: middle; }
        .empty-state { text-align: center; padding: 3rem 1rem; color: #6b7280; }
        .dropdown-menu { z-index: 1000 !important; }
        @media print {
            .report-actions, .report-filters, .stats-row { display: none; }
            .report-title-group p { display: none; }
            nav, .navbar, .rim-navbar { display: none !important; }
            .page-wrap { padding: 0 !important; }
            body { background: #fff; }
            .report-container { box-shadow: none; padding: 0; }
        }
    </style>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php $activePage = 'report'; ?>
    <?php if (is_logged_in() && (string) current_user_role() === 'guard'): ?>
        <?php require __DIR__ . '/guard-navbar.php'; ?>
    <?php elseif (is_logged_in() && (string) current_user_role() === 'accountant'): ?>
        <?php require __DIR__ . '/accountant-navbar.php'; ?>
    <?php else: ?>
        <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
            <div class="container">
                <a class="navbar-brand d-flex align-items-center gap-2" href="home.php">
                    <span class="rim-logo-mark"></span>
                    <span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span>
                </a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="mainNavbar">
                    <?php if (is_logged_in() && in_array((string) current_user_role(), ['admin', 'admin_state_manager'], true)): ?>
                        <?php require __DIR__ . '/admin-navbar-links.php'; ?>
                    <?php elseif (is_logged_in() && in_array((string) current_user_role(), ['student_staff_faculty', 'student', 'staff', 'faculty'], true)): ?>
                        <?php require __DIR__ . '/student-navbar-links.php'; ?>
                    <?php else: ?>
                        <?php // Use shared public navbar to ensure consistent items (including notifications) for other roles and guests ?>
                        <?php require __DIR__ . '/public-navbar-links.php'; ?>
                    <?php endif; ?>
                </div>
            </div>
        </nav>
    <?php endif; ?>

    <div class="page-wrap">
        <div class="report-container">
            <div class="report-header">
                <div class="report-title-group">
                    <h1>Booking Report</h1>
                    <p>
                        <?php echo $canViewAll
                            ? 'All users'
                            : htmlspecialchars(($user['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                    </p>
                    <p style="font-size: 0.85rem; margin-top: 0.5rem;">Showing <?php echo htmlspecialchars($displayFrom, ENT_QUOTES, 'UTF-8'); ?> to <?php echo htmlspecialchars($displayTo, ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
                <div class="report-actions">
                    <button class="report-btn" onclick="downloadCSV()">
                        <i class="bi bi-download"></i>Download CSV
                    </button>
                    <button class="report-btn print" onclick="window.print()">
                        <i class="bi bi-printer"></i>Print Report
                    </button>
                </div>
            </div>

            <div class="report-filters">
                <div class="filter-group">
                    <a href="?filter=weekly&status=<?php echo htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8'); ?>" class="filter-btn <?php echo $timeFilter === 'weekly' ? 'active' : ''; ?>">Weekly</a>
                    <a href="?filter=monthly&status=<?php echo htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8'); ?>" class="filter-btn <?php echo $timeFilter === 'monthly' ? 'active' : ''; ?>">Monthly</a>
                    <a href="?filter=yearly&status=<?php echo htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8'); ?>" class="filter-btn <?php echo $timeFilter === 'yearly' ? 'active' : ''; ?>">Yearly</a>
                </div>
                <div class="filter-group">
                    <a href="?filter=<?php echo htmlspecialchars($timeFilter, ENT_QUOTES, 'UTF-8'); ?>&status=all" class="filter-btn <?php echo $statusFilter === 'all' ? 'active' : ''; ?>">All Statuses</a>
                    <a href="?filter=<?php echo htmlspecialchars($timeFilter, ENT_QUOTES, 'UTF-8'); ?>&status=cancelled" class="filter-btn <?php echo $statusFilter === 'cancelled' ? 'active' : ''; ?>">Cancelled Only</a>
                </div>
            </div>

            <div class="stats-row">
                <div class="stat-card">
                    <div class="stat-label">Total Bookings</div>
                    <p class="stat-value"><?php echo (int)($stats['total'] ?? 0); ?></p>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Cancelled</div>
                    <p class="stat-value" style="color: #991b1b;"><?php echo (int)($stats['cancelled'] ?? 0); ?></p>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Pending</div>
                    <p class="stat-value" style="color: #854d0e;"><?php echo (int)($stats['pending'] ?? 0); ?></p>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Approved / Paid</div>
                    <p class="stat-value" style="color: #166534;"><?php echo (int)($stats['approved'] ?? 0); ?></p>
                </div>
            </div>

            <?php if (!empty($bookings)): ?>
                <div class="table-responsive">
                    <table class="table report-table align-middle">
                        <thead>
                            <tr>
                                <th>Report ID</th>
                                <th>Booking ID</th>
                                <th>Hall Name</th>
                                <th>Hall Status</th>
                                <th>Booking Date</th>
                                <th>Booking Time</th>
                                <th>Payment Status</th>
                                <th>Booking Status</th>
                                <th>Created Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bookings as $booking):
                                $paymentStatusRaw = strtolower(trim((string) ($booking['payment_status'] ?? '')));
                                $bookingStatusRaw = strtolower((string) ($booking['booking_status'] ?? ''));
                                $bookingAmount = (float) ($booking['total_price'] ?? 0);
                                if ($bookingAmount <= 0 || in_array($bookingStatusRaw, ['pending', 'pending_admin_review', 'pending_admin_approval'], true) || $paymentStatusRaw === '-' || $paymentStatusRaw === '' || $paymentStatusRaw === 'awaiting admin review') {
                                    $paymentClass = '';
                                    $paymentLabel = '';
                                } elseif (in_array($paymentStatusRaw, ['payment approved', 'payment successful', 'payment verified by accountant', 'paid', 'confirmed', 'payment_confirmed'], true)) {
                                    $paymentClass = 'status-paid';
                                    $paymentLabel = 'PAYMENT SUCCESSFUL';
                                } elseif (in_array($paymentStatusRaw, ['pending payment', 'payment pending'], true)) {
                                    $paymentClass = 'status-pending';
                                    $paymentLabel = 'PENDING PAYMENT';
                                } elseif ($paymentStatusRaw === 'payment submitted') {
                                    $paymentClass = 'status-pending';
                                    $paymentLabel = 'PAYMENT UNDER VERIFICATION';
                                } elseif (in_array($paymentStatusRaw, ['refunded', 'cancelled'], true)) {
                                    $paymentClass = 'status-refunded';
                                    $paymentLabel = ucwords(str_replace(['_', '-'], ' ', $paymentStatusRaw));
                                } else {
                                    $paymentClass = 'status-pending';
                                    $paymentLabel = ucwords(str_replace(['_', '-'], ' ', (string) $booking['payment_status']));
                                }
                                $bookingClass = 'status-' . (in_array($bookingStatusRaw, ['approved'], true)
                                    ? 'approved'
                                    : (in_array($bookingStatusRaw, ['cancelled', 'canceled', 'rejected', 'refunded'], true) ? 'cancelled' : 'pending'));
                                $bookingDate = !empty($booking['booking_date']) ? date('d/m/Y', strtotime((string) $booking['booking_date'])) : '';
                                $createdDate = !empty($booking['created_at']) ? date('d/m/Y H:i', strtotime((string) $booking['created_at'])) : '';
                            ?>
                                <tr>
                                    <td>#<?php echo (int) ($booking['id'] ?? 0); ?></td>
                                    <td>#<?php echo (int) ($booking['booking_id'] ?? 0); ?></td>
                                    <td><?php echo htmlspecialchars($booking['hall_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                                    <?php
                                        $hallStatusRaw = strtolower((string) ($booking['hall_status'] ?? 'unknown'));
                                        $hallStatusClass = $hallStatusRaw === 'available'
                                            ? 'status-hall-available'
                                            : ($hallStatusRaw === 'unavailable' ? 'status-hall-unavailable' : 'status-hall-unknown');
                                        $hallStatusLabel = $hallStatusRaw === 'available' ? 'Available' : ($hallStatusRaw === 'unavailable' ? 'Not Available' : 'Unknown');
                                    ?>
                                    <td>
                                        <span class="status-badge <?php echo htmlspecialchars($hallStatusClass, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($hallStatusLabel, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($bookingDate, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($booking['booking_time'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <?php if ($paymentLabel !== ''): ?>
                                            <span class="status-badge <?php echo htmlspecialchars($paymentClass, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo htmlspecialchars($paymentLabel, ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="status-badge <?php echo htmlspecialchars($bookingClass, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars(($bookingStatusRaw === 'pending_payment' && $bookingAmount <= 0)
                                                ? 'Pending Admin Approval'
                                                : ucwords(str_replace('_', ' ', (string) ($booking['booking_status'] ?? ''))), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($createdDate, ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <p><i class="bi bi-inbox" style="font-size: 2rem; display: block; margin-bottom: 0.5rem;"></i>No bookings found for this period.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
    <script>
        function downloadCSV() {
            const headers = ['Report ID', 'Booking ID', 'Hall Name', 'Hall Status', 'Booking Date', 'Booking Time', 'Payment Status', 'Booking Status', 'Created Date'];
            const bookingsData = <?php echo json_encode(array_map(function($b) {
                $hallStatus = strtolower((string) ($b['hall_status'] ?? 'unknown'));
                $hallStatusLabel = $hallStatus === 'available' ? 'Available' : ($hallStatus === 'unavailable' ? 'Not Available' : 'Unknown');
                return [
                    $b['id'] ?? '',
                    $b['booking_id'] ?? '',
                    $b['hall_name'] ?? '',
                    $hallStatusLabel,
                    $b['booking_date'] ?? '',
                    $b['booking_time'] ?? '',
                    ucwords(str_replace('_', ' ', $b['payment_status'] ?? '')),
                    ucwords(str_replace('_', ' ', $b['booking_status'] ?? '')),
                    $b['created_at'] ?? ''
                ];
            }, $bookings)); ?>;
            
            let csv = headers.map(h => '"' + h + '"').join(',') + '\n';
            bookingsData.forEach(row => {
                csv += row.map(cell => '"' + String(cell).replace(/"/g, '""') + '"').join(',') + '\n';
            });
            
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);
            link.setAttribute('href', url);
            link.setAttribute('download', 'booking-report.csv');
            link.click();
        }
    </script>
</body>
</html>
