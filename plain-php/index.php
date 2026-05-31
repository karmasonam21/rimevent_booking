<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/notifications.php';
require __DIR__ . '/status.php';

$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');
$isAdminHome = is_logged_in() && in_array((string) current_user_role(), ['admin', 'admin_state_manager', 'director'], true);
$isGuardHome = is_logged_in() && (string) current_user_role() === 'guard';
$isAccountantHome = is_logged_in() && (string) current_user_role() === 'accountant';

// Redirect guard users to their own home page
if ($isGuardHome) {
    header('Location: guard-home.php');
    exit;
}

// Redirect accountant to the dedicated accountant dashboard
if ($isAccountantHome) {
    header('Location: dashboard.php');
    exit;
}

// Redirect student/staff/faculty users to their own dashboard
if (is_logged_in() && in_array((string) current_user_role(), ['student_staff_faculty', 'student', 'staff', 'faculty', 'others', 'other'], true)) {
    header('Location: user-dashboard.php');
    exit;
}

$activeAdminTab = 'dashboard';

// Handle admin POST actions
if ($isAdminHome && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $bookingAction = null;
    $highlightBookingId = null;

    if ($action === 'toggle_hall') {
        $hallId = filter_input(INPUT_POST, 'hall_id', FILTER_VALIDATE_INT);
        if ($hallId) {
            $stmt = $pdo->prepare(
                "UPDATE halls SET status = CASE WHEN status = 'available' THEN 'unavailable' ELSE 'available' END WHERE id = ?"
            );
            $stmt->execute([$hallId]);
        }
    } elseif ($action === 'confirm_booking') {
        $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
        if ($bookingId) {
            // Fetch booking details before updating to check if it was paid
            $getBookingStmt = $pdo->prepare(
                "SELECT b.id, b.user_id, b.status, b.event_name, b.contact_name, b.contact_email, b.contact_phone, b.agency_name, b.event_date, b.end_date, b.event_time, b.total_price, b.payment_amount, b.payment_proof_path, b.journal_number, u.email, u.name, u.role, u.phone, h.id AS hall_id, h.name AS hall_name, h.location AS hall_location
                 FROM bookings b
                 INNER JOIN users u ON u.id = b.user_id
                 INNER JOIN halls h ON h.id = b.hall_id
                 WHERE b.id = ?"
            );
            $getBookingStmt->execute([$bookingId]);
            $booking = $getBookingStmt->fetch();

            $currentStatus = str_replace(' ', '_', strtolower(trim((string) ($booking['status'] ?? ''))));
            $isFreeBooking = (float) ($booking['total_price'] ?? 0) <= 0;
            // Check latest payment record to ensure accountant verification before confirming
            $paymentRow = null;
            $getPaymentStmt = $pdo->prepare('SELECT payment_status FROM payments WHERE booking_id = ? ORDER BY id DESC LIMIT 1');
            $getPaymentStmt->execute([$bookingId]);
            $paymentRow = $getPaymentStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            $latestPaymentStatus = strtolower(trim((string) ($paymentRow['payment_status'] ?? '')));
            $wasPaymentConfirmed = in_array($latestPaymentStatus, [
                'payment successful', 'payment approved', 'payment verified by accountant', 'paid', 'completed', 'confirmed', 'payment_confirmed', 'payment confirmed', 'approved', 'fully paid'
            ], true);
            $stmt = null;

            // Paid bookings still require accountant verification; free/internal bookings can be confirmed directly.
            $allowedApprovalStatuses = $isFreeBooking
                ? ['admin_booking_approval', 'payment_confirmed', 'paid', 'pending_admin_approval', 'pending_admin_review', 'pending', 'pending_confirmation', 'awaiting_approval']
                : ['admin_booking_approval', 'payment_confirmed', 'paid'];

            if ((!$isFreeBooking && !$wasPaymentConfirmed) || !in_array($currentStatus, $allowedApprovalStatuses, true)) {
                $bookingAction = 'approve_failed';
                $highlightBookingId = $bookingId;
            } else {
                // Update the booking status to confirmed
                $approvalStatusSql = $isFreeBooking
                    ? "('admin_booking_approval', 'payment_confirmed', 'paid', 'pending_admin_approval', 'pending_admin_review', 'pending', 'pending_confirmation', 'awaiting_approval')"
                    : "('admin_booking_approval', 'payment_confirmed', 'paid')";
                $stmt = $pdo->prepare("UPDATE bookings SET status = 'confirmed', updated_at = NOW() WHERE id = ? AND REPLACE(LOWER(status), ' ', '_') IN {$approvalStatusSql}");
                $stmt->execute([$bookingId]);
            }

            if ($stmt && $stmt->rowCount() > 0 && $booking) {
                $isFreeBooking = (float) ($booking['total_price'] ?? 0) <= 0;
                $hasPaymentEvidence = ((float) ($booking['payment_amount'] ?? 0) > 0)
                    || !empty($booking['payment_proof_path'])
                    || !empty($booking['journal_number']);
                if ($isFreeBooking) {
                    $reportPaymentStatus = 'No Payment Required';
                } elseif ($wasPaymentConfirmed) {
                    $reportPaymentStatus = 'Payment Successful';
                } elseif ($hasPaymentEvidence) {
                    $reportPaymentStatus = 'Payment Approved';
                } else {
                    $reportPaymentStatus = 'PENDING PAYMENT';
                }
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
                    ':booking_status' => 'Booking Confirmed',
                ]);

                // Do not create or modify payment records during confirmation. Payments should be
                // created when admin sends for payment and when the user submits payment.
                // If free booking, keep payments cleared.
                if ($isFreeBooking) {
                    $paymentDeleteStmt = $pdo->prepare('DELETE FROM payments WHERE booking_id = :booking_id');
                    $paymentDeleteStmt->execute([':booking_id' => (int) ($booking['id'] ?? 0)]);
                }

                create_notification(
                    $pdo,
                    isset($booking['user_id']) ? (int) $booking['user_id'] : null,
                    null,
                    $wasPaymentConfirmed ? 'Booking Confirmed Successfully' : 'Booking Approved',
                    $wasPaymentConfirmed ? 'Your booking and payment have been confirmed successfully.' : 'Your booking has been approved successfully.',
                    'my-bookings.php?highlight_booking=' . (int) ($booking['id'] ?? 0),
                    'approved',
                    (int) ($booking['id'] ?? 0)
                );

                create_notification(
                    $pdo,
                    isset($booking['user_id']) ? (int) $booking['user_id'] : null,
                    null,
                    'Voucher Generated',
                    'Your final voucher is ready to view.',
                    'voucher.php?id=' . (int) ($booking['id'] ?? 0),
                    'approved',
                    (int) ($booking['id'] ?? 0)
                );

                create_role_notifications(
                    $pdo,
                    ['admin', 'admin_state_manager'],
                    $wasPaymentConfirmed ? 'Booking Confirmed Successfully' : 'Booking Approved',
                    $wasPaymentConfirmed ? 'Booking and payment have been confirmed successfully for booking #' . (int) ($booking['id'] ?? 0) . '.' : 'Admin approved booking #' . (int) ($booking['id'] ?? 0) . ' for ' . (string) ($booking['hall_name'] ?? 'a hall') . '.',
                    'admin-manage-halls.php?highlight_booking=' . (int) ($booking['id'] ?? 0),
                    'approved',
                    (int) ($booking['id'] ?? 0)
                );

                $eventName = trim((string) ($booking['event_name'] ?? '')); 
                $organizerName = trim((string) ($booking['contact_name'] ?? '')) !== ''
                    ? trim((string) ($booking['contact_name'] ?? ''))
                    : trim((string) ($booking['name'] ?? 'Organizer'));
                $eventDateText = trim((string) ($booking['event_date'] ?? '')); 
                $eventTimeText = trim((string) ($booking['event_time'] ?? '')); 
                $eventDetails = $eventName !== '' ? $eventName . ' - ' : '';

                create_role_notifications(
                    $pdo,
                    ['guard'],
                    'New Event Approved',
                    sprintf(
                        '%s%s approved for %s on %s at %s.',
                        $eventDetails,
                        $organizerName,
                        (string) ($booking['hall_name'] ?? 'the selected hall'),
                        $eventDateText !== '' ? $eventDateText : 'date not set',
                        $eventTimeText !== '' ? $eventTimeText : 'time not set'
                    ),
                    'guard-home.php?highlight_booking=' . (int) ($booking['id'] ?? 0),
                    'approved',
                    (int) ($booking['id'] ?? 0)
                );

                try {
                    if ($wasPaymentConfirmed) {
                        send_hall_payment_confirmed_email(
                            (string) ($booking['email'] ?? ''),
                            (string) ($booking['name'] ?? ''),
                            (string) ($booking['hall_name'] ?? ''),
                            (string) ($booking['event_date'] ?? ''),
                            (string) ($booking['end_date'] ?? $booking['event_date'] ?? ''),
                            (string) ($booking['event_time'] ?? ''),
                            (float) ($booking['total_price'] ?? 0),
                            (string) ($booking['journal_number'] ?? '')
                        );
                    } else {
                        send_booking_approved_email(
                            (string) ($booking['email'] ?? ''),
                            (string) ($booking['name'] ?? ''),
                            (string) ($booking['hall_name'] ?? ''),
                            (string) ($booking['event_date'] ?? ''),
                            (string) ($booking['event_time'] ?? '')
                        );
                    }
                } catch (Throwable $e) {
                    error_log('Booking approval email failed for booking #' . (int) ($booking['id'] ?? 0) . ': ' . $e->getMessage());
                }

                $bookingAction = 'approved';
                $highlightBookingId = $bookingId;
            } elseif ($bookingId) {
                $bookingAction = 'approve_failed';
            }
        }
    } elseif ($action === 'approve_cancellation') {
        $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
        if ($bookingId) {
            $bookingStmt = $pdo->prepare(
                "SELECT b.id, b.user_id, b.event_date, b.event_time, b.total_price, b.payment_amount, b.payment_proof_path, b.journal_number, h.name AS hall_name
                 FROM bookings b
                 INNER JOIN halls h ON h.id = b.hall_id
                 WHERE b.id = ?"
            );
            $bookingStmt->execute([$bookingId]);
            $cancelBooking = $bookingStmt->fetch() ?: null;

            if ($cancelBooking) {
                $isExternalCancellation = (float) ($cancelBooking['total_price'] ?? 0) > 0;
                $nextStatus = $isExternalCancellation ? 'refund_processing' : 'booking_cancelled';
                $stmt = $pdo->prepare("UPDATE bookings SET status = :status, updated_at = NOW() WHERE id = :id AND REPLACE(LOWER(TRIM(status)), ' ', '_') = 'cancellation_requested'");
                $stmt->execute([':status' => $nextStatus, ':id' => $bookingId]);

                if ($stmt->rowCount() > 0) {
                    $reportPaymentStatus = $isExternalCancellation ? 'Payment Successful' : 'No Payment Required';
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
                        ':user_id' => (int) ($cancelBooking['user_id'] ?? 0),
                        ':booking_id' => (int) ($cancelBooking['id'] ?? 0),
                        ':hall_name' => (string) ($cancelBooking['hall_name'] ?? 'Unknown Hall'),
                        ':booking_date' => (string) ($cancelBooking['event_date'] ?? ''),
                        ':booking_time' => (string) ($cancelBooking['event_time'] ?? ''),
                        ':payment_status' => $reportPaymentStatus,
                        ':booking_status' => $nextStatus,
                    ]);

                    if ($isExternalCancellation) {
                        $paymentUpsertStmt = $pdo->prepare(
                            "INSERT INTO payments (booking_id, user_id, amount, payment_amount, journal_number, payment_proof_path, method, payment_status, booking_status)
                             VALUES (:booking_id, :user_id, :amount, :payment_amount, :journal_number, :payment_proof_path, :method, 'Refund Processing', 'refund_processing')
                             ON DUPLICATE KEY UPDATE
                                amount = VALUES(amount),
                                payment_amount = VALUES(payment_amount),
                                journal_number = VALUES(journal_number),
                                payment_proof_path = VALUES(payment_proof_path),
                                method = VALUES(method),
                                payment_status = 'Refund Processing',
                                booking_status = 'refund_processing',
                                updated_at = NOW()"
                        );
                        $paymentUpsertStmt->execute([
                            ':booking_id' => (int) ($cancelBooking['id'] ?? 0),
                            ':user_id' => (int) ($cancelBooking['user_id'] ?? 0),
                            ':amount' => (float) (($cancelBooking['payment_amount'] ?? 0) > 0 ? $cancelBooking['payment_amount'] : ($cancelBooking['total_price'] ?? 0)),
                            ':payment_amount' => ((float) ($cancelBooking['payment_amount'] ?? 0) > 0) ? (float) $cancelBooking['payment_amount'] : (float) ($cancelBooking['total_price'] ?? 0),
                            ':journal_number' => !empty($cancelBooking['journal_number']) ? (string) $cancelBooking['journal_number'] : null,
                            ':payment_proof_path' => !empty($cancelBooking['payment_proof_path']) ? (string) $cancelBooking['payment_proof_path'] : null,
                            ':method' => 'Online',
                        ]);

                        create_role_notifications(
                            $pdo,
                            ['accountant'],
                            'Refund Processing Requested',
                            'Admin approved cancellation for booking #' . (int) ($cancelBooking['id'] ?? 0) . '. Please process the refund.',
                            'payments.php?highlight_booking=' . (int) ($cancelBooking['id'] ?? 0),
                            'refund_processing',
                            (int) ($cancelBooking['id'] ?? 0)
                        );
                    } else {
                        $paymentDeleteStmt = $pdo->prepare('DELETE FROM payments WHERE booking_id = :booking_id');
                        $paymentDeleteStmt->execute([':booking_id' => (int) ($cancelBooking['id'] ?? 0)]);

                        create_notification(
                            $pdo,
                            (int) ($cancelBooking['user_id'] ?? 0),
                            null,
                            'Cancellation Approved',
                            'Your booking cancellation request has been approved.',
                            'my-bookings.php?highlight_booking=' . (int) ($cancelBooking['id'] ?? 0),
                            'booking_cancelled',
                            (int) ($cancelBooking['id'] ?? 0)
                        );

                        create_role_notifications(
                            $pdo,
                            ['guard'],
                            'Booking Cancelled',
                            'Booking Cancelled. Hall reservation is no longer valid.',
                            'guard-home.php?highlight_booking=' . (int) ($cancelBooking['id'] ?? 0),
                            'booking_cancelled',
                            (int) ($cancelBooking['id'] ?? 0)
                        );
                    }
                }
            }
        }
    } elseif ($action === 'reject_cancellation') {
        $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
        if ($bookingId) {
            $bookingStmt = $pdo->prepare(
                "SELECT b.id, b.user_id, b.event_date, b.event_time, b.total_price, h.name AS hall_name
                 FROM bookings b
                 INNER JOIN halls h ON h.id = b.hall_id
                 WHERE b.id = ?"
            );
            $bookingStmt->execute([$bookingId]);
            $cancelBooking = $bookingStmt->fetch() ?: null;

            $stmt = $pdo->prepare("UPDATE bookings SET status = 'confirmed', updated_at = NOW() WHERE id = ? AND REPLACE(LOWER(TRIM(status)), ' ', '_') = 'cancellation_requested'");
            $stmt->execute([$bookingId]);

            if ($stmt->rowCount() > 0 && $cancelBooking) {
                $reportUpsertStmt = $pdo->prepare(
                    "INSERT INTO reports (user_id, booking_id, hall_name, booking_date, booking_time, payment_status, booking_status)
                     VALUES (:user_id, :booking_id, :hall_name, :booking_date, :booking_time, :payment_status, 'Booking Confirmed')
                     ON DUPLICATE KEY UPDATE
                        hall_name = VALUES(hall_name),
                        booking_date = VALUES(booking_date),
                        booking_time = VALUES(booking_time),
                        payment_status = VALUES(payment_status),
                        booking_status = VALUES(booking_status)"
                );
                $reportUpsertStmt->execute([
                    ':user_id' => (int) ($cancelBooking['user_id'] ?? 0),
                    ':booking_id' => (int) ($cancelBooking['id'] ?? 0),
                    ':hall_name' => (string) ($cancelBooking['hall_name'] ?? 'Unknown Hall'),
                    ':booking_date' => (string) ($cancelBooking['event_date'] ?? ''),
                    ':booking_time' => (string) ($cancelBooking['event_time'] ?? ''),
                    ':payment_status' => ((float) ($cancelBooking['total_price'] ?? 0) > 0) ? 'Payment Successful' : 'No Payment Required',
                ]);

                $paymentStatus = ((float) ($cancelBooking['total_price'] ?? 0) > 0) ? 'Payment Successful' : 'No Payment Required';
                $paymentUpdateStmt = $pdo->prepare("UPDATE payments SET booking_status = 'confirmed', payment_status = :payment_status, updated_at = NOW() WHERE booking_id = :booking_id");
                $paymentUpdateStmt->execute([':payment_status' => $paymentStatus, ':booking_id' => (int) ($cancelBooking['id'] ?? 0)]);

                create_notification(
                    $pdo,
                    (int) ($cancelBooking['user_id'] ?? 0),
                    null,
                    'Cancellation Rejected',
                    'Your booking cancellation request was rejected by Admin.',
                    'my-bookings.php?highlight_booking=' . (int) ($cancelBooking['id'] ?? 0),
                    'confirmed',
                    (int) ($cancelBooking['id'] ?? 0)
                );
            }
        }
    } elseif ($action === 'cancel_booking') {
        $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
        if ($bookingId) {
            $bookingForCancelStmt = $pdo->prepare(
                "SELECT b.id, b.user_id, b.event_date, b.event_time, b.total_price, b.payment_amount, b.payment_proof_path, b.journal_number, h.name AS hall_name
                 FROM bookings b
                 INNER JOIN halls h ON h.id = b.hall_id
                 WHERE b.id = ?"
            );
            $bookingForCancelStmt->execute([$bookingId]);
            $cancelBooking = $bookingForCancelStmt->fetch() ?: null;

            $stmt = $pdo->prepare("UPDATE bookings SET status = 'cancelled', updated_at = NOW() WHERE id = ? AND status IN ('pending', 'approved', 'confirmed')");
            $stmt->execute([$bookingId]);

            if ($stmt->rowCount() > 0 && $cancelBooking) {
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
                    ':user_id' => (int) ($cancelBooking['user_id'] ?? 0),
                    ':booking_id' => (int) ($cancelBooking['id'] ?? 0),
                    ':hall_name' => (string) ($cancelBooking['hall_name'] ?? 'Unknown Hall'),
                    ':booking_date' => (string) ($cancelBooking['event_date'] ?? ''),
                    ':booking_time' => (string) ($cancelBooking['event_time'] ?? ''),
                    ':payment_status' => 'Cancelled',
                    ':booking_status' => 'cancelled',
                ]);

                if ((float) ($cancelBooking['total_price'] ?? 0) <= 0) {
                    $paymentDeleteStmt = $pdo->prepare('DELETE FROM payments WHERE booking_id = :booking_id');
                    $paymentDeleteStmt->execute([':booking_id' => (int) ($cancelBooking['id'] ?? 0)]);
                } else {
                    $paymentMethod = ((float) ($cancelBooking['payment_amount'] ?? 0) > 0
                        || !empty($cancelBooking['payment_proof_path'])
                        || !empty($cancelBooking['journal_number'])) ? 'Online' : 'Cash';
                    $paymentUpsertStmt = $pdo->prepare(
                        "INSERT INTO payments (booking_id, user_id, amount, payment_amount, journal_number, payment_proof_path, method, payment_status, booking_status)
                         VALUES (:booking_id, :user_id, :amount, :payment_amount, :journal_number, :payment_proof_path, :method, :payment_status, :booking_status)
                         ON DUPLICATE KEY UPDATE
                            amount = VALUES(amount),
                            payment_amount = VALUES(payment_amount),
                            journal_number = VALUES(journal_number),
                            payment_proof_path = VALUES(payment_proof_path),
                            method = VALUES(method),
                            payment_status = VALUES(payment_status),
                            booking_status = VALUES(booking_status)"
                    );
                    $paymentUpsertStmt->execute([
                        ':booking_id' => (int) ($cancelBooking['id'] ?? 0),
                        ':user_id' => (int) ($cancelBooking['user_id'] ?? 0),
                        ':amount' => (float) (($cancelBooking['payment_amount'] ?? 0) > 0 ? $cancelBooking['payment_amount'] : ($cancelBooking['total_price'] ?? 0)),
                        ':payment_amount' => ((float) ($cancelBooking['payment_amount'] ?? 0) > 0) ? (float) $cancelBooking['payment_amount'] : null,
                        ':journal_number' => !empty($cancelBooking['journal_number']) ? (string) $cancelBooking['journal_number'] : null,
                        ':payment_proof_path' => !empty($cancelBooking['payment_proof_path']) ? (string) $cancelBooking['payment_proof_path'] : null,
                        ':method' => $paymentMethod,
                        ':payment_status' => 'Cancelled',
                        ':booking_status' => 'cancelled',
                    ]);
                }

                create_notification(
                    $pdo,
                    (int) ($cancelBooking['user_id'] ?? 0),
                    null,
                    'Booking Cancelled',
                    'Your booking for ' . (string) ($cancelBooking['hall_name'] ?? 'the selected hall') . ' has been cancelled by admin.',
                    'my-bookings.php?highlight_booking=' . (int) ($cancelBooking['id'] ?? 0),
                    'rejected',
                    (int) ($cancelBooking['id'] ?? 0)
                );

                create_role_notifications(
                    $pdo,
                    ['dashboard'],
                    'Booking Cancelled',
                    'Admin cancelled booking #' . (int) ($cancelBooking['id'] ?? 0) . ' for ' . (string) ($cancelBooking['hall_name'] ?? 'a hall') . '.',
                    'dashboard-index.php?highlight_booking=' . (int) ($cancelBooking['id'] ?? 0),
                    'rejected',
                    (int) ($cancelBooking['id'] ?? 0)
                );
            }
        }
    } elseif ($action === 'reject_booking') {
        $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
        if ($bookingId) {
            $bookingForRejectStmt = $pdo->prepare(
                "SELECT b.id, b.user_id, b.event_date, b.event_time, b.total_price, b.payment_amount, b.payment_proof_path, b.journal_number, h.name AS hall_name
                 FROM bookings b
                 INNER JOIN halls h ON h.id = b.hall_id
                 WHERE b.id = ?"
            );
            $bookingForRejectStmt->execute([$bookingId]);
            $rejectBooking = $bookingForRejectStmt->fetch() ?: null;

            $stmt = $pdo->prepare("UPDATE bookings SET status = 'rejected', updated_at = NOW() WHERE id = ? AND REPLACE(LOWER(TRIM(status)), ' ', '_') IN ('pending_admin_approval', 'pending_admin_review', 'pending', 'pending_confirmation', 'awaiting_approval')");
            $stmt->execute([$bookingId]);

            if ($stmt->rowCount() > 0 && $rejectBooking) {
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
                    ':user_id' => (int) ($rejectBooking['user_id'] ?? 0),
                    ':booking_id' => (int) ($rejectBooking['id'] ?? 0),
                    ':hall_name' => (string) ($rejectBooking['hall_name'] ?? 'Unknown Hall'),
                    ':booking_date' => (string) ($rejectBooking['event_date'] ?? ''),
                    ':booking_time' => (string) ($rejectBooking['event_time'] ?? ''),
                    ':payment_status' => ((float) ($rejectBooking['total_price'] ?? 0) <= 0)
                        ? 'No Payment Required'
                        : (((float) ($rejectBooking['payment_amount'] ?? 0) > 0 || !empty($rejectBooking['payment_proof_path']) || !empty($rejectBooking['journal_number'])) ? 'Payment Approved' : 'PENDING PAYMENT'),
                    ':booking_status' => 'rejected',
                ]);

                if ((float) ($rejectBooking['total_price'] ?? 0) <= 0) {
                    $paymentDeleteStmt = $pdo->prepare('DELETE FROM payments WHERE booking_id = :booking_id');
                    $paymentDeleteStmt->execute([':booking_id' => (int) ($rejectBooking['id'] ?? 0)]);
                } else {
                    $paymentMethod = ((float) ($rejectBooking['payment_amount'] ?? 0) > 0
                        || !empty($rejectBooking['payment_proof_path'])
                        || !empty($rejectBooking['journal_number'])) ? 'Online' : 'Cash';
                    $paymentUpsertStmt = $pdo->prepare(
                        "INSERT INTO payments (booking_id, user_id, amount, payment_amount, journal_number, payment_proof_path, method, payment_status, booking_status)
                         VALUES (:booking_id, :user_id, :amount, :payment_amount, :journal_number, :payment_proof_path, :method, :payment_status, :booking_status)
                         ON DUPLICATE KEY UPDATE
                            amount = VALUES(amount),
                            payment_amount = VALUES(payment_amount),
                            journal_number = VALUES(journal_number),
                            payment_proof_path = VALUES(payment_proof_path),
                            method = VALUES(method),
                            payment_status = VALUES(payment_status),
                            booking_status = VALUES(booking_status)"
                    );
                    $paymentUpsertStmt->execute([
                        ':booking_id' => (int) ($rejectBooking['id'] ?? 0),
                        ':user_id' => (int) ($rejectBooking['user_id'] ?? 0),
                        ':amount' => (float) (($rejectBooking['payment_amount'] ?? 0) > 0 ? $rejectBooking['payment_amount'] : ($rejectBooking['total_price'] ?? 0)),
                        ':payment_amount' => ((float) ($rejectBooking['payment_amount'] ?? 0) > 0) ? (float) $rejectBooking['payment_amount'] : null,
                        ':journal_number' => !empty($rejectBooking['journal_number']) ? (string) $rejectBooking['journal_number'] : null,
                        ':payment_proof_path' => !empty($rejectBooking['payment_proof_path']) ? (string) $rejectBooking['payment_proof_path'] : null,
                        ':method' => $paymentMethod,
                        ':payment_status' => (((float) ($rejectBooking['payment_amount'] ?? 0) > 0 || !empty($rejectBooking['payment_proof_path']) || !empty($rejectBooking['journal_number'])) ? 'Payment Approved' : 'PENDING PAYMENT'),
                        ':booking_status' => 'rejected',
                    ]);
                }

                create_notification(
                    $pdo,
                    (int) ($rejectBooking['user_id'] ?? 0),
                    null,
                    'Booking Rejected',
                    'Your booking was rejected by Admin.',
                    'my-bookings.php?highlight_booking=' . (int) ($rejectBooking['id'] ?? 0),
                    'rejected',
                    (int) ($rejectBooking['id'] ?? 0)
                );

                create_role_notifications(
                    $pdo,
                    ['dashboard'],
                    'Booking Rejected',
                    'Admin rejected booking #' . (int) ($rejectBooking['id'] ?? 0) . ' for ' . (string) ($rejectBooking['hall_name'] ?? 'a hall') . '.',
                    'dashboard-index.php?highlight_booking=' . (int) ($rejectBooking['id'] ?? 0),
                    'rejected',
                    (int) ($rejectBooking['id'] ?? 0)
                );
            }
        }
    }

    $redirectTo = 'index.php';
    if (!empty($_POST['return_to']) && is_string($_POST['return_to'])) {
        $returnTo = trim($_POST['return_to']);
        if (preg_match('/^[a-zA-Z0-9_\-\.\/\?=&]+$/', $returnTo) && strpos($returnTo, '..') === false) {
            $redirectTo = $returnTo;
        }
    }

    $redirectParams = [];
    if (!empty($bookingAction)) {
        $redirectParams['booking_action'] = $bookingAction;
    }
    if (!empty($highlightBookingId)) {
        $redirectParams['highlight_booking'] = (int) $highlightBookingId;
    }
    if (!empty($redirectParams)) {
        $redirectTo .= (strpos($redirectTo, '?') === false ? '?' : '&') . http_build_query($redirectParams);
    }

    header('Location: ' . $redirectTo);
    exit;
}

$adminStats = [
    'registered_users' => 0,
    'bookings_made' => 0,
    'cancelled_bookings' => 0,
    'pending_bookings' => 0,
];
$adminHalls    = [];
$adminBookings = [];
$guardNotifications = [];

$hallTypes = [
    [
        'key' => 'mph',
        'name' => 'MPH',
        'tag' => 'Flagship Venue',
        'image' => 'https://images.unsplash.com/photo-1540575467063-178a50c2df87?auto=format&fit=crop&w=900&q=80',
        'meta' => 'Capacity: 3000-5000 people',
        'rate' => 'Nu 50,000 per day',
    ],
    [
        'key' => 'auditorium',
        'name' => 'Auditorium',
        'tag' => 'Formal Programs',
        'image' => 'https://images.unsplash.com/photo-1511578314322-379afb476865?auto=format&fit=crop&w=900&q=80',
        'meta' => 'Ideal for talks, forums, and award ceremonies',
        'rate' => 'Professional stage, projection, and seating setup',
    ],
    [
        'key' => 'it-labs',
        'name' => 'IT Lab',
        'tag' => 'Hands-On Learning',
        'image' => 'https://images.unsplash.com/photo-1517430816045-df4b7de11d1d?auto=format&fit=crop&w=900&q=80',
        'meta' => 'Configured for practical sessions and digital workshops',
        'rate' => 'Computer-enabled environment for lab-based training',
    ],
    [
        'key' => 'class-rooms',
        'name' => 'Class Room',
        'tag' => 'Academic Sessions',
        'image' => 'https://images.unsplash.com/photo-1509062522246-3755977927d7?auto=format&fit=crop&w=900&q=80',
        'meta' => 'Suitable for lectures, tutorials, and group sessions',
        'rate' => 'Comfortable setup for day-long learning activities',
    ],
    [
        'key' => 'others',
        'name' => 'Other Hall',
        'tag' => 'Custom Venue',
        'image' => 'https://images.unsplash.com/photo-1515169067868-5387ec356754?auto=format&fit=crop&w=900&q=80',
        'meta' => 'Flexible spaces for special events and unique requirements',
        'rate' => 'Custom setup based on venue arrangement and event needs',
    ],
];

$typePatterns = [
    'mph'         => ['mph', 'multi purpose', 'multi-purpose'],
    'auditorium'  => ['auditorium'],
    'it-labs'     => ['it lab', 'computer lab', 'ict lab'],
    'class-rooms' => ['class room', 'classroom', 'lecture room'],
    'others'      => ['hall', 'venue'],
];

$availableByType        = [];
$userBookingStatusByHall = [];

if (!$isAdminHome && !$isGuardHome) {
    $typeKeyColumnExists = (bool) $pdo->query("SHOW COLUMNS FROM halls LIKE 'type_key'")->fetch();
    $availableTypeSelect = $typeKeyColumnExists
        ? "SELECT id, name, location, price, type_key FROM halls WHERE status = 'available' ORDER BY name ASC"
        : "SELECT id, name, location, price, NULL AS type_key FROM halls WHERE status = 'available' ORDER BY name ASC";
    $availableTypeHalls = $pdo->query($availableTypeSelect)->fetchAll();

    foreach ($hallTypes as $type) {
        $typeKey  = (string) $type['key'];
        $availableByType[$typeKey] = null;
        $patterns = $typePatterns[$typeKey] ?? [];

        foreach ($availableTypeHalls as $hallRow) {
            $dbTypeKey = strtolower(trim((string) ($hallRow['type_key'] ?? '')));
            if ($dbTypeKey !== '' && $dbTypeKey === $typeKey) {
                $availableByType[$typeKey] = $hallRow;
                break;
            }
            $hallName = strtolower((string) ($hallRow['name'] ?? ''));
            foreach ($patterns as $pattern) {
                if (str_contains($hallName, $pattern)) {
                    $availableByType[$typeKey] = $hallRow;
                    break 2;
                }
            }
        }
    }

    if (is_logged_in()) {
        $userBookingStmt = $pdo->prepare(
            "SELECT hall_id, status FROM bookings WHERE user_id = :user_id ORDER BY created_at DESC, id DESC"
        );
        $userBookingStmt->execute([':user_id' => current_user_id()]);
        foreach ($userBookingStmt->fetchAll() as $ub) {
            $hid = (int) ($ub['hall_id'] ?? 0);
            if ($hid > 0 && !isset($userBookingStatusByHall[$hid])) {
                $userBookingStatusByHall[$hid] = strtolower((string) ($ub['status'] ?? ''));
            }
        }
    }
}

if ($isGuardHome) {
        $guardNotificationsStmt = $pdo->query(
            "SELECT b.id, b.event_date, COALESCE(b.end_date, b.event_date) AS end_date, b.event_time, b.status, b.updated_at, b.created_at,
                                u.name AS user_name, u.email AS user_email,
                                h.name AS hall_name, h.location AS hall_location
                 FROM bookings b
                 JOIN users u ON u.id = b.user_id
                 JOIN halls h ON h.id = b.hall_id
                 WHERE b.status IN ('approved', 'confirmed', 'cancelled', 'canceled')
               AND COALESCE(b.end_date, b.event_date) >= CURDATE()
                 ORDER BY b.created_at DESC, b.id DESC"
        );
        $guardNotifications = $guardNotificationsStmt->fetchAll();
}

if ($isAdminHome) {
    $adminStatsStmt = $pdo->query(
        "SELECT
            (SELECT COUNT(*) FROM users) AS registered_users,
            (SELECT COUNT(*) FROM bookings) AS bookings_made,
            (SELECT COUNT(*) FROM bookings WHERE status IN ('cancelled', 'canceled')) AS cancelled_bookings,
            (SELECT COUNT(*) FROM bookings WHERE status = 'pending') AS pending_bookings"
    );
    $row = $adminStatsStmt->fetch();
    if ($row) {
        $adminStats = [
            'registered_users'   => (int) ($row['registered_users'] ?? 0),
            'bookings_made'      => (int) ($row['bookings_made'] ?? 0),
            'cancelled_bookings' => (int) ($row['cancelled_bookings'] ?? 0),
            'pending_bookings'   => (int) ($row['pending_bookings'] ?? 0),
        ];
    }

    $adminHalls = $pdo->query(
        "SELECT id, name, location, capacity, status FROM halls ORDER BY name"
    )->fetchAll();

    $adminBookings = $pdo->query(
        "SELECT b.id, b.event_date, COALESCE(b.end_date, b.event_date) AS end_date, b.event_time, b.status, b.total_price, b.journal_number,
                u.name AS user_name, h.name AS hall_name
         FROM bookings b
         JOIN users u ON b.user_id = u.id
         JOIN halls  h ON b.hall_id  = h.id
         ORDER BY b.created_at DESC, b.id DESC"
    )->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
        integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
        crossorigin="anonymous"
    >
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >
    <link rel="stylesheet" href="admin-ui.css">
    <style>
        html {
            font-size: 90%;
        }

        :root {
            --rim-green: #58b947;
            --rim-green-dark: #3f9633;
        }

        body {
            margin: 0;
            font-family: "Times New Roman", Times, serif;
            background: #f3f4f6;
            color: #111827;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        body.is-loading {
            overflow: hidden;
        }

        .loading-screen {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            background:
                radial-gradient(circle at center, rgba(19, 24, 54, 0.18), transparent 42%),
                #05071a;
            color: #f4f1e8;
            transition: opacity 0.35s ease, visibility 0.35s ease;
        }

        .loading-screen.is-hidden {
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
        }

        .loading-card {
            width: min(100%, 560px);
            padding: 2rem 1.5rem;
            text-align: center;
        }

        .loading-brand {
            display: inline-flex;
            align-items: center;
            gap: 0.9rem;
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(1.9rem, 4vw, 3.15rem);
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: #fbf7ef;
            text-shadow: 0 0 18px rgba(255, 255, 255, 0.06);
        }

        .loading-mark {
            width: 42px;
            height: 34px;
            background: url('images/logo.png') center/contain no-repeat;
            filter: drop-shadow(0 0 10px rgba(255, 255, 255, 0.12));
            flex: 0 0 auto;
        }

        .loading-bar {
            width: min(100%, 340px);
            height: 6px;
            margin: 1.8rem auto 1.7rem;
            border-radius: 999px;
            background: #25334f;
            overflow: hidden;
            position: relative;
        }

        .loading-bar::before {
            content: '';
            position: absolute;
            inset: 0;
            width: 55%;
            background: linear-gradient(90deg, #d39a2d, #efc15f, #d39a2d);
            border-radius: inherit;
            animation: loading-sweep 1.3s ease-in-out infinite;
        }

        .loading-text {
            margin: 0;
            font-family: "Times New Roman", Times, serif;
            font-size: 1.05rem;
            color: rgba(228, 232, 246, 0.58);
        }

        .loading-text strong {
            color: #f8f6f1;
            font-weight: 400;
        }

        .loading-subtext {
            margin: 0.6rem 0 0;
            font-family: "Times New Roman", Times, serif;
            font-size: 0.9rem;
            color: rgba(228, 232, 246, 0.4);
            min-height: 1.1em;
        }

        @keyframes loading-sweep {
            0% { transform: translateX(-38%); }
            50% { transform: translateX(55%); }
            100% { transform: translateX(-38%); }
        }

        a {
            text-decoration: none;
        }

        .rim-navbar {
            background: rgba(0, 0, 0, 0.55);
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
        }

        .rim-logo-mark {
            width: 34px;
            height: 22px;
            display: inline-block;
            background-image: url('images/logo.png');
            background-size: contain;
            background-position: center;
            background-repeat: no-repeat;
        }

        .rim-navbar .rim-logo-mark {
            width: 44px;
            height: 28px;
        }

        .rim-brand-text {
            font-size: 0.8rem;
            letter-spacing: 0.09em;
            text-transform: uppercase;
            line-height: 1;
        }

        .rim-navbar .navbar-brand,
        .rim-navbar .nav-link {
            color: #fff;
            font-weight: normal;
        }

        .rim-navbar .nav-link.active,
        .rim-navbar .nav-link:hover,
        .rim-navbar .nav-link:focus {
            color: var(--rim-green);
        }

        .rim-btn-book {
            background: var(--rim-green);
            border: 0;
            color: #fff;
            min-width: 112px;
            border-radius: 6px;
            padding: 0.55rem 1.3rem;
        }

        .rim-btn-book:hover,
        .rim-btn-book:focus {
            background: var(--rim-green-dark);
            color: #fff;
        }

        main {
            flex: 1;
        }

        .admin-wrap {
            padding-top: 4.7rem;
        }

        .guard-wrap {
            padding-top: 6.6rem;
            padding-bottom: 2.4rem;
            background: linear-gradient(180deg, #f8fafc 0%, #f3f4f6 100%);
            min-height: calc(100vh - 190px);
        }

        .guard-head {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 0.8rem;
            margin-bottom: 1rem;
        }

        .guard-head h2 {
            margin: 0;
            font-size: 1.35rem;
        }

        .guard-summary {
            margin: 0;
            color: #475569;
            font-size: 0.92rem;
        }

        .guard-list {
            display: grid;
            gap: 0.9rem;
        }

        .guard-note {
            background: #fff;
            border: 1px solid #dbe1e8;
            border-radius: 12px;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.06);
            padding: 0.95rem;
        }

        .guard-note-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 0.6rem;
            margin-bottom: 0.55rem;
        }

        .guard-note-title {
            margin: 0;
            color: #111827;
            font-size: 1rem;
        }

        .guard-chip {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            padding: 0.2rem 0.6rem;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border: 1px solid transparent;
        }

        .guard-chip.approved {
            background: #dcfce7;
            color: #166534;
            border-color: #86efac;
        }

        .guard-chip.cancelled {
            background: #fee2e2;
            color: #991b1b;
            border-color: #fecaca;
        }

        .guard-meta {
            margin: 0;
            color: #334155;
            font-size: 0.88rem;
        }

        .guard-meta strong {
            color: #0f172a;
        }

        .guard-empty {
            background: #ffffff;
            border: 1px dashed #cbd5e1;
            border-radius: 12px;
            padding: 1rem;
            color: #334155;
        }

        .admin-overview {
            background: #f8fafc;
            border-bottom: 1px solid #e5e7eb;
            padding: 2.25rem 0 1.5rem;
        }

        .admin-stat-card {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-left: 4px solid #58b947;
            border-radius: 12px;
            padding: 1rem;
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06);
            height: 100%;
        }

        .admin-stat-label {
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            font-size: 0.72rem;
            margin-bottom: 0.3rem;
        }

        .admin-stat-value {
            font-size: clamp(1.5rem, 2.4vw, 2.1rem);
            line-height: 1.1;
            color: #111827;
            margin: 0;
        }

        .admin-section-title {
            font-size: 1rem;
            font-weight: 600;
            color: #374151;
            border-bottom: 2px solid #e5e7eb;
            padding-bottom: 0.5rem;
            margin-bottom: 1rem;
        }

        .admin-table {
            background: #fff;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.07);
            font-size: 0.875rem;
        }

        .admin-table table {
            margin: 0;
        }

        .admin-table thead th {
            background: #f1f5f9;
            color: #374151;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            border-bottom: 1px solid #e5e7eb;
            padding: 0.6rem 0.8rem;
            white-space: nowrap;
        }

        .admin-table td {
            padding: 0.55rem 0.8rem;
            vertical-align: middle;
            border-bottom: 1px solid #f1f5f9;
            color: #111827;
        }

        .admin-table tr:last-child td {
            border-bottom: none;
        }

        .badge-available   { background: #dcfce7; color: #15803d; }
        .badge-unavailable { background: #fee2e2; color: #b91c1c; }
        .badge-pending     { background: #fef9c3; color: #92400e; }
        .badge-approved    { background: #dcfce7; color: #15803d; }
        .badge-rejected    { background: #fce7f3; color: #9d174d; }
        .badge-cancelled   { background: #f3f4f6; color: #6b7280; }

        .status-badge {
            display: inline-block;
            padding: 0.18rem 0.6rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 600;
            text-transform: capitalize;
        }

        .btn-admin-sm {
            padding: 0.22rem 0.7rem;
            font-size: 0.78rem;
            border-radius: 6px;
            border: 0;
            cursor: pointer;
            white-space: nowrap;
        }

        .btn-toggle-available   { background: #fee2e2; color: #b91c1c; }
        .btn-toggle-unavailable { background: #dcfce7; color: #15803d; }
        .btn-toggle-available:hover   { background: #fca5a5; }
        .btn-toggle-unavailable:hover { background: #86efac; }

        .btn-confirm { background: #dcfce7; color: #15803d; }
        .btn-confirm:hover { background: #86efac; }
        .btn-cancel-b { background: #fee2e2; color: #b91c1c; }
        .btn-cancel-b:hover { background: #fca5a5; }

        /* ── Home hero ─────────────────────────────────────── */
        .index-hero {
            height: 100vh;
            min-height: 560px;
            background-image: url('images/hero.jpg');
            background-size: cover;
            background-position: center top;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
        }

        .index-hero::before {
            content: "";
            position: absolute;
            inset: 0;
            background: rgba(0, 0, 0, 0.55);
        }

        .index-hero-inner {
            position: relative;
            z-index: 2;
            text-align: center;
            padding: 0 1rem;
        }

        .index-kicker {
            text-transform: uppercase;
            letter-spacing: 0.3rem;
            font-size: 0.85rem;
            margin-bottom: 1rem;
            opacity: 0.9;
            animation: heroTextFadeUp 0.65s ease both;
        }

        .index-title {
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(2rem, 6vw, 4.8rem);
            line-height: 1.05;
            text-transform: uppercase;
            margin-bottom: 2rem;
            font-weight: 700;
            animation: heroTextFadeUp 0.75s ease 0.12s both;
        }

        .index-hero-btn {
            display: inline-block;
            border: 2px solid #fff;
            color: #fff;
            background: transparent;
            padding: 0.7rem 2.2rem;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            font-size: 0.88rem;
            border-radius: 2px;
            animation: heroTextFadeUp 0.75s ease 0.24s both;
            transition: background-color 0.25s ease, color 0.25s ease, transform 0.25s ease;
        }

        .index-hero-btn:hover,
        .index-hero-btn:focus {
            background: #fff;
            color: #111;
            transform: translateY(-2px);
        }

        @keyframes heroTextFadeUp {
            from {
                opacity: 0;
                transform: translateY(22px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .index-kicker,
            .index-title,
            .index-hero-btn {
                animation: none;
            }
        }

        /* ── Availability search bar ─────────────────────── */
        .avail-wrap {
            display: flex;
            justify-content: center;
            margin-top: -3rem;
            position: relative;
            z-index: 10;
            padding: 0 1rem;
        }

        .avail-bar {
            background: #1a1f2e;
            padding: 1.8rem 2rem;
            border-radius: 4px;
            width: 100%;
            max-width: 780px;
        }

        .avail-label {
            display: block;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            font-size: 0.68rem;
            color: #9ca3af;
            margin-bottom: 0.5rem;
        }

        .avail-input {
            background: #1a1f2e;
            border: 1px solid #374151;
            border-radius: 3px;
            color: #fff;
            padding: 0.8rem 1rem;
            width: 100%;
            font-size: 1.1rem;
            outline: none;
            height: 3.5rem;
        }

        .avail-input:focus {
            border-color: var(--rim-green);
            box-shadow: none;
            background: #1a1f2e;
            color: #fff;
        }

        .avail-input::-webkit-calendar-picker-indicator {
            filter: invert(1);
            opacity: 0.7;
            cursor: pointer;
        }

        .avail-input::placeholder { color: #6b7280; }

        .avail-btn {
            background: #c8922a;
            border: 0;
            color: #fff;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            font-size: 0.85rem;
            padding: 0.8rem 1.2rem;
            border-radius: 3px;
            height: 3.5rem;
            width: 100%;
            white-space: normal;
            line-height: 1.3;
        }

        .avail-btn:hover,
        .avail-btn:focus { background: #a97620; color: #fff; }

        /* ── Why Choose section ──────────────────────────── */
        .why-section {
            padding: 4.5rem 0 3rem;
            background: #f8f9fa;
        }

        .why-section h2 {
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(1.4rem, 2.5vw, 2rem);
            margin-bottom: 2.5rem;
            color: #1a1a2e;
        }

        .why-card {
            background: #fff;
            border-radius: 10px;
            padding: 2rem 1.5rem;
            text-align: center;
            box-shadow: 0 2px 12px rgba(0,0,0,.07);
            opacity: 0;
            transform: translateY(18px);
            animation: whyCardFadeUp 0.55s ease forwards;
            transition: transform 0.22s ease, box-shadow 0.22s ease;
            height: 100%;
        }

        .why-section .col-sm-6:nth-child(2) .why-card { animation-delay: 0.08s; }
        .why-section .col-sm-6:nth-child(3) .why-card { animation-delay: 0.16s; }
        .why-section .col-sm-6:nth-child(4) .why-card { animation-delay: 0.24s; }

        .why-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 14px 30px rgba(0,0,0,.12);
        }

        .why-icon {
            font-size: 2.2rem;
            color: var(--rim-green);
            margin-bottom: 1rem;
            transition: transform 0.22s ease, color 0.22s ease;
        }

        .why-card:hover .why-icon {
            transform: translateY(-3px) scale(1.08);
            color: var(--rim-green-dark);
        }

        .why-card h5 { font-size: 1rem; font-weight: 700; margin-bottom: 0.5rem; color: #111; }

        .why-card p { font-size: 0.88rem; color: #6b7280; margin: 0; }

        @keyframes whyCardFadeUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .why-card {
                opacity: 1;
                transform: none;
                animation: none;
                transition: none;
            }
        }

        /* ── Our Halls section ──────────────────────────── */
        .our-halls-section {
            background: #0a0a0a;
            padding: 2.35rem 1.5rem;
        }

        .our-halls-wrap {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0;
            align-items: stretch;
            background: #1a1a1a;
            border-radius: 4px;
            overflow: hidden;
            max-width: 1100px;
            margin: 0 auto;
        }

        .our-halls-content {
            background: #2b2d32;
            color: #fff;
            padding: 2.5rem 2.25rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
            opacity: 0;
            transform: translateX(-34px);
            animation: hallsContentFromLeft 0.7s ease forwards;
        }

        .our-halls-title {
            font-size: clamp(1.25rem, 2.2vw, 1.95rem);
            margin-bottom: 0.2rem;
            font-weight: 700;
        }

        .our-halls-subtitle {
            font-size: 0.74rem;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: #ffffff;
            margin-bottom: 1.3rem;
        }

        .our-halls-icons {
            display: flex;
            gap: 0.75rem;
            margin-bottom: 1.4rem;
            flex-wrap: wrap;
        }

        .our-halls-icon {
            width: 2.55rem;
            height: 2.55rem;
            border: 1px solid rgba(255, 255, 255, 0.16);
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            background: transparent;
        }

        .our-halls-icon i {
            font-size: 1rem;
            line-height: 1;
        }

        .our-halls-text {
            font-size: 0.86rem;
            line-height: 1.7;
            color: #f1f5f9;
            margin-bottom: 1.35rem;
            max-width: 34rem;
        }

        .our-halls-link {
            display: inline-block;
            color: #cdb189;
            text-transform: uppercase;
            font-size: 0.78rem;
            letter-spacing: 0.08em;
            font-weight: 600;
            transition: color 0.25s ease, transform 0.25s ease;
        }

        .our-halls-link:hover {
            color: #fff;
            transform: translateY(-2px);
        }

        .our-halls-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            min-height: 350px;
            opacity: 0;
            transform: translateX(34px);
            animation: hallsImageFromRight 0.7s ease 0.1s forwards;
        }

        @keyframes hallsContentFromLeft {
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @keyframes hallsImageFromRight {
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .our-halls-content,
            .our-halls-image {
                opacity: 1;
                transform: none;
                animation: none;
            }
        }

        @media (max-width: 768px) {
            .our-halls-wrap { grid-template-columns: 1fr; }
            .our-halls-content { padding: 1.7rem; }
            .our-halls-image { min-height: 250px; }
            .our-halls-section { padding: 1.15rem; }
        }

        /* ── How It Works section ────────────────────────── */
        .how-section { padding: 4rem 0; background: #fff; }

        .how-section h2 {
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(1.4rem, 2.5vw, 2rem);
            margin-bottom: 2.5rem;
            color: #1a1a2e;
        }

        .step-num {
            width: 48px;
            height: 48px;
            background: var(--rim-green);
            color: #fff;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            font-weight: 700;
            margin: 0 auto 1rem;
            transition: transform 0.22s ease, box-shadow 0.22s ease;
        }

        .step-title  { font-weight: 700; font-size: 0.95rem; margin-bottom: 0.4rem; color: #111; }
        .step-desc   { font-size: 0.85rem; color: #6b7280; margin: 0; }

        .how-section .col-6 {
            opacity: 0;
            transform: translateY(18px);
            animation: howStepFadeUp 0.55s ease forwards;
            transition: transform 0.22s ease;
        }

        .how-section .col-6:nth-child(2) { animation-delay: 0.06s; }
        .how-section .col-6:nth-child(3) { animation-delay: 0.12s; }
        .how-section .col-6:nth-child(4) { animation-delay: 0.18s; }
        .how-section .col-6:nth-child(5) { animation-delay: 0.24s; }
        .how-section .col-6:nth-child(6) { animation-delay: 0.30s; }

        .how-section .col-6:hover {
            transform: translateY(-5px);
        }

        .how-section .col-6:hover .step-num {
            transform: scale(1.08);
            box-shadow: 0 10px 22px rgba(88, 185, 71, 0.28);
        }

        @keyframes howStepFadeUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .how-section .col-6 {
                opacity: 1;
                transform: none;
                animation: none;
                transition: none;
            }
        }

        /* ── CTA banner ──────────────────────────────────── */
        .cta-section { background: var(--rim-green); padding: 3.5rem 0; text-align: center; color: #fff; }

        .cta-section h2 {
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(1.4rem, 3vw, 2.2rem);
            margin-bottom: 0.75rem;
        }

        .cta-section p { margin-bottom: 1.8rem; opacity: 0.9; }

        .cta-btn {
            background: #fff;
            color: #111;
            border: 0;
            padding: 0.7rem 2.2rem;
            border-radius: 4px;
            font-size: 0.95rem;
            display: inline-block;
        }

        .cta-btn:hover,
        .cta-btn:focus { background: #f0f0f0; color: #111; }

        /* ── Footer ────────────────────────────────────────── */
        .footer {
            background: #2b2d32;
            color: #fff;
            padding: 2.2rem 0;
            font-size: 0.93rem;
        }

        .footer h4 {
            color: #ff7a1a;
            margin-bottom: 0.75rem;
        }

        .footer a {
            color: #fff;
            text-decoration: underline;
        }

        .footer p {
            margin-bottom: 0.45rem;
        }

        .follow-label {
            margin-top: 0.8rem;
            margin-bottom: 0.45rem;
        }

        .footer a.social {
            width: 38px;
            height: 38px;
            background: #ffffff;
            color: #000000;
            border: 1px solid #000000;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-right: 6px;
            font-size: 1.25rem;
        }

        .footer a.social:hover,
        .footer a.social:focus {
            color: #ffffff;
            background: #000000;
            border-color: #000000;
        }

        .footer a.social.social-facebook:hover,
        .footer a.social.social-facebook:focus,
        .footer a.social.social-facebook:active {
            background: #1877f2;
            border-color: #1877f2;
            color: #ffffff;
        }

        .footer a.social.social-pinterest:hover,
        .footer a.social.social-pinterest:focus,
        .footer a.social.social-pinterest:active {
            background: #e60023;
            border-color: #e60023;
            color: #ffffff;
        }

        .footer a.social.social-twitter:hover,
        .footer a.social.social-twitter:focus,
        .footer a.social.social-twitter:active {
            background: #1da1f2;
            border-color: #1da1f2;
            color: #ffffff;
        }

        .footer a.social.social-google:hover,
        .footer a.social.social-google:focus,
        .footer a.social.social-google:active {
            background: #4285f4;
            border-color: #4285f4;
            color: #ffffff;
        }

    </style>
    <link rel="stylesheet" href="navbar.css">
</head>
<body<?php echo isset($isAdminHome) && $isAdminHome ? ' class="hero-under-nav"' : ''; ?>>
    <?php require __DIR__ . '/loading-screen.php'; ?>

    <?php $activePage = 'home'; ?>

    <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
                <span class="rim-logo-mark"></span>
                <span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span>
            </a>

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
                <?php if ($isAdminHome): ?>
                    <?php require __DIR__ . '/admin-navbar-links.php'; ?>
                <?php else: ?>
                    <?php require __DIR__ . '/public-navbar-links.php'; ?>
                <?php endif; ?>
            </div>
        </div>
    </nav>
    <main>
        <?php if ($isAdminHome): ?>
        <div class="admin-wrap">
            <!-- Admin full-width hero (matches public homepage) placed outside the content container so it spans full viewport -->
            <header class="index-hero admin-hero" id="admin-hero">
                <div class="index-hero-inner">
                    <p class="index-kicker">RIM EVENT BOOKING</p>
                    <h1 class="index-title">RIM HALL EVENTS &amp; RESERVATIONS</h1>
                    <a href="halls.php" class="index-hero-btn">Halls &amp; Booking</a>
                </div>
            </header>

            <!-- Why Choose section -->
            <section class="why-section">
                <div class="container text-center">
                    <h2>Why Choose RIM Event Booking?</h2>
                    <div class="row g-4">
                        <div class="col-sm-6 col-lg-3">
                            <div class="why-card">
                                <div class="why-icon"><i class="bi bi-search"></i></div>
                                <h5>Easy Search &amp; Filter</h5>
                                <p>Find the perfect hall by size, date, price, and location in seconds.</p>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="why-card">
                                <div class="why-icon"><i class="bi bi-lightning-fill"></i></div>
                                <h5>Quick Booking</h5>
                                <p>Book your ideal venue in just a few clicks with a simple workflow.</p>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="why-card">
                                <div class="why-icon"><i class="bi bi-shield-check"></i></div>
                                <h5>Secure Payment</h5>
                                <p>Make payments safely with trusted methods and secure checkout.</p>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="why-card">
                                <div class="why-icon"><i class="bi bi-clipboard2-check"></i></div>
                                <h5>Manage Bookings</h5>
                                <p>Track upcoming events, booking status, and updates in one place.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Our Halls section -->
            <section class="our-halls-section">
                <div class="our-halls-wrap">
                    <div class="our-halls-content">
                        <h2 class="our-halls-title">OUR HALLS</h2>
                        <p class="our-halls-subtitle">Professional spaces for learning, events, and conferences</p>
                        <div class="our-halls-icons">
                            <span class="our-halls-icon"><i class="bi bi-display"></i></span>
                            <span class="our-halls-icon"><i class="bi bi-camera"></i></span>
                            <span class="our-halls-icon"><i class="bi bi-person-video3"></i></span>
                            <span class="our-halls-icon"><i class="bi bi-cup-hot"></i></span>
                            <span class="our-halls-icon"><i class="bi bi-camera-reels"></i></span>
                            <span class="our-halls-icon"><i class="bi bi-clock-history"></i></span>
                            <span class="our-halls-icon"><i class="bi bi-wifi"></i></span>
                        </div>
                        <p class="our-halls-text">
                            RIM event halls are designed to support seminars, academic programs, workshops, official meetings, and large institutional events. Each space is managed to provide a professional setting, reliable facilities, and a smooth booking experience for students, staff, and external organizers.
                        </p>
                        <a href="halls.php" class="our-halls-link">Explore Our Halls</a>
                    </div>
                    <img src="images/hero.jpg" alt="RIM Event Halls" class="our-halls-image">
                </div>
            </section>

            <!-- How It Works section -->
            <section class="how-section">
                <div class="container text-center">
                    <h2>How It Works</h2>
                    <div class="row g-4">
                        <div class="col-6 col-md-4 col-lg-2">
                            <div class="step-num">1</div>
                            <p class="step-title">Browse Halls</p>
                            <p class="step-desc">View available halls with details and photos.</p>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2">
                            <div class="step-num">2</div>
                            <p class="step-title">Check Availability</p>
                            <p class="step-desc">Select your event date and confirm hall availability.</p>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2">
                            <div class="step-num">3</div>
                            <p class="step-title">Make Booking</p>
                            <p class="step-desc">Fill in your event information and submit your booking.</p>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2">
                            <div class="step-num">4</div>
                            <p class="step-title">Make Payment</p>
                            <p class="step-desc">Pay securely online to complete your reservation.</p>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2">
                            <div class="step-num">5</div>
                            <p class="step-title">Get Approval</p>
                            <p class="step-desc">Receive confirmation once your request is approved.</p>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2">
                            <div class="step-num">6</div>
                            <p class="step-title">Enjoy Event</p>
                            <p class="step-desc">Host your event at your booked venue with confidence.</p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- CTA Banner -->
            <section class="cta-section">
                <div class="container">
                    <h2>Ready to Book Your Event Hall?</h2>
                    <p>Start browsing available halls and book your perfect venue today.</p>
                    <a href="halls.php" class="cta-btn">Browse Halls</a>
                </div>
            </section>
        </div>
        <?php elseif ($isGuardHome): ?>

        <section class="guard-wrap">
            <div class="container">
                <div class="guard-head">
                    <div>
                        <h2>Guard Notification Desk</h2>
                        <p class="guard-summary">Approved and cancelled bookings are listed here so gate access can be managed on time.</p>
                    </div>
                </div>

                <?php if (empty($guardNotifications)): ?>
                    <div class="guard-empty">No approved or cancelled bookings for upcoming dates.</div>
                <?php else: ?>
                    <div class="guard-list">
                        <?php foreach ($guardNotifications as $note): ?>
                            <?php
                                $statusRaw = strtolower((string) ($note['status'] ?? ''));
                                $isApprovedStatus = in_array($statusRaw, ['approved', 'confirmed'], true);
                                $chipClass = $isApprovedStatus ? 'approved' : 'cancelled';
                                $chipLabel = $isApprovedStatus ? 'Approved' : 'Cancelled';
                                $eventDateText = '-';
                                if (!empty($note['event_date'])) {
                                    $rangeStartDate = date('d M Y', strtotime((string) $note['event_date']));
                                    $rangeEndDate = date('d M Y', strtotime((string) ($note['end_date'] ?? $note['event_date'])));
                                    $eventDateText = $rangeStartDate === $rangeEndDate ? $rangeStartDate : ($rangeStartDate . ' to ' . $rangeEndDate);
                                }
                                $eventTimeText = '-';
                                if (!empty($note['event_time'])) {
                                    $eventTimeText = date('g:i A', strtotime((string) $note['event_time']));
                                }
                                $notificationWhenRaw = (string) ($note['updated_at'] ?? $note['created_at'] ?? '');
                                $notificationWhenText = $notificationWhenRaw !== ''
                                    ? date('d M Y, g:i A', strtotime($notificationWhenRaw))
                                    : '-';
                            ?>
                            <article class="guard-note">
                                <div class="guard-note-row">
                                    <h3 class="guard-note-title"><?php echo htmlspecialchars((string) ($note['hall_name'] ?? 'Hall'), ENT_QUOTES, 'UTF-8'); ?></h3>
                                    <span class="guard-chip <?php echo $chipClass; ?>"><?php echo $chipLabel; ?></span>
                                </div>
                                <p class="guard-meta mb-1"><strong>Booked By:</strong> <?php echo htmlspecialchars((string) ($note['user_name'] ?? 'Unknown User'), ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars((string) ($note['user_email'] ?? 'No email'), ENT_QUOTES, 'UTF-8'); ?>)</p>
                                <p class="guard-meta mb-1"><strong>Event Date:</strong> <?php echo htmlspecialchars($eventDateText, ENT_QUOTES, 'UTF-8'); ?> | <strong>Event Time:</strong> <?php echo htmlspecialchars($eventTimeText, ENT_QUOTES, 'UTF-8'); ?></p>
                                <p class="guard-meta mb-1"><strong>Location:</strong> <?php echo htmlspecialchars((string) ($note['hall_location'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></p>
                                <p class="guard-meta mb-0"><strong>Notification Time:</strong> <?php echo htmlspecialchars($notificationWhenText, ENT_QUOTES, 'UTF-8'); ?> | <strong>Booking ID:</strong> #<?php echo (int) ($note['id'] ?? 0); ?></p>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <?php else: ?>

        <header class="index-hero" id="home">
            <div class="index-hero-inner">
                <p class="index-kicker">RIM Event Booking</p>
                <h1 class="index-title">RIM Hall Events &amp;<br>Reservations</h1>
                <a href="halls.php" class="index-hero-btn">Halls &amp; Booking</a>
            </div>
        </header>

        <div class="avail-wrap">
            <div class="avail-bar">
                <form action="halls.php" method="GET" class="row g-3 align-items-end">
                    <div class="col-12 col-sm-10">
                        <label class="avail-label" for="event_date">Event Date</label>
                        <input class="avail-input" type="date" id="event_date" name="event_date" placeholder="dd/mm/yyyy" lang="en-GB" required oninput="this.setAttribute('data-date', this.value ? this.value.split('-').reverse().join('/') : '');">
                        <style>
                        input[type="date"]::-webkit-input-placeholder { color: #6b7280; }
                        input[type="date"]::-moz-placeholder { color: #6b7280; }
                        input[type="date"]:-ms-input-placeholder { color: #6b7280; }
                        input[type="date"]::placeholder { color: #6b7280; }
                        input[type="date"][data-date]:not([value=""]):before {
                            content: attr(data-date);
                            color: #111827;
                        }
                        </style>
                        <script>
                        // Show UK date format in placeholder and on selection
                        document.addEventListener('DOMContentLoaded', function() {
                            var dateInput = document.getElementById('event_date');
                            dateInput.addEventListener('input', function() {
                                if (this.value) {
                                    var parts = this.value.split('-');
                                    this.setAttribute('data-date', `${parts[2]}/${parts[1]}/${parts[0]}`);
                                } else {
                                    this.setAttribute('data-date', '');
                                }
                            });

                            // Set placeholder to UK format explicitly
                            dateInput.placeholder = 'dd/mm/yyyy';
                        });
                        </script>
                    </div>
                    <div class="col-12 col-sm-2">
                        <button class="btn avail-btn" type="submit">Check Availability</button>
                    </div>
                        <script>
                            (function () {
                                var loadingScreen = document.getElementById('loadingScreen');
                                var loadingSubtext = document.getElementById('loadingSubtext');

                                function showOfflineState() {
                                    document.body.classList.add('is-loading');
                                    if (loadingSubtext) {
                                        loadingSubtext.textContent = 'Internet connection is unavailable. Retrying...';
                                    }
                                }

                                function hideLoadingScreen() {
                                    if (!loadingScreen) {
                                        return;
                                    }

                                    loadingScreen.classList.add('is-hidden');
                                    document.body.classList.remove('is-loading');
                                }

                                document.body.classList.add('is-loading');

                                if (!navigator.onLine) {
                                    showOfflineState();
                                }

                                window.addEventListener('online', function () {
                                    if (loadingSubtext) {
                                        loadingSubtext.textContent = '';
                                    }
                                });

                                window.addEventListener('offline', showOfflineState);
                                window.addEventListener('load', function () {
                                    if (navigator.onLine) {
                                        hideLoadingScreen();
                                    } else {
                                        showOfflineState();
                                    }
                                });
                            })();
                        </script>
                </form>
            </div>
        </div>

        <!-- Why Choose section -->
        <section class="why-section">
            <div class="container text-center">
                <h2>Why Choose RIM Event Booking?</h2>
                <div class="row g-4">
                    <div class="col-sm-6 col-lg-3">
                        <div class="why-card">
                            <div class="why-icon"><i class="bi bi-search"></i></div>
                            <h5>Easy Search &amp; Filter</h5>
                            <p>Find the perfect hall by size, date, price, and location in seconds.</p>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="why-card">
                            <div class="why-icon"><i class="bi bi-lightning-fill"></i></div>
                            <h5>Quick Booking</h5>
                            <p>Book your ideal venue in just a few clicks with a simple workflow.</p>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="why-card">
                            <div class="why-icon"><i class="bi bi-shield-check"></i></div>
                            <h5>Secure Payment</h5>
                            <p>Make payments safely with trusted methods and secure checkout.</p>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="why-card">
                            <div class="why-icon"><i class="bi bi-clipboard2-check"></i></div>
                            <h5>Manage Bookings</h5>
                            <p>Track upcoming events, booking status, and updates in one place.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Our Halls section -->
        <section class="our-halls-section">
            <div class="our-halls-wrap">
                <div class="our-halls-content">
                    <h2 class="our-halls-title">OUR HALLS</h2>
                    <p class="our-halls-subtitle">Professional spaces for learning, events, and conferences</p>
                    <div class="our-halls-icons">
                        <span class="our-halls-icon"><i class="bi bi-display"></i></span>
                        <span class="our-halls-icon"><i class="bi bi-camera"></i></span>
                        <span class="our-halls-icon"><i class="bi bi-person-video3"></i></span>
                        <span class="our-halls-icon"><i class="bi bi-cup-hot"></i></span>
                        <span class="our-halls-icon"><i class="bi bi-camera-reels"></i></span>
                        <span class="our-halls-icon"><i class="bi bi-clock-history"></i></span>
                        <span class="our-halls-icon"><i class="bi bi-wifi"></i></span>
                    </div>
                    <p class="our-halls-text">
                        RIM event halls are designed to support seminars, academic programs, workshops, official meetings, and large institutional events. Each space is managed to provide a professional setting, reliable facilities, and a smooth booking experience for students, staff, and external organizers.
                    </p>
                    <a href="halls.php" class="our-halls-link">Explore Our Halls</a>
                </div>
                <img src="images/hero.jpg" alt="RIM Event Halls" class="our-halls-image">
            </div>
        </section>

        <!-- How It Works section -->
        <section class="how-section">
            <div class="container text-center">
                <h2>How It Works</h2>
                <div class="row g-4">
                    <div class="col-6 col-md-4 col-lg-2">
                        <div class="step-num">1</div>
                        <p class="step-title">Browse Halls</p>
                        <p class="step-desc">View available halls with details and photos.</p>
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <div class="step-num">2</div>
                        <p class="step-title">Check Availability</p>
                        <p class="step-desc">Select your event date and confirm hall availability.</p>
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <div class="step-num">3</div>
                        <p class="step-title">Make Booking</p>
                        <p class="step-desc">Fill in your event information and submit your booking.</p>
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <div class="step-num">4</div>
                        <p class="step-title">Make Payment</p>
                        <p class="step-desc">Pay securely online to complete your reservation.</p>
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <div class="step-num">5</div>
                        <p class="step-title">Get Approval</p>
                        <p class="step-desc">Receive confirmation once your request is approved.</p>
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <div class="step-num">6</div>
                        <p class="step-title">Enjoy Event</p>
                        <p class="step-desc">Host your event at your booked venue with confidence.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- CTA Banner -->
        <section class="cta-section">
            <div class="container">
                <h2>Ready to Book Your Event Hall?</h2>
                <p>Start browsing available halls and book your perfect venue today.</p>
                <a href="halls.php" class="cta-btn">Browse Halls</a>
            </div>
        </section>

        <?php endif; ?>
    </main>

    <footer id="contact" class="footer">
        <div class="container">
            <div class="row g-4">
                <div class="col-lg-5 col-md-6">
                    <p class="mb-0">
                        RIM Learning Management System for Civil Service Onboarding Program and
                        Competency-Based Professional Development Program
                    </p>
                </div>

                <div class="col-lg-3 col-md-6">
                    <h4>Info</h4>
                    <p class="mb-2"><a href="https://www.rim.edu.bt/?page_id=68" target="_blank" rel="noopener">About Us</a></p>
                    <p class="mb-0"><a href="https://www.rim.edu.bt/" target="_blank" rel="noopener">Support</a></p>
                </div>

                <div class="col-lg-4">
                    <h4>Contact us</h4>
                    <p class="mb-1">Semtokha, Thimphu, Bhutan</p>
                    <p class="mb-1"><i class="bi bi-telephone-fill me-2"></i>Phone : 975 351014</p>
                    <p class="mb-3"><i class="bi bi-envelope-fill me-2"></i>E-mail : <a href="mailto:riminfo@rim.edu.bt">riminfo@rim.edu.bt</a></p>
                    <p class="follow-label">Follow us</p>
                    <a href="https://www.facebook.com/RoyalInstituteofManagement/" class="social social-facebook" target="_blank" rel="noopener"><i class="bi bi-facebook"></i></a>
                    <a href="http://rimlms.rim.edu.bt/www.pinterest.com/riminfo0159" class="social social-pinterest" target="_blank" rel="noopener"><i class="bi bi-pinterest"></i></a>
                    <a href="https://x.com/" class="social social-twitter" target="_blank" rel="noopener"><i class="bi bi-twitter"></i></a>
                    <a href="https://www.google.com/?zx=1772787672430&no_sw_cr=1" class="social social-google" target="_blank" rel="noopener"><i class="bi bi-google"></i></a>
                </div>
            </div>
        </div>
    </footer>

    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
        crossorigin="anonymous"
    ></script>
    <?php require_once __DIR__ . '/chatbot-widget.php'; ?>
</body>
</html>

