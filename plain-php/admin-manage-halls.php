<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/csrf.php';
require __DIR__ . '/status.php';

require_login();

if (!current_user_can_admin_view()) {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$activePage = 'manage-halls';
$isDirectorReadOnly = current_user_is_director();

function admin_manage_payment_is_confirmed(?string $paymentStatus): bool
{
    $normalized = strtolower(trim((string) $paymentStatus));

    return in_array($normalized, [
        'payment successful',
        'payment approved',
        'payment verified by accountant',
        'paid',
        'confirmed',
        'payment_confirmed',
        'payment confirmed',
        'approved',
        'fully paid',
        'completed',
    ], true);
}

function admin_manage_booking_ready_for_decision(array $booking, string $bookingStatus, string $paymentStatus): bool
{
    $amount = (float) ($booking['total_price'] ?? 0);
    if ($amount <= 0) {
        return true;
    }

    return in_array($bookingStatus, ['admin_booking_approval', 'payment_confirmed', 'paid', 'approved', 'confirmed'], true)
        || (in_array($bookingStatus, ['payment_requested', 'payment_submitted'], true) && admin_manage_payment_is_confirmed($paymentStatus));
}

function admin_manage_booking_type(array $booking): string
{
    $internalRoles = ['student_staff_faculty', 'student', 'staff', 'faculty', 'guard', 'accountant', 'director', 'admin', 'admin_state_manager'];
    $externalRoles = ['others', 'other', 'agency', 'external_agency'];
    $userRole = strtolower(trim((string) ($booking['user_role'] ?? '')));
    $bookingFor = strtolower(trim((string) ($booking['booking_for'] ?? '')));
    $agencyName = trim((string) ($booking['agency_name'] ?? ''));
    $isForOthers = (int) ($booking['booking_from_others'] ?? 0) === 1 || $bookingFor === 'others';
    $hasPayment = (float) ($booking['total_price'] ?? 0) > 0;

    if ($isForOthers || $agencyName !== '' || in_array($userRole, $externalRoles, true) || $hasPayment) {
        return 'external';
    }

    return in_array($userRole, $internalRoles, true) ? 'internal' : 'external';
}

$bookingTypeFilter = strtolower(trim((string) ($_GET['booking_type'] ?? 'all')));
if (!in_array($bookingTypeFilter, ['all', 'internal', 'external'], true)) {
    $bookingTypeFilter = 'all';
}

$adminQueueWhereSql = booking_admin_confirmation_queue_sql('b.status');
$bookingsSql = "
    SELECT b.*, u.name AS user_name, u.email AS user_email, u.role AS user_role, h.name AS hall_name,
           COALESCE(p.payment_status, CASE WHEN COALESCE(b.total_price, 0) > 0 THEN NULL ELSE 'No Payment Required' END) AS payment_status
    FROM bookings b
    JOIN users u ON u.id = b.user_id
    LEFT JOIN halls h ON h.id = b.hall_id
    LEFT JOIN (
        SELECT p1.*
        FROM payments p1
        INNER JOIN (
            SELECT booking_id, MAX(id) AS max_id
            FROM payments
            GROUP BY booking_id
        ) latest_payment ON latest_payment.booking_id = p1.booking_id AND latest_payment.max_id = p1.id
    ) p ON p.booking_id = b.id
    WHERE {$adminQueueWhereSql}
    ORDER BY b.created_at DESC, b.id DESC
    LIMIT 500
";
$adminBookings = $pdo->query($bookingsSql)->fetchAll();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage Halls - Admin | RIM Event Booking</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="admin-ui.css">
    <link rel="stylesheet" href="navbar.css">
    <style>
        body { background: #ffffff; font-family: 'Times New Roman', Times, serif; }
        .admin-bookings-wrap { margin: 2.5rem 0; }
        .page-wrap { padding: 6.2rem 0 2.2rem; }
        .admin-bookings-card { background: #ffffff; border-radius: 8px; padding: 1rem; color: #111827; border: 1px solid #e5e7eb; box-shadow: 0 4px 12px rgba(15,23,42,0.06); }
        .admin-bookings-table thead th { color: #e6eef8; border-bottom: 1px solid rgba(255,255,255,0.06); background: rgba(3,7,18,0.6); }
        .admin-bookings-table tbody td { vertical-align: middle; border-top: 1px solid rgba(255,255,255,0.02); }
        .admin-bookings-table tbody tr:hover { background: rgba(255,255,255,0.01); }
        .admin-bookings-table tbody tr.highlight-row { 
            background: #28a745 !important; 
            color: #ffffff !important;
            box-shadow: 0 0 16px rgba(40, 167, 69, 0.36);
            animation: pulse-highlight 1.5s ease-in-out;
        }
        .admin-bookings-table tbody tr.highlight-row td {
            background: #28a745 !important;
            color: #ffffff !important;
            border-top: 2px solid #28a745 !important;
            border-bottom: 2px solid #28a745 !important;
        }
        .admin-bookings-table tbody tr.highlight-row td *,
        .admin-bookings-table tbody tr.highlight-row .text-muted,
        .admin-bookings-table tbody tr.highlight-row .small-muted,
        .admin-bookings-table tbody tr.highlight-row .ref-link { color: #ffffff !important; }
        .admin-bookings-table tbody tr.highlight-row td:first-child {
            border-left: 2px solid #28a745 !important;
        }
        .admin-bookings-table tbody tr.highlight-row td:last-child {
            border-right: 2px solid #28a745 !important;
        }
        @keyframes pulse-highlight {
            0% { box-shadow: 0 0 0 0 rgba(40, 167, 69, 0.7); }
            70% { box-shadow: 0 0 20px 8px rgba(40, 167, 69, 0); }
            100% { box-shadow: 0 0 0 0 rgba(40, 167, 69, 0); }
        }
        .ref-link { color: #7dd3fc; text-decoration: none; font-weight: 600; }
        .ref-link:hover { text-decoration: underline; }
        .badge-paid { background: rgba(16,185,129,0.12); color:#86efac; padding: 0.35rem 0.55rem; border-radius: 6px; font-weight:600; }
        .badge-approved { background: #064e3b; color: #bbf7d0; padding: 0.35rem 0.55rem; border-radius: 6px; font-weight:600; }
        .badge-rejected { background: #dc2626; color: #fee2e2; padding: 0.35rem 0.55rem; border-radius: 6px; font-weight:600; }
        .badge-pending { background: rgba(245,158,11,0.12); color:#92400e; padding: 0.35rem 0.55rem; border-radius: 6px; font-weight:600; }
        .badge-pending-admin { background: rgba(245,158,11,0.12); color:#92400e; padding: 0.35rem 0.55rem; border-radius: 6px; font-weight:600; }
        .badge-none { background: rgba(241,245,249,0.9); color: #475569; padding: 0.35rem 0.55rem; border-radius: 6px; font-weight:600; }
        .admin-toast { display: none; position: fixed; top: 1rem; right: 1rem; z-index: 1080; min-width: 280px; max-width: calc(100vw - 2rem); border-radius: 0.85rem; padding: 0.9rem 1rem; box-shadow: 0 20px 45px rgba(15,23,42,0.18); font-weight: 500; line-height: 1.4; transition: transform 0.25s ease, opacity 0.25s ease; transform: translateY(-8px); opacity: 0; }
        .admin-toast.is-open { display: block; opacity: 1; transform: translateY(0); }
        .admin-toast.toast-success { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .admin-toast.toast-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .action-btn { min-width: 72px; }
        .small-muted { font-size:0.78rem; color:#9ca3af; }
        .text-narrow { white-space: nowrap; }
        .booking-type-filter {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.25rem;
            border: 1px solid #dbe3ee;
            border-radius: 10px;
            background: #f8fafc;
        }
        .booking-type-filter label {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            min-height: 36px;
            margin: 0;
            padding: 0.45rem 0.85rem;
            border-radius: 8px;
            color: #475569;
            font-weight: 800;
            cursor: pointer;
        }
        .booking-type-filter input {
            accent-color: #15803d;
        }
        .booking-type-filter label:has(input:checked) {
            background: #dcfce7;
            color: #166534;
            box-shadow: inset 0 0 0 1px #86efac;
        }
        .booking-type-chip {
            display: inline-flex;
            align-items: center;
            padding: 0.18rem 0.5rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .booking-type-chip.internal { background: #e0f2fe; color: #075985; }
        .booking-type-chip.external { background: #fef3c7; color: #92400e; }
        .payment-request-backdrop { position: fixed; inset: 0; z-index: 1090; display: none; align-items: center; justify-content: center; padding: 1rem; background: rgba(15, 23, 42, 0.55); backdrop-filter: blur(8px); }
        .payment-request-backdrop.is-open { display: flex; animation: fadeIn .18s ease-out; }
        .payment-request-modal { width: min(760px, 100%); max-height: calc(100vh - 2rem); overflow: auto; border-radius: 18px; background: #ffffff; box-shadow: 0 26px 80px rgba(15, 23, 42, 0.32); transform: translateY(14px) scale(.98); animation: modalRise .22s ease-out forwards; }
        .payment-request-head { display: flex; justify-content: space-between; gap: 1rem; padding: 1.15rem 1.25rem; border-bottom: 1px solid #e5e7eb; background: linear-gradient(135deg, #f8fafc, #ecfdf5); }
        .payment-request-title { margin: 0; font-size: 1.15rem; font-weight: 900; color: #0f172a; }
        .payment-request-body { padding: 1.25rem; }
        .payment-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .85rem; }
        .payment-grid .full { grid-column: 1 / -1; }
        .payment-field label { display: block; margin-bottom: .35rem; color: #475569; font-weight: 800; font-size: .82rem; }
        .payment-field input, .payment-field textarea { width: 100%; border: 1px solid #cbd5e1; border-radius: 10px; padding: .65rem .75rem; outline: none; transition: border-color .15s ease, box-shadow .15s ease; }
        .payment-field input:focus, .payment-field textarea:focus { border-color: #16a34a; box-shadow: 0 0 0 3px rgba(22, 163, 74, .14); }
        .payment-summary-card { margin-top: 1rem; border: 1px solid #bbf7d0; background: #f0fdf4; border-radius: 14px; padding: 1rem; }
        .payment-summary-row { display: flex; justify-content: space-between; gap: 1rem; padding: .35rem 0; color: #14532d; }
        .payment-summary-row.final { margin-top: .35rem; padding-top: .75rem; border-top: 1px solid #86efac; font-size: 1.12rem; font-weight: 900; color: #052e16; }
        .payment-request-actions { display: flex; justify-content: flex-end; gap: .65rem; padding: 1rem 1.25rem; border-top: 1px solid #e5e7eb; background: #f8fafc; }
        .receipt-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .85rem; margin-top: 1rem; }
        .receipt-field { border: 1px solid #dbe3ee; border-radius: 12px; padding: .85rem 1rem; background: #f8fafc; }
        .receipt-field label { display: block; margin-bottom: .35rem; color: #475569; font-weight: 800; font-size: .82rem; }
        .receipt-preview { border-radius: 16px; overflow: hidden; border: 1px solid #e5e7eb; margin-bottom: 1rem; background: #ffffff; }
        .receipt-preview img,
        .receipt-preview object,
        .receipt-preview iframe { width: 100%; height: 360px; display: block; border: none; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        @keyframes modalRise { to { transform: translateY(0) scale(1); } }
        @media (max-width: 640px) { .payment-grid, .receipt-grid { grid-template-columns: 1fr; } }
        @media (max-width: 992px) {
            .admin-bookings-table thead th:nth-child(2), .admin-bookings-table td:nth-child(2) { display: none; }
        }
    </style>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>

    <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php"><span class="rim-logo-mark"></span><span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span></a>

            <button
                class="navbar-toggler"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#mainNavbar"
                aria-controls="mainNavbar"
                aria-expanded="false"
                aria-label="Toggle navigation"
            >
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mainNavbar">
                <?php $activePage = 'manage-halls'; require __DIR__ . '/admin-navbar-links.php'; ?>
            </div>
        </div>
    </nav>

    <main class="page-wrap">
        <div class="container-fluid">
            <section class="panel">
                <div class="admin-bookings-card">
            <div class="d-flex justify-content-between align-items-center mb-3 gap-3 flex-wrap">
                <div>
                    <h4 class="mb-0">Manage Halls — Bookings</h4>
                    <div class="text-muted small">Approve, cancel, and review payment status</div>
                </div>
                <div class="booking-type-filter" role="radiogroup" aria-label="Booking type filter">
                    <label>
                        <input type="radio" name="booking_type_filter" value="all" <?php echo $bookingTypeFilter === 'all' ? 'checked' : ''; ?>>
                        All Pending
                    </label>
                    <label>
                        <input type="radio" name="booking_type_filter" value="internal" <?php echo $bookingTypeFilter === 'internal' ? 'checked' : ''; ?>>
                        Internal Booking
                    </label>
                    <label>
                        <input type="radio" name="booking_type_filter" value="external" <?php echo $bookingTypeFilter === 'external' ? 'checked' : ''; ?>>
                        External Booking
                    </label>
                </div>
            </div>
            <div id="bookingFetchStatus" class="d-none" aria-live="polite"></div>
            <div class="table-responsive">
                <table class="table table-hover table-sm align-middle admin-bookings-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Event</th>
                            <th>Hall</th>
                            <th>Booked By</th>
                            <th>Date</th>
                            <th>Time</th>
                            <th>Pax</th>
                            <th>Amount</th>
                            <th>Payment</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="bookingTableBody">
                        <?php $visibleBookingIndex = 0; ?>
                        <?php foreach ($adminBookings as $i => $booking):
                            $status = str_replace(' ', '_', strtolower(trim((string) ($booking['status'] ?? ''))));
                            $userRole = strtolower(trim((string) ($booking['user_role'] ?? '')));
                            $bookingId = (int) ($booking['id'] ?? 0);
                            $bookingType = admin_manage_booking_type($booking);
                            if ($bookingTypeFilter !== 'all' && $bookingType !== $bookingTypeFilter) {
                                continue;
                            }
                            $visibleBookingIndex++;
                            $shouldHighlight = isset($_GET['highlight_booking']) && (int) $_GET['highlight_booking'] === $bookingId;
                        ?>
                            <tr id="booking-<?php echo $bookingId; ?>" data-booking-id="<?php echo $bookingId; ?>" data-booking-type="<?php echo htmlspecialchars($bookingType, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $shouldHighlight ? ' class="highlight-row"' : ''; ?>>
                                <td>#<?php echo $visibleBookingIndex; ?></td>
                                <td><?php echo htmlspecialchars((string) ($booking['event_name'] ?? $booking['hall_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars((string) ($booking['hall_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><strong><?php echo htmlspecialchars((string) ($booking['user_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></strong><br><small class="text-muted"><?php echo htmlspecialchars($userRole, ENT_QUOTES, 'UTF-8'); ?></small><br><span class="booking-type-chip <?php echo htmlspecialchars($bookingType, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($bookingType, ENT_QUOTES, 'UTF-8'); ?></span></td>
                                <td><?php echo htmlspecialchars((string) ($booking['event_date'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="text-narrow"><?php echo htmlspecialchars((string) ($booking['event_time'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo (int) ($booking['pax'] ?? 0); ?></td>
                                <td class="text-narrow">Nu.<?php echo number_format((float) ($booking['total_price'] ?? 0), 2); ?></td>
                                <td>
                                    <?php
                                        $paymentStatusRaw = strtolower(trim((string) ($booking['payment_status'] ?? '')));
                                        $bookingAmount = (float) ($booking['total_price'] ?? 0);
                                        $isFreeBooking = $bookingAmount <= 0 || $paymentStatusRaw === 'no payment required' || $paymentStatusRaw === '-' || $paymentStatusRaw === '';
                                        $isPaymentApproved = admin_manage_payment_is_confirmed($paymentStatusRaw);
                                        $isBookingConfirmed = in_array($status, ['approved', 'confirmed', 'booking confirmed', 'booking_confirmed'], true) || strtolower(trim((string) ($booking['status'] ?? ''))) === 'booking confirmed';
                                        // Do not display a "No Payment Required" badge. For free/no-payment bookings
                                        // we render an empty label so the UI shows the fallback dash.
                                        if ($isFreeBooking || booking_flow_key($status, $paymentStatusRaw) === 'pending_admin_review') {
                                            $paymentStatusClass = '';
                                            $paymentStatusLabel = '';
                                        } elseif ($isPaymentApproved || in_array($status, ['approved', 'confirmed', 'booking confirmed'], true)) {
                                            $paymentStatusClass = 'badge-paid';
                                            $paymentStatusLabel = 'PAYMENT SUCCESSFUL';
                                        } elseif ($paymentStatusRaw === 'payment submitted' || $status === 'payment_submitted') {
                                            $paymentStatusClass = 'badge-pending';
                                            $paymentStatusLabel = 'PAYMENT UNDER VERIFICATION';
                                        } elseif (in_array($paymentStatusRaw, ['payment pending', 'pending payment', 'pending'], true)) {
                                            $paymentStatusClass = 'badge-pending';
                                            $paymentStatusLabel = 'PENDING PAYMENT';
                                        } elseif ($paymentStatusRaw === 'refunded' || $paymentStatusRaw === 'cancelled') {
                                            $paymentStatusClass = 'badge-refunded';
                                            $paymentStatusLabel = ucwords(str_replace('_', ' ', $paymentStatusRaw));
                                        } else {
                                            $paymentStatusClass = 'badge-pending';
                                            $paymentStatusLabel = ucwords(str_replace('_', ' ', $paymentStatusRaw));
                                        }
                                    ?>
                                    <?php if ($paymentStatusLabel !== ''): ?>
                                        <span class="<?php echo htmlspecialchars($paymentStatusClass, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($paymentStatusLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php endif; ?>
                                    <?php if (!$isFreeBooking && !empty($booking['payment_proof_path']) && $isPaymentApproved): ?>
                                        <div class="mt-1"><a href="<?php echo htmlspecialchars((string) $booking['payment_proof_path'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="ref-link"><i class="bi bi-receipt-cutoff"></i> View Receipt</a></div>
                                    <?php endif; ?>
                                    <div class="small-muted">
                                        <?php echo htmlspecialchars($isFreeBooking ? '-' : (string) ($booking['journal_number'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                </td>
                                <?php
                                    $flowKey = booking_flow_key($status, $paymentStatusRaw);
                                    $isPaymentApproved = admin_manage_payment_is_confirmed($paymentStatusRaw);
                                    $isInternalNoPaymentBooking = $bookingType === 'internal' && $isFreeBooking;
                                    $canRequestPayment = $flowKey === 'pending_admin_review' && !$isInternalNoPaymentBooking;
                                    $canApprove = ($flowKey === 'admin_booking_approval' && $isPaymentApproved)
                                        || ($flowKey === 'pending_admin_review' && $isInternalNoPaymentBooking);
                                    $canReject = $flowKey === 'pending_admin_review';
                                    $canApproveCancellation = $flowKey === 'cancellation_requested';
                                    $canRejectCancellation = $flowKey === 'cancellation_requested';
                                    $canViewVoucherReceipt = $flowKey === 'booking_confirmed' && $isPaymentApproved;
                                    $statusLabel = booking_flow_label($status, $paymentStatusRaw);
                                    $statusClass = booking_flow_badge_class($status, $paymentStatusRaw);
                                ?>
                                <td>
                                    <span class="<?php echo htmlspecialchars($statusClass, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <td>
                                    <?php if ($isDirectorReadOnly || $canRequestPayment || $canApprove || $canReject || $canApproveCancellation || $canRejectCancellation || $canViewVoucherReceipt): ?>
                                        <div class="d-flex gap-2 flex-wrap">
                                            <?php if ($isDirectorReadOnly || $canViewVoucherReceipt): ?>
                                                <a class="btn btn-sm btn-outline-primary action-btn" href="voucher.php?id=<?php echo (int) $booking['id']; ?>" target="_blank" rel="noopener"><i class="bi bi-eye"></i> <span class="d-none d-md-inline">View</span></a>
                                            <?php endif; ?>
                                            <?php if (!$isDirectorReadOnly && $canRequestPayment): ?>
                                                <?php
                                                    $originalAmount = (float) ($booking['original_amount'] ?? 0);
                                                    if ($originalAmount <= 0) {
                                                        $originalAmount = max(0.0, (float) ($booking['total_price'] ?? 0) - (float) ($booking['gst_amount'] ?? 0));
                                                    }
                                                    $gstPercentage = (float) ($booking['gst_percentage'] ?? 0);
                                                    if ($gstPercentage <= 0 && $originalAmount > 0) {
                                                        $gstPercentage = round(((float) ($booking['gst_amount'] ?? 0) / $originalAmount) * 100, 2);
                                                    }
                                                ?>
                                                <button
                                                    class="btn btn-sm btn-success action-btn"
                                                    type="button"
                                                    data-payment-request
                                                    data-booking-id="<?php echo (int) $booking['id']; ?>"
                                                    data-original="<?php echo htmlspecialchars(number_format($originalAmount, 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-gst="<?php echo htmlspecialchars(number_format($gstPercentage, 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-event="<?php echo htmlspecialchars((string) ($booking['event_name'] ?? $booking['hall_name'] ?? 'Booking'), ENT_QUOTES, 'UTF-8'); ?>"
                                                ><i class="bi bi-credit-card-2-front"></i> <span class="d-none d-md-inline">Send for Payment</span></button>
                                            <?php endif; ?>
                                            <!-- View Details removed: link to external booking page intentionally removed -->
                                            <?php if (!$isDirectorReadOnly && $canApprove): ?>
                                                <form method="post" action="index.php" style="display:inline;" onsubmit="return rimConfirmSubmit(event, this, 'Are you sure you want to approve this booking?');">
                                                    <?php echo csrf_input_field(); ?>
                                                    <input type="hidden" name="action" value="confirm_booking">
                                                    <input type="hidden" name="booking_id" value="<?php echo (int) $booking['id']; ?>">
                                                    <input type="hidden" name="return_to" value="admin-manage-halls.php">
                                                    <button class="btn btn-sm btn-outline-success action-btn" type="submit"><i class="bi bi-check-lg"></i> <span class="d-none d-md-inline">Confirm Booking</span></button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if (!$isDirectorReadOnly && $canReject): ?>
                                                <form method="post" action="index.php" style="display:inline;" onsubmit="return rimConfirmSubmit(event, this, 'Are you sure you want to reject this booking?');">
                                                    <?php echo csrf_input_field(); ?>
                                                    <input type="hidden" name="action" value="reject_booking">
                                                    <input type="hidden" name="booking_id" value="<?php echo (int) $booking['id']; ?>">
                                                    <input type="hidden" name="return_to" value="admin-manage-halls.php">
                                                    <button class="btn btn-sm btn-outline-danger action-btn" type="submit"><i class="bi bi-x-lg"></i> <span class="d-none d-md-inline">Reject Booking</span></button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if (!$isDirectorReadOnly && $canApproveCancellation): ?>
                                                <form method="post" action="index.php" style="display:inline;" onsubmit="return rimConfirmSubmit(event, this, 'Approve this cancellation request?');">
                                                    <?php echo csrf_input_field(); ?>
                                                    <input type="hidden" name="action" value="approve_cancellation">
                                                    <input type="hidden" name="booking_id" value="<?php echo (int) $booking['id']; ?>">
                                                    <input type="hidden" name="return_to" value="admin-manage-halls.php">
                                                    <button class="btn btn-sm btn-outline-success action-btn" type="submit"><i class="bi bi-check2-circle"></i> <span class="d-none d-md-inline">Approve Cancellation</span></button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if (!$isDirectorReadOnly && $canRejectCancellation): ?>
                                                <form method="post" action="index.php" style="display:inline;" onsubmit="return rimConfirmSubmit(event, this, 'Reject this cancellation request?');">
                                                    <?php echo csrf_input_field(); ?>
                                                    <input type="hidden" name="action" value="reject_cancellation">
                                                    <input type="hidden" name="booking_id" value="<?php echo (int) $booking['id']; ?>">
                                                    <input type="hidden" name="return_to" value="admin-manage-halls.php">
                                                    <button class="btn btn-sm btn-outline-danger action-btn" type="submit"><i class="bi bi-x-circle"></i> <span class="d-none d-md-inline">Reject Cancellation</span></button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="small-muted">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($visibleBookingIndex === 0): ?>
                            <tr><td colspan="11" class="text-muted py-4 text-center"><?php echo $bookingTypeFilter === 'all' ? 'No pending bookings found.' : ($bookingTypeFilter === 'internal' ? 'No internal pending bookings found.' : 'No external pending bookings found.'); ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <div id="adminToast" class="admin-toast" aria-live="polite" aria-atomic="true"></div>
    <div id="paymentRequestModal" class="payment-request-backdrop" aria-hidden="true">
        <form class="payment-request-modal" id="paymentRequestForm">
            <div class="payment-request-head">
                <div>
                    <p class="payment-request-title">Send for Payment</p>
                    <div class="text-muted small" id="paymentRequestSubtitle">Prepare a payment request to send to the external user.</div>
                </div>
                <button type="button" class="btn-close" id="paymentRequestClose" aria-label="Close"></button>
            </div>
            <div class="payment-request-body">
                <input type="hidden" id="paymentRequestBookingId">
                <div class="payment-grid">
                    <div class="payment-field">
                        <label for="paymentOriginalAmount">Original Amount</label>
                        <input type="number" min="0.01" step="0.01" id="paymentOriginalAmount" required>
                    </div>
                    <div class="payment-field">
                        <label for="paymentGstPercentage">GST Percentage</label>
                        <input type="number" min="0" max="100" step="0.01" id="paymentGstPercentage" required>
                    </div>
                    <div class="payment-field">
                        <label for="paymentDiscountPercentage">Discount Percentage</label>
                        <input type="number" min="0" max="100" step="0.01" id="paymentDiscountPercentage" value="0" required>
                    </div>
                    <div class="payment-field">
                        <label for="paymentFinalAmount">Final Payable Amount</label>
                        <input type="text" id="paymentFinalAmount" readonly>
                    </div>
                    <div class="payment-field full">
                        <label for="paymentDescription">Payment About / Payment Description</label>
                        <textarea id="paymentDescription" rows="3" required placeholder="Example: Hall booking payment after admin review"></textarea>
                    </div>
                    <div class="payment-field full">
                        <label for="paymentAdminNotes">Admin Notes (optional)</label>
                        <textarea id="paymentAdminNotes" rows="2" placeholder="Internal note for this payment request"></textarea>
                    </div>
                </div>
                <div class="payment-summary-card" aria-live="polite">
                    <div class="payment-summary-row"><span>GST Amount</span><strong id="paymentGstAmount">Nu 0.00</strong></div>
                    <div class="payment-summary-row"><span>Subtotal</span><strong id="paymentSubtotalAmount">Nu 0.00</strong></div>
                    <div class="payment-summary-row"><span>Discount Amount</span><strong id="paymentDiscountAmount">Nu 0.00</strong></div>
                    <div class="payment-summary-row final"><span>Final Amount</span><strong id="paymentFinalAmountSummary">Nu 0.00</strong></div>
                </div>
            </div>
            <div class="payment-request-actions">
                <button type="button" class="btn btn-outline-secondary" id="paymentRequestCancel">Cancel</button>
                <button type="submit" class="btn btn-success"><i class="bi bi-send-check"></i> Send for Payment</button>
            </div>
        </form>
    </div>

    <div id="receiptViewerModal" class="payment-request-backdrop" aria-hidden="true">
        <div class="payment-request-modal" role="dialog" aria-modal="true" aria-labelledby="receiptViewerTitle">
            <div class="payment-request-head">
                <div>
                    <p class="payment-request-title" id="receiptViewerTitle">Payment Receipt</p>
                    <div class="text-muted small" id="receiptViewerSubtitle">Review the verified receipt and payment details.</div>
                </div>
                <button type="button" class="btn-close" id="receiptViewerClose" aria-label="Close"></button>
            </div>
            <div class="payment-request-body">
                <div class="receipt-preview" id="receiptPreviewContainer">
                    <div class="text-muted p-4">Receipt preview is not available.</div>
                </div>
                <div class="receipt-grid">
                    <div class="receipt-field"><label>Transaction / Journal</label><div id="receiptTransactionId">-</div></div>
                    <div class="receipt-field"><label>Amount Paid</label><div id="receiptAmount">-</div></div>
                    <div class="receipt-field"><label>Payment Date</label><div id="receiptDate">-</div></div>
                    <div class="receipt-field"><label>Verification</label><div id="receiptVerifiedStatus">-</div></div>
                    <div class="receipt-field full"><label>Booking Reference</label><div id="receiptBookingReference">-</div></div>
                    <div class="receipt-field full"><label>Notes</label><div id="receiptOtherNotes">-</div></div>
                </div>
            </div>
            <div class="payment-request-actions">
                <button type="button" class="btn btn-outline-secondary" id="receiptViewerCancel">Close</button>
                <a id="receiptViewerOpenRaw" class="btn btn-success" href="#" target="_blank"><i class="bi bi-box-arrow-up-right"></i> Open Raw Proof</a>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var urlParams = new URLSearchParams(window.location.search);
        var bookingAction = urlParams.get('booking_action');
        var adminToast = document.getElementById('adminToast');

        if (bookingAction && adminToast) {
            if (bookingAction === 'approved') {
                adminToast.textContent = 'Booking Confirmed Successfully';
                adminToast.classList.add('toast-success', 'is-open');
            } else if (bookingAction === 'approve_failed') {
                adminToast.textContent = 'Failed to confirm booking.';
                adminToast.classList.add('toast-error', 'is-open');
            }

            window.setTimeout(function() {
                adminToast.classList.remove('is-open');
            }, 4500);

            urlParams.delete('booking_action');
            var cleanedQuery = urlParams.toString();
            if (window.history.replaceState) {
                window.history.replaceState({}, document.title, window.location.pathname + (cleanedQuery ? '?' + cleanedQuery : ''));
            }
        }

        const bookingBody = document.getElementById('bookingTableBody');
        const bookingFetchStatus = document.getElementById('bookingFetchStatus');
        const bookingTypeRadios = document.querySelectorAll('input[name="booking_type_filter"]');
        const highlightBookingId = urlParams.get('highlight_booking');
        const csrfToken = '<?php echo generate_csrf_token(); ?>';
        const isDirectorReadOnly = <?php echo $isDirectorReadOnly ? 'true' : 'false'; ?>;
        let currentBookings = [];
        let currentBookingTypeFilter = '<?php echo htmlspecialchars($bookingTypeFilter, ENT_QUOTES, 'UTF-8'); ?>';
        let bookingHighlightProcessed = false;
        let bookingHighlightUntil = highlightBookingId ? Date.now() + 15000 : 0;
        let bookingHighlightTimer = null;
        const paymentRequestModal = document.getElementById('paymentRequestModal');
        const paymentRequestForm = document.getElementById('paymentRequestForm');
        const paymentRequestBookingId = document.getElementById('paymentRequestBookingId');
        const paymentOriginalAmount = document.getElementById('paymentOriginalAmount');
        const paymentGstPercentage = document.getElementById('paymentGstPercentage');
        const paymentDiscountPercentage = document.getElementById('paymentDiscountPercentage');
        const paymentDescription = document.getElementById('paymentDescription');
        const paymentAdminNotes = document.getElementById('paymentAdminNotes');
        const paymentFinalAmount = document.getElementById('paymentFinalAmount');
        const paymentGstAmount = document.getElementById('paymentGstAmount');
        const paymentSubtotalAmount = document.getElementById('paymentSubtotalAmount');
        const paymentDiscountAmount = document.getElementById('paymentDiscountAmount');
        const paymentFinalAmountSummary = document.getElementById('paymentFinalAmountSummary');
        const paymentRequestSubtitle = document.getElementById('paymentRequestSubtitle');
        const receiptViewerModal = document.getElementById('receiptViewerModal');
        const receiptViewerClose = document.getElementById('receiptViewerClose');
        const receiptViewerCancel = document.getElementById('receiptViewerCancel');
        const receiptPreviewContainer = document.getElementById('receiptPreviewContainer');
        const receiptTransactionId = document.getElementById('receiptTransactionId');
        const receiptAmount = document.getElementById('receiptAmount');
        const receiptDate = document.getElementById('receiptDate');
        const receiptVerifiedStatus = document.getElementById('receiptVerifiedStatus');
        const receiptBookingReference = document.getElementById('receiptBookingReference');
        const receiptOtherNotes = document.getElementById('receiptOtherNotes');
        const receiptViewerOpenRaw = document.getElementById('receiptViewerOpenRaw');

        function sanitizeValue(value) {
            if (value === null || value === undefined) {
                return '';
            }
            return String(value);
        }

        function getSelectedBookingTypeFilter() {
            const checked = document.querySelector('input[name="booking_type_filter"]:checked');
            return checked ? checked.value : currentBookingTypeFilter;
        }

        function formatCurrency(amount) {
            return 'Nu ' + Number(amount || 0).toFixed(2);
        }

        function getPaymentRequestParts() {
            const original = Math.max(0, parseFloat(paymentOriginalAmount.value || '0') || 0);
            const gstRate = Math.max(0, Math.min(100, parseFloat(paymentGstPercentage.value || '0') || 0));
            const discountRate = Math.max(0, Math.min(100, parseFloat(paymentDiscountPercentage.value || '0') || 0));
            const gst = original * (gstRate / 100);
            const subtotal = original + gst;
            const discount = subtotal * (discountRate / 100);
            const final = Math.max(0, subtotal - discount);
            return { original, gstRate, gst, subtotal, discountRate, discount, final };
        }

        function updatePaymentRequestSummary() {
            if (!paymentRequestForm) return;
            const parts = getPaymentRequestParts();
            paymentGstAmount.textContent = formatCurrency(parts.gst);
            paymentSubtotalAmount.textContent = formatCurrency(parts.subtotal);
            paymentDiscountAmount.textContent = formatCurrency(parts.discount);
            paymentFinalAmount.value = formatCurrency(parts.final);
            paymentFinalAmountSummary.textContent = formatCurrency(parts.final);
        }

        function openPaymentRequestModal(button) {
            if (!paymentRequestModal || !button) return;
            paymentRequestBookingId.value = button.dataset.bookingId || '';
            paymentOriginalAmount.value = button.dataset.original || '0.00';
            paymentGstPercentage.value = button.dataset.gst || '0.00';
            paymentDiscountPercentage.value = '0';
            paymentDescription.value = 'Hall booking payment after admin review';
            paymentAdminNotes.value = '';
            if (paymentRequestSubtitle) {
                paymentRequestSubtitle.textContent = button.dataset.event ? 'Payment request for ' + button.dataset.event : 'Prepare a reviewed payment request for the external user.';
            }
            updatePaymentRequestSummary();
            paymentRequestModal.classList.add('is-open');
            paymentRequestModal.setAttribute('aria-hidden', 'false');
            paymentDiscountPercentage.focus();
        }

        function closePaymentRequestModal() {
            if (!paymentRequestModal) return;
            paymentRequestModal.classList.remove('is-open');
            paymentRequestModal.setAttribute('aria-hidden', 'true');
        }

        function openReceiptViewerModal() {
            if (!receiptViewerModal) return;
            receiptViewerModal.classList.add('is-open');
            receiptViewerModal.setAttribute('aria-hidden', 'false');
        }

        function closeReceiptViewerModal() {
            if (!receiptViewerModal) return;
            receiptViewerModal.classList.remove('is-open');
            receiptViewerModal.setAttribute('aria-hidden', 'true');
        }

        function buildReceiptPreview(path) {
            if (!path) {
                return '<div class="text-muted p-4">Receipt preview is not available.</div>';
            }
            const extension = path.split('.').pop().toLowerCase();
            if (extension === 'pdf') {
                return '<object data="' + path + '" type="application/pdf">' +
                    '<div class="text-muted p-4">Preview not available. <a href="' + path + '" target="_blank">Open raw receipt</a></div>' +
                    '</object>';
            }
            return '<img src="' + path + '" alt="Receipt proof">';
        }

        function openReceiptModal(booking) {
            if (!booking || !receiptViewerModal) {
                return;
            }
            const proofPath = sanitizeValue(booking.payment_proof_path).trim();
            const journalNumber = sanitizeValue(booking.journal_number || booking.transaction_id || booking.receipt_number || '-');
            receiptPreviewContainer.innerHTML = buildReceiptPreview(proofPath);
            receiptTransactionId.textContent = journalNumber || '-';
            receiptAmount.textContent = formatCurrency(booking.payment_amount || booking.amount || booking.total_price || 0);
            receiptDate.textContent = sanitizeValue(booking.receipt_paid_at || booking.paid_at || booking.updated_at || booking.created_at || '-');
            receiptVerifiedStatus.textContent = isPaymentConfirmed(booking.payment_status) ? 'Verified by Accountant' : 'Not verified';
            receiptBookingReference.textContent = sanitizeValue((booking.event_name || booking.hall_name || '') + ' • ' + (booking.event_date || '-') + ' ' + (booking.event_time || '-'));
            receiptOtherNotes.textContent = sanitizeValue(booking.admin_notes || booking.payment_description || '');
            if (receiptViewerOpenRaw) {
                receiptViewerOpenRaw.href = proofPath || '#';
                receiptViewerOpenRaw.style.display = proofPath ? '' : 'none';
            }
            openReceiptViewerModal();
        }

        function attachPaymentRequestButtons(root) {
            (root || document).querySelectorAll('[data-payment-request]').forEach(function(button) {
                if (button.dataset.boundPaymentRequest === '1') return;
                button.dataset.boundPaymentRequest = '1';
                button.addEventListener('click', function() {
                    openPaymentRequestModal(button);
                });
            });
        }

        function getBookingType(booking) {
            const internalRoles = ['student_staff_faculty', 'student', 'staff', 'faculty', 'guard', 'accountant', 'director', 'admin', 'admin_state_manager'];
            const externalRoles = ['others', 'other', 'agency', 'external_agency'];
            const userRole = sanitizeValue(booking.user_role).trim().toLowerCase();
            const bookingFor = sanitizeValue(booking.booking_for).trim().toLowerCase();
            const agencyName = sanitizeValue(booking.agency_name).trim();
            const isForOthers = Number(booking.booking_from_others || 0) === 1 || bookingFor === 'others';
            const hasPayment = Number(booking.total_price || 0) > 0;

            if (isForOthers || agencyName !== '' || externalRoles.includes(userRole) || hasPayment) {
                return 'external';
            }

            return internalRoles.includes(userRole) ? 'internal' : 'external';
        }

        function isAdminConfirmationQueueBooking(booking) {
            const normalized = sanitizeValue(booking.status).trim().toLowerCase().replace(/\s+/g, '_');
            return ![
                'approved',
                'confirmed',
                'booking_confirmed',
                'completed',
                'finished',
                'paid',
                'cancelled',
                'canceled',
                'booking_cancelled',
                'rejected',
                'refunded',
                'refund_processing'
            ].includes(normalized);
        }

        function filteredBookings(bookings) {
            const selectedType = getSelectedBookingTypeFilter();
            return bookings.filter(function(booking) {
                return isAdminConfirmationQueueBooking(booking)
                    && (selectedType === 'all' || getBookingType(booking) === selectedType);
            });
        }

        function formatAmount(amount) {
            return 'Nu.' + Number(amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function getPaymentLabel(status, totalPrice, bookingStatus) {
            const normalized = sanitizeValue(status).trim().toLowerCase();
            const normalizedBookingStatus = sanitizeValue(bookingStatus).trim().toLowerCase();
            const flowKey = bookingFlowKey(normalizedBookingStatus, normalized);
            // For free/no-payment bookings, return empty text so the UI shows the fallback dash.
            if (normalized === 'no payment required' || normalized === '-' || Number(totalPrice) <= 0 || flowKey === 'pending_admin_review') {
                return { text: '', className: '' };
            }
            if (['approved', 'confirmed', 'booking confirmed'].includes(normalizedBookingStatus) || ['payment successful', 'payment approved', 'payment verified by accountant', 'paid', 'completed', 'confirmed', 'payment_confirmed', 'payment confirmed', 'approved', 'fully paid'].includes(normalized)) {
                return { text: 'PAYMENT SUCCESSFUL', className: 'badge-paid' };
            }
            if (normalized === 'payment submitted' || normalizedBookingStatus === 'payment_submitted') {
                return { text: 'PAYMENT UNDER VERIFICATION', className: 'badge-pending' };
            }
            if (['payment pending', 'pending payment', 'pending'].includes(normalized)) {
                return { text: 'PENDING PAYMENT', className: 'badge-pending' };
            }
            if (normalized === 'refunded' || normalized === 'cancelled' || normalized === 'canceled') {
                return { text: normalized.replace(/_/g, ' ').replace(/\b\w/g, function(letter) { return letter.toUpperCase(); }), className: 'badge-refunded' };
            }
            if (normalized !== '') {
                return { text: normalized.replace(/_/g, ' ').toUpperCase(), className: 'badge-pending' };
            }
            return { text: '', className: '' };
        }

        function isPaymentConfirmed(paymentStatus) {
            const normalized = sanitizeValue(paymentStatus).trim().toLowerCase();
            return [
                'payment successful',
                'payment approved',
                'payment verified by accountant',
                'paid',
                'confirmed',
                'payment_confirmed',
                'payment confirmed',
                'approved',
                'fully paid',
                'completed'
            ].includes(normalized);
        }

        function bookingFlowKey(status, paymentStatus) {
            const normalized = sanitizeValue(status).trim().toLowerCase().replace(/\s+/g, '_');
            const paymentConfirmed = isPaymentConfirmed(paymentStatus);

            if (['approved', 'confirmed', 'booking_confirmed'].includes(normalized)) {
                return 'booking_confirmed';
            }
            if (normalized === 'rejected') {
                return 'rejected';
            }
            if (['cancelled', 'canceled', 'booking_cancelled'].includes(normalized)) {
                return 'cancelled';
            }
            if (normalized === 'cancellation_requested') {
                return 'cancellation_requested';
            }
            if (normalized === 'refund_processing') {
                return 'refund_processing';
            }
            if (['admin_booking_approval', 'payment_confirmed', 'paid'].includes(normalized)) {
                return 'admin_booking_approval';
            }
            if (['payment_pending', 'pending_payment', 'payment_requested', 'payment_submitted', 'awaiting_accountant_verification'].includes(normalized)) {
                return 'payment_pending';
            }
            if (['', 'pending', 'pending_confirmation', 'awaiting_approval', 'pending_admin_review', 'pending_admin_approval'].includes(normalized)) {
                return 'pending_admin_review';
            }
            return normalized;
        }

        function isBookingReadyForDecision(booking) {
            const status = sanitizeValue(booking.status).trim().toLowerCase().replace(/\s+/g, '_');
            const paymentStatus = sanitizeValue(booking.payment_status).trim().toLowerCase();

            if (Number(booking.total_price || 0) <= 0) {
                return true;
            }

            return ['confirmed', 'admin_booking_approval', 'payment_confirmed', 'paid'].includes(status)
                || isPaymentConfirmed(paymentStatus);
        }

        function getBookingStatusLabel(status, totalPrice, paymentStatus) {
            const key = bookingFlowKey(status, paymentStatus);
            if (key === 'booking_confirmed') {
                return { text: 'BOOKING CONFIRMED', className: 'badge-approved' };
            }
            if (key === 'rejected') {
                return { text: 'REJECTED', className: 'badge-rejected' };
            }
            if (key === 'cancelled') {
                return { text: 'BOOKING CANCELLED', className: 'badge-pending' };
            }
            if (key === 'cancellation_requested') {
                return { text: 'CANCELLATION REQUESTED', className: 'badge-pending-admin' };
            }
            if (key === 'refund_processing') {
                return { text: 'REFUND PROCESSING', className: 'badge-pending' };
            }
            if (key === 'admin_booking_approval') {
                return { text: 'ADMIN BOOKING APPROVAL', className: 'badge-paid' };
            }
            if (key === 'payment_pending') {
                return { text: 'PENDING PAYMENT', className: 'badge-pending' };
            }
            if (key === 'pending_admin_review') {
                return { text: 'PENDING ADMIN REVIEW', className: 'badge-pending-admin' };
            }
            return { text: key.replace(/_/g, ' ').toUpperCase(), className: 'badge-pending' };
        }

        function showAdminToast(message, type) {
            if (!adminToast) {
                return;
            }
            adminToast.textContent = message;
            adminToast.classList.remove('toast-success', 'toast-error', 'is-open');
            adminToast.classList.add(type === 'success' ? 'toast-success' : 'toast-error', 'is-open');
            window.setTimeout(function() {
                adminToast.classList.remove('is-open');
            }, 4500);
        }

        window.rimConfirmSubmit = function(event, form, message) {
            if (event) {
                event.preventDefault();
            }

            const confirmAction = window.rimConfirm
                ? window.rimConfirm(message)
                : Promise.resolve(window.confirm(message));

            confirmAction.then(function(confirmed) {
                if (confirmed && form) {
                    HTMLFormElement.prototype.submit.call(form);
                }
            });

            return false;
        };

        async function handleBookingAction(bookingId, action) {
            const status = action === 'approve' ? 'approved' : 'rejected';
            const confirmationMessage = action === 'approve'
                ? 'Are you sure you want to approve this booking?'
                : 'Are you sure you want to reject this booking?';

            const confirmed = window.rimConfirm
                ? await window.rimConfirm(confirmationMessage)
                : window.confirm(confirmationMessage);

            if (!confirmed) {
                return;
            }

            const row = document.getElementById('booking-' + bookingId);
            // disable any action buttons in the row to prevent duplicates
            const actionButtons = row ? Array.from(row.querySelectorAll('button')) : [];
            actionButtons.forEach(b => { b.disabled = true; b.classList.add('disabled'); });

            bookingFetchStatus.textContent = 'Updating booking…';
            try {
                const response = await fetch('api-bookings.php?id=' + encodeURIComponent(bookingId), {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ status: status, csrf_token: csrfToken })
                });

                const json = await response.json();
                if (!response.ok || !json.success || !json.booking) {
                    throw new Error(json.error || 'Failed to update booking');
                }

                // Update local cache and re-render. API returns the latest booking from DB.
                currentBookings = currentBookings.map(function(item) {
                    return Number(item.id) === Number(json.booking.id) ? json.booking : item;
                });

                renderBookings(currentBookings);

                // Show the requested toast messages
                if (action === 'approve') {
                    showAdminToast('Booking Confirmed Successfully', 'success');
                } else {
                    showAdminToast('Booking Cancelled', 'success');
                }

                bookingFetchStatus.textContent = '';
            } catch (error) {
                console.error(error);
                // re-enable buttons on failure
                actionButtons.forEach(b => { b.disabled = false; b.classList.remove('disabled'); });
                showAdminToast('Failed to update booking. Check console for details.', 'error');
                bookingFetchStatus.textContent = 'Failed to update booking.';
            }
        }

        async function submitPaymentRequest() {
            const bookingId = Number(paymentRequestBookingId.value || 0);
            const parts = getPaymentRequestParts();
            const description = paymentDescription.value.trim();

            if (!bookingId || parts.original <= 0 || parts.final <= 0 || description === '') {
                showAdminToast('Please complete the payment request details.', 'error');
                return;
            }

            try {
                const response = await fetch('api-bookings.php?id=' + encodeURIComponent(String(bookingId)), {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken,
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        status: 'payment_requested',
                        csrf_token: csrfToken,
                        original_amount: parts.original,
                        gst_percentage: parts.gstRate,
                        discount_percentage: parts.discountRate,
                        payment_description: description,
                        admin_notes: paymentAdminNotes.value.trim(),
                    }),
                });
                const data = await response.json().catch(function() { return {}; });
                if (!response.ok || !data.success) {
                    throw new Error(data.error || 'Payment request failed.');
                }

                closePaymentRequestModal();
                showAdminToast('Payment request sent to external user.', 'success');
                await refreshBookings();
            } catch (error) {
                showAdminToast(error && error.message ? error.message : 'Payment request failed.', 'error');
            }
        }

        function createCell(text, className) {
            const td = document.createElement('td');
            if (className) td.className = className;
            td.textContent = sanitizeValue(text);
            return td;
        }

        function createInput(name, value) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = sanitizeValue(value);
            return input;
        }

        function createActionCell(booking) {
            const td = document.createElement('td');
            const status = sanitizeValue(booking.status).trim().toLowerCase();
            const isPaymentApproved = isPaymentConfirmed(booking.payment_status);
            const flowKey = bookingFlowKey(status, booking.payment_status);
            const isInternalNoPaymentBooking = getBookingType(booking) === 'internal'
                && (Number(booking.total_price || 0) <= 0
                    || ['no payment required', '-', ''].includes(sanitizeValue(booking.payment_status).trim().toLowerCase()));
            const canRequestPayment = !isDirectorReadOnly && flowKey === 'pending_admin_review' && !isInternalNoPaymentBooking;
            const canApprove = !isDirectorReadOnly && ((flowKey === 'admin_booking_approval' && isPaymentApproved)
                || (flowKey === 'pending_admin_review' && isInternalNoPaymentBooking));
            const canReject = !isDirectorReadOnly && flowKey === 'pending_admin_review';
            const canApproveCancellation = !isDirectorReadOnly && flowKey === 'cancellation_requested';
            const canRejectCancellation = !isDirectorReadOnly && flowKey === 'cancellation_requested';
            const canViewVoucherReceipt = flowKey === 'booking_confirmed' && isPaymentApproved;

            const wrapper = document.createElement('div');
            wrapper.className = 'd-flex gap-2 flex-wrap';

            if (isDirectorReadOnly || canViewVoucherReceipt) {
                const bookingId = encodeURIComponent(String(booking.id || ''));
                const voucherLink = document.createElement('a');
                voucherLink.className = 'btn btn-sm btn-outline-primary action-btn';
                voucherLink.href = 'voucher.php?id=' + bookingId;
                voucherLink.target = '_blank';
                voucherLink.rel = 'noopener';
                voucherLink.innerHTML = '<i class="bi bi-eye"></i> <span class="d-none d-md-inline">View</span>';
                wrapper.appendChild(voucherLink);
            }

            if (canRequestPayment) {
                const original = Number(booking.original_amount || 0) > 0
                    ? Number(booking.original_amount || 0)
                    : Math.max(0, Number(booking.total_price || 0) - Number(booking.gst_amount || 0));
                const gst = Number(booking.gst_percentage || 0) > 0 && original > 0
                    ? Number(booking.gst_percentage || 0)
                    : (original > 0 ? (Number(booking.gst_amount || 0) / original) * 100 : 0);
                const requestButton = document.createElement('button');
                requestButton.className = 'btn btn-sm btn-success action-btn';
                requestButton.type = 'button';
                requestButton.dataset.paymentRequest = '1';
                requestButton.dataset.bookingId = String(booking.id || '');
                requestButton.dataset.original = original.toFixed(2);
                requestButton.dataset.gst = gst.toFixed(2);
                requestButton.dataset.event = booking.event_name || booking.hall_name || 'Booking';
                requestButton.innerHTML = '<i class="bi bi-credit-card-2-front"></i> <span class="d-none d-md-inline">Send for Payment</span>';
                requestButton.addEventListener('click', function() {
                    openPaymentRequestModal(requestButton);
                });
                wrapper.appendChild(requestButton);
            }

            if (canApprove) {
                const approveButton = document.createElement('button');
                approveButton.className = 'btn btn-sm btn-outline-success action-btn';
                approveButton.type = 'button';
                approveButton.innerHTML = '<i class="bi bi-check-lg"></i> <span class="d-none d-md-inline">Confirm Booking</span>';
                approveButton.addEventListener('click', function() {
                    handleBookingAction(booking.id, 'approve');
                });
                wrapper.appendChild(approveButton);
            }

            if (canReject) {
                const rejectButton = document.createElement('button');
                rejectButton.className = 'btn btn-sm btn-outline-danger action-btn';
                rejectButton.type = 'button';
                rejectButton.innerHTML = '<i class="bi bi-x-lg"></i> <span class="d-none d-md-inline">Reject Booking</span>';
                rejectButton.addEventListener('click', function() {
                    handleBookingAction(booking.id, 'reject');
                });
                wrapper.appendChild(rejectButton);
            }

            function appendCancellationForm(action, message, label, iconClass, buttonClass) {
                const form = document.createElement('form');
                form.method = 'post';
                form.action = 'index.php';
                form.style.display = 'inline';
                form.addEventListener('submit', function(event) {
                    return rimConfirmSubmit(event, form, message);
                });
                form.appendChild(createInput('csrf_token', csrfToken));
                form.appendChild(createInput('action', action));
                form.appendChild(createInput('booking_id', booking.id || ''));
                form.appendChild(createInput('return_to', 'admin-manage-halls.php'));
                const button = document.createElement('button');
                button.className = buttonClass;
                button.type = 'submit';
                button.innerHTML = '<i class="bi ' + iconClass + '"></i> <span class="d-none d-md-inline">' + label + '</span>';
                form.appendChild(button);
                wrapper.appendChild(form);
            }

            if (canApproveCancellation) {
                appendCancellationForm('approve_cancellation', 'Approve this cancellation request?', 'Approve Cancellation', 'bi-check2-circle', 'btn btn-sm btn-outline-success action-btn');
            }

            if (canRejectCancellation) {
                appendCancellationForm('reject_cancellation', 'Reject this cancellation request?', 'Reject Cancellation', 'bi-x-circle', 'btn btn-sm btn-outline-danger action-btn');
            }

            if (!wrapper.childElementCount) {
                const dash = document.createElement('span');
                dash.className = 'small-muted';
                dash.textContent = '-';
                wrapper.appendChild(dash);
            }

            td.appendChild(wrapper);
            return td;
        }

        function renderBookings(bookings) {
            if (!bookingBody) {
                return;
            }

            bookingBody.innerHTML = '';
            const visibleBookings = filteredBookings(bookings);
            if (visibleBookings.length === 0) {
                const emptyRow = document.createElement('tr');
                const emptyCell = document.createElement('td');
                emptyCell.colSpan = 11;
                emptyCell.className = 'text-muted py-4 text-center';
                const selectedType = getSelectedBookingTypeFilter();
                emptyCell.textContent = selectedType === 'all'
                    ? 'No pending bookings found.'
                    : (selectedType === 'internal' ? 'No internal pending bookings found.' : 'No external pending bookings found.');
                emptyRow.appendChild(emptyCell);
                bookingBody.appendChild(emptyRow);
                return;
            }

            visibleBookings.forEach(function(booking, index) {
                const bookingType = getBookingType(booking);
                const tr = document.createElement('tr');
                tr.id = 'booking-' + Number(booking.id);
                tr.setAttribute('data-booking-id', String(Number(booking.id)));
                tr.setAttribute('data-booking-type', bookingType);

                tr.appendChild(createCell('#' + (index + 1)));
                tr.appendChild(createCell(booking.event_name || booking.hall_name || ''));
                tr.appendChild(createCell(booking.hall_name || ''));
                const bookedByTd = document.createElement('td');
                const nameStrong = document.createElement('strong');
                nameStrong.textContent = booking.user_name || '';
                bookedByTd.appendChild(nameStrong);
                const roleSmall = document.createElement('small');
                roleSmall.className = 'text-muted';
                roleSmall.textContent = ' ' + (booking.user_role || '');
                bookedByTd.appendChild(document.createElement('br'));
                bookedByTd.appendChild(roleSmall);
                bookedByTd.appendChild(document.createElement('br'));
                const typeChip = document.createElement('span');
                typeChip.className = 'booking-type-chip ' + bookingType;
                typeChip.textContent = bookingType;
                bookedByTd.appendChild(typeChip);
                tr.appendChild(bookedByTd);
                tr.appendChild(createCell(booking.event_date || ''));
                tr.appendChild(createCell(booking.event_time || '', 'text-narrow'));
                tr.appendChild(createCell(Number(booking.pax) || 0));
                tr.appendChild(createCell(formatAmount(booking.total_price) || '', 'text-narrow'));

                const paymentTd = document.createElement('td');
                const paymentInfo = getPaymentLabel(booking.payment_status, booking.total_price, booking.status);
                const isFreeBooking = Number(booking.total_price || 0) <= 0
                    || sanitizeValue(booking.payment_status).trim().toLowerCase() === 'no payment required'
                    || sanitizeValue(booking.payment_status).trim() === ''
                    || sanitizeValue(booking.payment_status).trim() === '-';
                if (paymentInfo.text) {
                    const paymentBadge = document.createElement('span');
                    paymentBadge.className = paymentInfo.className;
                    paymentBadge.textContent = paymentInfo.text;
                    paymentTd.appendChild(paymentBadge);
                }
                if (!isFreeBooking && booking.payment_proof_path && isPaymentConfirmed(booking.payment_status)) {
                    const proofDiv = document.createElement('div');
                    proofDiv.className = 'mt-1';
                    const proofLink = document.createElement('a');
                    proofLink.href = booking.payment_proof_path;
                    proofLink.target = '_blank';
                    proofLink.className = 'ref-link';
                    proofLink.innerHTML = '<i class="bi bi-receipt-cutoff"></i> View Receipt';
                    proofDiv.appendChild(proofLink);
                    paymentTd.appendChild(proofDiv);
                }
                const journalDiv = document.createElement('div');
                journalDiv.className = 'small-muted';
                journalDiv.textContent = isFreeBooking ? '-' : (booking.journal_number || '-');
                paymentTd.appendChild(journalDiv);
                tr.appendChild(paymentTd);

                const bookingStatus = getBookingStatusLabel(booking.status, booking.total_price, booking.payment_status);
                const statusTd = document.createElement('td');
                const statusSpan = document.createElement('span');
                statusSpan.className = bookingStatus.className;
                statusSpan.textContent = bookingStatus.text;
                statusTd.appendChild(statusSpan);
                tr.appendChild(statusTd);
                tr.appendChild(createActionCell(booking));

                bookingBody.appendChild(tr);
            });
        }

        async function refreshBookings() {
            if (!bookingFetchStatus) {
                return;
            }

            bookingFetchStatus.textContent = 'Loading latest bookings…';
            try {
                const response = await fetch('api-bookings.php', {
                    method: 'GET',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        'Accept': 'application/json'
                    }
                });

                if (!response.ok) {
                    throw new Error('HTTP ' + response.status + ' ' + response.statusText);
                }

                const json = await response.json();
                if (!json || !Array.isArray(json.bookings)) {
                    throw new Error('Invalid response payload');
                }

                currentBookings = json.bookings;
                renderBookings(currentBookings);
                bookingFetchStatus.textContent = '';

                if (highlightBookingId && Date.now() < bookingHighlightUntil) {
                    highlightRow(highlightBookingId, !bookingHighlightProcessed);
                }
            } catch (error) {
                console.error('Failed to fetch bookings', error);
                bookingFetchStatus.textContent = 'Failed to load bookings. Check console for details.';
            }
        }

        function highlightRow(bookingId, shouldScroll) {
            const row = document.getElementById('booking-' + bookingId);
            if (row) {
                if (shouldScroll) {
                    row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                row.classList.add('highlight-row');
                bookingHighlightProcessed = true;

                if (bookingHighlightTimer) {
                    clearTimeout(bookingHighlightTimer);
                }

                bookingHighlightTimer = setTimeout(function() {
                    row.classList.remove('highlight-row');
                }, Math.max(0, bookingHighlightUntil - Date.now()));
            }
        }

        attachPaymentRequestButtons(document);
        [paymentOriginalAmount, paymentGstPercentage, paymentDiscountPercentage].forEach(function(input) {
            if (input) {
                input.addEventListener('input', updatePaymentRequestSummary);
            }
        });
        ['paymentRequestClose', 'paymentRequestCancel'].forEach(function(id) {
            const button = document.getElementById(id);
            if (button) {
                button.addEventListener('click', closePaymentRequestModal);
            }
        });
        if (paymentRequestModal) {
            paymentRequestModal.addEventListener('click', function(event) {
                if (event.target === paymentRequestModal) {
                    closePaymentRequestModal();
                }
            });
        }
        if (receiptViewerModal) {
            receiptViewerModal.addEventListener('click', function(event) {
                if (event.target === receiptViewerModal) {
                    closeReceiptViewerModal();
                }
            });
        }
        if (receiptViewerClose) {
            receiptViewerClose.addEventListener('click', closeReceiptViewerModal);
        }
        if (receiptViewerCancel) {
            receiptViewerCancel.addEventListener('click', closeReceiptViewerModal);
        }
        if (paymentRequestForm) {
            paymentRequestForm.addEventListener('submit', function(event) {
                event.preventDefault();
                submitPaymentRequest();
            });
        }

        refreshBookings();
        window.setInterval(refreshBookings, 7000);

        bookingTypeRadios.forEach(function(radio) {
            radio.addEventListener('change', function() {
                if (!radio.checked) {
                    return;
                }

                currentBookingTypeFilter = radio.value;
                urlParams.set('booking_type', currentBookingTypeFilter);
                if (window.history.replaceState) {
                    window.history.replaceState({}, document.title, window.location.pathname + '?' + urlParams.toString());
                }
                renderBookings(currentBookings);
            });
        });

        if (bookingAction && adminToast) {
            if (bookingAction === 'approved') {
                adminToast.textContent = 'Booking Confirmed Successfully';
                adminToast.classList.add('toast-success', 'is-open');
            } else if (bookingAction === 'approve_failed') {
                adminToast.textContent = 'Failed to confirm booking.';
                adminToast.classList.add('toast-error', 'is-open');
            }

            window.setTimeout(function() {
                adminToast.classList.remove('is-open');
            }, 4500);

            urlParams.delete('booking_action');
            var cleanedQuery = urlParams.toString();
            if (window.history.replaceState) {
                window.history.replaceState({}, document.title, window.location.pathname + (cleanedQuery ? '?' + cleanedQuery : ''));
            }
        }

        if (highlightBookingId && Date.now() < bookingHighlightUntil) {
            highlightRow(highlightBookingId, !bookingHighlightProcessed);
        }
    });
    </script>
</body>
</html>
