<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/csrf.php';
require __DIR__ . '/status.php';

require_login();

$role = (string) current_user_role();
$canViewPayments = in_array($role, ['accountant', 'admin', 'admin_state_manager', 'director'], true);
$isAccountant = ($role === 'accountant');

if (!$canViewPayments) {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');

$accountantId = current_user_id();
$paymentView = strtolower(trim((string) ($_GET['view'] ?? 'confirm')));
if (!in_array($paymentView, ['confirm', 'confirmed'], true)) {
    $paymentView = 'confirm';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payments | RIM Event Booking</title>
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
            --gold: #f0b429;
            --green: #16a34a;
            --purple: #7c3aed;
            --accent: rgba(240,180,41,0.08);
        }

        body { background: #ffffff; color: #1a1a1a; font-family: "Times New Roman", Times, serif; }

        .panel-payments { background: #ffffff; border: 1px solid #e6e6e6; box-shadow: none; color: #1a1a1a; }
        .payments-title, .small-muted, .payments-count { color: #555; }
        .payments-table th, .payments-table td { border-bottom: 1px solid #f1f1f1; color: #222; }
        .payments-table tbody tr:hover { background: #f8fafc; }
        .ref-link { color: #0d6efd; }
        .action-btn { border:1px solid rgba(0,0,0,0.08); color:#333; background:#fff; }

        a { text-decoration: none; }


        .payments-shell { margin-top: 5.8rem; }
        .panel-payments {
            border-radius: 14px;
            padding: 1rem;
        }

        .payments-header {
            display:flex; align-items:center; justify-content:space-between; gap:1rem; margin-bottom: .75rem;
        }
        .payments-title { font-size: 1.05rem; letter-spacing: .04em; }
        .payments-count { font-size: .9rem; }

        .payments-table { width:100%; border-collapse: collapse; min-width: 1020px; }
        .payments-table th, .payments-table td { padding: .9rem .85rem; font-size: .95rem; }
        .payments-table thead th { color: #64748b; font-size: .78rem; text-transform: uppercase; letter-spacing: .08em; }

        .ref-link { text-decoration:none; font-size:.88rem; }
        .proof-thumb-link { display: inline-flex; align-items: center; justify-content: center; width: 72px; height: 48px; border-radius: 6px; overflow: hidden; border: 1px solid #e2e8f0; background: #f1f5f9; }
        .proof-thumb-link img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .proof-preview-link { display: none; width: 100%; margin-top: .35rem; border-radius: 8px; overflow: hidden; border: 1px solid #e2e8f0; background: #f8fafc; }
        .proof-preview-link img { display: block; width: 100%; max-height: 180px; object-fit: contain; }
        .proof-preview-stack { display: grid; gap: .75rem; }
        .event-title { font-weight:700; color: #111827; }
        .money { color: #166534; font-weight:700; }

        .badge-paid { background: rgba(16,185,129,0.12); color:#86efac; }
        .badge-pending { background: rgba(245,158,11,0.12); color:#ffd79a; }
        .badge-refunded { background: rgba(124,58,237,0.12); color:#d6bbff; }
        .badge-none { background: rgba(241,245,249,0.9); color:#475569; }

        .payment-actions { min-width: 260px; }
        .payment-actions-inner { display: flex; align-items: center; gap: .35rem; flex-wrap: nowrap; white-space: nowrap; }
        .action-btn { padding:.35rem .6rem; border-radius:8px; white-space: nowrap; border: 1px solid #cbd5e1; background: #ffffff; color: #0f172a; font-weight: 700; transition: background .15s ease, border-color .15s ease, color .15s ease; }
        .action-btn:hover:not(:disabled) { background: #f8fafc; border-color: #94a3b8; }
        .view-payment-btn,
        .voucher-view-btn { border-color: #2563eb; color: #1d4ed8; }
        .confirm-btn, .balance-confirm-btn { border-color: #16a34a; color: #166534; }
        .action-btn:disabled { opacity: .55; cursor: not-allowed; }
        .refund-btn { border-color: #f59e0b; color: #92400e; }
        .payment-view { display: none; }
        .payment-view.active { display: block; }
        .payment-tabs { display: inline-flex; align-items: center; gap: .4rem; flex-wrap: wrap; }
        .payment-tab-btn { border: 1px solid #cbd5e1; background: #fff; color: #0f172a; border-radius: 8px; padding: .38rem .7rem; font-weight: 700; }
        .payment-tab-btn.active { background: #dcfce7; border-color: #22c55e; color: #166534; }
        .confirmed-summary { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; padding: .85rem 1rem; margin: 0 .25rem 1rem; border: 1px solid #bbf7d0; border-radius: 8px; background: #f0fdf4; }
        .confirmed-total { color: #166534; font-size: 1.12rem; font-weight: 800; }
        .confirmed-filters { display: grid; grid-template-columns: minmax(180px, 1.5fr) minmax(150px, .8fr) minmax(150px, .8fr) auto; gap: .65rem; align-items: end; margin: 0 .25rem 1rem; }
        .confirmed-filters label { font-size: .78rem; color: #64748b; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; }
        .confirmed-table { min-width: 920px; }
        .payment-mode-toggle .btn { border-radius: 0; min-width: 145px; }
        .payment-mode-toggle .btn:first-of-type { border-radius: 8px 0 0 8px; }
        .payment-mode-toggle .btn:last-of-type { border-radius: 0 8px 8px 0; }
        .receipt-voucher {
            width: min(100%, 620px);
            margin: 0.6rem auto 0;
            background: #ffffff;
            color: #111827;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            padding: 1.1rem 1.25rem;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.08);
            font-family: "Times New Roman", Times, serif;
        }
        .receipt-voucher-header {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 1rem;
            border-bottom: 1px solid #111827;
            padding-bottom: 0.55rem;
            margin-bottom: 0.75rem;
        }
        .receipt-voucher-org {
            text-align: center;
            font-size: 0.78rem;
            line-height: 1.18;
        }
        .receipt-voucher-org strong {
            display: block;
            font-size: 0.9rem;
        }
        .receipt-voucher-title {
            margin-top: 0.5rem;
            font-weight: 800;
            text-decoration: underline;
        }
        .receipt-voucher-meta {
            min-width: 170px;
            font-size: 0.82rem;
            line-height: 1.45;
        }
        .receipt-voucher-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.86rem;
        }
        .receipt-voucher-table th,
        .receipt-voucher-table td {
            padding: 0.4rem 0.35rem;
            vertical-align: top;
            border-bottom: 1px solid #e5e7eb;
        }
        .receipt-voucher-table th:last-child,
        .receipt-voucher-table td:last-child {
            width: 145px;
            text-align: right;
            border-left: 1px solid #111827;
            font-weight: 800;
        }
        .receipt-voucher-line {
            margin: 0.65rem 0 0;
            font-size: 0.84rem;
        }
        .receipt-voucher-footer {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1.5rem;
            margin-top: 1.75rem;
            font-size: 0.82rem;
        }
        .receipt-signature {
            border-top: 1px solid #111827;
            padding-top: 0.35rem;
            text-align: center;
        }


        @media (max-width: 991px) { .payments-table { min-width: 720px; } }
        @media (max-width: 767px) { .confirmed-filters { grid-template-columns: 1fr; } }
        @media (min-width: 768px) { .proof-preview-stack { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 640px) { .payments-shell { padding: 0 0.5rem; } }

        /* Make the payments panel full-screen (under the fixed navbar) */
        .payments-shell > .container { max-width: 100%; padding: 0; }
        .panel-payments { width: 100vw; height: calc(100vh - 5.8rem); border-radius: 0; display:flex; flex-direction:column; }
        .panel-payments .payments-header { flex: 0 0 auto; }
        .table-shell { flex: 1 1 auto; overflow: auto; }
        .payments-table { min-width: 1020px; }
    </style>
</head>
<body<?php echo $isAccountant ? ' class="accountant"' : ''; ?>>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php $activePage = 'payments'; ?>
    <?php if (in_array($role, ['admin', 'admin_state_manager', 'director'], true)): ?>
        <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
            <div class="container">
                <a class="navbar-brand d-flex align-items-center gap-2" href="index.php"><span class="rim-logo-mark"></span><span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span></a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#adminNavbar" aria-controls="adminNavbar" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
                <div class="collapse navbar-collapse" id="adminNavbar">
                    <?php require __DIR__ . '/admin-navbar-links.php'; ?>
                </div>
            </div>
        </nav>
    <?php else: ?>
        <?php require __DIR__ . '/accountant-navbar.php'; ?>
    <?php endif; ?>

    <main class="payments-shell">
        <div class="container">
            <?php
            // Fetch all payment records visible to finance/admin/director roles.
            $query =
                "SELECT p.id AS payment_id, p.booking_id, p.amount, p.payment_amount, p.journal_number, p.payment_proof_path, p.method, p.payment_status, p.booking_status,
                        p.receipt_number AS payment_receipt_number, p.receipt_paid_at, p.payer_name, p.payer_email, p.created_at, p.updated_at,
                        b.payment_proof_path AS booking_payment_proof_path, b.status AS final_booking_status,
                        b.total_price, b.advance_paid_amount, b.remaining_balance_amount, b.balance_payment_status,
                        b.balance_payment_method, b.balance_payment_proof_path, b.balance_journal_number, b.balance_paid_at,
                        b.balance_receipt_number, b.receipt_number AS booking_receipt_number, b.receipt_amount, b.receipt_paid_at AS booking_receipt_paid_at,
                        b.receipt_payer_name, b.receipt_payer_email, b.event_date, COALESCE(b.end_date, b.event_date) AS end_date, b.event_time,
                        u.name AS user_name, u.email AS user_email, h.name AS hall_name
                 FROM payments p
                 LEFT JOIN bookings b ON b.id = p.booking_id
                 LEFT JOIN users u ON u.id = p.user_id
                 LEFT JOIN halls h ON h.id = b.hall_id
                 WHERE 1=1";
            $params = [];
            $query .= " AND COALESCE(NULLIF(p.amount, 0), NULLIF(p.payment_amount, 0), 0) > 0
                AND (
                    LOWER(TRIM(COALESCE(p.payment_status, ''))) = 'payment submitted'
                    OR LOWER(TRIM(COALESCE(p.booking_status, ''))) = 'payment_submitted'
                    OR LOWER(TRIM(COALESCE(p.payment_status, ''))) = 'refund processing'
                    OR LOWER(TRIM(COALESCE(p.booking_status, ''))) = 'refund_processing'
                    OR LOWER(TRIM(COALESCE(b.status, ''))) IN ('payment_submitted', 'awaiting_accountant_verification')
                    OR LOWER(TRIM(COALESCE(b.status, ''))) = 'refund_processing'
                )
                ORDER BY
                b.created_at DESC,
                b.id DESC";
            $stmt = $pdo->prepare($query);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            $total = count($rows);

            $confirmedSearch = trim((string) ($_GET['confirmed_q'] ?? ''));
            $confirmedDate = trim((string) ($_GET['confirmed_date'] ?? ''));
            $confirmedMethod = trim((string) ($_GET['confirmed_method'] ?? ''));
            $confirmedPage = max(1, (int) ($_GET['confirmed_page'] ?? 1));
            $confirmedPerPage = 10;
            $confirmedStatusSql = status_sql_in(PAYMENT_STATUS_APPROVED);
            $confirmedWhere = [
                "LOWER(TRIM(COALESCE(p.payment_status, ''))) IN ({$confirmedStatusSql})",
                "COALESCE(NULLIF(p.amount, 0), NULLIF(p.payment_amount, 0), 0) > 0",
                "LOWER(TRIM(COALESCE(p.payment_status, ''))) NOT IN (" . status_sql_in(array_merge(PAYMENT_STATUS_PENDING, PAYMENT_STATUS_CLOSED, ['payment rejected', 'no payment required', '-'])) . ")",
            ];
            $confirmedParams = [];

            if ($confirmedSearch !== '') {
                $confirmedWhere[] = "(u.name LIKE :confirmed_q OR CAST(p.booking_id AS CHAR) LIKE :confirmed_q)";
                $confirmedParams[':confirmed_q'] = '%' . $confirmedSearch . '%';
            }

            if ($confirmedDate !== '') {
                $confirmedWhere[] = "DATE(COALESCE(p.updated_at, p.receipt_paid_at, p.created_at)) = :confirmed_date";
                $confirmedParams[':confirmed_date'] = $confirmedDate;
            }

            if ($confirmedMethod !== '') {
                $confirmedWhere[] = "LOWER(TRIM(COALESCE(p.method, ''))) = :confirmed_method";
                $confirmedParams[':confirmed_method'] = strtolower($confirmedMethod);
            }

            $confirmedSummarySql = "
                SELECT
                    COUNT(*) AS total_rows,
                    COALESCE(SUM(COALESCE(NULLIF(p.amount, 0), NULLIF(p.payment_amount, 0), 0)), 0) AS total_amount
                FROM payments p
                LEFT JOIN bookings b ON b.id = p.booking_id
                LEFT JOIN users u ON u.id = p.user_id
                LEFT JOIN halls h ON h.id = b.hall_id
                WHERE " . implode(' AND ', $confirmedWhere);
            $confirmedSummaryStmt = $pdo->prepare($confirmedSummarySql);
            $confirmedSummaryStmt->execute($confirmedParams);
            $confirmedSummary = $confirmedSummaryStmt->fetch() ?: [];
            $confirmedTotalRows = (int) ($confirmedSummary['total_rows'] ?? 0);
            $confirmedTotalAmount = (float) ($confirmedSummary['total_amount'] ?? 0);
            $confirmedTotalPages = max(1, (int) ceil($confirmedTotalRows / $confirmedPerPage));
            if ($confirmedPage > $confirmedTotalPages) {
                $confirmedPage = $confirmedTotalPages;
            }
            $confirmedOffset = ($confirmedPage - 1) * $confirmedPerPage;

            $confirmedSql = "
                SELECT
                    p.booking_id,
                    u.name AS customer_name,
                    COALESCE(b.event_name, CONCAT('Event #', p.booking_id)) AS event_name,
                    COALESCE(h.name, '-') AS venue,
                    COALESCE(NULLIF(p.amount, 0), NULLIF(p.payment_amount, 0), 0) AS payment_amount,
                    COALESCE(NULLIF(p.method, ''), '-') AS payment_method,
                    COALESCE(NULLIF(p.journal_number, ''), NULLIF(b.journal_number, ''), '-') AS journal_number,
                    COALESCE(NULLIF(p.receipt_number, ''), NULLIF(b.receipt_number, ''), CONCAT('TXN', p.booking_id)) AS receipt_number,
                    COALESCE(p.updated_at, p.receipt_paid_at, p.created_at) AS payment_date,
                    p.created_at,
                    b.status AS final_booking_status,
                    p.payment_status
                FROM payments p
                LEFT JOIN bookings b ON b.id = p.booking_id
                LEFT JOIN users u ON u.id = p.user_id
                LEFT JOIN halls h ON h.id = b.hall_id
                WHERE " . implode(' AND ', $confirmedWhere) . "
                ORDER BY b.created_at DESC, b.id DESC
                LIMIT {$confirmedPerPage} OFFSET {$confirmedOffset}
            ";
            $confirmedStmt = $pdo->prepare($confirmedSql);
            $confirmedStmt->execute($confirmedParams);
            $confirmedRows = $confirmedStmt->fetchAll();

            $methodStmt = $pdo->query(
                "SELECT DISTINCT COALESCE(NULLIF(method, ''), '-') AS method
                 FROM payments
                 WHERE LOWER(TRIM(COALESCE(payment_status, ''))) IN ({$confirmedStatusSql})
                   AND COALESCE(NULLIF(amount, 0), NULLIF(payment_amount, 0), 0) > 0
                 ORDER BY method"
            );
            $confirmedMethods = array_values(array_filter(array_map(static fn (array $row): string => (string) ($row['method'] ?? ''), $methodStmt->fetchAll())));

            $unpaidBalances = [];
            ?>

            <section class="panel-payments">
                <div class="payments-header">
                    <div>
                        <div class="payments-title">Payment Records</div>
                        <div class="small-muted"><?php echo $isAccountant ? 'Review and confirm full payment records' : 'Review full payment records'; ?></div>
                    </div>
                    <div style="display:flex;gap:1rem;align-items:center;flex-wrap:wrap;">
                        <div class="payment-tabs" role="tablist" aria-label="Payment sections">
                            <button type="button" class="payment-tab-btn <?php echo $paymentView === 'confirm' ? 'active' : ''; ?>" data-payment-tab="confirm">Confirm Payment</button>
                            <button type="button" class="payment-tab-btn <?php echo $paymentView === 'confirmed' ? 'active' : ''; ?>" data-payment-tab="confirmed">Confirmed Payments</button>
                        </div>
                        <div class="payments-count"><?php echo $total; ?> record(s)</div>
                    </div>
                </div>

                <div class="table-shell overflow-auto payment-view <?php echo $paymentView === 'confirm' ? 'active' : ''; ?>" data-payment-section="confirm">
                    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-2 px-1">
                        <div>
                            <strong><?php echo $isAccountant ? 'Confirm Payment' : 'Payment Review'; ?></strong>
                            <div class="small text-muted"><?php echo $isAccountant ? 'Payment proofs awaiting or holding accountant confirmation' : 'Payment proofs and statuses for finance review'; ?></div>
                        </div>
                    </div>
                    <table class="payments-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>REF</th>
                                <th>EVENT</th>
                                <th>HALL</th>
                                <th>USER</th>
                                <th>METHOD</th>
                                <th>AMOUNT</th>
                                <th>PAYMENT DATE</th>
                                <th>SCREENSHOT</th>
                                <th>STATUS</th>
                                <th>ACTION</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($total === 0): ?>
                                <tr><td colspan="11" class="small-muted">No payment records found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($rows as $r): ?>
                                    <?php
                                        $paymentId = (int) ($r['payment_id'] ?? 0);
                                        $bookingId = (int) ($r['booking_id'] ?? 0);
                                        $createdAt = (string) ($r['created_at'] ?? '');
                                        $paymentDateRaw = trim((string) ($r['receipt_paid_at'] ?? '')) ?: $createdAt;
                                        $createdTs = $createdAt !== '' ? strtotime($createdAt) : false;
                                        $paymentDateTs = $paymentDateRaw !== '' ? strtotime($paymentDateRaw) : false;
                                        $year = $createdTs ? date('Y', $createdTs) : date('Y');
                                        $ref = sprintf('TXN%s%04d', $year, $bookingId);
                                        $eventLabel = 'Event #' . $bookingId;
                                        $hall = htmlspecialchars((string) ($r['hall_name'] ?? '-'), ENT_QUOTES, 'UTF-8');
                                        $user = htmlspecialchars((string) ($r['user_name'] ?? '-'), ENT_QUOTES, 'UTF-8');
                                        $method = !empty($r['method']) ? (string) $r['method'] : (((float) ($r['payment_amount'] ?? 0) > 0) ? 'Online' : 'Cash');
                                        $amount = (float) (($r['amount'] ?? 0) > 0 ? $r['amount'] : ($r['payment_amount'] ?? 0));
                                        $date = $paymentDateTs ? date('d M Y', $paymentDateTs) : '-';
                                        $firstProofPath = trim((string) ($r['booking_payment_proof_path'] ?? ''));
                                        $paymentRowProofPath = trim((string) ($r['payment_proof_path'] ?? ''));
                                        if ($firstProofPath === '') {
                                            $firstProofPath = $paymentRowProofPath;
                                        }
                                        $proofPath = $firstProofPath;
                                        $proofIsPdf = $proofPath !== '' && strtolower(pathinfo(parse_url($proofPath, PHP_URL_PATH) ?: $proofPath, PATHINFO_EXTENSION)) === 'pdf';
                                        $status = status_normalize((string) ($r['payment_status'] ?? ''));
                                        $isBalanceSubmitted = false;
                                        $totalPrice = (float) ($r['total_price'] ?? 0);
                                        $advanceAmount = (float) ($r['advance_paid_amount'] ?? 0);
                                        if ($advanceAmount <= 0 && !$isBalanceSubmitted) {
                                            $advanceAmount = (float) ($r['payment_amount'] ?? 0);
                                        }
                                        $remainingAmount = (float) ($r['remaining_balance_amount'] ?? 0);
                                        if ($remainingAmount <= 0 && $totalPrice > $advanceAmount) {
                                            $remainingAmount = max(0.0, $totalPrice - $advanceAmount);
                                        }
                                        $firstHalfPaidRaw = trim((string) ($r['created_at'] ?? ''));
                                        $firstHalfPaidText = $firstHalfPaidRaw !== '' && strtotime($firstHalfPaidRaw) !== false ? date('d M Y, h:i A', strtotime($firstHalfPaidRaw)) : '-';
                                        $balancePaidRaw = trim((string) ($r['balance_paid_at'] ?? ''));
                                        $balanceSubmittedRaw = trim((string) ($r['updated_at'] ?? ''));
                                        $balancePaidText = $balancePaidRaw !== '' && strtotime($balancePaidRaw) !== false
                                            ? date('d M Y, h:i A', strtotime($balancePaidRaw))
                                            : ($isBalanceSubmitted && $balanceSubmittedRaw !== '' && strtotime($balanceSubmittedRaw) !== false ? date('d M Y, h:i A', strtotime($balanceSubmittedRaw)) . ' (submitted)' : '-');
                                        $balanceProofPath = trim((string) ($r['balance_payment_proof_path'] ?? ''));
                                        if ($isBalanceSubmitted && $balanceProofPath !== '') {
                                            $proofPath = $balanceProofPath;
                                        }
                                        $balanceMethod = trim((string) ($r['balance_payment_method'] ?? '')) ?: $method;
                                        $balanceJournal = trim((string) ($r['balance_journal_number'] ?? '')) ?: (string) ($r['journal_number'] ?? '');
                                        $balanceReceipt = trim((string) ($r['balance_receipt_number'] ?? ''));
                                        $receiptNumber = $balanceReceipt !== ''
                                            ? $balanceReceipt
                                            : (trim((string) ($r['payment_receipt_number'] ?? '')) ?: trim((string) ($r['booking_receipt_number'] ?? '')));
                                        if ($receiptNumber === '') {
                                            $receiptNumber = $ref;
                                        }
                                        $receiptAmount = (float) (($r['receipt_amount'] ?? 0) > 0 ? $r['receipt_amount'] : $amount);
                                        $receiptDateRaw = trim((string) ($r['balance_paid_at'] ?? ''))
                                            ?: trim((string) ($r['receipt_paid_at'] ?? ''))
                                            ?: trim((string) ($r['booking_receipt_paid_at'] ?? ''))
                                            ?: trim((string) ($r['created_at'] ?? ''));
                                        $receiptDateText = $receiptDateRaw !== '' && strtotime($receiptDateRaw) !== false
                                            ? date('d-M-y', strtotime($receiptDateRaw))
                                            : '-';
                                        $receiptPrintedText = $receiptDateRaw !== '' && strtotime($receiptDateRaw) !== false
                                            ? date('d-M-y H:i', strtotime($receiptDateRaw))
                                            : date('d-M-y H:i');
                                        $receiptPayer = trim((string) ($r['payer_name'] ?? ''))
                                            ?: trim((string) ($r['receipt_payer_name'] ?? ''))
                                            ?: trim((string) ($r['user_name'] ?? ''));
                                        $receiptPayerEmail = trim((string) ($r['payer_email'] ?? ''))
                                            ?: trim((string) ($r['receipt_payer_email'] ?? ''))
                                            ?: trim((string) ($r['user_email'] ?? ''));
                                        $eventDateRange = trim((string) ($r['event_date'] ?? '')) . ' to ' . trim((string) ($r['end_date'] ?? ''));
                                        $statusClass = payment_status_badge_class($status);
                                        $statusLabel = payment_status_label($status);
                                        $paymentActionLocked = payment_actions_locked($status);
                                        $paymentActionDisabled = $paymentActionLocked ? ' disabled aria-disabled="true"' : '';
                                        $isRefundProcessing = str_replace(' ', '_', strtolower(trim((string) ($r['final_booking_status'] ?? $r['booking_status'] ?? '')))) === 'refund_processing'
                                            || str_replace(' ', '_', strtolower(trim((string) $status))) === 'refund_processing';
                                        $finalVoucherAvailable = status_in((string) ($r['final_booking_status'] ?? ''), ['approved', 'confirmed'])
                                            && status_in((string) ($r['payment_status'] ?? ''), PAYMENT_STATUS_APPROVED);
                                    ?>
                                    <tr id="booking-<?php echo $bookingId; ?>" data-booking-id="<?php echo $bookingId; ?>">
                                        <td>#<?php echo $bookingId; ?></td>
                                        <td><a class="ref-link" href="hall-detail.php?id=<?php echo $bookingId; ?>"><?php echo $ref; ?></a></td>
                                        <td class="event-title"><?php echo htmlspecialchars($eventLabel, ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo $hall; ?></td>
                                        <td><?php echo $user; ?></td>
                                        <td><?php echo $method; ?></td>
                                        <td class="money">Nu <?php echo number_format($amount, 0); ?></td>
                                        <td><?php echo $date; ?></td>
                                        <td>
                                            <?php if ($proofPath !== ''): ?>
                                                <a class="proof-thumb-link" href="<?php echo htmlspecialchars($proofPath, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" title="Open payment screenshot">
                                                    <?php if ($proofIsPdf): ?>
                                                        <i class="bi bi-file-earmark-pdf fs-4"></i>
                                                    <?php else: ?>
                                                        <img src="<?php echo htmlspecialchars($proofPath, ENT_QUOTES, 'UTF-8'); ?>" alt="Payment screenshot for booking #<?php echo $bookingId; ?>">
                                                    <?php endif; ?>
                                                </a>
                                            <?php else: ?>
                                                <span class="small-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge rounded-pill <?php echo $statusClass; ?>"><?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?></span></td>
                                        <td class="payment-actions">
                                            <div class="payment-actions-inner">
                                                <?php if ($finalVoucherAvailable): ?>
                                                    <a class="action-btn voucher-view-btn" href="voucher.php?id=<?php echo $bookingId; ?>"><i class="bi bi-eye"></i> View</a>
                                                <?php else: ?>
                                                    <span class="action-btn" aria-disabled="true"><i class="bi bi-eye"></i> View</span>
                                                <?php endif; ?>
                                                <?php if ($isAccountant): ?>
                                                    <?php if ($isRefundProcessing): ?>
                                                        <button class="action-btn process-refund-btn" data-id="<?php echo $bookingId; ?>">Process Refund</button>
                                                    <?php else: ?>
                                                        <button class="action-btn confirm-btn" data-id="<?php echo $bookingId; ?>"<?php echo $paymentActionDisabled; ?>>Verify Payment</button>
                                                        <button class="action-btn refund-btn" data-id="<?php echo $bookingId; ?>"<?php echo $paymentActionDisabled; ?>>Reject Payment</button>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                                </tbody>
                    </table>
                </div>

                <div class="table-shell overflow-auto payment-view <?php echo $paymentView === 'confirmed' ? 'active' : ''; ?>" data-payment-section="confirmed">
                    <div class="confirmed-summary">
                        <div>
                            <strong>Confirmed Payments</strong>
                            <div class="small text-muted"><?php echo number_format($confirmedTotalRows); ?> payment(s) verified by the accountant</div>
                        </div>
                        <div class="confirmed-total">Nu <?php echo number_format((float) $confirmedTotalAmount, 2); ?></div>
                    </div>

                    <form class="confirmed-filters" method="get" action="payments.php">
                        <input type="hidden" name="view" value="confirmed">
                        <div>
                            <label for="confirmed_q">Search</label>
                            <input class="form-control" type="search" id="confirmed_q" name="confirmed_q" value="<?php echo htmlspecialchars($confirmedSearch, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Customer or booking ID">
                        </div>
                        <div>
                            <label for="confirmed_date">Date</label>
                            <input class="form-control" type="date" id="confirmed_date" name="confirmed_date" value="<?php echo htmlspecialchars($confirmedDate, ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div>
                            <label for="confirmed_method">Method</label>
                            <select class="form-select" id="confirmed_method" name="confirmed_method">
                                <option value="">All methods</option>
                                <?php foreach ($confirmedMethods as $methodOption): ?>
                                    <?php $methodValue = strtolower(trim((string) $methodOption)); ?>
                                    <option value="<?php echo htmlspecialchars($methodValue, ENT_QUOTES, 'UTF-8'); ?>" <?php echo strtolower($confirmedMethod) === $methodValue ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string) $methodOption, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-success" type="submit">Apply</button>
                            <a class="btn btn-outline-secondary" href="payments.php?view=confirmed">Clear</a>
                        </div>
                    </form>

                    <table class="payments-table confirmed-table">
                        <thead>
                            <tr>
                                <th>Booking</th>
                                <th>Customer</th>
                                <th>Event</th>
                                <th>Venue</th>
                                <th>Method</th>
                                <th>Amount</th>
                                <th>Confirmed On</th>
                                <th>Journal</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($confirmedRows)): ?>
                                <tr><td colspan="10" class="small-muted">No confirmed payments found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($confirmedRows as $confirmed): ?>
                                    <?php
                                        $confirmedBookingId = (int) ($confirmed['booking_id'] ?? 0);
                                        $confirmedDateRaw = (string) ($confirmed['payment_date'] ?? '');
                                        $confirmedDateText = $confirmedDateRaw !== '' && strtotime($confirmedDateRaw) !== false ? date('d M Y', strtotime($confirmedDateRaw)) : '-';
                                        $confirmedStatus = payment_status_label((string) ($confirmed['payment_status'] ?? ''));
                                        $confirmedVoucherAvailable = status_in((string) ($confirmed['final_booking_status'] ?? ''), ['approved', 'confirmed']);
                                    ?>
                                    <tr>
                                        <td>#<?php echo $confirmedBookingId; ?></td>
                                        <td><?php echo htmlspecialchars((string) ($confirmed['customer_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($confirmed['event_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($confirmed['venue'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($confirmed['payment_method'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="money">Nu <?php echo number_format((float) ($confirmed['payment_amount'] ?? 0), 2); ?></td>
                                        <td><?php echo htmlspecialchars($confirmedDateText, ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($confirmed['journal_number'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><span class="badge rounded-pill badge-paid"><?php echo htmlspecialchars($confirmedStatus, ENT_QUOTES, 'UTF-8'); ?></span></td>
                                        <td class="payment-actions">
                                            <div class="payment-actions-inner">
                                                <?php if ($confirmedVoucherAvailable): ?>
                                                    <a class="action-btn voucher-view-btn" href="voucher.php?id=<?php echo $confirmedBookingId; ?>"><i class="bi bi-eye"></i> View</a>
                                                <?php else: ?>
                                                    <span class="action-btn" aria-disabled="true"><i class="bi bi-eye"></i> View</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>

                    <?php if ($confirmedTotalPages > 1): ?>
                        <?php
                            $confirmedPageParams = [
                                'view' => 'confirmed',
                                'confirmed_q' => $confirmedSearch,
                                'confirmed_date' => $confirmedDate,
                                'confirmed_method' => $confirmedMethod,
                            ];
                        ?>
                        <nav class="d-flex justify-content-between align-items-center flex-wrap gap-2 px-2 py-3" aria-label="Confirmed payments pagination">
                            <div class="small text-muted">
                                Page <?php echo $confirmedPage; ?> of <?php echo $confirmedTotalPages; ?>
                            </div>
                            <ul class="pagination pagination-sm mb-0">
                                <?php
                                    $prevParams = array_merge($confirmedPageParams, ['confirmed_page' => max(1, $confirmedPage - 1)]);
                                    $nextParams = array_merge($confirmedPageParams, ['confirmed_page' => min($confirmedTotalPages, $confirmedPage + 1)]);
                                ?>
                                <li class="page-item <?php echo $confirmedPage <= 1 ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="payments.php?<?php echo htmlspecialchars(http_build_query($prevParams), ENT_QUOTES, 'UTF-8'); ?>">Previous</a>
                                </li>
                                <?php for ($page = 1; $page <= $confirmedTotalPages; $page++): ?>
                                    <?php $pageParams = array_merge($confirmedPageParams, ['confirmed_page' => $page]); ?>
                                    <li class="page-item <?php echo $page === $confirmedPage ? 'active' : ''; ?>">
                                        <a class="page-link" href="payments.php?<?php echo htmlspecialchars(http_build_query($pageParams), ENT_QUOTES, 'UTF-8'); ?>"><?php echo $page; ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?php echo $confirmedPage >= $confirmedTotalPages ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="payments.php?<?php echo htmlspecialchars(http_build_query($nextParams), ENT_QUOTES, 'UTF-8'); ?>">Next</a>
                                </li>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </main>
    <!-- Reject payment modal -->
    <div class="modal fade" id="refundModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content bg-dark text-light">
                <div class="modal-header">
                    <h5 class="modal-title">Reject Payment</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="refundForm">
                        <?php echo csrf_input_field(); ?>
                        <input type="hidden" name="id" id="refund_booking_id" value="">
                        <div class="mb-2">
                            <label class="form-label">Journal / Reference Number</label>
                            <input class="form-control" name="journal_number" id="refund_journal_number" inputmode="numeric" pattern="\d*" placeholder="Optional journal number">
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Remarks</label>
                            <textarea class="form-control" name="note" id="refund_note" rows="3" placeholder="Tell the user what needs correction" required></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-warning" id="refundSubmit">Reject Payment</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Confirm payment modal -->
    <div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content bg-dark text-light">
                <div class="modal-header">
                    <h5 class="modal-title">Verify Payment</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="confirmForm">
                        <?php echo csrf_input_field(); ?>
                        <input type="hidden" name="id" id="confirm_booking_id" value="">
                        <div class="mb-2">
                            <label class="form-label">Journal / Reference Number</label>
                            <input class="form-control" name="journal_number" id="confirm_journal_number" inputmode="numeric" pattern="\d*" placeholder="Enter journal number" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Remarks</label>
                            <textarea class="form-control" name="note" id="confirm_note" rows="3" placeholder="Optional accountant remarks"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-success" id="confirmSubmit">Verify Payment</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment details modal -->
    <div class="modal fade" id="paymentDetailsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content bg-light text-dark">
                <div class="modal-header">
                    <h5 class="modal-title">Payment Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="small text-muted">Booking</div>
                                <div class="fw-bold" id="detailsBooking">-</div>
                                <div class="mt-2" id="detailsHall">-</div>
                                <div class="small text-muted" id="detailsEvent">-</div>
                                <div class="small text-muted" id="detailsTime">-</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="small text-muted">User</div>
                                <div class="fw-bold" id="detailsUser">-</div>
                                <div class="small text-muted" id="detailsEmail">-</div>
                                <div class="mt-2"><span class="badge text-bg-secondary" id="detailsStatus">-</span></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="small text-muted">Full Payment</div>
                                <div class="fs-5 fw-bold" id="detailsFirstAmount">-</div>
                                <div class="small text-muted">Paid on <span id="detailsFirstPaid">-</span></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="small text-muted">Amount Due</div>
                                <div class="fs-5 fw-bold" id="detailsBalanceAmount">-</div>
                                <div class="small text-muted">Paid on <span id="detailsBalancePaid">-</span></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="small text-muted">Total Amount</div>
                                <div class="fw-bold" id="detailsTotal">-</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="small text-muted">Method</div>
                                <div class="fw-bold" id="detailsMethod">-</div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="small text-muted">Final Receipt Voucher</div>
                                <div class="receipt-voucher">
                                    <div class="receipt-voucher-header">
                                        <div class="receipt-voucher-org">
                                            <strong>Royal Institute of Management</strong>
                                            <span>Simtokha</span><br>
                                            <span>Thimphu, Bhutan</span><br>
                                            <span>Contact: 17686781</span><br>
                                            <span>E-Mail: paclam@rim.edu.bt</span>
                                            <div class="receipt-voucher-title">Receipt Voucher</div>
                                        </div>
                                        <div class="receipt-voucher-meta">
                                            <div>Printed on: <strong id="detailsReceiptPrinted">-</strong></div>
                                            <div>No.: <strong id="detailsReceipt">-</strong></div>
                                            <div>Dated: <strong id="detailsReceiptDate">-</strong></div>
                                        </div>
                                    </div>
                                    <table class="receipt-voucher-table">
                                        <thead>
                                            <tr><th>Particulars</th><th>Amount</th></tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td>
                                                    <strong>Account:</strong><br>
                                                    <span id="detailsReceiptHall">-</span><br><br>
                                                    <strong>Received from:</strong><br>
                                                    <span id="detailsReceiptPayer">-</span><br>
                                                    <span id="detailsReceiptPayerEmail">-</span><br><br>
                                                    <strong>Bank Transaction Details:</strong><br>
                                                    <span id="detailsReceiptJournal">-</span>
                                                </td>
                                                <td id="detailsReceiptAmount">Nu 0.00</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                    <p class="receipt-voucher-line"><strong>Amount in words:</strong> <span id="detailsReceiptWords">-</span></p>
                                    <div class="receipt-voucher-footer">
                                        <div class="receipt-signature">Prepared by</div>
                                        <div class="receipt-signature">Authorised Signatory</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="small text-muted">Journal / Reference</div>
                                <div class="fw-bold" id="detailsJournal">-</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="small text-muted">Payment Proof</div>
                                <div class="proof-preview-stack">
                                    <div>
                                        <span class="small text-muted">Payment:</span>
                                        <a class="fw-bold" href="#" target="_blank" rel="noopener" id="detailsFirstProof">View Proof</a>
                                        <span class="fw-bold" id="detailsFirstProofEmpty">-</span>
                                        <a class="proof-preview-link" href="#" target="_blank" rel="noopener" id="detailsFirstProofPreviewLink">
                                            <img src="" alt="First payment screenshot" id="detailsFirstProofPreview">
                                        </a>
                                    </div>
                                    <div>
                                        <span class="small text-muted">Additional:</span>
                                        <a class="fw-bold" href="#" target="_blank" rel="noopener" id="detailsBalanceProof">View Proof</a>
                                        <span class="fw-bold" id="detailsBalanceProofEmpty">-</span>
                                        <a class="proof-preview-link" href="#" target="_blank" rel="noopener" id="detailsBalanceProofPreviewLink">
                                            <img src="" alt="Additional payment screenshot" id="detailsBalanceProofPreview">
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function () {
            var refundModalEl = document.getElementById('refundModal');
            var refundModal = refundModalEl ? new bootstrap.Modal(refundModalEl) : null;
            var confirmModalEl = document.getElementById('confirmModal');
            var confirmModal = confirmModalEl ? new bootstrap.Modal(confirmModalEl) : null;
            var detailsModalEl = document.getElementById('paymentDetailsModal');
            var detailsModal = detailsModalEl ? new bootstrap.Modal(detailsModalEl) : null;
            var activeButton = null;
            var tabButtons = document.querySelectorAll('[data-payment-tab]');

            function setText(id, value) {
                var el = document.getElementById(id);
                if (el) el.textContent = value || '-';
            }

            function amountToWords(value) {
                var amount = Math.round(Number(value) || 0);
                if (amount <= 0) return 'Zero Ngultrum Only';

                var ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
                var tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

                function belowThousand(num) {
                    var words = [];
                    if (num >= 100) {
                        words.push(ones[Math.floor(num / 100)] + ' Hundred');
                        num = num % 100;
                    }
                    if (num >= 20) {
                        words.push(tens[Math.floor(num / 10)]);
                        num = num % 10;
                    }
                    if (num > 0) {
                        words.push(ones[num]);
                    }
                    return words.join(' ');
                }

                var parts = [];
                var crore = Math.floor(amount / 10000000);
                amount = amount % 10000000;
                var lakh = Math.floor(amount / 100000);
                amount = amount % 100000;
                var thousand = Math.floor(amount / 1000);
                amount = amount % 1000;

                if (crore) parts.push(belowThousand(crore) + ' Crore');
                if (lakh) parts.push(belowThousand(lakh) + ' Lakh');
                if (thousand) parts.push(belowThousand(thousand) + ' Thousand');
                if (amount) parts.push(belowThousand(amount));

                return parts.join(' ') + ' Ngultrum Only';
            }

            function showPaymentView(view) {
                document.querySelectorAll('[data-payment-section]').forEach(function (section) {
                    section.classList.toggle('active', section.getAttribute('data-payment-section') === view);
                });
                tabButtons.forEach(function (button) {
                    button.classList.toggle('active', button.getAttribute('data-payment-tab') === view);
                });

                var url = new URL(window.location.href);
                url.searchParams.set('view', view);
                window.history.replaceState({}, '', url.toString());
            }

            function lockPaymentActions(row) {
                if (!row) return;
                row.querySelectorAll('.confirm-btn, .balance-confirm-btn, .refund-btn').forEach(function (button) {
                    button.disabled = true;
                    button.setAttribute('aria-disabled', 'true');
                });
            }

            function refreshPaymentList(view) {
                var url = new URL(window.location.href);
                url.searchParams.set('view', view || 'confirmed');
                url.searchParams.set('confirmed_page', '1');
                window.location.href = url.toString();
            }

            function setProofLink(linkId, emptyId, proof, previewLinkId, previewImgId) {
                var proofLink = document.getElementById(linkId);
                var proofEmpty = document.getElementById(emptyId);
                var previewLink = previewLinkId ? document.getElementById(previewLinkId) : null;
                var previewImg = previewImgId ? document.getElementById(previewImgId) : null;
                if (!proofLink || !proofEmpty) return;

                if (proof && proof !== 'cash_balance_pending') {
                    proofLink.href = proof;
                    proofLink.style.display = '';
                    proofEmpty.style.display = 'none';
                    if (previewLink && previewImg) {
                        previewLink.href = proof;
                        previewImg.src = proof;
                        previewLink.style.display = 'block';
                    }
                    return;
                }

                proofLink.style.display = 'none';
                proofEmpty.style.display = '';
                proofEmpty.textContent = proof === 'cash_balance_pending' ? 'Cash payment' : '-';
                if (previewLink && previewImg) {
                    previewLink.style.display = 'none';
                    previewLink.removeAttribute('href');
                    previewImg.removeAttribute('src');
                }
            }

            tabButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    var view = button.getAttribute('data-payment-tab') || 'confirm';
                    showPaymentView(view);
                });
            });

            document.addEventListener('click', function (ev) {
                var btn = ev.target.closest && ev.target.closest('.refund-btn');
                if (!btn) return;
                ev.preventDefault();
                activeButton = btn;
                var id = btn.getAttribute('data-id');
                document.getElementById('refund_booking_id').value = id;
                document.getElementById('refund_journal_number').value = '';
                document.getElementById('refund_note').value = '';
                if (refundModal) refundModal.show();
            }, false);

            document.addEventListener('click', function (ev) {
                var btn = ev.target.closest && ev.target.closest('.confirm-btn');
                if (!btn) return;
                ev.preventDefault();
                activeButton = btn;
                var id = btn.getAttribute('data-id');
                document.getElementById('confirm_booking_id').value = id;
                document.getElementById('confirm_journal_number').value = '';
                document.getElementById('confirm_note').value = '';
                if (confirmModal) confirmModal.show();
            }, false);

            document.addEventListener('click', function (ev) {
                var btn = ev.target.closest && ev.target.closest('.process-refund-btn');
                if (!btn) return;
                ev.preventDefault();

                var id = btn.getAttribute('data-id');
                if (!id) return;

                var journal = prompt('Enter refund journal/reference number');
                if (journal === null) return;
                journal = journal.trim();
                if (journal === '' || !/^\d+$/.test(journal)) {
                    alert('Journal number is required and must be digits only.');
                    return;
                }

                var note = prompt('Optional refund note') || '';
                var formData = new FormData();
                formData.append('id', id);
                formData.append('action', 'refund');
                formData.append('journal_number', journal);
                formData.append('note', note.trim());
                formData.append('csrf_token', '<?php echo htmlspecialchars(generate_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>');

                btn.disabled = true;
                var original = btn.innerText;
                btn.innerText = 'Processing...';

                fetch('payments-action.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: formData
                }).then(function (r) {
                    return r.json().then(function (j) { return { ok: r.ok, json: j }; });
                }).then(function (res) {
                    if (res.ok && res.json.ok) {
                        var row = btn.closest('tr');
                        var badge = row ? row.querySelector('.badge') : null;
                        if (badge) {
                            badge.className = 'badge rounded-pill badge-refunded';
                            badge.textContent = 'Refunded';
                        }
                        btn.innerText = 'Refunded';
                        lockPaymentActions(row);
                    } else {
                        alert(res.json.error || res.json.message || 'Unable to process refund.');
                        btn.disabled = false;
                        btn.innerText = original;
                    }
                }).catch(function () {
                    alert('Unable to process refund.');
                    btn.disabled = false;
                    btn.innerText = original;
                });
            }, false);

            document.addEventListener('click', function (ev) {
                var btn = ev.target.closest && ev.target.closest('.view-payment-btn');
                if (!btn) return;
                ev.preventDefault();

                setText('detailsBooking', '#' + (btn.dataset.bookingId || '-') + ' / ' + (btn.dataset.ref || '-'));
                setText('detailsHall', btn.dataset.hall);
                setText('detailsEvent', btn.dataset.event);
                setText('detailsTime', btn.dataset.time);
                setText('detailsUser', btn.dataset.user);
                setText('detailsEmail', btn.dataset.email);
                setText('detailsStatus', btn.dataset.status);
                setText('detailsFirstAmount', btn.dataset.firstAmount);
                setText('detailsFirstPaid', btn.dataset.firstPaid);
                setText('detailsBalanceAmount', btn.dataset.balanceAmount);
                setText('detailsBalancePaid', btn.dataset.balancePaid);
                setText('detailsTotal', btn.dataset.total);
                setText('detailsMethod', btn.dataset.balanceMethod);
                setText('detailsReceipt', btn.dataset.balanceReceipt);
                setText('detailsReceiptPrinted', btn.dataset.receiptPrinted);
                setText('detailsReceiptDate', btn.dataset.receiptDate);
                setText('detailsReceiptHall', btn.dataset.hall);
                setText('detailsReceiptPayer', btn.dataset.receiptPayer || btn.dataset.user);
                setText('detailsReceiptPayerEmail', btn.dataset.receiptPayerEmail || btn.dataset.email);
                setText('detailsReceiptJournal', btn.dataset.balanceJournal);
                setText('detailsReceiptAmount', btn.dataset.receiptAmount || btn.dataset.total);
                setText('detailsReceiptWords', amountToWords(btn.dataset.receiptAmountRaw));
                setText('detailsJournal', btn.dataset.balanceJournal);

                setProofLink('detailsFirstProof', 'detailsFirstProofEmpty', btn.dataset.firstProof || btn.dataset.proof || '', 'detailsFirstProofPreviewLink', 'detailsFirstProofPreview');
                setProofLink('detailsBalanceProof', 'detailsBalanceProofEmpty', btn.dataset.balanceProof || '', 'detailsBalanceProofPreviewLink', 'detailsBalanceProofPreview');

                if (detailsModal) detailsModal.show();
            }, false);

            document.addEventListener('click', function (ev) {
                var btn = ev.target.closest && ev.target.closest('.balance-send-btn');
                if (!btn) return;
                ev.preventDefault();

                var id = btn.getAttribute('data-id');
                if (!id || !confirm('Send balance payment reminder email to this user?')) {
                    return;
                }

                var formData = new FormData();
                formData.append('id', id);
                formData.append('action', 'send_balance_due');
                formData.append('csrf_token', '<?php echo htmlspecialchars(generate_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>');

                btn.disabled = true;
                var original = btn.innerText;
                btn.innerText = 'Sending...';

                fetch('payments-action.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: formData
                }).then(function (r) {
                    return r.json().then(function (j) { return { ok: r.ok, json: j }; });
                }).then(function (res) {
                    if (res.ok && res.json.ok) {
                        btn.innerText = 'Sent';
                        var cell = btn.closest('td');
                        if (cell && !cell.querySelector('.text-muted')) {
                            var sentNote = document.createElement('div');
                            sentNote.className = 'small text-muted mt-1';
                            sentNote.textContent = res.json.email_sent === false ? 'In-app reminder sent' : 'Sent';
                            cell.appendChild(sentNote);
                        }
                        if (res.json.email_sent === false && res.json.message) {
                            alert(res.json.message);
                        }
                    } else {
                        alert(res.json.error || res.json.message || 'Unable to send reminder.');
                        btn.disabled = false;
                        btn.innerText = original;
                    }
                }).catch(function () {
                    alert('Unable to send reminder.');
                    btn.disabled = false;
                    btn.innerText = original;
                });
            }, false);

            document.addEventListener('click', function (ev) {
                var btn = ev.target.closest && ev.target.closest('.balance-confirm-btn');
                if (!btn) return;
                ev.preventDefault();

                var id = btn.getAttribute('data-id');
                if (!id || !confirm('Confirm this remaining balance payment?')) {
                    return;
                }

                var formData = new FormData();
                formData.append('id', id);
                formData.append('action', 'confirm_balance_paid');
                formData.append('csrf_token', '<?php echo htmlspecialchars(generate_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>');

                btn.disabled = true;
                var original = btn.innerText;
                btn.innerText = 'Confirming...';

                fetch('payments-action.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: formData
                }).then(function (r) {
                    return r.json().then(function (j) { return { ok: r.ok, json: j }; });
                }).then(function (res) {
                    if (res.ok && res.json.ok) {
                        btn.innerText = 'Confirmed';
                        var row = btn.closest('tr');
                        var badge = row ? row.querySelector('.badge') : null;
                        if (badge) {
                            badge.className = 'badge text-bg-success';
                            badge.textContent = 'Fully Paid';
                        }
                        refreshPaymentList('confirmed');
                    } else {
                        alert(res.json.error || res.json.message || 'Unable to confirm balance payment.');
                        btn.disabled = false;
                        btn.innerText = original;
                    }
                }).catch(function () {
                    alert('Unable to confirm balance payment.');
                    btn.disabled = false;
                    btn.innerText = original;
                });
            }, false);

            document.getElementById('refundSubmit').addEventListener('click', function () {
                var form = document.getElementById('refundForm');
                var journalField = document.getElementById('refund_journal_number');
                var journalValue = journalField ? journalField.value.trim() : '';
                if (journalValue !== '' && !/^\d+$/.test(journalValue)) {
                    alert('Journal number must be digits only.');
                    if (journalField) journalField.focus();
                    return;
                }
                var noteField = document.getElementById('refund_note');
                if (!noteField || noteField.value.trim() === '') {
                    alert('Remarks are required to reject payment.');
                    if (noteField) noteField.focus();
                    return;
                }
                var formData = new FormData(form);
                formData.append('action', 'reject_payment');

                var btn = this;
                btn.disabled = true;
                var original = btn.innerText;
                btn.innerText = 'Processing...';

                fetch('payments-action.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: formData
                }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, json: j }; }); })
                .then(function (res) {
                    if (res.ok && res.json.ok) {
                        if (activeButton) {
                            var row = activeButton.closest('tr');
                            var statusCell = row.querySelector('td:nth-last-child(2)');
                            if (statusCell) statusCell.innerHTML = '<span class="badge rounded-pill badge-refunded">Payment Rejected</span>';
                            activeButton.innerText = 'Rejected';
                            lockPaymentActions(row);
                        }
                        if (refundModal) refundModal.hide();
                    } else {
                        alert(res.json.error || res.json.message || 'Failed to reject payment');
                    }
                }).catch(function (err) {
                    console.error(err);
                    alert('Network error');
                }).finally(function () {
                    btn.disabled = false;
                    btn.innerText = original;
                });
            });

            document.getElementById('confirmSubmit').addEventListener('click', function () {
                var form = document.getElementById('confirmForm');
                var journalField = document.getElementById('confirm_journal_number');
                var journalValue = journalField ? journalField.value.trim() : '';
                if (journalValue === '') {
                    alert('Journal number is required to confirm payment.');
                    if (journalField) journalField.focus();
                    return;
                }
                if (journalValue !== '' && !/^\d+$/.test(journalValue)) {
                    alert('Journal number must be digits only.');
                    if (journalField) journalField.focus();
                    return;
                }
                var formData = new FormData(form);
                formData.append('action', 'mark_paid');

                var btn = this;
                btn.disabled = true;
                var original = btn.innerText;
                btn.innerText = 'Processing...';

                fetch('payments-action.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: formData
                }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, json: j }; }); })
                .then(function (res) {
                    if (res.ok && res.json.ok) {
                        if (activeButton) {
                            var row = activeButton.closest('tr');
                            var statusCell = row.querySelector('td:nth-last-child(2)');
                            if (statusCell) statusCell.innerHTML = '<span class="badge rounded-pill badge-paid">Payment Verified by Accountant</span>';
                            lockPaymentActions(row);
                        }
                        if (confirmModal) confirmModal.hide();
                        alert(res.json.message || 'Payment Verified Successfully');
                        refreshPaymentList('confirmed');
                    } else {
                        alert(res.json.error || 'Unable to confirm payment.');
                    }
                }).catch(function () {
                    alert('Unable to confirm payment.');
                }).finally(function () {
                    btn.disabled = false;
                    btn.innerText = original;
                });
            });

        })();
    </script>
</body>
</html>
