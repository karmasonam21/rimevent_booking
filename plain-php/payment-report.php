<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/status.php';

require_login();

$role = (string) current_user_role();
if (!in_array($role, ['accountant', 'admin', 'admin_state_manager', 'director'], true)) {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$isAccountant = ($role === 'accountant');
$dateFrom = trim((string) ($_GET['from'] ?? date('Y-01-01')));
$dateTo = trim((string) ($_GET['to'] ?? date('Y-m-d')));
$status = strtolower(trim((string) ($_GET['status'] ?? 'all')));
$hall = trim((string) ($_GET['hall'] ?? ''));
$search = trim((string) ($_GET['q'] ?? ''));

$allowedStatus = array_merge(['all'], PAYMENT_STATUS_APPROVED, PAYMENT_STATUS_PENDING, ['refunded', 'cancelled', 'payment rejected', 'no payment required']);
if (!in_array($status, $allowedStatus, true)) {
    $status = 'all';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = date('Y-01-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = date('Y-m-d');
}

$paymentApprovedSql = status_sql_in(PAYMENT_STATUS_APPROVED);
$paymentStatusSql = status_sql_in(array_merge(PAYMENT_STATUS_APPROVED, PAYMENT_STATUS_PENDING, ['refunded', 'cancelled', 'payment rejected', 'no payment required']));

$filterClauses = [
    "DATE(COALESCE(p.receipt_paid_at, p.updated_at, p.created_at)) BETWEEN :from AND :to",
    "COALESCE(NULLIF(p.amount, 0), NULLIF(p.payment_amount, 0), 0) > 0",
];
$params = [
    ':from' => $dateFrom,
    ':to' => $dateTo,
];

if ($status !== 'all') {
    $filterClauses[] = 'LOWER(TRIM(COALESCE(p.payment_status, \'\'))) = :status';
    $params[':status'] = $status;
}
if ($hall !== '') {
    $filterClauses[] = 'LOWER(TRIM(COALESCE(h.name, \'\'))) LIKE :hall';
    $params[':hall'] = '%' . strtolower($hall) . '%';
}
if ($search !== '') {
    $filterClauses[] = '(CAST(p.booking_id AS CHAR) LIKE :search OR LOWER(TRIM(COALESCE(u.name, \'\'))) LIKE :search OR LOWER(TRIM(COALESCE(h.name, \'\'))) LIKE :search OR LOWER(TRIM(COALESCE(p.journal_number, \'\'))) LIKE :search OR LOWER(TRIM(COALESCE(p.receipt_number, \'\'))) LIKE :search)';
    $params[':search'] = '%' . strtolower($search) . '%';
}

$summarySql = 
    "SELECT
        COUNT(*) AS total_payments,
        COALESCE(SUM(COALESCE(NULLIF(p.amount, 0), NULLIF(p.payment_amount, 0), 0)), 0) AS total_amount,
        COALESCE(SUM(COALESCE(b.advance_paid_amount, 0)), 0) AS total_advance,
        COALESCE(SUM(COALESCE(b.remaining_balance_amount, 0)), 0) AS total_remaining,
        COALESCE(SUM(CASE WHEN LOWER(TRIM(p.payment_status)) IN ({$paymentApprovedSql}) THEN 1 ELSE 0 END), 0) AS approved_count
    FROM payments p
    LEFT JOIN bookings b ON b.id = p.booking_id
    LEFT JOIN users u ON u.id = p.user_id
    LEFT JOIN halls h ON h.id = b.hall_id
    WHERE " . implode(' AND ', $filterClauses);

$summaryStmt = $pdo->prepare($summarySql);
$summaryStmt->execute($params);
$summary = $summaryStmt->fetch() ?: [];

$query = 
    "SELECT
        p.id AS payment_id,
        p.booking_id,
        p.amount,
        p.payment_amount,
        p.journal_number,
        p.receipt_number,
        COALESCE(p.receipt_paid_at, p.updated_at, p.created_at) AS payment_date,
        p.method,
        p.payment_status,
        p.booking_status,
        p.payer_name,
        u.name AS customer_name,
        h.name AS hall_name,
        b.total_price,
        b.advance_paid_amount,
        b.remaining_balance_amount,
        b.status AS final_booking_status
    FROM payments p
    LEFT JOIN bookings b ON b.id = p.booking_id
    LEFT JOIN users u ON u.id = p.user_id
    LEFT JOIN halls h ON h.id = b.hall_id
    WHERE " . implode(' AND ', $filterClauses) . "
    ORDER BY b.created_at DESC, b.id DESC
    LIMIT 500";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$rows = $stmt->fetchAll();
$total = count($rows);

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function format_status_badge(string $status): string
{
    $clean = strtolower(trim($status));
    $class = 'badge-none';
    if (in_array($clean, ['payment successful', 'payment approved', 'approved', 'confirmed', 'payment verified'], true)) {
        $class = 'badge-paid';
    } elseif (in_array($clean, ['payment submitted', 'pending payment', 'awaiting_accountant_verification', 'payment_confirmed'], true)) {
        $class = 'badge-pending';
    } elseif (in_array($clean, ['refunded', 'cancelled', 'payment rejected', 'rejected'], true)) {
        $class = 'badge-refunded';
    }
    return sprintf('<span class="status-badge %s">%s</span>', $class, h(ucwords(str_replace(['_', '-'], ' ', $status))));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payment Report | RIM Event Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <link rel="stylesheet" href="navbar.css">
    <style>
        body { background: #ffffff; color: #1a1a1a; font-family: "Times New Roman", Times, serif; }
        .panel-report { background: #ffffff; border: 1px solid #e6e6e6; border-radius: 18px; padding: 1.25rem; }
        .report-shell { margin-top: 5.8rem; }
        .report-header { display:flex; align-items:flex-start; justify-content:space-between; gap:1rem; margin-bottom:1rem; flex-wrap:wrap; }
        .report-title { font-size:1.45rem; font-weight:700; margin:0; }
        .report-subtitle { margin:.35rem 0 0; color:#6b7280; max-width: 48rem; }
        .summary-grid { display:grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap:1rem; margin-bottom:1rem; }
        .summary-card { background:#f8fafc; border:1px solid #e5e7eb; border-radius:14px; padding:1rem; }
        .summary-card .label { font-size:.8rem; text-transform:uppercase; letter-spacing:.08em; color:#6b7280; margin-bottom:.5rem; }
        .summary-card .value { font-size:1.35rem; font-weight:700; color:#111827; }
        .report-actions { display:flex; flex-wrap:wrap; gap:.65rem; align-items:center; }
        .report-filters { display:grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap:.85rem; margin-bottom:1rem; }
        .report-filters label { display:block; font-size:.75rem; color:#6b7280; font-weight:700; text-transform:uppercase; letter-spacing:.08em; margin-bottom:.35rem; }
        .report-filters input, .report-filters select { width:100%; height:42px; border:1px solid #d1d5db; border-radius:10px; padding:.5rem .75rem; }
        .report-filters .btn { min-height:42px; }
        .table-shell { overflow:auto; }
        .report-table { width:100%; border-collapse:collapse; min-width: 1040px; }
        .report-table th, .report-table td { padding:.9rem 1rem; border-top:1px solid #eff2f7; vertical-align:middle; }
        .report-table thead th { background:#f8fafc; color:#475569; font-size:.78rem; text-transform:uppercase; letter-spacing:.08em; }
        .status-badge { display:inline-flex; align-items:center; padding:.35rem .7rem; border-radius:999px; font-size:.75rem; font-weight:700; }
        .badge-paid { background:#ecfdf5; color:#166534; }
        .badge-pending { background:#fef3c7; color:#92400e; }
        .badge-refunded { background:#f8f0fc; color:#6d28d9; }
        .badge-none { background:#f1f5f9; color:#475569; }
        .money { font-weight:700; color:#134e4a; }
        @media (max-width: 1100px) { .summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 760px) { .report-filters { grid-template-columns: 1fr; } .report-header { align-items:flex-start; } .report-table { min-width: 900px; } }
        @media print { nav, .report-filters, .report-actions, .report-header { display:none !important; } .report-shell { margin-top:0; } }
    </style>
</head>
<body<?php echo $isAccountant ? ' class="accountant"' : ''; ?>>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php $activePage = 'payment-report'; ?>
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

    <main class="report-shell">
        <div class="container">
            <section class="panel-report">
                <div class="report-header">
                    <div>
                        <h1 class="report-title">Payment Report</h1>
                        <p class="report-subtitle">Current booking payment status, balances, receipt references, verification state, and admin confirmation details.</p>
                    </div>
                    <div class="report-actions">
                        <button class="btn btn-outline-primary btn-sm" type="button" onclick="window.print();"><i class="bi bi-printer"></i> Print</button>
                        <button class="btn btn-outline-success btn-sm" type="button" onclick="exportPaymentCsv('payment-report.csv');"><i class="bi bi-file-earmark-spreadsheet"></i> Export CSV</button>
                        <button class="btn btn-outline-secondary btn-sm" type="button" onclick="exportPaymentCsv('payment-report.xls');"><i class="bi bi-file-earmark-text"></i> Export Excel</button>
                    </div>
                </div>

                <div class="summary-grid">
                    <div class="summary-card"><div class="label">Total Payments</div><div class="value"><?php echo number_format((int) ($summary['total_payments'] ?? 0)); ?></div></div>
                    <div class="summary-card"><div class="label">Total Amount</div><div class="value"><?php echo 'Nu ' . number_format((float) ($summary['total_amount'] ?? 0), 0); ?></div></div>
                    <div class="summary-card"><div class="label">Advance Paid</div><div class="value"><?php echo 'Nu ' . number_format((float) ($summary['total_advance'] ?? 0), 0); ?></div></div>
                    <div class="summary-card"><div class="label">Remaining Balance</div><div class="value"><?php echo 'Nu ' . number_format((float) ($summary['total_remaining'] ?? 0), 0); ?></div></div>
                    <div class="summary-card"><div class="label">Approved Payments</div><div class="value"><?php echo number_format((int) ($summary['approved_count'] ?? 0)); ?></div></div>
                </div>

                <form method="get" class="report-filters">
                    <div>
                        <label for="from">From</label>
                        <input id="from" type="date" name="from" value="<?php echo h($dateFrom); ?>">
                    </div>
                    <div>
                        <label for="to">To</label>
                        <input id="to" type="date" name="to" value="<?php echo h($dateTo); ?>">
                    </div>
                    <div>
                        <label for="status">Payment Status</label>
                        <select id="status" name="status">
                            <?php foreach ($allowedStatus as $opt): ?>
                                <option value="<?php echo h($opt); ?>"<?php echo $status === $opt ? ' selected' : ''; ?>><?php echo h(ucwords(str_replace(['_', '-'], ' ', $opt))); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="hall">Hall</label>
                        <input id="hall" type="text" name="hall" placeholder="Hall name" value="<?php echo h($hall); ?>">
                    </div>
                    <div>
                        <label for="q">Search</label>
                        <input id="q" type="search" name="q" placeholder="Booking, customer, journal, receipt" value="<?php echo h($search); ?>">
                    </div>
                    <div>
                        <label>&nbsp;</label>
                        <button class="btn btn-rim btn-sm w-100" type="submit"><i class="bi bi-funnel-fill me-1"></i> Apply</button>
                    </div>
                </form>

                <div class="table-shell">
                    <table class="report-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Booking</th>
                                <th>Hall</th>
                                <th>Customer</th>
                                <th>Total</th>
                                <th>Advance</th>
                                <th>Remaining</th>
                                <th>Payment Status</th>
                                <th>Payment Date</th>
                                <th>Receipt / Journal</th>
                                <th>Accountant</th>
                                <th>Admin</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($total === 0): ?>
                                <tr><td colspan="12" class="small-muted text-center py-4">No payment records found for this filter.</td></tr>
                            <?php else: ?>
                                <?php foreach ($rows as $row): ?>
                                    <?php
                                        $paymentId = (int) ($row['payment_id'] ?? 0);
                                        $bookingId = (int) ($row['booking_id'] ?? 0);
                                        $amount = number_format((float) ($row['amount'] ?? $row['payment_amount'] ?? 0), 0);
                                        $advance = number_format((float) ($row['advance_paid_amount'] ?? 0), 0);
                                        $remaining = number_format((float) ($row['remaining_balance_amount'] ?? 0), 0);
                                        $paymentDateRaw = (string) ($row['payment_date'] ?? '');
                                        $paymentDate = $paymentDateRaw !== '' && strtotime($paymentDateRaw) !== false ? date('d M Y', strtotime($paymentDateRaw)) : '-';
                                        $receiptRef = trim((string) ($row['receipt_number'] ?? '')) !== '' ? (string) $row['receipt_number'] : ((string) ($row['journal_number'] ?? '') ?: '-');
                                        $accountantVerified = in_array(strtolower(trim((string) $row['payment_status'])), ['payment successful', 'payment approved', 'payment verified', 'payment confirmed'], true);
                                        $adminConfirmed = in_array(strtolower(trim((string) $row['booking_status'])), ['approved', 'confirmed', 'completed'], true) || in_array(strtolower(trim((string) $row['final_booking_status'])), ['approved', 'confirmed', 'completed'], true);
                                    ?>
                                    <tr>
                                        <td><?php echo $paymentId; ?></td>
                                        <td><a class="ref-link" href="hall-detail.php?id=<?php echo $bookingId; ?>">#<?php echo $bookingId; ?></a></td>
                                        <td><?php echo h($row['hall_name'] ?? '-'); ?></td>
                                        <td><?php echo h($row['customer_name'] ?? '-'); ?></td>
                                        <td class="money">Nu <?php echo $amount; ?></td>
                                        <td class="money">Nu <?php echo $advance; ?></td>
                                        <td class="money">Nu <?php echo $remaining; ?></td>
                                        <td><?php echo format_status_badge((string) ($row['payment_status'] ?? '-')); ?></td>
                                        <td><?php echo $paymentDate; ?></td>
                                        <td><?php echo h($receiptRef); ?></td>
                                        <td><?php echo $accountantVerified ? '<span class="status-badge badge-paid">Verified</span>' : '<span class="status-badge badge-pending">Pending</span>'; ?></td>
                                        <td><?php echo $adminConfirmed ? '<span class="status-badge badge-paid">Confirmed</span>' : '<span class="status-badge badge-pending">Pending</span>'; ?></td>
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
    <script>
        function exportPaymentCsv(filename) {
            var rows = Array.from(document.querySelectorAll('.report-table tr'));
            var csv = rows.map(function (row) {
                return Array.from(row.querySelectorAll('th,td')).map(function (cell) {
                    return '"' + cell.innerText.trim().replace(/"/g, '""') + '"';
                }).join(',');
            }).join('\n');
            var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            var link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = filename;
            link.click();
            URL.revokeObjectURL(link.href);
        }
    </script>
</body>
</html>
