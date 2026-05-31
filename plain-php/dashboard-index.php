<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/status.php';

require_login();

// Allow dashboard role and admin-style roles to view this dashboard page
if (!in_array((string) current_user_role(), ['dashboard', 'admin', 'admin_state_manager', 'director'], true)) {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$activeDashboardTab = 'overview';
$isDirectorDashboard = (string) current_user_role() === 'director';

$dashboardStats = [
    'registered_users' => 0,
    'bookings_made' => 0,
    'cancelled_bookings' => 0,
    'pending_bookings' => 0,
];
$dashboardBookings = [];
$bookingPendingSql = status_sql_in(BOOKING_STATUS_PENDING);
$bookingCancelledSql = status_sql_in(['cancelled', 'canceled']);
$bookingApprovedSql = status_sql_in(BOOKING_STATUS_APPROVED);
$bookingCancelledRejectedSql = status_sql_in(BOOKING_STATUS_CANCELLED_REJECTED);

$dashboardStatsStmt = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM users) AS registered_users,
        (SELECT COUNT(*) FROM bookings) AS bookings_made,
        (SELECT COUNT(*) FROM bookings WHERE status IN ({$bookingCancelledSql})) AS cancelled_bookings,
        (SELECT COUNT(*) FROM bookings WHERE status IN ({$bookingPendingSql})) AS pending_bookings"
);
$row = $dashboardStatsStmt->fetch();
if ($row) {
    $dashboardStats = [
        'registered_users'   => (int) ($row['registered_users'] ?? 0),
        'bookings_made'      => (int) ($row['bookings_made'] ?? 0),
        'cancelled_bookings' => (int) ($row['cancelled_bookings'] ?? 0),
        'pending_bookings'   => (int) ($row['pending_bookings'] ?? 0),
    ];
}

$dashboardBookings = $pdo->query(
    "SELECT b.id, b.event_date, COALESCE(b.end_date, b.event_date) AS end_date, b.event_time, b.status, b.total_price, b.created_at,
            u.name AS user_name, h.name AS hall_name
     FROM bookings b
     JOIN users u ON b.user_id = u.id
     JOIN halls  h ON b.hall_id  = h.id
     WHERE b.event_date >= CURDATE() AND b.event_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
     ORDER BY b.created_at DESC, b.id DESC
     LIMIT 50"
)->fetchAll();
// Additional stats for dashboard visuals
$revenueRow = $pdo->query("SELECT COALESCE(SUM(total_price),0) AS total_revenue FROM bookings WHERE status IN ({$bookingApprovedSql})")->fetch();
$dashboardStats['total_revenue'] = (float) ($revenueRow['total_revenue'] ?? 0);

// Additional simple metrics used for the six-card layout
$totalHallsRow = $pdo->query("SELECT COUNT(*) AS total_halls FROM halls")->fetch();
$totalHalls = (int) ($totalHallsRow['total_halls'] ?? 0);
$approvedRow = $pdo->query("SELECT COUNT(*) AS approved_count FROM bookings WHERE status IN ({$bookingApprovedSql})")->fetch();
$approvedCount = (int) ($approvedRow['approved_count'] ?? 0);
$totalBookingsCount = (int) ($dashboardStats['bookings_made'] ?? 0);
$pendingCount = (int) ($dashboardStats['pending_bookings'] ?? 0);
$totalUsersCount = (int) ($dashboardStats['registered_users'] ?? 0);

$rejectedRow = $pdo->query("SELECT COUNT(*) AS cnt FROM bookings WHERE status IN ({$bookingCancelledRejectedSql})")->fetch();
$rejectedCount = (int) ($rejectedRow['cnt'] ?? 0);

$utilStmt = $pdo->query(
    "SELECT h.name AS hall_name, h.status AS hall_status, COUNT(*) AS cnt FROM bookings b JOIN halls h ON b.hall_id = h.id GROUP BY b.hall_id, h.name, h.status ORDER BY cnt DESC LIMIT 6"
);
$utilRows = $utilStmt->fetchAll();

$recentBookings = $pdo->query(
    "SELECT b.event_name, h.name AS hall_name, h.status AS hall_status, u.name AS user_name, u.role, b.event_date, b.total_price, b.status
     FROM bookings b
     JOIN halls h ON b.hall_id = h.id
     JOIN users u ON b.user_id = u.id
     WHERE b.event_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
     ORDER BY b.created_at DESC, b.id DESC
     LIMIT 7"
)->fetchAll();

$finishedPrograms = $pdo->query(
    "SELECT b.id, b.event_name, h.name AS hall_name, b.program_completed_at
     FROM bookings b
     JOIN halls h ON b.hall_id = h.id
     WHERE b.status IN ('completed', 'finished') AND b.program_completed_at IS NOT NULL
     ORDER BY b.program_completed_at DESC, b.id DESC
     LIMIT 5"
)->fetchAll();

$finishedProgramsCount = (int) ($pdo->query("SELECT COUNT(*) AS cnt FROM bookings WHERE status IN ('completed', 'finished')")->fetchColumn() ?: 0);

// Use the shared hero image for dashboard visual treatment.
$heroPath = __DIR__ . '/images/hero.jpg';
$heroImage = file_exists($heroPath) ? 'images/hero.jpg' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Overview | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="admin-ui.css">
    <link href="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js" rel="stylesheet">
    <style>
        body { margin: 0; font-family: "Times New Roman", Times, serif; background: #f3f4f6; color: #111827; }
        .rim-navbar { background: rgba(0, 0, 0, 0.55); border-bottom: 1px solid rgba(255, 255, 255, 0.12); backdrop-filter: blur(3px); }
        .rim-logo-mark { width: 44px; height: 28px; display: inline-block; background-image: url('images/logo.png'); background-size: contain; background-position: center; background-repeat: no-repeat; }
        .rim-brand-text { font-size: 0.8rem; letter-spacing: 0.09em; text-transform: uppercase; line-height: 1; color: #ffffff; }
        .rim-navbar .navbar-brand, .rim-navbar .nav-link { color: #ffffff; font-weight: normal; }
        .rim-navbar .nav-link.active,
        .rim-navbar .nav-link:hover,
        .rim-navbar .nav-link:focus { color: #58b947; }
        .page-wrap { padding: 7rem 1.5rem 2rem; min-height: 100vh; }
        .panel { background: transparent; border: 0; padding: 0; }
        .welcome-section { margin-bottom: 1.75rem; }
        .welcome-section h1 { font-size: 1.8rem !important; font-weight: 400; color: #111827; margin-bottom: 0.35rem !important; }
        .welcome-heading { font-size: 1.8rem; font-weight: 400; color: #111827; margin-bottom: 0.35rem; }
        .welcome-subtext { font-size: 0.95rem; color: #6b7280; margin-bottom: 0; }
        .stat-card { background: #ffffff; border:1px solid #e5e7eb; border-radius:12px; padding:1.1rem; min-height: 132px; height:100%; color: #111827; box-shadow: 0 6px 18px rgba(15,23,42,0.08); display: flex; flex-direction: column; align-items: center; justify-content: center; }
        .stat-label { color:#6b7280; text-transform:uppercase; letter-spacing:0.06em; font-size:0.72rem; margin-top:0.5rem; }
        .stat-value { margin:0; font-size:1.6rem; font-weight:600; color:#111827; line-height: 1.2; }
        .stat-value .currency { color:#16a34a; font-weight:800; }
        .booking-table { font-size: 0.9rem; color: #1f2a3a; }
        .booking-table th { background: transparent; font-weight: 600; color: #1f2a3a; }
        .status-badge { font-size: 0.85rem; padding: 0.35rem 0.7rem; border-radius: 12px; }
        .status-hall-available { background: #dcfce7; color: #166534; }
        .status-hall-unavailable { background: #fee2e2; color: #991b1b; }
        .stats-panel { background: #ffffff; border:1px solid #e5e7eb; border-radius: 12px; padding: 1rem; min-height: 360px; display: flex; flex-direction: column; box-shadow: 0 6px 18px rgba(15,23,42,0.08); }
        .stats-panel h3 { color: #0b1220; margin-bottom: 0.9rem; font-size: 1.15rem; display: flex; align-items: center; gap: 0.65rem; flex-shrink: 0; }
        .stats-panel h3 i { color: #58b947; font-size: 1.15rem; }
        .util-row { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:12px; }
        .util-name { color:#1f2a3a; font-weight: 600; min-width: 140px; }
        .util-bar { flex: 1; height: 12px; background: #e5e7eb; border-radius: 999px; overflow: hidden; margin: 0 0.9rem; }
        .util-bar-fill { height: 100%; background: linear-gradient(90deg, #58b947, #3f9633); border-radius: 999px; }
        .util-count { min-width:36px; text-align:right; color:#6b7280; font-size:0.95rem; }
        .chart-legend { display: flex; align-items: center; gap: 1.4rem; flex-wrap: wrap; margin-bottom: 1.1rem; }
        .chart-legend span { display: inline-flex; align-items: center; gap: 0.55rem; color: #4b5563; font-size: 0.95rem; }
        .legend-key { width: 12px; height: 12px; border-radius: 4px; display: inline-block; }
        .legend-approved { background: #58b947; }
        .legend-rejected { background: #ef4444; }
        .recent-bookings-card { background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 1rem; box-shadow: 0 6px 18px rgba(15,23,42,0.08); }
        .recent-bookings-card h3 { color: #0b1220; font-size: 1.15rem; margin-bottom: 1.15rem; display: flex; align-items: center; justify-content: space-between; }
        .recent-bookings-card h3 .header-row { display: flex; align-items: center; gap: 0.65rem; }
        .recent-bookings-card table { width: 100%; border-collapse: collapse; }
        .recent-bookings-card thead th { text-align: left; font-size: 0.8rem; letter-spacing: 0.12em; text-transform: uppercase; color: #6b7280; padding: 0.8rem 0.75rem 0.45rem; }
        .recent-bookings-card tbody tr { border-top: 1px solid #e5e7eb; }
        .recent-bookings-card tbody tr:first-child { border-top: none; }
        .recent-bookings-card td { padding: 0.95rem 0.75rem; color: #1f2a3a; font-size: 0.95rem; vertical-align: middle; line-height: 1.4; }
        .recent-bookings-card td .status-badge { display: inline-flex; align-items: center; justify-content: center; text-transform: uppercase; letter-spacing: 0.08em; font-weight: 700; padding: 0.45rem 0.95rem; border-radius: 999px; color: #fff; min-width: 96px; font-size: 0.78rem; }
        .recent-bookings-card td .status-pending { background: #fbbf24; color: #111827; }
        .recent-bookings-card td .status-rejected { background: #dc2626; color: #fff; }
        .recent-bookings-card td .status-approved { background: #16a34a; }
        .recent-bookings-card td .status-rejected { background: #dc2626; }
        .recent-bookings-card a.view-all { color: #166534; text-decoration: none; border: 1px solid #bbf7d0; padding: 0.55rem 0.95rem; border-radius: 8px; font-size: 0.85rem; }
        .recent-bookings-card a.view-all:hover { background: #f0fdf4; }
        @media (max-width: 768px) {
            .page-wrap { padding: 6.5rem 0.75rem 1.5rem; }
            .recent-bookings-card h3 { align-items: flex-start; flex-direction: column; }
        }
    </style>
    <link rel="stylesheet" href="navbar.css">
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php"><span class="rim-logo-mark"></span><span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span></a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#dashboardNavbar" aria-controls="dashboardNavbar" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
            <div class="collapse navbar-collapse" id="dashboardNavbar">
                <?php $activePage = 'dashboard'; require __DIR__ . '/admin-navbar-links.php'; ?>
            </div>
        </div>
    </nav>

    <main class="page-wrap">
        <div class="container">

            <div class="welcome-section">
                <div class="col-12">
                    <h1 style="font-size:2rem; margin-bottom:0.25rem;">Welcome, <?php echo htmlspecialchars(current_user_display_name(), ENT_QUOTES, 'UTF-8'); ?> 👋</h1>
                    <p class="welcome-subtext">Manage users, halls and system reports from this admin console.</p>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-12 col-sm-6 col-lg-3">
                    <div class="stat-card text-center">
                        <div style="font-size:1.25rem; opacity:0.9;"><i class="bi bi-building"></i></div>
                        <p class="stat-value" data-stat="total_halls"><?php echo number_format($totalHalls); ?></p>
                        <p class="stat-label">Total Halls</p>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-lg-3">
                    <div class="stat-card text-center">
                        <div style="font-size:1.25rem; opacity:0.9;"><i class="bi bi-journal-bookmark"></i></div>
                        <p class="stat-value" data-stat="total_bookings"><?php echo number_format($totalBookingsCount); ?></p>
                        <p class="stat-label">Total Bookings</p>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-lg-3">
                    <div class="stat-card text-center">
                        <div style="font-size:1.25rem; opacity:0.9;"><i class="bi bi-hourglass-split"></i></div>
                        <p class="stat-value" data-stat="pending_bookings"><?php echo number_format($pendingCount); ?></p>
                        <p class="stat-label">Pending Approval</p>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-lg-3">
                    <div class="stat-card text-center">
                        <div style="font-size:1.25rem; opacity:0.9;"><i class="bi bi-check2-circle"></i></div>
                        <p class="stat-value" data-stat="approved_bookings"><?php echo number_format($approvedCount); ?></p>
                        <p class="stat-label">Approved</p>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-lg-3">
                    <div class="stat-card text-center">
                        <div style="font-size:1.25rem; opacity:0.9;"><i class="bi bi-flag-fill"></i></div>
                        <p class="stat-value" data-stat="finished_bookings"><?php echo number_format($finishedProgramsCount); ?></p>
                        <p class="stat-label">Completed Programs</p>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-lg-3">
                    <div class="stat-card text-center">
                        <div style="font-size:1.25rem; opacity:0.9;"><i class="bi bi-people-fill"></i></div>
                        <p class="stat-value" data-stat="total_users"><?php echo number_format($totalUsersCount); ?></p>
                        <p class="stat-label">Total Users</p>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-lg-3">
                    <div class="stat-card text-center">
                        <div style="font-size:1.25rem; opacity:0.9;"><i class="bi bi-currency-exchange"></i></div>
                        <p class="stat-value" data-stat="total_revenue">Nu <?php echo number_format((float)$dashboardStats['total_revenue'],2); ?></p>
                        <p class="stat-label">Total Revenue</p>
                    </div>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-lg-7">
                    <div class="stats-panel">
                        <h3>Hall Utilization</h3>
                        <div id="hallUtilizationList" style="flex: 1; display: flex; flex-direction: column; justify-content: flex-start;">
                            <?php if (!empty($utilRows)): ?>
                                <?php $max = max(array_column($utilRows, 'cnt')) ?: 1; ?>
                                <?php foreach ($utilRows as $u): ?>
                                    <div class="util-row">
                                        <div class="util-name">
                                            <?php echo htmlspecialchars((string)$u['hall_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            <?php
                                                $hallStatusRaw = strtolower((string) ($u['hall_status'] ?? 'available'));
                                                $hallBadgeClass = $hallStatusRaw === 'available' ? 'status-hall-available' : 'status-hall-unavailable';
                                                $hallBadgeLabel = $hallStatusRaw === 'available' ? 'Available' : 'Not Available';
                                            ?>
                                            <span class="status-badge <?php echo $hallBadgeClass; ?>" style="margin-left: 0.5rem;">
                                                <?php echo $hallBadgeLabel; ?>
                                            </span>
                                        </div>
                                        <div class="util-bar" role="img" aria-label="utilization bar">
                                            <div class="util-bar-fill" style="width:<?php echo round(((int)$u['cnt']/$max)*100); ?>%"></div>
                                        </div>
                                        <div class="util-count"><?php echo (int)$u['cnt']; ?></div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p style="color:#9aa9c7">No utilization data available.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="stats-panel">
                        <h3><i class="bi bi-pie-chart-fill"></i>Booking Status</h3>
                        <div class="chart-legend">
                            <span><span class="legend-key legend-approved"></span>Approved</span>
                            <span><span class="legend-key legend-rejected"></span>Rejected</span>
                        </div>
                        <div style="flex: 1; display: flex; align-items: center; justify-content: center; position: relative; width: 100%;">
                            <canvas id="statusDonut" style="max-width: 100%; max-height: 100%;"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-3 mt-4">
                <div class="col-12">
                    <div class="recent-bookings-card">
                        <h3>
                            <span class="header-row"><i class="bi bi-clock-history"></i>Recent Bookings</span>
                            <?php if (!$isDirectorDashboard): ?>
                                <a class="view-all" href="admin-manage-halls.php">View All →</a>
                            <?php endif; ?>
                        </h3>
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Event</th>
                                        <th>Hall</th>
                                        <th>Booked By</th>
                                        <th>Date</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody id="recentBookingsBody">
                                    <?php if (!empty($recentBookings)): ?>
                                        <?php foreach ($recentBookings as $booking): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars((string)$booking['event_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td>
                                                    <?php echo htmlspecialchars((string)$booking['hall_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                    <?php
                                                        $hallStatusRaw = strtolower((string) ($booking['hall_status'] ?? 'available'));
                                                        $hallBadgeClass = $hallStatusRaw === 'available' ? 'status-hall-available' : 'status-hall-unavailable';
                                                        $hallBadgeLabel = $hallStatusRaw === 'available' ? 'Available' : 'Not Available';
                                                    ?>
                                                    <span class="status-badge <?php echo $hallBadgeClass; ?>" style="margin-left: 0.45rem;">
                                                        <?php echo $hallBadgeLabel; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php echo htmlspecialchars((string)$booking['user_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                    <span style="font-size: 0.8rem; color: #8291ac;">(<?php echo htmlspecialchars((string)$booking['role'], ENT_QUOTES, 'UTF-8'); ?>)</span>
                                                </td>
                                                <td><?php echo htmlspecialchars(date('d M Y', strtotime((string)$booking['event_date'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td style="color:#166534;">Nu <?php echo number_format((float)$booking['total_price'], 0, '.', ','); ?></td>
                                                <?php
                                                    $rawStatus = strtolower((string)$booking['status']);
                                                    if (in_array($rawStatus, ['approved', 'confirmed'], true)) {
                                                        $recentStatusLabel = 'Booking Confirmed';
                                                        $recentStatusClass = 'status-approved';
                                                    } elseif (in_array($rawStatus, ['rejected', 'cancelled', 'canceled'], true)) {
                                                        $recentStatusLabel = 'Rejected';
                                                        $recentStatusClass = 'status-rejected';
                                                    } elseif (in_array($rawStatus, ['payment_confirmed', 'paid'], true)) {
                                                        $recentStatusLabel = 'Payment Confirmed';
                                                        $recentStatusClass = 'status-pending';
                                                    } elseif ($rawStatus === 'pending_admin_approval') {
                                                        $recentStatusLabel = 'Pending Admin Approval';
                                                        $recentStatusClass = 'status-pending';
                                                    } elseif ($rawStatus === 'awaiting_accountant_verification') {
                                                        $recentStatusLabel = 'Awaiting Accountant';
                                                        $recentStatusClass = 'status-pending';
                                                    } elseif ($rawStatus === 'pending_payment' && (float) ($booking['total_price'] ?? 0) <= 0) {
                                                        $recentStatusLabel = 'Pending Admin Approval';
                                                        $recentStatusClass = 'status-pending';
                                                    } elseif ($rawStatus === 'pending_payment') {
                                                        $recentStatusLabel = 'Pending Payment';
                                                        $recentStatusClass = 'status-pending';
                                                    } else {
                                                        $recentStatusLabel = ucwords(str_replace('_', ' ', $rawStatus));
                                                        $recentStatusClass = 'status-pending';
                                                    }
                                                ?>
                                                <td>
                                                    <span class="status-badge <?php echo htmlspecialchars($recentStatusClass, ENT_QUOTES, 'UTF-8'); ?>">
                                                        <?php echo htmlspecialchars($recentStatusLabel, ENT_QUOTES, 'UTF-8'); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" style="padding:1rem; color:#9aa9c7;">No recent bookings in the last 7 days.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-3 mt-4">
                <div class="col-12">
                    <div class="recent-bookings-card">
                        <h3>
                            <span class="header-row"><i class="bi bi-flag-fill"></i>Recently Finished Programs</span>
                        </h3>
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Event</th>
                                        <th>Hall</th>
                                        <th>Finished At</th>
                                    </tr>
                                </thead>
                                <tbody id="finishedProgramsBody">
                                    <?php if (!empty($finishedPrograms)): ?>
                                        <?php foreach ($finishedPrograms as $program): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars((string)$program['event_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td><?php echo htmlspecialchars((string)$program['hall_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td><?php echo htmlspecialchars((string)$program['program_completed_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="3" style="padding:1rem; color:#9aa9c7;">No recently completed programs.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            var ctx = document.getElementById('statusDonut');
            if (!ctx) return;
            var data = {
                labels: [
                    'Approved',
                    'Rejected'
                ],
                datasets: [{
                    data: [
                        <?php echo number_format($approvedCount, 0, '.', ''); ?>,
                        <?php echo number_format($rejectedCount, 0, '.', ''); ?>
                    ],
                    backgroundColor: ['#58b947','#ef4444'],
                    hoverOffset: 6
                }]
            };

            var statusChart = new Chart(ctx, {
                type: 'doughnut',
                data: data,
                options: {
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } }
                }
            });

            function escapeHtml(value) {
                return String(value || '').replace(/[&<>"']/g, function (ch) {
                    return ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'})[ch];
                });
            }

            function formatNumber(value) {
                return new Intl.NumberFormat('en-US').format(Number(value) || 0);
            }

            function formatMoney(value) {
                return 'Nu ' + new Intl.NumberFormat('en-US', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }).format(Number(value) || 0);
            }

            function formatDate(value) {
                if (!value) return '-';
                var parts = String(value).split('-');
                if (parts.length !== 3) return escapeHtml(value);
                var date = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
                if (isNaN(date.getTime())) return escapeHtml(value);
                return date.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
            }

            function hallBadge(status) {
                var normalized = String(status || 'available').toLowerCase();
                var available = normalized === 'available';
                return '<span class="status-badge ' + (available ? 'status-hall-available' : 'status-hall-unavailable') + '" style="margin-left: 0.45rem;">' +
                    (available ? 'Available' : 'Not Available') +
                '</span>';
            }

            function bookingStatus(status, amount) {
                var normalized = String(status || '').toLowerCase();
                if (normalized === 'approved' || normalized === 'confirmed') {
                    return ['Booking Confirmed', 'status-approved'];
                }
                if (normalized === 'rejected' || normalized === 'cancelled' || normalized === 'canceled') {
                    return ['Rejected', 'status-rejected'];
                }
                if (normalized === 'payment_confirmed' || normalized === 'paid') {
                    return ['Payment Confirmed', 'status-pending'];
                }
                if (normalized === 'pending_admin_approval') {
                    return ['Pending Admin Approval', 'status-pending'];
                }
                if (normalized === 'awaiting_accountant_verification') {
                    return ['Awaiting Accountant', 'status-pending'];
                }
                if (normalized === 'pending_payment' && Number(amount || 0) <= 0) {
                    return ['Pending Admin Approval', 'status-pending'];
                }
                if (normalized === 'pending_payment') {
                    return ['Pending Payment', 'status-pending'];
                }
                return [normalized.replace(/_/g, ' ').replace(/\b\w/g, function (ch) { return ch.toUpperCase(); }) || 'Pending', 'status-pending'];
            }

            function updateStats(stats) {
                if (!stats) return;
                Object.keys(stats).forEach(function (key) {
                    var node = document.querySelector('[data-stat="' + key + '"]');
                    if (!node) return;
                    node.textContent = key === 'total_revenue' ? formatMoney(stats[key]) : formatNumber(stats[key]);
                });
                statusChart.data.datasets[0].data = [
                    Number(stats.approved_bookings || 0),
                    Number(stats.rejected_bookings || 0)
                ];
                statusChart.update();
            }

            function updateUtilization(rows) {
                var list = document.getElementById('hallUtilizationList');
                if (!list) return;
                rows = Array.isArray(rows) ? rows : [];
                if (!rows.length) {
                    list.innerHTML = '<p style="color:#9aa9c7">No utilization data available.</p>';
                    return;
                }
                var max = rows.reduce(function (value, row) { return Math.max(value, Number(row.count || 0)); }, 1);
                list.innerHTML = rows.map(function (row) {
                    var count = Number(row.count || 0);
                    var width = Math.round((count / max) * 100);
                    return '<div class="util-row">' +
                        '<div class="util-name">' + escapeHtml(row.hall_name) + hallBadge(row.hall_status) + '</div>' +
                        '<div class="util-bar" role="img" aria-label="utilization bar"><div class="util-bar-fill" style="width:' + width + '%"></div></div>' +
                        '<div class="util-count">' + formatNumber(count) + '</div>' +
                    '</div>';
                }).join('');
            }

            function updateRecentBookings(rows) {
                var body = document.getElementById('recentBookingsBody');
                if (!body) return;
                rows = Array.isArray(rows) ? rows : [];
                if (!rows.length) {
                    body.innerHTML = '<tr><td colspan="6" style="padding:1rem; color:#9aa9c7;">No recent bookings found.</td></tr>';
                    return;
                }
                body.innerHTML = rows.map(function (booking) {
                    var status = bookingStatus(booking.status, booking.total_price);
                    return '<tr>' +
                        '<td>' + escapeHtml(booking.event_name) + '</td>' +
                        '<td>' + escapeHtml(booking.hall_name) + hallBadge(booking.hall_status) + '</td>' +
                        '<td>' + escapeHtml(booking.user_name) + ' <span style="font-size: 0.8rem; color: #8291ac;">(' + escapeHtml(booking.role) + ')</span></td>' +
                        '<td>' + formatDate(booking.event_date) + '</td>' +
                        '<td style="color:#166534;">Nu ' + new Intl.NumberFormat('en-US').format(Number(booking.total_price || 0)) + '</td>' +
                        '<td><span class="status-badge ' + status[1] + '">' + escapeHtml(status[0]) + '</span></td>' +
                    '</tr>';
                }).join('');
            }

            function updateFinishedPrograms(rows) {
                var body = document.getElementById('finishedProgramsBody');
                if (!body) return;
                rows = Array.isArray(rows) ? rows : [];
                if (!rows.length) {
                    body.innerHTML = '<tr><td colspan="3" style="padding:1rem; color:#9aa9c7;">No recently completed programs.</td></tr>';
                    return;
                }
                body.innerHTML = rows.map(function (program) {
                    return '<tr>' +
                        '<td>' + escapeHtml(program.event_name) + '</td>' +
                        '<td>' + escapeHtml(program.hall_name) + '</td>' +
                        '<td>' + escapeHtml(program.completed_at) + '</td>' +
                    '</tr>';
                }).join('');
            }

            function refreshDashboard() {
                fetch('api-dashboard-overview.php', { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
                    .then(function (response) { return response.ok ? response.json() : null; })
                    .then(function (data) {
                        if (!data || !data.success) return;
                        updateStats(data.stats);
                        updateUtilization(data.utilization);
                        updateRecentBookings(data.recent_bookings);
                        updateFinishedPrograms(data.finished_programs);
                    })
                    .catch(function () {});
            }

            refreshDashboard();
            window.setInterval(refreshDashboard, 5000);
        })();
    </script>
</body>
</html>
