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

$dateFrom = $_GET['from'] ?? '';
$dateTo = $_GET['to'] ?? '';

if ($dateFrom === '' || $dateTo === '') {
    $dateFrom = date('Y-01-01');
    $dateTo = date('Y-m-d');
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Transaction Report | RIM Event Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <link rel="stylesheet" href="navbar.css">
    <style>
        body { background: #ffffff; color: #1a1a1a; font-family: "Times New Roman", Times, serif; }
        .panel-report { background: #ffffff; border: 1px solid #e6e6e6; box-shadow: none; color: #1a1a1a; }
        .report-table th, .report-table td { border-bottom: 1px solid #f1f1f1; color: #222; }
        .report-shell { margin-top: 5.8rem; }
        .panel-report { border-radius: 14px; padding: 1rem; }
        .report-header { display:flex; align-items:center; justify-content:space-between; gap:1rem; margin-bottom: .75rem; }
        .report-title { font-size: 1.05rem; letter-spacing: .04em; color: #555; }
        .small-muted { color: #555; }
        .report-table { width:100%; border-collapse: collapse; min-width: 0; }
        .report-table th, .report-table td { padding: .7rem .6rem; font-size: .95rem; }
        .report-table thead th { color: #64748b; font-size: .78rem; text-transform: uppercase; letter-spacing: .08em; }
        .report-shell > .container { max-width: 100%; padding: 0; }
        .panel-report { width: 100vw; height: calc(100vh - 5.8rem); border-radius: 0; display:flex; flex-direction:column; }
        .panel-report .report-header { flex: 0 0 auto; }
        .table-shell { flex: 1 1 auto; overflow: auto; }
        .report-filters { display:flex; flex-wrap:wrap; gap:0.6rem; align-items:center; margin: 0.25rem 0 0.9rem; }
        .report-filters label { font-size: 0.8rem; color: #64748b; text-transform: uppercase; letter-spacing: 0.08em; }
        .report-filters input, .report-filters select { height: 36px; border-radius: 8px; border: 1px solid #e6e6e6; padding: 0 0.6rem; }
        .report-filters .btn { height: 36px; }
        .report-actions { display:flex; gap:.55rem; align-items:center; flex-wrap:wrap; }
        .ref-link { color: #0d6efd; }
        .money { color: #166534; font-weight:700; }
        .event-title { font-weight:700; color: #111827; }
        @media (max-width: 991px) { .report-table { min-width: 980px; } }
        @media (max-width: 640px) { .report-shell { padding: 0 0.5rem; } }
        @media print {
            nav, .navbar, .rim-navbar, .report-filters, .report-actions { display: none !important; }
            .report-shell { margin-top: 0; padding: 0; }
            .panel-report { height: auto; width: 100%; border: 0; }
            .table-shell { overflow: visible; }
            body { background: #fff; }
        }
    </style>
</head>
<body<?php echo $isAccountant ? ' class="accountant"' : ''; ?>>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php $activePage = 'transactions'; ?>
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
            <?php
            $actionFilter = strtolower(trim((string) ($_GET['action'] ?? 'all')));
            $actorFilter = strtolower(trim((string) ($_GET['actor'] ?? 'all')));
            $search = trim((string) ($_GET['q'] ?? ''));
            $allowedActions = ['all', 'payment_confirmed', 'payment_verified', 'balance_payment_confirmed'];
            $allowedActors = ['all', 'accountant'];

            $query =
                "SELECT pt.id AS transaction_id,
                        pt.booking_id,
                        pt.payment_id,
                        pt.action_type,
                        pt.action_detail,
                        pt.amount,
                        pt.previous_status,
                        pt.new_status,
                        pt.journal_number,
                        pt.reference_number,
                        pt.actor_role,
                        pt.actor_user_id,
                        pt.created_at,
                        u.name AS customer_name,
                        u.email AS customer_email,
                        h.name AS hall_name,
                        actor.name AS confirming_accountant,
                        p.method AS payment_method,
                        p.payment_status AS payment_status,
                        b.total_price,
                        b.payment_amount
                 FROM payment_transactions pt
                 LEFT JOIN bookings b ON b.id = pt.booking_id
                 LEFT JOIN halls h ON h.id = b.hall_id
                 LEFT JOIN users u ON u.id = pt.user_id
                 LEFT JOIN users actor ON actor.id = pt.actor_user_id
                 LEFT JOIN payments p ON p.booking_id = pt.booking_id
                 WHERE pt.created_at BETWEEN :dateFrom AND :dateTo
                 AND pt.action_type IN ('payment_confirmed', 'payment_verified', 'balance_payment_confirmed')";

            $params = [':dateFrom' => $dateFrom . ' 00:00:00', ':dateTo' => $dateTo . ' 23:59:59'];
            
            if ($search !== '') {
                $query .= " AND (
                        pt.journal_number LIKE :search OR
                        pt.reference_number LIKE :search OR
                        u.name LIKE :search OR
                        u.email LIKE :search OR
                        h.name LIKE :search OR
                        actor.name LIKE :search OR
                        b.id LIKE :search
                    )";
                $params[':search'] = '%' . $search . '%';
            }

            $query .= " ORDER BY pt.created_at DESC, pt.id DESC LIMIT 500";
            $stmt = $pdo->prepare($query);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            $total = count($rows);
            ?>

            <section class="panel-report">
                <div class="report-header">
                    <div>
                        <div class="report-title">Transaction Report</div>
                        <div class="small-muted">Payments confirmed and finalized by the Accountant.</div>
                    </div>
                    <div class="report-actions">
                        <button class="btn btn-sm <?php echo $isAccountant ? 'btn-outline-dark' : 'btn-outline-light'; ?>" type="button" id="downloadCsvBtn">Download CSV</button>
                        <button class="btn btn-sm <?php echo $isAccountant ? 'btn-outline-dark' : 'btn-outline-light'; ?>" type="button" onclick="window.print()">Print Report</button>
                        <a class="btn btn-sm <?php echo $isAccountant ? 'btn-outline-dark' : 'btn-outline-light'; ?>" href="payment-report.php">Payment Report</a>
                        <div class="payments-count"><?php echo $total; ?> confirmed transaction(s)</div>
                    </div>
                </div>

                <form method="get" class="report-filters">
                    <div>
                        <label for="from">From</label><br>
                        <input id="from" type="date" name="from" value="<?php echo htmlspecialchars($dateFrom, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div>
                        <label for="to">To</label><br>
                        <input id="to" type="date" name="to" value="<?php echo htmlspecialchars($dateTo, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div style="flex: 1 1 auto; display: flex; gap: 0.5rem; align-items: flex-end;">
                        <div style="flex: 1; min-width: 200px;">
                            <label for="q">Search</label><br>
                            <input id="q" type="search" name="q" placeholder="Search booking ID, customer, hall, journal #" value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>" style="width: 100%;">
                        </div>
                        <button class="btn btn-sm btn-success" type="submit" style="flex-shrink: 0;">
                            <i class="bi bi-search"></i> Search
                        </button>
                        <?php if ($search !== ''): ?>
                            <a href="transaction-report.php?from=<?php echo urlencode($dateFrom); ?>&to=<?php echo urlencode($dateTo); ?>" class="btn btn-sm btn-outline-secondary" style="flex-shrink: 0;">Clear</a>
                        <?php endif; ?>
                    </div>
                </form>
                <?php if ($search !== ''): ?>
                    <div style="padding: 0.5rem 0; color: #666; font-size: 0.9rem;">
                        <strong>Search results for:</strong> "<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>"
                    </div>
                <?php endif; ?>

                <div class="table-shell overflow-auto">
                    <table class="report-table">
                        <thead>
                            <tr>
                                <th>Booking ID</th>
                                <th>Customer</th>
                                <th>Hall</th>
                                <th>Paid Amount</th>
                                <th>Payment Method</th>
                                <th>Journal/Receipt #</th>
                                <th>Confirmed By</th>
                                <th>Confirmation Date & Time</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($total === 0): ?>
                                <tr><td colspan="9" class="small-muted">No confirmed transactions found in the selected date range.</td></tr>
                            <?php else: ?>
                                <?php foreach ($rows as $r): ?>
                                    <?php
                                        $bookingId = (int) ($r['booking_id'] ?? 0);
                                        $createdAt = (string) ($r['created_at'] ?? '');
                                        $reference = htmlspecialchars((string) ($r['reference_number'] ?? $r['journal_number'] ?? '-'), ENT_QUOTES, 'UTF-8');
                                        $amount = isset($r['amount']) ? number_format((float) $r['amount'], 2) : (isset($r['payment_amount']) ? number_format((float) $r['payment_amount'], 2) : '-');
                                        $paidAmount = (float) ($r['amount'] ?? $r['payment_amount'] ?? 0);
                                        $hall = htmlspecialchars((string) ($r['hall_name'] ?? '-'), ENT_QUOTES, 'UTF-8');
                                        $customer = htmlspecialchars((string) ($r['customer_name'] ?? '-'), ENT_QUOTES, 'UTF-8');
                                        $confirmedBy = htmlspecialchars((string) ($r['confirming_accountant'] ?? 'Accountant'), ENT_QUOTES, 'UTF-8');
                                        $paymentMethod = htmlspecialchars((string) ($r['payment_method'] ?? 'Not Specified'), ENT_QUOTES, 'UTF-8');
                                        $paymentStatus = htmlspecialchars((string) ($r['payment_status'] ?? $r['new_status'] ?? 'Confirmed'), ENT_QUOTES, 'UTF-8');
                                        $actionType = (string) ($r['action_type'] ?? '');
                                        $actionLabel = match($actionType) {
                                            'payment_confirmed' => 'Payment Confirmed',
                                            'payment_verified' => 'Payment Verified',
                                            'balance_payment_confirmed' => 'Balance Confirmed',
                                            default => 'Confirmed'
                                        };
                                    ?>
                                    <tr>
                                        <td><a class="ref-link" href="admin-manage-halls.php?highlight_booking=<?php echo $bookingId; ?>">#<?php echo $bookingId; ?></a></td>
                                        <td><?php echo $customer; ?></td>
                                        <td><?php echo $hall; ?></td>
                                        <td class="money"><?php echo $amount !== '-' ? 'Nu ' . $amount : '-'; ?></td>
                                        <td><?php echo $paymentMethod; ?></td>
                                        <td><?php echo $reference; ?></td>
                                        <td><?php echo $confirmedBy; ?></td>
                                        <td><?php echo $createdAt !== '' ? date('d M Y H:i', strtotime($createdAt)) : '-'; ?></td>
                                        <td><span class="badge bg-success"><?php echo $actionLabel; ?></span></td>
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
        document.getElementById('downloadCsvBtn').addEventListener('click', function () {
            var rows = Array.from(document.querySelectorAll('.report-table tr'));
            var csv = rows.map(function (row) {
                return Array.from(row.querySelectorAll('th,td')).map(function (cell) {
                    return '"' + cell.innerText.trim().replace(/"/g, '""') + '"';
                }).join(',');
            }).join('\n');
            var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            var link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = 'transaction-records.csv';
            link.click();
            URL.revokeObjectURL(link.href);
        });
    </script>
</body>
</html>
