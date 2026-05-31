<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

require_login();

if (!in_array((string) current_user_role(), ['admin', 'admin_state_manager', 'accountant'], true)) {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$activeAdminTab = 'reports';
$activePage = 'hall-reports';
$isAccountant = (string) current_user_role() === 'accountant';

$validPeriods = ['daily', 'weekly', 'monthly', 'yearly', 'custom'];
$period = strtolower(trim((string) ($_GET['period'] ?? 'monthly')));
if (!in_array($period, $validPeriods, true)) {
    $period = 'monthly';
}
$periodOffset = (int) ($_GET['offset'] ?? 0);

$today = new DateTimeImmutable('today');
$dateFrom = $today->modify('first day of this month');
$dateTo = $today->modify('last day of this month');

if ($period === 'daily') {
    $target = $today->modify(sprintf('%+d day', $periodOffset));
    $dateFrom = $target;
    $dateTo = $target;
} elseif ($period === 'weekly') {
    $target = $today->modify(sprintf('%+d day', $periodOffset * 7));
    $dateFrom = $target->modify('monday this week');
    $dateTo = $target->modify('sunday this week');
} elseif ($period === 'monthly') {
    $target = $today->modify(sprintf('%+d month', $periodOffset));
    $dateFrom = $target->modify('first day of this month');
    $dateTo = $target->modify('last day of this month');
} elseif ($period === 'yearly') {
    $target = $today->modify(sprintf('%+d year', $periodOffset));
    $dateFrom = $target->modify('first day of January this year');
    $dateTo = $target->modify('last day of December this year');
} elseif ($period === 'custom') {
    $fromInput = trim((string) ($_GET['from'] ?? ''));
    $toInput = trim((string) ($_GET['to'] ?? ''));
    $fromDate = DateTimeImmutable::createFromFormat('Y-m-d', $fromInput);
    $toDate = DateTimeImmutable::createFromFormat('Y-m-d', $toInput);
    if ($fromDate && $toDate && $fromDate <= $toDate) {
        $dateFrom = $fromDate;
        $dateTo = $toDate;
    }
}

function hall_report_url(array $params): string
{
    return 'admin-hall-reports.php?' . http_build_query($params);
}

// Normalize date range and ensure valid values.
$dateFrom = DateTimeImmutable::createFromFormat('Y-m-d', $dateFrom->format('Y-m-d')); 
$dateTo = DateTimeImmutable::createFromFormat('Y-m-d', $dateTo->format('Y-m-d'));
if ($dateFrom > $dateTo) {
    $dateTo = $dateFrom;
}

$dateFromText = $dateFrom->format('Y-m-d');
$dateToText = $dateTo->format('Y-m-d');
$todayText = $today->format('Y-m-d');

$internalRoles = [
    'student_staff_faculty', 'student', 'staff', 'faculty', 'guard', 'accountant', 'director', 'admin', 'admin_state_manager',
];
$externalRoles = ['others', 'other', 'agency', 'external_agency'];

$summaryStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_bookings,
        SUM(CASE WHEN b.status IN ('cancelled', 'rejected', 'canceled', 'booking_cancelled') THEN 1 ELSE 0 END) AS cancelled_bookings,
        SUM(CASE WHEN b.status = 'completed' OR COALESCE(p.booking_status, '') = 'completed' THEN 1 ELSE 0 END) AS completed_bookings,
        SUM(CASE WHEN b.status IN ('confirmed', 'paid', 'payment_confirmed', 'completed', 'finished') THEN COALESCE(p.amount, p.payment_amount, b.total_price, 0) ELSE 0 END) AS total_revenue
     FROM bookings b
     LEFT JOIN (
         SELECT p1.*
         FROM payments p1
         INNER JOIN (
             SELECT booking_id, MAX(id) AS max_id
             FROM payments
             GROUP BY booking_id
         ) latest_payment ON latest_payment.booking_id = p1.booking_id AND latest_payment.max_id = p1.id
     ) p ON p.booking_id = b.id
     WHERE b.event_date BETWEEN :from AND :to"
);
$summaryStmt->execute([':from' => $dateFromText, ':to' => $dateToText]);
$summary = $summaryStmt->fetch() ?: [];

$hallStatsStmt = $pdo->query(
    "SELECT
        COUNT(*) AS total_halls,
        COUNT(CASE WHEN LOWER(TRIM(status)) = 'available' THEN 1 END) AS active_halls,
        COUNT(CASE WHEN LOWER(TRIM(status)) <> 'available' THEN 1 END) AS unavailable_maintenance_halls
     FROM halls"
);
$hallStats = $hallStatsStmt->fetch() ?: [];

$hallRowsStmt = $pdo->prepare(
    "SELECT
        h.id,
        h.name,
        h.type_key,
        h.status,
        COUNT(b.id) AS total_bookings,
        SUM(CASE WHEN (LOWER(TRIM(u.role)) IN ('student_staff_faculty','student','staff','faculty','guard','accountant','director','admin','admin_state_manager')
                 OR LOWER(TRIM(b.booking_for)) <> 'others'
                 OR COALESCE(b.booking_from_others, 0) = 0)
             THEN 1 ELSE 0 END) AS internal_bookings,
        SUM(CASE WHEN (LOWER(TRIM(b.booking_for)) = 'others'
                 OR COALESCE(b.booking_from_others, 0) = 1
                 OR LOWER(TRIM(u.role)) IN ('others','other','agency','external_agency')
                 OR COALESCE(b.agency_name, '') <> '')
             THEN 1 ELSE 0 END) AS external_bookings,
        SUM(CASE WHEN b.status IN ('completed', 'finished') OR COALESCE(p.booking_status, '') = 'completed' THEN 1 ELSE 0 END) AS completed_bookings,
        SUM(CASE WHEN b.status IN ('cancelled', 'rejected', 'canceled', 'booking_cancelled') THEN 1 ELSE 0 END) AS cancelled_bookings,
        SUM(CASE WHEN b.status IN ('confirmed', 'paid', 'payment_confirmed', 'completed', 'finished') THEN COALESCE(p.amount, p.payment_amount, b.total_price, 0) ELSE 0 END) AS revenue
     FROM halls h
     LEFT JOIN bookings b ON b.hall_id = h.id AND b.event_date BETWEEN :from AND :to
     LEFT JOIN users u ON u.id = b.user_id
     LEFT JOIN (
         SELECT p1.*
         FROM payments p1
         INNER JOIN (
             SELECT booking_id, MAX(id) AS max_id
             FROM payments
             GROUP BY booking_id
         ) latest_payment ON latest_payment.booking_id = p1.booking_id AND latest_payment.max_id = p1.id
     ) p ON p.booking_id = b.id
     GROUP BY h.id, h.name, h.type_key, h.status
     ORDER BY total_bookings DESC, h.name ASC"
);
$hallRowsStmt->execute([':from' => $dateFromText, ':to' => $dateToText]);
$hallRows = $hallRowsStmt->fetchAll();

$maxBookings = 0;
$minBookings = null;
$mostBookedHall = null;
$leastBookedHall = null;
$highestRevenueHall = 'N/A';
$highestRevenue = 0.0;
foreach ($hallRows as $hall) {
    $count = (int) ($hall['total_bookings'] ?? 0);
    if ($count > $maxBookings) {
        $maxBookings = $count;
        $mostBookedHall = $hall['name'];
    }
    if ($minBookings === null || $count < $minBookings) {
        $minBookings = $count;
        $leastBookedHall = $hall['name'];
    }
    $revenue = (float) ($hall['revenue'] ?? 0);
    if ($revenue > $highestRevenue) {
        $highestRevenue = $revenue;
        $highestRevenueHall = $hall['name'];
    }
}
if ($mostBookedHall === null) {
    $mostBookedHall = 'N/A';
}
if ($leastBookedHall === null) {
    $leastBookedHall = 'N/A';
}

$monthLabels = [];
$monthBookingCounts = [];
$monthRevenue = [];
$monthlyChartData = [];

$startMonth = new DateTimeImmutable($dateFromText);
$year = (int) $startMonth->format('Y');
$month = (int) $startMonth->format('m');
$currentBoundary = $startMonth->modify('first day of this month');
while ($currentBoundary <= $dateTo) {
    $key = $currentBoundary->format('Y-m');
    $label = $currentBoundary->format('M Y');
    $monthLabels[$key] = $label;
    $monthlyChartData[$key] = [
        'bookings' => 0,
        'revenue' => 0,
        'internal' => 0,
        'external' => 0,
    ];
    $currentBoundary = $currentBoundary->modify('+1 month');
}

$monthlyStmt = $pdo->prepare(
    "SELECT
        DATE_FORMAT(b.event_date, '%Y-%m') AS month_key,
        COUNT(b.id) AS bookings,
        SUM(CASE WHEN (LOWER(TRIM(u.role)) IN ('student_staff_faculty','student','staff','faculty','guard','accountant','director','admin','admin_state_manager')
                 OR LOWER(TRIM(b.booking_for)) <> 'others'
                 OR COALESCE(b.booking_from_others, 0) = 0)
             THEN 1 ELSE 0 END) AS internal_bookings,
        SUM(CASE WHEN (LOWER(TRIM(b.booking_for)) = 'others'
                 OR COALESCE(b.booking_from_others, 0) = 1
                 OR LOWER(TRIM(u.role)) IN ('others','other','agency','external_agency')
                 OR COALESCE(b.agency_name, '') <> '')
             THEN 1 ELSE 0 END) AS external_bookings,
        SUM(CASE WHEN b.status IN ('confirmed', 'paid', 'payment_confirmed', 'completed', 'finished') THEN COALESCE(p.amount, p.payment_amount, b.total_price, 0) ELSE 0 END) AS revenue
     FROM bookings b
     INNER JOIN halls h ON h.id = b.hall_id
     LEFT JOIN users u ON u.id = b.user_id
     LEFT JOIN (
         SELECT p1.*
         FROM payments p1
         INNER JOIN (
             SELECT booking_id, MAX(id) AS max_id
             FROM payments
             GROUP BY booking_id
         ) latest_payment ON latest_payment.booking_id = p1.booking_id AND latest_payment.max_id = p1.id
     ) p ON p.booking_id = b.id
     WHERE h.type_key = 'mph' AND b.event_date BETWEEN :from AND :to
     GROUP BY month_key
     ORDER BY month_key ASC"
);
$monthlyStmt->execute([':from' => $dateFromText, ':to' => $dateToText]);
foreach ($monthlyStmt->fetchAll() as $row) {
    $key = (string) ($row['month_key'] ?? '');
    if (isset($monthlyChartData[$key])) {
        $monthlyChartData[$key] = [
            'bookings' => (int) ($row['bookings'] ?? 0),
            'internal' => (int) ($row['internal_bookings'] ?? 0),
            'external' => (int) ($row['external_bookings'] ?? 0),
            'revenue' => (float) ($row['revenue'] ?? 0),
        ];
    }
}

$mphSummaryStmt = $pdo->prepare(
    "SELECT
        COUNT(b.id) AS total_mph_bookings,
        SUM(CASE WHEN (LOWER(TRIM(u.role)) IN ('student_staff_faculty','student','staff','faculty','guard','accountant','director','admin','admin_state_manager')
                 OR LOWER(TRIM(b.booking_for)) <> 'others'
                 OR COALESCE(b.booking_from_others, 0) = 0)
             THEN 1 ELSE 0 END) AS internal_mph_bookings,
        SUM(CASE WHEN (LOWER(TRIM(b.booking_for)) = 'others'
                 OR COALESCE(b.booking_from_others, 0) = 1
                 OR LOWER(TRIM(u.role)) IN ('others','other','agency','external_agency')
                 OR COALESCE(b.agency_name, '') <> '')
             THEN 1 ELSE 0 END) AS external_mph_bookings,
        SUM(CASE WHEN b.status IN ('completed', 'finished') OR COALESCE(p.booking_status, '') = 'completed' THEN 1 ELSE 0 END) AS completed_mph_events,
        SUM(CASE WHEN b.status IN ('cancelled', 'rejected', 'canceled', 'booking_cancelled') THEN 1 ELSE 0 END) AS cancelled_mph_bookings,
        SUM(CASE WHEN b.status IN ('confirmed', 'paid', 'payment_confirmed', 'completed', 'finished') THEN COALESCE(p.amount, p.payment_amount, b.total_price, 0) ELSE 0 END) AS revenue
     FROM bookings b
     INNER JOIN halls h ON h.id = b.hall_id AND h.type_key = 'mph'
     LEFT JOIN users u ON u.id = b.user_id
     LEFT JOIN (
         SELECT p1.*
         FROM payments p1
         INNER JOIN (
             SELECT booking_id, MAX(id) AS max_id
             FROM payments
             GROUP BY booking_id
         ) latest_payment ON latest_payment.booking_id = p1.booking_id AND latest_payment.max_id = p1.id
     ) p ON p.booking_id = b.id
     WHERE b.event_date BETWEEN :from AND :to"
);
$mphSummaryStmt->execute([':from' => $dateFromText, ':to' => $dateToText]);
$mphSummary = $mphSummaryStmt->fetch() ?: [];

$mphUpcomingStmt = $pdo->prepare(
    "SELECT COUNT(b.id) AS upcoming_mph_events
     FROM bookings b
     INNER JOIN halls h ON h.id = b.hall_id AND h.type_key = 'mph'
     WHERE b.event_date >= :today AND b.status NOT IN ('cancelled', 'rejected', 'canceled', 'booking_cancelled', 'refund_processing')"
);
$mphUpcomingStmt->execute([':today' => $todayText]);
$mphUpcoming = (int) ($mphUpcomingStmt->fetchColumn() ?? 0);

$peakMonth = 'N/A';
$peakMonthCount = 0;
foreach ($monthlyChartData as $key => $data) {
    if ($data['bookings'] > $peakMonthCount) {
        $peakMonthCount = $data['bookings'];
        $peakMonth = $monthLabels[$key] ?? $key;
    }
}

$hallBookingLabels = array_map(static fn($hall) => $hall['name'], $hallRows);
$hallBookingValues = array_map(static fn($hall) => (int) ($hall['total_bookings'] ?? 0), $hallRows);
$hallRevenueValues = array_map(static fn($hall) => number_format((float) ($hall['revenue'] ?? 0), 2, '.', ''), $hallRows);
$hallUtilizationValues = [];
foreach ($hallRows as $hall) {
    $count = (int) ($hall['total_bookings'] ?? 0);
    $hallUtilizationValues[] = $maxBookings > 0 ? round($count / $maxBookings * 100, 1) : 0.0;
}
$chartMonthlyLabels = array_values($monthLabels);
$chartMonthlyBookings = array_map(static fn($data) => $data['bookings'], $monthlyChartData);
$chartMonthlyRevenue = array_map(static fn($data) => number_format((float) $data['revenue'], 2, '.', ''), $monthlyChartData);

function h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function formatMoney(float $value): string {
    return 'Nu ' . number_format($value, 2);
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hall Reports | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="admin-ui.css">
    <?php if ($isAccountant): ?>
        <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <?php endif; ?>
    <link rel="stylesheet" href="navbar.css">
    <style>
        body { margin: 0; font-family: "Times New Roman", Times, serif; background: #f3f4f6; color: #111827; }
        .page-wrap { padding: 6.2rem 0 2.2rem; }
        .page-title { margin-bottom: 0.25rem; font-size: 2rem; font-weight: 500; }
        .page-subtitle { margin: 0; color: #4b5563; max-width: 60rem; }
        .summary-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 1rem; margin-bottom: 1.25rem; }
        .summary-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 1rem 1.1rem; box-shadow: 0 8px 24px rgba(15,23,42,0.06); }
        .summary-card .label { font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.08em; color: #6b7280; margin-bottom: 0.35rem; }
        .summary-card .value { font-size: 1.8rem; font-weight: 600; color: #111827; }
        .panel { background: #fff; border: 1px solid #e5e7eb; border-radius: 18px; padding: 1.25rem; box-shadow: 0 8px 24px rgba(15,23,42,0.04); margin-bottom: 1.25rem; }
        .panel-heading { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1rem; }
        .panel-heading h2 { margin: 0; font-size: 1.1rem; letter-spacing: -0.02em; }
        .filter-pill { display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.55rem 0.9rem; border-radius: 999px; border: 1px solid #d1d5db; background: #f8fafc; font-size: 0.92rem; color: #111827; }
        .report-actions { display: inline-flex; flex-wrap: wrap; gap: 0.75rem; }
        .chart-grid { display: grid; grid-template-columns: 1.3fr 0.7fr; gap: 1rem; margin-bottom: 1.25rem; }
        .chart-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 18px; padding: 1rem; }
        .chart-card canvas { width: 100% !important; height: 320px !important; }
        .report-table-controls { display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; justify-content: space-between; margin-bottom: 0.75rem; }
        .report-table-controls .form-control { max-width: 280px; }
        .status-pill { display: inline-flex; align-items: center; gap: 0.35rem; border-radius: 999px; padding: 0.35rem 0.7rem; font-size: 0.78rem; font-weight: 600; }
        .status-pill.available { background: rgba(16, 185, 129, 0.14); color: #047857; }
        .status-pill.unavailable { background: rgba(239, 68, 68, 0.14); color: #b91c1c; }
        .table-responsive { overflow-x: auto; }
        .table thead th { background: #f8fafc; border-bottom: 1px solid #e5e7eb; }
        .pagination-wrapper { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; margin-top: 0.75rem; }
        .pagination-wrapper .page-info { color: #6b7280; }
        @media (max-width: 1200px) { .summary-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 768px) { .summary-grid { grid-template-columns: 1fr; } .chart-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body<?php echo $isAccountant ? ' class="accountant"' : ''; ?>>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php if ($isAccountant): ?>
        <?php require __DIR__ . '/accountant-navbar.php'; ?>
    <?php else: ?>
        <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
            <div class="container">
                <a class="navbar-brand d-flex align-items-center gap-2" href="index.php"><span class="rim-logo-mark"></span><span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span></a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="mainNavbar">
                    <?php require __DIR__ . '/admin-navbar-links.php'; ?>
                </div>
            </div>
        </nav>
    <?php endif; ?>

    <main class="page-wrap">
        <div class="container">
            <section class="page-head mb-4">
                <h1 class="page-title">Hall Reports</h1>
                <p class="page-subtitle">Detailed hall analytics, utilization, MPH performance, and export-ready reporting based on live booking activity.</p>
            </section>

            <section class="summary-grid">
                <article class="summary-card"><div class="label">Total Halls</div><div class="value"><?php echo number_format((int) ($hallStats['total_halls'] ?? 0)); ?></div></article>
                <article class="summary-card"><div class="label">Total Bookings</div><div class="value"><?php echo number_format((int) ($summary['total_bookings'] ?? 0)); ?></div></article>
                <article class="summary-card"><div class="label">Most Booked Hall</div><div class="value"><?php echo h($mostBookedHall); ?></div></article>
                <article class="summary-card"><div class="label">Highest Revenue Hall</div><div class="value"><?php echo h($highestRevenueHall); ?></div></article>
                <article class="summary-card"><div class="label">Utilization Rate</div><div class="value"><?php echo !empty($hallUtilizationValues) ? number_format(array_sum($hallUtilizationValues) / count($hallUtilizationValues), 1) . '%' : '0%'; ?></div></article>
            </section>

            <section class="panel mb-4">
                <div class="panel-heading">
                    <div>
                        <h2>Overall Hall Statistics</h2>
                        <p class="text-muted mb-0">Filters automatically update results from the selected period.</p>
                    </div>
                    <div class="report-actions">
                        <div class="me-3 d-flex align-items-center gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.location.href='<?php echo h(hall_report_url(['period' => $period, 'offset' => $periodOffset - 1, 'from' => $dateFrom->format('Y-m-d'), 'to' => $dateTo->format('Y-m-d')])); ?>';">
                                <i class="bi bi-chevron-left"></i>
                            </button>
                            <span class="text-muted">Viewing <?php echo h(ucfirst($period)); ?> report</span>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.location.href='<?php echo h(hall_report_url(['period' => $period, 'offset' => $periodOffset + 1, 'from' => $dateFrom->format('Y-m-d'), 'to' => $dateTo->format('Y-m-d')])); ?>';">
                                <i class="bi bi-chevron-right"></i>
                            </button>
                        </div>
                        <button class="btn btn-outline-primary btn-sm" type="button" onclick="window.print();"><i class="bi bi-printer"></i> Print</button>
                        <button class="btn btn-outline-success btn-sm" type="button" onclick="exportHallCsv('hall-reports.csv');"><i class="bi bi-file-earmark-spreadsheet"></i> Export CSV</button>
                        <button class="btn btn-outline-secondary btn-sm" type="button" onclick="exportHallCsv('hall-reports.xls');"><i class="bi bi-file-earmark-text"></i> Export Excel</button>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-lg-9">
                        <div class="row g-3">
                            <div class="col-6 col-xl-4"><div class="summary-card"><div class="label">Active Halls</div><div class="value"><?php echo number_format((int) ($hallStats['active_halls'] ?? 0)); ?></div></div></div>
                            <div class="col-6 col-xl-4"><div class="summary-card"><div class="label">Unavailable / Maintenance</div><div class="value"><?php echo number_format((int) ($hallStats['unavailable_maintenance_halls'] ?? 0)); ?></div></div></div>
                            <div class="col-6 col-xl-4"><div class="summary-card"><div class="label">Completed Events</div><div class="value"><?php echo number_format((int) ($summary['completed_bookings'] ?? 0)); ?></div></div></div>
                            <div class="col-6 col-xl-4"><div class="summary-card"><div class="label">Cancelled Bookings</div><div class="value"><?php echo number_format((int) ($summary['cancelled_bookings'] ?? 0)); ?></div></div></div>
                            <div class="col-6 col-xl-4"><div class="summary-card"><div class="label">Total Revenue</div><div class="value"><?php echo formatMoney((float) ($summary['total_revenue'] ?? 0)); ?></div></div></div>
                        </div>
                    </div>
                    <div class="col-lg-3">
                        <div class="summary-card h-100">
                            <div class="label">Report Range</div>
                            <div class="value"><?php echo h($dateFrom->format('d M Y')); ?> &ndash; <?php echo h($dateTo->format('d M Y')); ?></div>
                            <div class="mt-3"><span class="filter-pill"><?php echo h(ucfirst($period)); ?> report</span></div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="panel mb-4">
                <div class="panel-heading">
                    <div>
                        <h2>Report Filters</h2>
                        <p class="text-muted mb-0">Switch between daily, weekly, monthly, yearly, or custom date ranges.</p>
                    </div>
                </div>
                <form id="hallReportForm" method="get" class="row g-3 align-items-end">
                    <input type="hidden" name="offset" value="<?php echo h($periodOffset); ?>">
                    <div class="col-sm-6 col-md-3">
                        <label for="period" class="form-label">Preset</label>
                        <select id="period" name="period" class="form-select" onchange="document.getElementById('hallReportForm').submit();">
                            <?php foreach ($validPeriods as $item): ?>
                                <option value="<?php echo h($item); ?>"<?php echo $period === $item ? ' selected' : ''; ?>><?php echo h(ucfirst($item)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <label for="from" class="form-label">From</label>
                        <input id="from" name="from" type="date" class="form-control" value="<?php echo h($dateFromText); ?>">
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <label for="to" class="form-label">To</label>
                        <input id="to" name="to" type="date" class="form-control" value="<?php echo h($dateToText); ?>">
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <button class="btn btn-rim w-100" type="submit">Apply Filter</button>
                    </div>
                </form>
            </section>

            <section class="chart-grid">
                <div class="chart-card">
                    <h2 class="h5 mb-3">Hall Booking Comparison</h2>
                    <canvas id="hallBookingChart"></canvas>
                </div>
                <div class="chart-card">
                    <h2 class="h5 mb-3">Revenue by Hall</h2>
                    <canvas id="hallRevenueChart"></canvas>
                </div>
                <div class="chart-card">
                    <h2 class="h5 mb-3">Monthly Booking Trend</h2>
                    <canvas id="bookingTrendChart"></canvas>
                </div>
                <div class="chart-card">
                    <h2 class="h5 mb-3">Hall Utilization (%)</h2>
                    <canvas id="hallUtilizationChart"></canvas>
                </div>
            </section>

            <section class="panel mb-4">
                <div class="panel-heading">
                    <div><h2>Hall Utilization Report</h2><p class="text-muted mb-0">View each hall's booking counts, internal/external split, completed and cancelled totals, and earned revenue.</p></div>
                </div>
                <div class="report-table-controls">
                    <div class="input-group" style="max-width: 320px;">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input id="tableSearch" class="form-control" type="search" placeholder="Search halls..." oninput="renderHallTable();">
                    </div>
                    <div class="text-muted">Showing <?php echo count($hallRows); ?> hall rows</div>
                </div>
                <div class="table-responsive">
                    <table id="hall-utilization-table" class="table table-striped align-middle">
                        <thead>
                            <tr>
                                <th>Hall</th>
                                <th>Status</th>
                                <th>Total Bookings</th>
                                <th>Internal</th>
                                <th>External</th>
                                <th>Completed</th>
                                <th>Cancelled</th>
                                <th>Revenue</th>
                                <th>Utilization</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($hallRows as $hall): ?>
                            <?php $bookingCount = (int) ($hall['total_bookings'] ?? 0); ?>
                            <?php $utilPct = $maxBookings > 0 ? round($bookingCount / $maxBookings * 100, 1) : 0; ?>
                            <tr>
                                <td><?php echo h((string) $hall['name']); ?></td>
                                <td><span class="status-pill <?php echo strtolower(trim((string) $hall['status'])) === 'available' ? 'available' : 'unavailable'; ?>"><?php echo h(ucfirst((string) $hall['status'] ?: 'unknown')); ?></span></td>
                                <td><?php echo number_format($bookingCount); ?></td>
                                <td><?php echo number_format((int) ($hall['internal_bookings'] ?? 0)); ?></td>
                                <td><?php echo number_format((int) ($hall['external_bookings'] ?? 0)); ?></td>
                                <td><?php echo number_format((int) ($hall['completed_bookings'] ?? 0)); ?></td>
                                <td><?php echo number_format((int) ($hall['cancelled_bookings'] ?? 0)); ?></td>
                                <td><?php echo formatMoney((float) ($hall['revenue'] ?? 0)); ?></td>
                                <td><?php echo number_format($utilPct, 1); ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="pagination-wrapper">
                    <div class="page-info" id="hallPageInfo"></div>
                    <nav><ul class="pagination mb-0" id="hallPagination"></ul></nav>
                </div>
            </section>

            <section class="panel mb-4">
                <div class="panel-heading">
                    <div><h2>MPH Detailed Report</h2><p class="text-muted mb-0">A focused view of MPH performance, monthly booking behavior, upcoming events, and peak month trends.</p></div>
                </div>
                <div class="row g-3">
                    <div class="col-md-4"><div class="summary-card"><div class="label">Total MPH Bookings</div><div class="value"><?php echo number_format((int) ($mphSummary['total_mph_bookings'] ?? 0)); ?></div></div></div>
                    <div class="col-md-4"><div class="summary-card"><div class="label">Internal MPH Bookings</div><div class="value"><?php echo number_format((int) ($mphSummary['internal_mph_bookings'] ?? 0)); ?></div></div></div>
                    <div class="col-md-4"><div class="summary-card"><div class="label">External MPH Bookings</div><div class="value"><?php echo number_format((int) ($mphSummary['external_mph_bookings'] ?? 0)); ?></div></div></div>
                    <div class="col-md-4"><div class="summary-card"><div class="label">Upcoming MPH Events</div><div class="value"><?php echo number_format($mphUpcoming); ?></div></div></div>
                    <div class="col-md-4"><div class="summary-card"><div class="label">Completed MPH Events</div><div class="value"><?php echo number_format((int) ($mphSummary['completed_mph_events'] ?? 0)); ?></div></div></div>
                    <div class="col-md-4"><div class="summary-card"><div class="label">Cancelled MPH Bookings</div><div class="value"><?php echo number_format((int) ($mphSummary['cancelled_mph_bookings'] ?? 0)); ?></div></div></div>
                    <div class="col-md-4"><div class="summary-card"><div class="label">MPH Revenue</div><div class="value"><?php echo formatMoney((float) ($mphSummary['revenue'] ?? 0)); ?></div></div></div>
                    <div class="col-md-4"><div class="summary-card"><div class="label">Peak Booking Month</div><div class="value"><?php echo h($peakMonth); ?></div></div></div>
                </div>
                <div class="mt-4 table-responsive">
                    <table class="table table-borderless mb-0">
                        <thead>
                            <tr>
                                <th>Month</th>
                                <th>Bookings</th>
                                <th>Internal</th>
                                <th>External</th>
                                <th>Revenue</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($monthlyChartData as $monthKey => $row): ?>
                                <tr>
                                    <td><?php echo h($monthLabels[$monthKey] ?? $monthKey); ?></td>
                                    <td><?php echo number_format($row['bookings']); ?></td>
                                    <td><?php echo number_format($row['internal']); ?></td>
                                    <td><?php echo number_format($row['external']); ?></td>
                                    <td><?php echo formatMoney((float) $row['revenue']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script>
        const hallLabels = <?php echo json_encode($hallBookingLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const hallBookings = <?php echo json_encode($hallBookingValues, JSON_NUMERIC_CHECK); ?>;
        const hallRevenues = <?php echo json_encode($hallRevenueValues, JSON_NUMERIC_CHECK); ?>;
        const hallUtilization = <?php echo json_encode($hallUtilizationValues, JSON_NUMERIC_CHECK); ?>;
        const monthLabels = <?php echo json_encode($chartMonthlyLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const monthBookingCounts = <?php echo json_encode($chartMonthlyBookings, JSON_NUMERIC_CHECK); ?>;
        const monthRevenue = <?php echo json_encode($chartMonthlyRevenue, JSON_NUMERIC_CHECK); ?>;

        function createChart(contextId, config) {
            const ctx = document.getElementById(contextId);
            if (!(ctx instanceof HTMLCanvasElement)) return;
            new Chart(ctx, config);
        }

        createChart('hallBookingChart', {
            type: 'bar',
            data: {
                labels: hallLabels,
                datasets: [{ label: 'Bookings', data: hallBookings, backgroundColor: '#2563eb' }]
            },
            options: { responsive: true, plugins: { legend: { display: false } }, scales: { x: { ticks: { maxRotation: 45, minRotation: 0 } }, y: { beginAtZero: true } } }
        });

        createChart('hallRevenueChart', {
            type: 'bar',
            data: {
                labels: hallLabels,
                datasets: [{ label: 'Revenue', data: hallRevenues, backgroundColor: '#16a34a' }]
            },
            options: { responsive: true, plugins: { legend: { display: false } }, scales: { x: { ticks: { maxRotation: 45, minRotation: 0 } }, y: { beginAtZero: true } } }
        });

        createChart('bookingTrendChart', {
            type: 'line',
            data: {
                labels: monthLabels,
                datasets: [{ label: 'Bookings', data: monthBookingCounts, borderColor: '#7c3aed', backgroundColor: 'rgba(124, 58, 237, 0.2)', tension: 0.35, fill: true }]
            },
            options: { responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
        });

        createChart('hallUtilizationChart', {
            type: 'bar',
            data: {
                labels: hallLabels,
                datasets: [{ label: 'Utilization %', data: hallUtilization, backgroundColor: '#f59e0b' }]
            },
            options: { responsive: true, plugins: { legend: { display: false } }, scales: { x: { ticks: { maxRotation: 45, minRotation: 0 } }, y: { beginAtZero: true, max: 100 } } }
        });

        const rows = Array.from(document.querySelectorAll('#hall-utilization-table tbody tr'));
        const pageSize = 10;
        let currentPage = 1;

        function renderHallTable() {
            const query = document.getElementById('tableSearch').value.trim().toLowerCase();
            const filteredRows = rows.filter(row => row.textContent.toLowerCase().includes(query));
            const totalPages = Math.max(1, Math.ceil(filteredRows.length / pageSize));
            currentPage = Math.min(currentPage, totalPages);
            const start = (currentPage - 1) * pageSize;
            const end = start + pageSize;

            rows.forEach(row => { row.style.display = 'none'; });
            filteredRows.slice(start, end).forEach(row => { row.style.display = ''; });

            const pagination = document.getElementById('hallPagination');
            pagination.innerHTML = '';
            for (let page = 1; page <= totalPages; page += 1) {
                const item = document.createElement('li');
                item.className = 'page-item' + (page === currentPage ? ' active' : '');
                const link = document.createElement('button');
                link.type = 'button';
                link.className = 'page-link';
                link.textContent = String(page);
                link.onclick = () => { currentPage = page; renderHallTable(); };
                item.appendChild(link);
                pagination.appendChild(item);
            }

            document.getElementById('hallPageInfo').textContent = `Page ${currentPage} of ${totalPages} • ${filteredRows.length} rows`;
        }

        function exportHallCsv(filename) {
            const query = document.getElementById('tableSearch').value.trim().toLowerCase();
            const filteredRows = rows.filter(row => row.textContent.toLowerCase().includes(query));
            const headers = ['Hall','Status','Total Bookings','Internal','External','Completed','Cancelled','Revenue','Utilization'];
            const csvRows = [headers.join(',')];
            filteredRows.forEach(row => {
                const cols = Array.from(row.querySelectorAll('td')).map(td => '"' + td.textContent.trim().replace(/"/g, '""') + '"');
                csvRows.push(cols.join(','));
            });
            const blob = new Blob([csvRows.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.setAttribute('download', filename);
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }

        document.addEventListener('DOMContentLoaded', function () {
            renderHallTable();
        });
    </script>
</body>
</html>
