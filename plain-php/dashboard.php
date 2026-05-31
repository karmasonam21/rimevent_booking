<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/notifications.php';
require __DIR__ . '/status.php';

require_login();

if ((string) current_user_role() !== 'accountant') {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

// Fetch real metrics from database
$totalHallsRow = $pdo->query("SELECT COUNT(*) AS total_halls FROM halls")->fetch();
$totalHalls = (int) ($totalHallsRow['total_halls'] ?? 0);

$totalBookingsRow = $pdo->query("SELECT COUNT(*) AS total_bookings FROM bookings")->fetch();
$totalBookings = (int) ($totalBookingsRow['total_bookings'] ?? 0);

$bookingPendingSql = status_sql_in(BOOKING_STATUS_PENDING);
$bookingApprovedSql = status_sql_in(BOOKING_STATUS_APPROVED);

$pendingRow = $pdo->query("SELECT COUNT(*) AS pending FROM bookings WHERE status IN ({$bookingPendingSql})")->fetch();
$pending = (int) ($pendingRow['pending'] ?? 0);

$approvedRow = $pdo->query("SELECT COUNT(*) AS approved FROM bookings WHERE status IN ({$bookingApprovedSql})")->fetch();
$approved = (int) ($approvedRow['approved'] ?? 0);

$totalUsersRow = $pdo->query("SELECT COUNT(*) AS total_users FROM users WHERE is_deleted = 0")->fetch();
$totalUsers = (int) ($totalUsersRow['total_users'] ?? 0);

$revenueRow = $pdo->query("SELECT COALESCE(SUM(total_price), 0) AS total_revenue FROM bookings WHERE status IN ({$bookingApprovedSql})")->fetch();
$totalRevenue = (float) ($revenueRow['total_revenue'] ?? 0);

$dashboardMetrics = [
    ['label' => 'Total Halls', 'value' => (string) $totalHalls, 'icon' => 'bi-bank', 'accent' => '#6d8cfb'],
    ['label' => 'Total Bookings', 'value' => (string) $totalBookings, 'icon' => 'bi-calendar-check', 'accent' => '#f5a623'],
    ['label' => 'Pending Approval', 'value' => (string) $pending, 'icon' => 'bi-hourglass-split', 'accent' => '#a78bfa'],
    ['label' => 'Approved', 'value' => (string) $approved, 'icon' => 'bi-check2-square', 'accent' => '#22c55e'],
    ['label' => 'Total Users', 'value' => (string) $totalUsers, 'icon' => 'bi-people-fill', 'accent' => '#38bdf8'],
    ['label' => 'Total Revenue', 'value' => 'Nu. ' . number_format($totalRevenue, 0), 'icon' => 'bi-cash-stack', 'accent' => '#f59e0b'],
];

// Fetch hall utilization from database
$hallUtilStmt = $pdo->query(
    "SELECT h.id, h.name, h.status, COUNT(b.id) AS booking_count
     FROM halls h
     LEFT JOIN bookings b ON h.id = b.hall_id AND b.status NOT IN ('cancelled', 'canceled', 'booking_cancelled', 'refund_processing', 'rejected')
     GROUP BY h.id, h.name, h.status
     ORDER BY booking_count DESC
     LIMIT 6"
);
$hallUtilizationRows = $hallUtilStmt->fetchAll();

// Calculate max bookings for percentage scale
$maxBookings = 0;
foreach ($hallUtilizationRows as $row) {
    if ((int)$row['booking_count'] > $maxBookings) {
        $maxBookings = (int)$row['booking_count'];
    }
}
if ($maxBookings === 0) $maxBookings = 1;

$hallUtilization = [];
foreach ($hallUtilizationRows as $row) {
    $count = (int)$row['booking_count'];
    $percent = (int)(($count / $maxBookings) * 100);
    $hallUtilization[] = [
        'name' => $row['name'],
        'percent' => $percent,
        'count' => $count,        'status' => strtolower((string) ($row['status'] ?? 'available')),    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accountant Dashboard | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <style>
        :root {
            --bg: #f8fafc;
            --panel: rgba(255, 255, 255, 0.88);
            --panel-border: rgba(148, 163, 184, 0.24);
            --panel-glow: rgba(244, 114, 182, 0.12);
            --text: #0f172a;
            --muted: #475569;
            --accent: #f59e0b;
            --accent-soft: rgba(245, 158, 11, 0.16);
            --success: #16a34a;
            --secondary: #4f46e5;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: "Times New Roman", Times, serif;
            color: var(--text);
            background: linear-gradient(180deg, #ffffff 0%, #e2e8f0 100%);
        }

        .page-wrap {
            padding: 6.4rem 0 3rem;
        }

        .dashboard-shell {
            background: rgba(255, 255, 255, 0.95);
            border: 1px solid var(--panel-border);
            border-radius: 32px;
            backdrop-filter: blur(24px);
            box-shadow: 0 38px 80px rgba(15, 23, 42, 0.12);
            overflow: hidden;
        }

        .dashboard-head {
            padding: 2.3rem 2.5rem;
            border-bottom: 1px solid rgba(148, 163, 184, 0.16);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }

        .dashboard-title {
            margin: 0;
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(2.4rem, 3.4vw, 3.2rem);
            line-height: 1.05;
            color: #0f172a;
        }

        .dashboard-subtitle {
            margin: 0.6rem 0 0;
            color: var(--muted);
            max-width: 52rem;
            line-height: 1.7;
            font-size: 1rem;
        }

        .dashboard-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.85rem;
            align-items: center;
        }

        .dashboard-actions .btn {
            border-radius: 999px;
            padding: 0.85rem 1.35rem;
            font-weight: 600;
        }

        .btn-glass {
            border: 1px solid rgba(15, 23, 42, 0.08);
            background: rgba(255, 255, 255, 0.9);
            color: #0f172a;
        }

        .btn-glass:hover {
            background: rgba(255, 255, 255, 1);
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
            padding: 1.75rem 2.5rem 2.5rem;
        }

        .summary-card {
            padding: 1.35rem 1.4rem;
            border-radius: 24px;
            border: 1px solid rgba(148, 163, 184, 0.16);
            background: #ffffff;
            box-shadow: 0 18px 38px rgba(15, 23, 42, 0.08);
            display: flex;
            align-items: center;
            gap: 1rem;
            min-height: 130px;
        }

        .summary-icon {
            width: 52px;
            height: 52px;
            border-radius: 18px;
            display: grid;
            place-items: center;
            background: var(--accent-soft);
            color: var(--accent);
            font-size: 1.35rem;
        }

        .summary-value {
            font-size: 1.75rem;
            font-weight: 700;
            margin-bottom: 0.4rem;
            color: #0f172a;
        }

        .summary-label {
            color: var(--muted);
            font-size: 0.95rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
        }

        .hall-status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.2rem 0.6rem;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            margin-left: 0.75rem;
        }

        .hall-status-badge.status-hall-available {
            background: #dcfce7;
            color: #166534;
        }

        .hall-status-badge.status-hall-unavailable {
            background: #fee2e2;
            color: #991b1b;
        }

        .dashboard-layout {
            display: grid;
            grid-template-columns: 1.6fr 1fr;
            gap: 1rem;
            padding: 0 2.5rem 2.5rem;
        }

        .panel {
            background: rgba(255, 255, 255, 0.94);
            border: 1px solid rgba(148, 163, 184, 0.16);
            border-radius: 28px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.08);
            padding: 1.8rem 1.9rem;
        }

        .panel-heading {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1.4rem;
        }

        .panel-heading h2 {
            margin: 0;
            font-size: 1.45rem;
        }

        .panel-heading p {
            margin: 0.4rem 0 0;
            color: var(--muted);
            line-height: 1.7;
        }

        .utilization-list {
            display: grid;
            gap: 1rem;
        }

        .util-item {
            display: grid;
            gap: 0.75rem;
            padding: 1rem 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
        }

        .util-item:last-child {
            border-bottom: none;
        }

        .util-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
        }

        .util-title strong {
            font-size: 0.98rem;
        }

        .util-title span {
            color: var(--muted);
            font-size: 0.92rem;
        }

        .progress-track {
            width: 100%;
            height: 10px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.06);
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            border-radius: 999px;
            background: linear-gradient(90deg, rgba(240, 180, 41, 0.98), rgba(248, 207, 96, 0.8));
            transition: width 0.5s ease;
        }

        .status-panel {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .donut-wrapper {
            display: grid;
            place-items: center;
            min-height: 360px;
            position: relative;
        }

        .donut-chart {
            width: 280px;
            height: 280px;
            border-radius: 50%;
            background: conic-gradient(
                #f59e0b 0 72%,
                #22c55e 72% 90%,
                rgba(255, 255, 255, 0.08) 90% 100%
            );
            position: relative;
        }

        .donut-chart::before {
            content: '';
            position: absolute;
            inset: 24px;
            border-radius: 50%;
            background: rgba(5, 11, 24, 0.92);
            border: 1px solid rgba(255, 255, 255, 0.08);
            display: grid;
            place-items: center;
            color: var(--text);
            font-size: 1.05rem;
            font-weight: 700;
        }

        .legend-grid {
            display: grid;
            gap: 0.9rem;
            margin-top: 1.6rem;
        }

        .legend-item {
            display: flex;
            align-items: center;
            gap: 0.9rem;
        }

        .legend-swatch {
            width: 14px;
            height: 14px;
            border-radius: 4px;
        }

        .legend-label {
            font-size: 0.95rem;
            color: var(--text);
        }

        .status-details {
            margin-top: 2rem;
            display: grid;
            gap: 0.85rem;
            padding-top: 1.4rem;
            border-top: 1px solid rgba(255, 255, 255, 0.06);
        }

        .status-item {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            color: var(--muted);
            font-size: 0.95rem;
        }

        .status-item strong {
            color: #fff;
        }

        @media (max-width: 1199.98px) {
            .summary-grid,
            .dashboard-layout {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 767.98px) {
            .dashboard-head {
                padding: 1.6rem 1.3rem;
            }

            .summary-grid,
            .dashboard-layout {
                padding-left: 1.3rem;
                padding-right: 1.3rem;
            }

            .dashboard-actions {
                width: 100%;
                justify-content: stretch;
            }

            .dashboard-actions .btn {
                flex: 1;
            }
        }
    </style>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php $activePage = 'dashboard'; ?>
    <?php require __DIR__ . '/accountant-navbar.php'; ?>

    <main class="page-wrap">
        <div class="container">
            <section class="dashboard-shell">
                <div class="dashboard-head">
                    <div>
                        <h1 class="dashboard-title">Welcome back, Accounts</h1>
                        <p class="dashboard-subtitle">Here’s your system overview for today. Track hall utilization, booking approval progress, and revenue status in one premium dashboard experience.</p>
                    </div>
                    <div class="dashboard-actions">
                        <a href="payments.php" class="btn btn-outline-light"><i class="bi bi-currency-dollar me-2"></i> Review Payments</a>
                    </div>
                </div>

                <div class="summary-grid">
                    <?php foreach ($dashboardMetrics as $metric): ?>
                        <article class="summary-card">
                            <div class="summary-icon" style="color: <?php echo htmlspecialchars($metric['accent'], ENT_QUOTES, 'UTF-8'); ?>; background: rgba(255,255,255,0.08);">
                                <i class="bi <?php echo htmlspecialchars($metric['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>
                            </div>
                            <div>
                                <div class="summary-value"><?php echo htmlspecialchars($metric['value'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="summary-label"><?php echo htmlspecialchars($metric['label'], ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <div class="dashboard-layout">
                    <section class="panel utilization-panel">
                        <div class="panel-heading">
                            <div>
                                <h2>Hall Utilization</h2>
                                <p>Live booking usage across your main event halls. Higher utilization surfaces where attention is needed.</p>
                            </div>
                            <div class="text-end">
                                <span class="badge rounded-pill bg-secondary">Updated just now</span>
                            </div>
                        </div>
                        <div class="utilization-list">
                            <?php foreach ($hallUtilization as $hall): ?>
                                <div class="util-item">
                                    <?php
                                    $hallStatusRaw = strtolower((string) ($hall['status'] ?? 'available'));
                                    $hallStatusClass = $hallStatusRaw === 'available' ? 'status-hall-available' : 'status-hall-unavailable';
                                    $hallStatusLabel = $hallStatusRaw === 'available' ? 'Available' : 'Not Available';
                                ?>
                                <div class="util-title">
                                        <strong><?php echo htmlspecialchars($hall['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                        <span><?php echo htmlspecialchars((string)$hall['count'], ENT_QUOTES, 'UTF-8'); ?> bookings</span>
                                        <span class="hall-status-badge <?php echo $hallStatusClass; ?>"><?php echo $hallStatusLabel; ?></span>
                                    </div>
                                    <div class="progress-track">
                                        <div class="progress-fill" style="width: <?php echo htmlspecialchars((string)$hall['percent'], ENT_QUOTES, 'UTF-8'); ?>%;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <section class="panel status-panel">
                        <div class="panel-heading">
                            <div>
                                <h2>Booking Status</h2>
                                <p>Approval flow performance and current request breakdown.</p>
                            </div>
                        </div>
                        <div class="donut-wrapper">
                            <div class="donut-chart"></div>
                        </div>
                        <div class="legend-grid">
                            <div class="legend-item"><span class="legend-swatch" style="background: #f59e0b;"></span><span class="legend-label">Approved</span></div>
                            <div class="legend-item"><span class="legend-swatch" style="background: #22c55e;"></span><span class="legend-label">Rejected</span></div>
                            <div class="legend-item"><span class="legend-swatch" style="background: rgba(255,255,255,0.18);"></span><span class="legend-label">Pending</span></div>
                        </div>
                        <div class="status-details">
                            <div class="status-item"><span>Approved bookings</span><strong><?php echo $approved; ?></strong></div>
                            <div class="status-item"><span>Pending approval</span><strong><?php echo $pending; ?></strong></div>
                            <div class="status-item"><span>Rejected requests</span><strong><?php $rejectedRow = $pdo->query("SELECT COUNT(*) AS rejected FROM bookings WHERE status IN ('rejected', 'cancelled')")->fetch(); echo (int)($rejectedRow['rejected'] ?? 0); ?></strong></div>
                        </div>
                    </section>
                </div>
            </section>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>
