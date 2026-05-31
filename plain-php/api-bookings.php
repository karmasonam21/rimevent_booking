<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/notifications.php';
require __DIR__ . '/csrf.php';
require __DIR__ . '/status.php';

// Do not redirect on unauthenticated API calls - return JSON so frontend can handle it.
// `auth.php` starts the session and provides helpers.
// require_login(); // avoid redirect for API clients

if (!is_logged_in()) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Not authenticated.']);
    exit;
}

if (!current_user_can_admin_view()) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Access denied.']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Methods: GET, PATCH, OPTIONS');

function getBookingIdFromRequest(): ?int
{
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if ($id !== false && $id !== null) {
        return $id;
    }

    if (!empty($_SERVER['PATH_INFO'])) {
        $parts = explode('/', trim($_SERVER['PATH_INFO'], '/'));
        if (isset($parts[0]) && is_numeric($parts[0])) {
            return (int) $parts[0];
        }
    }

    return null;
}

function fetchBookingRow(PDO $pdo, int $bookingId): ?array
{
    $stmt = $pdo->prepare(
        "SELECT b.*, u.name AS user_name, u.name AS name, u.email AS user_email, u.email AS email, u.role AS user_role, h.name AS hall_name,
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
         WHERE b.id = :booking_id"
    );
    $stmt->execute([':booking_id' => $bookingId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        return null;
    }

    $row = normalizeBookingPaymentFields($row);
    $row['editable'] = !status_in((string) ($row['status'] ?? ''), ['confirmed', 'booking confirmed', 'booking_confirmed', 'cancellation_requested', 'refund_processing', 'booking_cancelled', 'rejected', 'cancelled', 'canceled']);
    return $row;
}

function isNoPaymentBooking(array $booking): bool
{
    $paymentStatus = strtolower(trim((string) ($booking['payment_status'] ?? '')));

    return (float) ($booking['total_price'] ?? 0) <= 0
        || $paymentStatus === 'no payment required'
        || $paymentStatus === '-';
}

function normalizeBookingPaymentFields(array $booking): array
{
    if (!isNoPaymentBooking($booking)) {
        return $booking;
    }

    foreach ([
        'payment_status',
        'payment_method',
        'method',
        'transaction_id',
        'payment_amount',
        'advance_amount',
        'advance_paid_amount',
        'balance_amount',
        'remaining_balance_amount',
        'payment_proof',
        'payment_proof_path',
        'journal_number',
        'receipt_number',
        'receipt_amount',
        'receipt_paid_at',
        'receipt_payment_method',
    ] as $field) {
        if (array_key_exists($field, $booking)) {
            $booking[$field] = null;
        }
    }

    return $booking;
}

function parseJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $data = json_decode($raw, true);

    return is_array($data) ? $data : [];
}

function upsertReportAndPayment(PDO $pdo, array $booking, string $status): void
{
    $isFreeBooking = isNoPaymentBooking($booking);
    $hasPaymentEvidence = ((float) ($booking['payment_amount'] ?? 0) > 0)
        || !empty($booking['payment_proof_path'])
        || !empty($booking['journal_number']);
    $existingPaymentStatus = trim((string) ($booking['payment_status'] ?? ''));
    $paymentWasConfirmed = status_in($existingPaymentStatus, PAYMENT_STATUS_APPROVED);
    $finalBookingConfirmed = status_in($status, ['confirmed', 'approved', 'completed']);

    $reportPaymentStatus = $isFreeBooking
        ? 'No Payment Required'
        : ($paymentWasConfirmed ? 'Payment Successful' : 'PENDING PAYMENT');

    $paymentStatus = $isFreeBooking
        ? 'No Payment Required'
        : ($paymentWasConfirmed ? 'Payment Successful' : 'PENDING PAYMENT');

    $reportUpsertStmt = $pdo->prepare(
        "INSERT INTO reports (user_id, booking_id, hall_name, booking_date, booking_time, payment_status, booking_status)
         VALUES (:user_id, :booking_id, :hall_name, :booking_date, :booking_time, :payment_status, :booking_status)
         ON DUPLICATE KEY UPDATE
            hall_name = VALUES(hall_name),
            booking_date = VALUES(booking_date),
            booking_time = VALUES(booking_time),
            payment_status = VALUES(payment_status),
            booking_status = VALUES(booking_status)"
    );
    $reportUpsertStmt->execute([
        ':user_id' => (int) ($booking['user_id'] ?? 0),
        ':booking_id' => (int) ($booking['id'] ?? 0),
        ':hall_name' => (string) ($booking['hall_name'] ?? 'Unknown Hall'),
        ':booking_date' => (string) ($booking['event_date'] ?? ''),
        ':booking_time' => (string) ($booking['event_time'] ?? ''),
        ':payment_status' => $reportPaymentStatus,
        ':booking_status' => $finalBookingConfirmed ? 'Booking Confirmed' : $status,
    ]);
    // Payments are managed by the Send for Payment and accountant verification flows.
    // Do not create or modify `payments` rows here during simple report upsert to avoid
    // creating payment records at confirmation time. If booking is free, ensure no
    // lingering payments exist.
    if ($isFreeBooking) {
        $paymentDeleteStmt = $pdo->prepare('DELETE FROM payments WHERE booking_id = :booking_id');
        $paymentDeleteStmt->execute([':booking_id' => (int) ($booking['id'] ?? 0)]);
    }
}

function sendBookingStatusEmail(array $booking, string $status): void
{
    $recipientEmail = (string) ($booking['email'] ?? '');
    $recipientName = (string) ($booking['name'] ?? ($booking['user_name'] ?? ''));
    $hallName = (string) ($booking['hall_name'] ?? 'Unknown Hall');
    $eventDate = (string) ($booking['event_date'] ?? '');
    $eventTime = (string) ($booking['event_time'] ?? '');
    $endDate = trim((string) ($booking['end_date'] ?? $booking['event_date'] ?? ''));

    if ($status === 'approved' || $status === 'confirmed') {
        $hasPaymentEvidence = ((float) ($booking['payment_amount'] ?? 0) > 0)
            || !empty($booking['payment_proof_path'])
            || !empty($booking['journal_number']);
        if ($hasPaymentEvidence) {
            send_hall_payment_confirmed_email($recipientEmail, $recipientName, $hallName, $eventDate, $endDate, $eventTime, (float) ($booking['total_price'] ?? 0), (string) ($booking['journal_number'] ?? ''));
        } else {
            send_booking_approved_email($recipientEmail, $recipientName, $hallName, $eventDate, $eventTime);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    echo json_encode(['success' => true]);
    exit;
}

$bookingId = getBookingIdFromRequest();

if ($_SERVER['REQUEST_METHOD'] === 'PATCH') {
    deny_director_write_request(true);

    if ($bookingId === null) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Booking id is required.']);
        exit;
    }

    $data = parseJsonBody();
    $status = trim((string) ($data['status'] ?? ''));

    // Accept CSRF token either in JSON body or in `X-CSRF-Token` header for AJAX clients
    $csrfToken = $data['csrf_token'] ?? null;
    if (empty($csrfToken) && !empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'];
    }

    if (!validate_csrf_token($csrfToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Invalid CSRF token.']);
        exit;
    }

    $normalizedStatus = strtolower($status);
    if (!in_array($normalizedStatus, ['approved', 'rejected', 'payment_requested'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid status.']);
        exit;
    }

    $booking = fetchBookingRow($pdo, $bookingId);
    if ($booking === null) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Booking not found.']);
        exit;
    }

    if ($normalizedStatus === 'payment_requested') {
        $originalAmount = max(0.0, (float) ($data['original_amount'] ?? 0));
        $gstPercentage = max(0.0, min(100.0, (float) ($data['gst_percentage'] ?? 0)));
        $discountPercentage = max(0.0, min(100.0, (float) ($data['discount_percentage'] ?? 0)));
        $paymentDescription = trim((string) ($data['payment_description'] ?? ''));
        $adminNotes = trim((string) ($data['admin_notes'] ?? ''));

        if ($originalAmount <= 0) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Original amount must be greater than zero.']);
            exit;
        }

        if ($paymentDescription === '') {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Payment description is required.']);
            exit;
        }

        $gstAmount = round($originalAmount * ($gstPercentage / 100), 2);
        $subtotalAmount = round($originalAmount + $gstAmount, 2);
        $discountAmount = round($subtotalAmount * ($discountPercentage / 100), 2);
        $finalAmount = max(0.0, round($subtotalAmount - $discountAmount, 2));

        if ($finalAmount <= 0) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Final payable amount must be greater than zero.']);
            exit;
        }

        $stmt = $pdo->prepare(
            "UPDATE bookings
             SET status = 'payment_pending',
                 original_amount = :original_amount,
                 gst_percentage = :gst_percentage,
                 gst_amount = :gst_amount,
                 subtotal_amount = :subtotal_amount,
                 discount_percentage = :discount_percentage,
                 discount_amount = :discount_amount,
                 final_amount = :final_amount,
                 total_price = :final_amount,
                 payment_amount = NULL,
                 advance_paid_amount = 0,
                 remaining_balance_amount = 0,
                 balance_payment_status = 'Not Due',
                 payment_description = :payment_description,
                 payment_requested_at = NOW(),
                 admin_action = 'send_for_payment',
                 payment_sent_at = NOW(),
                 admin_notes = :admin_notes,
                 updated_at = NOW()
             WHERE id = :id
                 AND REPLACE(LOWER(TRIM(COALESCE(NULLIF(status, ''), ''))), ' ', '_') IN ('pending_admin_approval', 'pending_admin_review', 'pending', 'pending_confirmation', 'awaiting_approval')"
        );
        $stmt->execute([
            ':original_amount' => $originalAmount,
            ':gst_percentage' => $gstPercentage,
            ':gst_amount' => $gstAmount,
            ':subtotal_amount' => $subtotalAmount,
            ':discount_percentage' => $discountPercentage,
            ':discount_amount' => $discountAmount,
            ':final_amount' => $finalAmount,
            ':payment_description' => $paymentDescription,
            ':admin_notes' => $adminNotes !== '' ? $adminNotes : null,
            ':id' => $bookingId,
        ]);

        if ($stmt->rowCount() === 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Payment request cannot be sent for this booking.']);
            exit;
        }

        $reportUpsertStmt = $pdo->prepare(
            "INSERT INTO reports (user_id, booking_id, hall_name, booking_date, booking_time, payment_status, booking_status)
             VALUES (:user_id, :booking_id, :hall_name, :booking_date, :booking_time, 'PENDING PAYMENT', 'payment_pending')
             ON DUPLICATE KEY UPDATE
                hall_name = VALUES(hall_name),
                booking_date = VALUES(booking_date),
                booking_time = VALUES(booking_time),
                payment_status = VALUES(payment_status),
                booking_status = VALUES(booking_status)"
        );
        $reportUpsertStmt->execute([
            ':user_id' => (int) ($booking['user_id'] ?? 0),
            ':booking_id' => $bookingId,
            ':hall_name' => (string) ($booking['hall_name'] ?? 'Unknown Hall'),
            ':booking_date' => (string) ($booking['event_date'] ?? ''),
            ':booking_time' => (string) ($booking['event_time'] ?? ''),
        ]);

        $paymentUpsertStmt = $pdo->prepare(
            "INSERT INTO payments (booking_id, user_id, amount, payment_amount, gst_amount, journal_number, payment_proof_path, method, payment_status, booking_status, created_at, updated_at)
             VALUES (:booking_id, :user_id, :amount, NULL, :gst_amount, NULL, NULL, NULL, 'PENDING PAYMENT', 'payment_pending', NOW(), NOW())
             ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id),
                amount = VALUES(amount),
                payment_amount = NULL,
                gst_amount = VALUES(gst_amount),
                journal_number = NULL,
                payment_proof_path = NULL,
                method = NULL,
                payment_status = 'PENDING PAYMENT',
                booking_status = 'payment_pending',
                updated_at = NOW()"
        );
        $paymentUpsertStmt->execute([
            ':booking_id' => $bookingId,
            ':user_id' => (int) ($booking['user_id'] ?? 0),
            ':amount' => $finalAmount,
            ':gst_amount' => $gstAmount,
        ]);

        create_notification(
            $pdo,
            isset($booking['user_id']) ? (int) $booking['user_id'] : null,
            null,
            'Payment Requested',
            'Your booking has been approved and sent for payment.',
            'my-bookings.php?highlight_booking=' . $bookingId,
            'payment_requested',
            $bookingId
        );

        create_role_notifications(
            $pdo,
            ['admin', 'admin_state_manager'],
            'Payment Request Sent',
            'Payment request sent for booking #' . $bookingId . '.',
            'admin-manage-halls.php?highlight_booking=' . $bookingId,
            'payment_requested',
            $bookingId
        );
    } elseif ($normalizedStatus === 'approved') {
        $currentBookingStatus = str_replace(' ', '_', strtolower(trim((string) ($booking['status'] ?? ''))));
        $isFreeBooking = (float) ($booking['total_price'] ?? 0) <= 0;
        $paymentStatusNormalized = strtolower(trim((string) ($booking['payment_status'] ?? '')));
        $paymentVerified = $isFreeBooking || status_in($paymentStatusNormalized, PAYMENT_STATUS_APPROVED);

        if (!$paymentVerified) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Payment must be verified before confirming the booking.']);
            exit;
        }

        $allowedApprovalStatuses = $isFreeBooking
            ? ['admin_booking_approval', 'payment_confirmed', 'paid', 'pending_admin_approval', 'pending_admin_review', 'pending', 'pending_confirmation', 'awaiting_approval']
            : ['admin_booking_approval', 'payment_confirmed', 'paid'];

        if (!in_array($currentBookingStatus, $allowedApprovalStatuses, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'External paid bookings must complete payment and accountant verification before final approval.']);
            exit;
        }

        // Allow confirming bookings that are not already final (confirmed/rejected/cancelled).
        $approvalStatusSql = $isFreeBooking
            ? "('admin_booking_approval', 'payment_confirmed', 'paid', 'pending_admin_approval', 'pending_admin_review', 'pending', 'pending_confirmation', 'awaiting_approval')"
            : "('admin_booking_approval', 'payment_confirmed', 'paid')";
        $stmt = $pdo->prepare("UPDATE bookings SET status = 'confirmed', updated_at = NOW() WHERE id = ? AND REPLACE(LOWER(COALESCE(NULLIF(TRIM(status), ''), '')), ' ', '_') IN {$approvalStatusSql}");
        $stmt->execute([$bookingId]);

        if ($stmt->rowCount() === 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Booking cannot be approved.']);
            exit;
        }

        upsertReportAndPayment($pdo, $booking, 'confirmed');

        create_notification(
            $pdo,
            isset($booking['user_id']) ? (int) $booking['user_id'] : null,
            null,
            'Booking Approved',
            'Your booking has been approved successfully.',
            'my-bookings.php?highlight_booking=' . $bookingId,
            'approved',
            $bookingId
        );

        create_notification(
            $pdo,
            isset($booking['user_id']) ? (int) $booking['user_id'] : null,
            null,
            'Voucher Generated',
            'Your final voucher is ready to view.',
            'voucher.php?id=' . $bookingId,
            'approved',
            $bookingId
        );

        create_role_notifications(
            $pdo,
            ['admin', 'admin_state_manager'],
            'Booking Approved',
            'Admin approved booking #' . $bookingId . ' for ' . (string) ($booking['hall_name'] ?? 'a hall') . '.',
            'admin-manage-halls.php?highlight_booking=' . $bookingId,
            'approved',
            $bookingId
        );

        sendBookingStatusEmail($booking, 'approved');
    } else {
        // Reject only from states where the admin action column exposes Reject.
        $stmt = $pdo->prepare("UPDATE bookings SET status = 'rejected', updated_at = NOW() WHERE id = ? AND REPLACE(LOWER(TRIM(COALESCE(NULLIF(status, ''), ''))), ' ', '_') IN ('pending_admin_approval', 'pending_admin_review', 'pending', 'pending_confirmation', 'awaiting_approval')");
        $stmt->execute([$bookingId]);

        if ($stmt->rowCount() === 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Booking cannot be rejected.']);
            exit;
        }

        upsertReportAndPayment($pdo, $booking, 'rejected');

        create_notification(
            $pdo,
            isset($booking['user_id']) ? (int) $booking['user_id'] : null,
            null,
            'Booking Rejected',
            'Your booking was rejected by Admin.',
            'my-bookings.php?highlight_booking=' . $bookingId,
            'rejected',
            $bookingId
        );

        create_role_notifications(
            $pdo,
            ['dashboard'],
            'Booking Rejected',
            'Admin rejected booking #' . $bookingId . ' for ' . (string) ($booking['hall_name'] ?? 'a hall') . '.',
            'dashboard-index.php?highlight_booking=' . $bookingId,
            'rejected',
            $bookingId
        );
    }

    $updatedBooking = fetchBookingRow($pdo, $bookingId);
    if ($updatedBooking === null) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to load booking after update.']);
        exit;
    }

    echo json_encode(['success' => true, 'booking' => $updatedBooking], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $adminQueueWhereSql = booking_admin_confirmation_queue_sql('b.status');
    $bookingsSql = "
        SELECT b.*, u.name AS user_name, u.name AS name, u.email AS user_email, u.email AS email, u.role AS user_role, h.name AS hall_name,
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

    $stmt = $pdo->query($bookingsSql);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $rows = array_map(function (array $row) {
        $row = normalizeBookingPaymentFields($row);
        $row['editable'] = !status_in((string) ($row['status'] ?? ''), ['confirmed', 'booking confirmed', 'booking_confirmed', 'cancellation_requested', 'refund_processing', 'booking_cancelled', 'rejected', 'cancelled', 'canceled']);
        return $row;
    }, $rows);
    echo json_encode(['success' => true, 'bookings' => $rows], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to fetch bookings.', 'details' => $error->getMessage()]);
}

exit;
