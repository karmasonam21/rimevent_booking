<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

require_login();

$role = (string) current_user_role();
if (!in_array($role, ['accountant', 'admin', 'admin_state_manager', 'director'], true)) {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$isAccountant = ($role === 'accountant');
$accountantId = current_user_id();

$dateFrom = $_GET['from'] ?? '';
$dateTo = $_GET['to'] ?? '';
$prevFilter = $_GET['prev'] ?? 'all';
$customerFilter = trim((string) ($_GET['customer'] ?? ''));
$allowedPrev = ['all', 'pending', 'approved', 'payment_confirmed', 'paid', 'cancelled', 'canceled', 'rejected'];
if (!in_array($prevFilter, $allowedPrev, true)) {
    $prevFilter = 'all';
}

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
    <title>Refund History | RIM Event Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <link rel="stylesheet" href="navbar.css">
    <style>
        :root {
            --bg: #07111f;
            --panel: rgba(12, 20, 35, 0.92);
            --panel-border: rgba(255,255,255,0.06);
            --text: #dbe8f6;
            --muted: #93aac6;
        }

        body { background: #ffffff; color: #1a1a1a; font-family: "Times New Roman", Times, serif; }
        .panel-refunds { background: #ffffff; border: 1px solid #e6e6e6; box-shadow: none; color: #1a1a1a; }
        .refunds-table th, .refunds-table td { border-bottom: 1px solid #f1f1f1; color: #222; }

        .refunds-shell { margin-top: 5.8rem; }
        .panel-refunds {
            border-radius: 14px;
            padding: 1rem;
        }
        .refunds-header { display:flex; align-items:center; justify-content:space-between; gap:1rem; margin-bottom: .75rem; }
        .refunds-title { font-size: 1.05rem; letter-spacing: .04em; color: #555; }

        .refunds-table { width:100%; border-collapse: collapse; min-width: 900px; }
        .refunds-table th, .refunds-table td { padding: .7rem .6rem; font-size: .95rem; }
        .refunds-table thead th { color: #64748b; font-size: .78rem; text-transform: uppercase; letter-spacing: .08em; }

        @media (max-width: 991px) { .refunds-table { min-width: 720px; } }
        @media (max-width: 640px) { .refunds-shell { padding: 0 0.5rem; } }

        /* Make the refunds panel full-screen (under the fixed navbar) */
        .refunds-shell > .container { max-width: 100%; padding: 0; }
        .panel-refunds { width: 100vw; height: calc(100vh - 5.8rem); border-radius: 0; display:flex; flex-direction:column; }
        .panel-refunds .refunds-header { flex: 0 0 auto; }
        .table-shell { flex: 1 1 auto; overflow: auto; }
        .refunds-table { min-width: 0; }
        .refund-filters { display:flex; flex-wrap:wrap; gap:0.6rem; align-items:center; margin: 0.25rem 0 0.9rem; }
        .refund-filters label { font-size: 0.8rem; color: #64748b; text-transform: uppercase; letter-spacing: 0.08em; }
        .refund-filters input, .refund-filters select { height: 36px; border-radius: 8px; border: 1px solid #e6e6e6; padding: 0 0.6rem; }
        .refund-filters .btn { height: 36px; }
        .refund-actions { display:flex; gap:.55rem; align-items:center; flex-wrap:wrap; }
        @media print {
            nav, .navbar, .rim-navbar, .refund-filters, .refund-actions { display: none !important; }
            .refunds-shell { margin-top: 0; padding: 0; }
            .panel-refunds { height: auto; width: 100%; border: 0; }
            .table-shell { overflow: visible; }
            body { background: #fff; }
        }
    </style>
</head>
<body<?php echo $isAccountant ? ' class="accountant"' : ''; ?>>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php $activePage = 'refunds'; ?>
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

    <main class="refunds-shell">
        <div class="container">
            <?php
            $query =
                "SELECT pr.id AS refund_id, pr.booking_id, pr.journal_number, pr.note, pr.previous_status, pr.refunded_at, u.name AS refunded_by_name, b.total_price, b.payment_amount, u2.name AS customer_name, h.name AS hall_name
                 FROM payment_refunds pr
                 LEFT JOIN users u ON u.id = pr.refunded_by_user_id
                 LEFT JOIN bookings b ON b.id = pr.booking_id
                 LEFT JOIN users u2 ON u2.id = b.user_id
                 LEFT JOIN halls h ON h.id = b.hall_id
                 WHERE DATE(pr.refunded_at) BETWEEN :dateFrom AND :dateTo";

            $params = [':dateFrom' => $dateFrom, ':dateTo' => $dateTo];
            if ($prevFilter !== 'all') {
                $query .= " AND pr.previous_status = :prev";
                $params[':prev'] = $prevFilter;
            }
            if ($customerFilter !== '') {
                $query .= " AND u2.name LIKE :customer";
                $params[':customer'] = '%' . $customerFilter . '%';
            }

            $query .= " ORDER BY b.created_at DESC, b.id DESC LIMIT 200";
            $stmt = $pdo->prepare($query);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            $total = count($rows);
            ?>

            <section class="panel-refunds">
                <div class="refunds-header">
                    <div>
                        <div class="refunds-title">Refund Records</div>
                        <div class="small-muted">Audit of processed refunds</div>
                    </div>
                    <div class="refund-actions">
                        <button class="btn btn-sm <?php echo $isAccountant ? 'btn-outline-dark' : 'btn-outline-light'; ?>" type="button" id="downloadCsvBtn">Download CSV</button>
                        <button class="btn btn-sm <?php echo $isAccountant ? 'btn-outline-dark' : 'btn-outline-light'; ?>" type="button" onclick="window.print()">Print Report</button>
                        <a class="btn btn-sm <?php echo $isAccountant ? 'btn-outline-dark' : 'btn-outline-light'; ?>" href="transaction-report.php">Back to Transaction Report</a>
                        <div class="payments-count"><?php echo $total; ?> record(s)</div>
                    </div>
                </div>

                <form method="get" class="refund-filters">
                    <div>
                        <label for="from">From</label><br>
                        <input id="from" type="date" name="from" value="<?php echo htmlspecialchars($dateFrom, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div>
                        <label for="to">To</label><br>
                        <input id="to" type="date" name="to" value="<?php echo htmlspecialchars($dateTo, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div>
                        <label for="customer">Customer</label><br>
                        <input id="customer" type="text" name="customer" placeholder="Search name" value="<?php echo htmlspecialchars($customerFilter, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div>
                        <label for="prev">Previous Status</label><br>
                        <select id="prev" name="prev">
                            <?php foreach ($allowedPrev as $opt): ?>
                                <option value="<?php echo htmlspecialchars($opt, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $prevFilter === $opt ? ' selected' : ''; ?>>
                                    <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $opt)), ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label>&nbsp;</label><br>
                        <button class="btn btn-sm <?php echo $isAccountant ? 'btn-outline-dark' : 'btn-outline-light'; ?>" type="submit">Apply</button>
                    </div>
                </form>

                <div class="table-shell overflow-auto">
                    <table class="refunds-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>REF</th>
                                <th>EVENT</th>
                                <th>HALL</th>
                                <th>CUSTOMER</th>
                                <th>AMOUNT</th>
                                <th>REFUNDED AT</th>
                                <th>JOURNAL</th>
                                <th>NOTE</th>
                                <th>BY</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($total === 0): ?>
                                <tr><td colspan="10" class="small-muted">No refund records found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($rows as $r): ?>
                                    <?php
                                        $id = (int) ($r['refund_id'] ?? 0);
                                        $bookingId = (int) ($r['booking_id'] ?? 0);
                                        $year = date('Y', strtotime((string) ($r['refunded_at'] ?? date('Y-m-d'))));
                                        $ref = sprintf('RFN%s%04d', $year, $id);
                                        $eventLabel = 'Event #' . $bookingId;
                                        $hall = htmlspecialchars((string) ($r['hall_name'] ?? '-'), ENT_QUOTES, 'UTF-8');
                                        $customer = htmlspecialchars((string) ($r['customer_name'] ?? '-'), ENT_QUOTES, 'UTF-8');
                                        $amount = (float) ($r['payment_amount'] ?? $r['total_price'] ?? 0.0);
                                        $refundedAt = date('d M Y H:i', strtotime((string) ($r['refunded_at'] ?? '')));
                                        $journal = htmlspecialchars((string) ($r['journal_number'] ?? '-'), ENT_QUOTES, 'UTF-8');
                                        $note = htmlspecialchars((string) ($r['note'] ?? ''), ENT_QUOTES, 'UTF-8');
                                        $by = htmlspecialchars((string) ($r['refunded_by_name'] ?? '-'), ENT_QUOTES, 'UTF-8');
                                    ?>
                                    <tr>
                                        <td>#<?php echo $id; ?></td>
                                        <td><a class="ref-link" href="hall-detail.php?id=<?php echo $bookingId; ?>"><?php echo $ref; ?></a></td>
                                        <td class="event-title"><?php echo htmlspecialchars($eventLabel, ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo $hall; ?></td>
                                        <td><?php echo $customer; ?></td>
                                        <td class="money">Nu <?php echo number_format($amount, 0); ?></td>
                                        <td><?php echo $refundedAt; ?></td>
                                        <td><?php echo $journal; ?></td>
                                        <td><?php echo $note; ?></td>
                                        <td><?php echo $by; ?></td>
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
            var rows = Array.from(document.querySelectorAll('.refunds-table tr'));
            var csv = rows.map(function (row) {
                return Array.from(row.querySelectorAll('th,td')).map(function (cell) {
                    return '"' + cell.innerText.trim().replace(/"/g, '""') + '"';
                }).join(',');
            }).join('\n');
            var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            var link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = 'refund-records.csv';
            link.click();
            URL.revokeObjectURL(link.href);
        });
    </script>
</body>
</html>
