<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/status.php';

require_login();

$role = (string) current_user_role();
if (!in_array($role, ['accountant', 'admin', 'admin_state_manager'], true)) {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$isAccountant = $role === 'accountant';
$activePage = 'reports';

$dateFrom = trim((string) ($_GET['from'] ?? date('Y-01-01')));
$dateTo = trim((string) ($_GET['to'] ?? date('Y-m-d')));
$status = strtolower(trim((string) ($_GET['status'] ?? 'all')));
$search = trim((string) ($_GET['q'] ?? ''));
$allowedStatus = ['all', 'approved', 'pending', 'cancelled', 'rejected', 'refunded'];
$paymentApprovedSql = status_sql_in(PAYMENT_STATUS_APPROVED);
$bookingApprovedSql = status_sql_in(BOOKING_STATUS_APPROVED);
$bookingPendingSql = status_sql_in(BOOKING_STATUS_PENDING);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = date('Y-01-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = date('Y-m-d');
}
if (!in_array($status, $allowedStatus, true)) {
    $status = 'all';
}

$paymentSummaryStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS transaction_count,
        COALESCE(SUM(CASE WHEN LOWER(TRIM(payment_status)) IN ({$paymentApprovedSql}) THEN COALESCE(NULLIF(amount, 0), NULLIF(payment_amount, 0), 0) ELSE 0 END), 0) AS revenue,
        COALESCE(SUM(CASE WHEN LOWER(TRIM(payment_status)) = 'refunded' THEN COALESCE(NULLIF(amount, 0), NULLIF(payment_amount, 0), 0) ELSE 0 END), 0) AS refunded
     FROM payments
     WHERE DATE(COALESCE(receipt_paid_at, created_at)) BETWEEN :from AND :to"
);
$paymentSummaryStmt->execute([':from' => $dateFrom, ':to' => $dateTo]);
$paymentSummary = $paymentSummaryStmt->fetch() ?: [];

$reportSummaryStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS report_count,
        COALESCE(SUM(CASE WHEN LOWER(booking_status) IN ({$bookingApprovedSql}) THEN 1 ELSE 0 END), 0) AS approved_count,
        COALESCE(SUM(CASE WHEN LOWER(booking_status) IN ({$bookingPendingSql}) THEN 1 ELSE 0 END), 0) AS pending_count
     FROM reports
     WHERE booking_date BETWEEN :from AND :to"
);
$reportSummaryStmt->execute([':from' => $dateFrom, ':to' => $dateTo]);
$reportSummary = $reportSummaryStmt->fetch() ?: [];

$recentSql = "SELECT r.booking_id, r.hall_name, r.booking_date, r.payment_status, r.booking_status, COALESCE(b.total_price, 0) AS total_price, u.name AS user_name
              FROM reports r
              LEFT JOIN bookings b ON b.id = r.booking_id
              LEFT JOIN users u ON u.id = r.user_id
              WHERE r.booking_date BETWEEN :from AND :to";
$recentParams = [':from' => $dateFrom, ':to' => $dateTo];
if ($status !== 'all') {
    if ($status === 'refunded') {
        $recentSql .= " AND (LOWER(r.booking_status) = 'refunded' OR LOWER(r.payment_status) = 'refunded')";
    } elseif ($status === 'cancelled') {
        $recentSql .= " AND LOWER(r.booking_status) IN ('cancelled', 'canceled', 'booking_cancelled')";
    } else {
        $recentSql .= " AND LOWER(r.booking_status) = :status";
        $recentParams[':status'] = $status;
    }
}
if ($search !== '') {
    $recentSql .= " AND (r.hall_name LIKE :q OR u.name LIKE :q OR r.payment_status LIKE :q OR r.booking_status LIKE :q)";
    $recentParams[':q'] = '%' . $search . '%';
}
$recentSql .= " ORDER BY b.created_at DESC, b.id DESC LIMIT 12";
$recentStmt = $pdo->prepare($recentSql);
$recentStmt->execute($recentParams);
$recentReports = $recentStmt->fetchAll() ?: [];

$reportCards = [
    ['title' => 'Financial Reports', 'desc' => 'Revenue, expenses, profit, and monthly/yearly summaries.', 'href' => 'financial-report.php', 'icon' => 'bi-graph-up-arrow'],
    ['title' => 'Payment Report', 'desc' => 'Current payment statuses, balances, receipts, and verification details.', 'href' => 'payment-report.php', 'icon' => 'bi-wallet2'],
    ['title' => 'Booking Reports', 'desc' => 'All booking reports with search, filters, and CSV export.', 'href' => 'my-booking-report.php', 'icon' => 'bi-file-earmark-text'],
    ['title' => 'Transaction Reports', 'desc' => 'Payment records, methods, screenshots, and reconciliation status.', 'href' => 'transaction-report.php', 'icon' => 'bi-receipt'],
    ['title' => 'Refund / Expense Reports', 'desc' => 'Refund history and expense-side payment movement.', 'href' => 'payment-refunds.php', 'icon' => 'bi-arrow-counterclockwise'],
];

function accountant_reports_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function accountant_reports_money(float $value): string
{
    return 'Nu ' . number_format($value, 0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accountant Reports | RIM Event Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <link rel="stylesheet" href="navbar.css">
    <style>
        body { margin: 0; font-family: "Times New Roman", Times, serif; background: #f3f4f6; color: #111827; }
        .page-wrap { min-height: 100vh; padding: 6.6rem 1rem 2rem; }
        .reports-shell { max-width: 1240px; margin: 0 auto; }
        .page-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 1rem; flex-wrap: wrap; margin-bottom: 1.2rem; }
        .page-title { margin: 0; font-size: 1.9rem; font-weight: 400; color: #0f172a; }
        .page-subtitle { margin: .4rem 0 0; color: #64748b; line-height: 1.6; max-width: 50rem; }
        .stats-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; margin-bottom: 1rem; }
        .stat-card, .report-card, .panel { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; box-shadow: 0 6px 18px rgba(15,23,42,.08); }
        .stat-card { padding: 1rem; display: flex; align-items: center; gap: .85rem; min-height: 112px; }
        .stat-icon { width: 46px; height: 46px; border-radius: 10px; display: grid; place-items: center; color: #166534; background: #f0fdf4; font-size: 1.25rem; }
        .stat-value { font-size: 1.5rem; font-weight: 700; color: #111827; line-height: 1.1; }
        .stat-label { margin-top: .35rem; color: #64748b; text-transform: uppercase; font-size: .72rem; letter-spacing: .07em; }
        .reports-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; margin-bottom: 1rem; }
        .report-card { padding: 1rem; color: inherit; text-decoration: none; min-height: 168px; display: flex; flex-direction: column; justify-content: space-between; }
        .report-card:hover { color: inherit; border-color: #bbf7d0; transform: translateY(-1px); }
        .report-icon { width: 42px; height: 42px; display: grid; place-items: center; border-radius: 10px; color: #166534; background: #f0fdf4; margin-bottom: .75rem; }
        .report-card h2 { font-size: 1rem; margin: 0 0 .35rem; color: #0f172a; }
        .report-card p { margin: 0; color: #64748b; font-size: .9rem; line-height: 1.5; }
        .panel { overflow: hidden; }
        .panel-toolbar { padding: 1rem; border-bottom: 1px solid #e5e7eb; display: flex; gap: .7rem; flex-wrap: wrap; align-items: end; }
        .filter-group { display: grid; gap: .25rem; }
        .filter-group label { color: #64748b; font-size: .72rem; text-transform: uppercase; letter-spacing: .08em; }
        .form-control, .form-select { border-radius: 8px; border-color: #dbe3ee; min-height: 40px; }
        .btn-rim { background: #58b947; border-color: #58b947; color: #fff; border-radius: 8px; font-weight: 700; min-height: 40px; }
        .btn-rim:hover { background: #3f9633; border-color: #3f9633; color: #fff; }
        .btn-soft { background: #fff; border: 1px solid #dbe3ee; color: #334155; border-radius: 8px; font-weight: 700; min-height: 40px; }
        .table-shell { width: 100%; overflow-x: auto; }
        .reports-table { width: 100%; min-width: 860px; border-collapse: collapse; }
        .reports-table th { padding: .8rem 1rem; background: #f9fafb; color: #64748b; text-transform: uppercase; font-size: .72rem; letter-spacing: .08em; }
        .reports-table td { padding: .85rem 1rem; border-top: 1px solid #eef2f6; color: #1f2937; }
        .status-badge { display: inline-flex; padding: .25rem .65rem; border-radius: 999px; font-size: .75rem; font-weight: 800; background: #f1f5f9; color: #475569; }
        .toolbar-actions { display: flex; gap: .6rem; flex-wrap: wrap; }
        @media (max-width: 1100px) { .stats-grid, .reports-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 640px) { .page-wrap { padding-left: .75rem; padding-right: .75rem; } .stats-grid, .reports-grid { grid-template-columns: 1fr; } .panel-toolbar { flex-direction: column; align-items: stretch; } }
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
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#adminNavbar" aria-controls="adminNavbar" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
                <div class="collapse navbar-collapse" id="adminNavbar">
                    <?php require __DIR__ . '/admin-navbar-links.php'; ?>
                </div>
            </div>
        </nav>
    <?php endif; ?>

    <main class="page-wrap">
        <div class="reports-shell">
            <div class="page-head">
                <div>
                    <h1 class="page-title">Reports</h1>
                    <p class="page-subtitle">View financial, transaction, revenue, expense, and booking report data with accountant-level read and export access.</p>
                </div>
            </div>

            <section class="stats-grid" aria-label="Report summary">
                <article class="stat-card"><div class="stat-icon"><i class="bi bi-cash-stack"></i></div><div><div class="stat-value"><?php echo accountant_reports_h(accountant_reports_money((float) ($paymentSummary['revenue'] ?? 0))); ?></div><div class="stat-label">Revenue</div></div></article>
                <article class="stat-card"><div class="stat-icon"><i class="bi bi-receipt"></i></div><div><div class="stat-value"><?php echo number_format((int) ($paymentSummary['transaction_count'] ?? 0)); ?></div><div class="stat-label">Transactions</div></div></article>
                <article class="stat-card"><div class="stat-icon"><i class="bi bi-arrow-counterclockwise"></i></div><div><div class="stat-value"><?php echo accountant_reports_h(accountant_reports_money((float) ($paymentSummary['refunded'] ?? 0))); ?></div><div class="stat-label">Refunds / Expenses</div></div></article>
                <article class="stat-card"><div class="stat-icon"><i class="bi bi-file-earmark-text"></i></div><div><div class="stat-value"><?php echo number_format((int) ($reportSummary['report_count'] ?? 0)); ?></div><div class="stat-label">Report Rows</div></div></article>
            </section>

            <section class="reports-grid" aria-label="Report sections">
                <?php foreach ($reportCards as $card): ?>
                    <a class="report-card" href="<?php echo accountant_reports_h($card['href']); ?>">
                        <div>
                            <div class="report-icon"><i class="bi <?php echo accountant_reports_h($card['icon']); ?>"></i></div>
                            <h2><?php echo accountant_reports_h($card['title']); ?></h2>
                            <p><?php echo accountant_reports_h($card['desc']); ?></p>
                        </div>
                        <span class="mt-3" style="color:#166534;font-weight:700;">Open <i class="bi bi-arrow-right"></i></span>
                    </a>
                <?php endforeach; ?>
            </section>

            <section class="panel">
                <form class="panel-toolbar" method="get" action="accountant-reports.php">
                    <div class="filter-group"><label for="from">From</label><input class="form-control" type="date" id="from" name="from" value="<?php echo accountant_reports_h($dateFrom); ?>"></div>
                    <div class="filter-group"><label for="to">To</label><input class="form-control" type="date" id="to" name="to" value="<?php echo accountant_reports_h($dateTo); ?>"></div>
                    <div class="filter-group"><label for="status">Status</label><select class="form-select" id="status" name="status"><?php foreach ($allowedStatus as $item): ?><option value="<?php echo accountant_reports_h($item); ?>" <?php echo $status === $item ? 'selected' : ''; ?>><?php echo accountant_reports_h(ucfirst($item)); ?></option><?php endforeach; ?></select></div>
                    <div class="filter-group" style="flex:1 1 240px;"><label for="q">Search</label><input class="form-control" type="search" id="q" name="q" value="<?php echo accountant_reports_h($search); ?>" placeholder="Hall, user, status"></div>
                    <button class="btn btn-rim" type="submit"><i class="bi bi-search me-1"></i>Filter</button>
                    <a class="btn btn-soft" href="accountant-reports.php">Clear</a>
                </form>
                <div class="table-shell">
                    <table class="reports-table">
                        <thead><tr><th>Booking</th><th>Hall</th><th>User</th><th>Date</th><th>Amount</th><th>Payment</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php if (empty($recentReports)): ?>
                                <tr><td colspan="7" class="text-center text-muted py-4">No report data found for this filter.</td></tr>
                            <?php else: ?>
                                <?php foreach ($recentReports as $row): ?>
                                    <tr>
                                        <td>#<?php echo (int) ($row['booking_id'] ?? 0); ?></td>
                                        <td><?php echo accountant_reports_h((string) ($row['hall_name'] ?? '-')); ?></td>
                                        <td><?php echo accountant_reports_h((string) ($row['user_name'] ?? '-')); ?></td>
                                        <td><?php echo !empty($row['booking_date']) ? accountant_reports_h(date('d M Y', strtotime((string) $row['booking_date']))) : '-'; ?></td>
                                        <td><?php echo accountant_reports_h(accountant_reports_money((float) ($row['total_price'] ?? 0))); ?></td>
                                        <td><span class="status-badge"><?php echo accountant_reports_h((string) ($row['payment_status'] ?? '-')); ?></span></td>
                                        <td><span class="status-badge"><?php echo accountant_reports_h((string) ($row['booking_status'] ?? '-')); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
