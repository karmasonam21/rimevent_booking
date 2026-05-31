<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

require_login();

if ((string) current_user_role() !== 'dashboard') {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

header('Location: my-booking-report.php');
exit;

$activeDashboardTab = 'reports';

$stats = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM users) AS users_count,
        (SELECT COUNT(*) FROM halls) AS halls_count,
        (SELECT COUNT(*) FROM bookings) AS bookings_count,
        (SELECT COUNT(*) FROM bookings WHERE status = 'pending') AS pending_count,
        (SELECT COUNT(*) FROM bookings WHERE status = 'approved') AS approved_count,
        (SELECT COUNT(*) FROM bookings WHERE status IN ('cancelled', 'canceled', 'booking_cancelled', 'rejected')) AS issue_count"
)->fetch();

$recent = $pdo->query(
    "SELECT b.id, b.event_date, b.event_time, b.status, b.total_price, u.name AS user_name, h.name AS hall_name
     FROM bookings b
     JOIN users u ON u.id = b.user_id
     JOIN halls h ON h.id = b.hall_id
     ORDER BY b.created_at DESC, b.id DESC
     LIMIT 15"
)->fetchAll();

$hallUtilization = $pdo->query(
    "SELECT h.name, COUNT(b.id) AS booking_count, h.capacity
     FROM halls h
     LEFT JOIN bookings b ON b.hall_id = h.id AND b.status IN ('approved', 'pending')
     GROUP BY h.id, h.name, h.capacity
     ORDER BY booking_count DESC"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="admin-ui.css">
    <style>
        body { margin: 0; font-family: "Times New Roman", Times, serif; background: #f3f4f6; color: #111827; }
        .rim-navbar { background: rgba(0, 0, 0, 0.55); border-bottom: 1px solid rgba(255,255,255,0.12); backdrop-filter: blur(3px); }
        .rim-logo-mark { width: 44px; height: 28px; display: inline-block; background-image: url('images/logo.png'); background-size: contain; background-position: center; background-repeat: no-repeat; }
        .rim-brand-text { font-size: 0.8rem; letter-spacing: 0.09em; text-transform: uppercase; line-height: 1; }
        .rim-navbar .navbar-brand, .rim-navbar .nav-link { color: #fff; }
        .page-wrap { padding: 6.2rem 0 2.2rem; }
        .dashboard-ribbon-wrap { position: fixed; top: 0; left: 0; right: 0; background: #fff; border-bottom: 1px solid #e5e7eb; z-index: 999; padding: 1rem 0; }
        .dashboard-ribbon { display: flex; justify-content: space-between; align-items: center; height: auto; gap: 1.5rem; flex-wrap: wrap; }
        .dashboard-ribbon-left, .dashboard-ribbon-right { display: flex; align-items: center; gap: 0.5rem; }
        .dashboard-ribbon-brand { font-weight: 700; font-size: 0.95rem; color: #111827; }
        .dashboard-tab { padding: 0.5rem 1rem; color: #6b7280; text-decoration: none; font-size: 0.95rem; border-radius: 6px; transition: all 0.2s; }
        .dashboard-tab:hover { background: #f3f4f6; color: #111827; }
        .dashboard-tab.active { background: #58b947; color: #fff; }
        .dashboard-user-chip { color: #6b7280; font-size: 0.9rem; }
        .dashboard-logout { color: #58b947; text-decoration: none; font-size: 0.9rem; }
        .dashboard-logout:hover { text-decoration: underline; }
        .panel { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 1.5rem; box-shadow: 0 6px 16px rgba(15,23,42,0.06); margin-bottom: 1.5rem; }
        .stat-card { background:#fff; border:1px solid #e5e7eb; border-left:4px solid #58b947; border-radius:12px; padding:1rem; height:100%; }
        .stat-label { color:#6b7280; text-transform:uppercase; letter-spacing:0.06em; font-size:0.72rem; margin-bottom:0.25rem; }
        .stat-value { margin:0; font-size:1.75rem; font-weight:600; }
        .report-table { font-size: 0.9rem; }
        .report-table th { background: #f9fafb; font-weight: 600; color: #6b7280; border-bottom: 1px solid #e5e7eb; }
        .report-table td { vertical-align: middle; border-bottom: 1px solid #e5e7eb; }
        .status-badge { font-size: 0.85rem; padding: 0.4rem 0.7rem; border-radius: 20px; }
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-approved { background: #d1fae5; color: #065f46; }
        .status-cancelled { background: #fee2e2; color: #7f1d1d; }
        .status-rejected { background: #fee2e2; color: #7f1d1d; }
    </style>
    <link rel="stylesheet" href="navbar.css">
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="home.php"><span class="rim-logo-mark"></span><span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span></a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#dashboardNavbar" aria-controls="dashboardNavbar" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
            <div class="collapse navbar-collapse" id="dashboardNavbar">
                <?php if (is_logged_in()): ?>
                    <ul class="navbar-nav ms-auto">
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle text-white" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-person-circle me-1"></i><strong style="color: white;"><?php echo htmlspecialchars(current_user_display_name(), ENT_QUOTES, 'UTF-8'); ?></strong>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><span class="dropdown-item-text" style="color: #0066cc; font-weight: bold;"><?php echo htmlspecialchars(current_user_display_name(), ENT_QUOTES, 'UTF-8'); ?></span></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="profile.php">My Profile</a></li>
                                <li><a class="dropdown-item" href="settings.php">Settings</a></li>
                                <li><a class="dropdown-item" href="report.php">Report</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="logout.php">Logout</a></li>
                            </ul>
                        </li>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <main class="page-wrap">
        <div class="container">
            <h1 style="margin-bottom: 1.5rem; font-size: 1.8rem; color: #111827;">Reports</h1>

            <div class="row g-3 mb-4">
                <div class="col-md-6 col-lg-3">
                    <div class="stat-card">
                        <p class="stat-label"><i class="bi bi-people-fill"></i> Total Users</p>
                        <p class="stat-value"><?php echo (int) ($stats['users_count'] ?? 0); ?></p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="stat-card">
                        <p class="stat-label"><i class="bi bi-building"></i> Total Halls</p>
                        <p class="stat-value"><?php echo (int) ($stats['halls_count'] ?? 0); ?></p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="stat-card">
                        <p class="stat-label"><i class="bi bi-calendar-check"></i> Total Bookings</p>
                        <p class="stat-value"><?php echo (int) ($stats['bookings_count'] ?? 0); ?></p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="stat-card">
                        <p class="stat-label"><i class="bi bi-clock"></i> Pending</p>
                        <p class="stat-value"><?php echo (int) ($stats['pending_count'] ?? 0); ?></p>
                    </div>
                </div>
            </div>

            <div class="panel">
                <h2 style="font-size: 1.2rem; margin-bottom: 1rem; color: #111827;">Hall Utilization</h2>
                <div class="table-responsive">
                    <table class="table report-table">
                        <thead>
                            <tr>
                                <th>Hall Name</th>
                                <th>Capacity</th>
                                <th>Active Bookings</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($hallUtilization as $hall): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($hall['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo (int) ($hall['capacity'] ?? 0); ?></td>
                                    <td><?php echo (int) ($hall['booking_count'] ?? 0); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="panel">
                <h2 style="font-size: 1.2rem; margin-bottom: 1rem; color: #111827;">Recent Bookings</h2>
                <div class="table-responsive">
                    <table class="table report-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>User</th>
                                <th>Hall</th>
                                <th>Event Date</th>
                                <th>Time</th>
                                <th>Status</th>
                                <th>Price</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent as $booking): ?>
                                <tr>
                                    <td><?php echo (int) $booking['id']; ?></td>
                                    <td><?php echo htmlspecialchars($booking['user_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($booking['hall_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($booking['event_date'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($booking['event_time'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <?php
                                        $status = strtolower((string) ($booking['status'] ?? 'unknown'));
                                        $statusClass = 'status-pending';
                                        switch ($status) {
                                            case 'approved':
                                            case 'confirmed':
                                                $statusClass = 'status-approved';
                                                break;
                                            case 'cancelled':
                                            case 'canceled':
                                                $statusClass = 'status-cancelled';
                                                break;
                                            case 'rejected':
                                                $statusClass = 'status-rejected';
                                                break;
                                        }
                                        ?>
                                        <span class="status-badge <?php echo $statusClass; ?>"><?php echo ucfirst($status); ?></span>
                                    </td>
                                    <td>Nu <?php echo number_format((float) ($booking['total_price'] ?? 0), 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>
