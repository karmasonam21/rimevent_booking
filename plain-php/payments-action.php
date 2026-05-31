<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/csrf.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/notifications.php';
require __DIR__ . '/status.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

require_login();

// CSRF validation
$csrf = $_POST['csrf_token'] ?? null;
if (!validate_csrf_token($csrf)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid CSRF token']);
    exit;
}

$action = isset($_POST['action']) ? trim((string) $_POST['action']) : '';

$role = (string) current_user_role();
if ($role !== 'accountant' && !($role === 'guard' && $action === 'program_completed')) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

if ($action === 'program_completed' && $role !== 'guard') {
    http_response_code(403);
    echo json_encode(['error' => 'Only guards can complete programs']);
    exit;
}

$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
$journal = isset($_POST['journal_number']) ? trim((string) $_POST['journal_number']) : null;
$note = isset($_POST['note']) ? trim((string) $_POST['note']) : null;

function booking_paid_amount(array $booking): float
{
    $total = (float) ($booking['total_price'] ?? 0);
    $advance = (float) ($booking['advance_paid_amount'] ?? 0);
    $paid = (float) ($booking['payment_amount'] ?? 0);

    if ($total > 0) {
        return $total;
    }

    return max(0.0, $paid, $advance);
}

if (in_array($action, ['send_balance_due', 'confirm_balance_paid'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Balance payment actions are disabled. Bookings now require full payment upfront.']);
    exit;
}

if ($journal !== null && $journal !== '' && !ctype_digit($journal)) {
    http_response_code(400);
    echo json_encode(['error' => 'Journal number must be digits only']);
    exit;
}

if ($id <= 0 || $action === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Missing parameters']);
    exit;
}

if ($action === 'refund' && ($journal === null || $journal === '')) {
    http_response_code(400);
    echo json_encode(['error' => 'Journal number is required for refunds']);
    exit;
}

if ($action === 'reject_payment' && ($note === null || $note === '')) {
    http_response_code(400);
    echo json_encode(['error' => 'Remarks are required to reject payment']);
    exit;
}

if ($action === 'mark_paid' && ($journal === null || $journal === '')) {
    http_response_code(400);
    echo json_encode(['error' => 'Journal number is required to confirm payment']);
    exit;
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT id, status FROM bookings WHERE id = :id FOR UPDATE');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['error' => 'Booking not found']);
        exit;
    }

    $currentStatus = status_normalize((string) $row['status']);

    if ($action === 'send_balance_due') {
        $bookingUserStmt = $pdo->prepare(
            "SELECT b.user_id, b.event_date, COALESCE(b.end_date, b.event_date) AS end_date, b.event_time,
                    b.total_price, b.advance_paid_amount, b.remaining_balance_amount,
                    COALESCE(NULLIF(b.contact_name, ''), u.name) AS user_name,
                    COALESCE(NULLIF(b.contact_email, ''), u.email) AS user_email,
                    h.name AS hall_name
             FROM bookings b
             JOIN users u ON u.id = b.user_id
             LEFT JOIN halls h ON h.id = b.hall_id
             WHERE b.id = :id"
        );
        $bookingUserStmt->execute([':id' => $id]);
        $bookingUser = $bookingUserStmt->fetch(PDO::FETCH_ASSOC);

        if (!$bookingUser || (float) ($bookingUser['remaining_balance_amount'] ?? 0) <= 0) {
            $pdo->rollBack();
            http_response_code(400);
            echo json_encode(['error' => 'This booking does not have a due balance']);
            exit;
        }

        $recipientEmail = trim((string) ($bookingUser['user_email'] ?? ''));
        $recipientName = trim((string) ($bookingUser['user_name'] ?? '')) ?: 'User';
        if ($recipientEmail === '' || !filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            $pdo->rollBack();
            http_response_code(400);
            echo json_encode(['error' => 'User email is missing or invalid']);
            exit;
        }

        $hallName = (string) ($bookingUser['hall_name'] ?? 'your hall booking');
        $eventDate = (string) ($bookingUser['event_date'] ?? '');
        $endDate = (string) ($bookingUser['end_date'] ?? $eventDate);
        $eventTime = (string) ($bookingUser['event_time'] ?? '');
        $advanceAmount = (float) ($bookingUser['advance_paid_amount'] ?? 0);
        $remainingAmount = (float) ($bookingUser['remaining_balance_amount'] ?? 0);
        $totalAmount = (float) ($bookingUser['total_price'] ?? 0);

        $subject = 'Payment Due - RIM Event Booking';
        $body = "Hello {$recipientName},\n\n"
            . "This is a reminder that your payment is now due for your hall booking.\n\n"
            . "Booking Details:\n"
            . "Hall: {$hallName}\n"
            . "Check In: {$eventDate}\n"
            . "Check Out: {$endDate}\n"
            . "Event Time: {$eventTime}\n"
            . "Total Amount: Nu " . number_format($totalAmount, 2) . "\n"
            . "Advance Paid: Nu " . number_format($advanceAmount, 2) . "\n"
            . "Remaining Balance: Nu " . number_format($remainingAmount, 2) . "\n\n"
            . "Please log in to RIM Event Booking and pay the remaining balance.\n\n"
            . "Regards,\nRIM Event Booking Team";

        $emailSent = false;
        try {
            $emailSent = send_app_email($recipientEmail, $recipientName, $subject, $body);
        } catch (Throwable $e) {
            error_log('Balance reminder email failed for booking #' . (int) $id . ': ' . $e->getMessage());
        }

        $notifyStmt = $pdo->prepare(
            "UPDATE bookings
             SET balance_payment_status = 'Balance Due',
                 balance_due_notified_at = NOW(),
                 updated_at = NOW()
             WHERE id = :id"
        );
        $notifyStmt->execute([':id' => $id]);

        create_notification(
            $pdo,
            (int) ($bookingUser['user_id'] ?? 0),
            null,
            'Your remaining hall balance is due.',
            'Please pay the remaining balance of Nu ' . number_format($remainingAmount, 2) . ' for ' . $hallName . '.',
            'my-bookings.php#booking-' . $id,
            'balance_due',
            $id
        );

        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
        echo json_encode([
            'ok' => true,
            'email_sent' => $emailSent,
            'message' => $emailSent
                ? 'Balance reminder email sent'
                : 'Balance reminder saved. Email delivery is not configured on this server.',
        ]);
        exit;
    }

    if ($action === 'confirm_balance_paid') {
        $bookingStmt = $pdo->prepare(
            "SELECT b.*, u.email AS user_email, u.name AS user_name, h.name AS hall_name,
                    p.payment_status AS payment_row_status, p.amount AS payment_row_amount,
                    p.payment_amount AS payment_row_payment_amount, p.journal_number AS payment_row_journal,
                    p.payment_proof_path AS payment_row_proof, p.method AS payment_row_method
             FROM bookings b
             JOIN users u ON u.id = b.user_id
             LEFT JOIN halls h ON h.id = b.hall_id
             LEFT JOIN payments p ON p.booking_id = b.id
             WHERE b.id = :id"
        );
        $bookingStmt->execute([':id' => $id]);
        $booking = $bookingStmt->fetch(PDO::FETCH_ASSOC);

        if (!$booking) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['error' => 'Booking not found']);
            exit;
        }

        $balanceStatus = strtolower(trim((string) ($booking['balance_payment_status'] ?? '')));
        $paymentRowStatus = strtolower(trim((string) ($booking['payment_row_status'] ?? '')));
        $hasSubmittedBalancePayment = in_array($balanceStatus, ['balance payment submitted', 'pending confirmation', 'awaiting accountant confirmation'], true)
            || in_array($paymentRowStatus, ['balance payment submitted', 'pending confirmation', 'awaiting accountant confirmation'], true)
            || trim((string) ($booking['balance_payment_proof_path'] ?? '')) !== ''
            || trim((string) ($booking['balance_journal_number'] ?? '')) !== '';

        if (!$hasSubmittedBalancePayment) {
            $pdo->rollBack();
            http_response_code(400);
            echo json_encode(['error' => 'No submitted balance payment is waiting for confirmation']);
            exit;
        }

        $remainingAmount = (float) ($booking['remaining_balance_amount'] ?? 0);
        if ($remainingAmount <= 0) {
            $remainingAmount = (float) (($booking['payment_row_amount'] ?? 0) > 0 ? $booking['payment_row_amount'] : ($booking['payment_row_payment_amount'] ?? 0));
        }
        if ($remainingAmount <= 0) {
            $pdo->rollBack();
            http_response_code(400);
            echo json_encode(['error' => 'This booking has no remaining balance']);
            exit;
        }

        $advancePaid = (float) ($booking['advance_paid_amount'] ?? $booking['payment_amount'] ?? 0);
        $totalAmount = (float) ($booking['total_price'] ?? 0);
        $totalPaid = $totalAmount > 0 ? $totalAmount : ($advancePaid + $remainingAmount);
        $receiptNumber = trim((string) ($booking['balance_receipt_number'] ?? ''));
        if ($receiptNumber === '') {
            $receiptNumber = 'RIM-FINAL-' . strtoupper(bin2hex(random_bytes(4)));
        }
        $method = trim((string) ($booking['balance_payment_method'] ?? '')) ?: trim((string) ($booking['payment_row_method'] ?? 'Online'));
        $proofPath = trim((string) ($booking['balance_payment_proof_path'] ?? '')) ?: trim((string) ($booking['payment_row_proof'] ?? ''));
        $balanceJournal = trim((string) ($booking['balance_journal_number'] ?? '')) ?: trim((string) ($booking['payment_row_journal'] ?? ''));

        $confirmStmt = $pdo->prepare(
            "UPDATE bookings
             SET payment_amount = :total_paid,
                 advance_paid_amount = :advance_paid,
                 remaining_balance_amount = 0.00,
                 balance_payment_status = 'Fully Paid',
                 balance_receipt_number = :receipt_number,
                 balance_paid_at = COALESCE(balance_paid_at, NOW()),
                 receipt_number = :receipt_number,
                 receipt_amount = :total_paid,
                 receipt_paid_at = NOW(),
                 receipt_payment_method = :method,
                 status = 'completed',
                 updated_at = NOW()
             WHERE id = :id"
        );
        $confirmStmt->execute([
            ':total_paid' => $totalPaid,
            ':advance_paid' => $advancePaid,
            ':receipt_number' => $receiptNumber,
            ':method' => $method !== '' ? $method : 'Online',
            ':id' => $id,
        ]);

        $paymentUpsertStmt = $pdo->prepare(
            "INSERT INTO payments (booking_id, user_id, amount, payment_amount, gst_amount, journal_number, receipt_number, receipt_paid_at, payer_name, payer_email, payment_proof_path, method, payment_status, booking_status)
             VALUES (:booking_id, :user_id, :amount, :payment_amount, :gst_amount, :journal_number, :receipt_number, NOW(), :payer_name, :payer_email, :payment_proof_path, :method, 'Fully Paid', 'completed')
             ON DUPLICATE KEY UPDATE
                amount = VALUES(amount),
                payment_amount = VALUES(payment_amount),
                gst_amount = VALUES(gst_amount),
                journal_number = VALUES(journal_number),
                receipt_number = VALUES(receipt_number),
                receipt_paid_at = VALUES(receipt_paid_at),
                payer_name = VALUES(payer_name),
                payer_email = VALUES(payer_email),
                payment_proof_path = VALUES(payment_proof_path),
                method = VALUES(method),
                payment_status = 'Fully Paid',
                booking_status = 'completed'"
        );
        $paymentUpsertStmt->execute([
            ':booking_id' => $id,
            ':user_id' => (int) ($booking['user_id'] ?? 0),
            ':amount' => $totalPaid,
            ':payment_amount' => $totalPaid,
            ':gst_amount' => (float) ($booking['gst_amount'] ?? 0),
            ':journal_number' => $balanceJournal !== '' ? $balanceJournal : (string) ($booking['journal_number'] ?? ''),
            ':receipt_number' => $receiptNumber,
            ':payer_name' => (string) ($booking['user_name'] ?? ''),
            ':payer_email' => (string) ($booking['user_email'] ?? ''),
            ':payment_proof_path' => $proofPath !== '' ? $proofPath : null,
            ':method' => $method !== '' ? ucfirst(strtolower($method)) : 'Online',
        ]);

        insert_payment_transaction($pdo, [
            'booking_id' => $id,
            'user_id' => (int) ($booking['user_id'] ?? 0),
            'actor_user_id' => current_user_id(),
            'actor_role' => 'accountant',
            'action_type' => 'balance_payment_confirmed',
            'action_detail' => 'Confirmed remaining hall balance payment and marked booking complete.',
            'amount' => $totalPaid,
            'previous_status' => $paymentRowStatus !== '' ? $paymentRowStatus : $balanceStatus,
            'new_status' => 'Fully Paid',
            'journal_number' => $balanceJournal ?: (string) ($booking['journal_number'] ?? ''),
            'reference_number' => $receiptNumber,
        ]);

        $reportUpsertStmt = $pdo->prepare(
            "INSERT INTO reports (user_id, booking_id, hall_name, booking_date, booking_time, payment_status, booking_status)
             VALUES (:user_id, :booking_id, :hall_name, :booking_date, :booking_time, 'Fully Paid', 'completed')
             ON DUPLICATE KEY UPDATE
                payment_status = 'Fully Paid',
                booking_status = 'completed'"
        );
        $reportUpsertStmt->execute([
            ':user_id' => (int) ($booking['user_id'] ?? 0),
            ':booking_id' => $id,
            ':hall_name' => (string) ($booking['hall_name'] ?? 'Unknown Hall'),
            ':booking_date' => (string) ($booking['event_date'] ?? ''),
            ':booking_time' => (string) ($booking['event_time'] ?? ''),
        ]);

        create_notification(
            $pdo,
            (int) ($booking['user_id'] ?? 0),
            null,
            'Balance payment confirmed.',
            'Your remaining hall balance payment has been confirmed. Final receipt: ' . $receiptNumber . '.',
            'my-bookings.php#booking-' . $id,
            'balance_payment_completed',
            $id
        );

        create_role_notifications(
            $pdo,
            ['admin', 'admin_state_manager'],
            'Balance Payment Confirmed',
            'Accountant confirmed the remaining balance payment for booking #' . (int) $id . '.',
            'admin-manage-halls.php?highlight_booking=' . (int) $id,
            'balance_payment_completed',
            $id
        );

        $recipientEmail = trim((string) ($booking['user_email'] ?? ''));
        if ($recipientEmail !== '' && filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            $recipientName = trim((string) ($booking['user_name'] ?? '')) ?: 'User';
            $hallName = (string) ($booking['hall_name'] ?? 'your hall booking');
            $subject = 'Balance Payment Confirmed - RIM Event Booking';
            $body = "Hello {$recipientName},\n\n"
                . "Your remaining balance payment has been confirmed.\n\n"
                . "Booking Details:\n"
                . "Hall: {$hallName}\n"
                . "Total Paid: Nu " . number_format($totalPaid, 2) . "\n"
                . "Final Receipt: {$receiptNumber}\n\n"
                . "Your booking payment is now fully paid.\n\n"
                . "Regards,\nRIM Event Booking Team";
            send_app_email($recipientEmail, $recipientName, $subject, $body);
        }

        try {
            $adminStmt = $pdo->prepare(
                "SELECT DISTINCT email, name
                 FROM users
                 WHERE role IN ('admin', 'admin_state_manager')
                   AND email IS NOT NULL
                   AND TRIM(email) <> ''"
            );
            $adminStmt->execute();
            foreach (($adminStmt->fetchAll() ?: []) as $admin) {
                $adminEmail = trim((string) ($admin['email'] ?? ''));
                if ($adminEmail === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $adminName = trim((string) ($admin['name'] ?? 'Admin')) ?: 'Admin';
                $hallName = (string) ($booking['hall_name'] ?? 'Unknown Hall');
                $userName = (string) ($booking['user_name'] ?? 'User');
                $userEmail = (string) ($booking['user_email'] ?? '');
                $subject = 'Balance Payment Confirmed by Accountant';
                $body = "Hello {$adminName},\n\n"
                    . "The accountant has confirmed a remaining balance payment.\n\n"
                    . "Booking Details:\n"
                    . "Booking ID: #{$id}\n"
                    . "Booked By: {$userName} ({$userEmail})\n"
                    . "Hall: {$hallName}\n"
                    . "Total Paid: Nu " . number_format($totalPaid, 2) . "\n"
                    . "Final Receipt: {$receiptNumber}\n\n"
                    . "Regards,\nRIM Event Booking System";
                send_app_email($adminEmail, $adminName, $subject, $body);
            }
        } catch (Throwable $e) {
            error_log('Failed to notify admins for balance confirmation booking #' . (int) $id . ': ' . $e->getMessage());
        }

        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
        echo json_encode(['ok' => true, 'message' => 'Balance payment confirmed', 'receipt_number' => $receiptNumber]);
        exit;
    }

    if ($action === 'program_completed') {
        if (!in_array($currentStatus, ['approved', 'confirmed'], true)) {
            $pdo->rollBack();
            http_response_code(400);
            echo json_encode(['error' => $currentStatus === 'completed' ? 'This program has already been marked as completed.' : 'Only approved or confirmed programs can be marked as completed']);
            exit;
        }

        $remarks = trim((string) ($_POST['remarks'] ?? ''));
        $guardId = (int) current_user_id();
        $actualFinishTime = new DateTimeImmutable('now');

        $bookingStmt = $pdo->prepare(
            "SELECT b.*, COALESCE(NULLIF(b.contact_name, ''), u.name) AS organizer_name,
                    COALESCE(NULLIF(b.contact_email, ''), u.email) AS organizer_email,
                    h.name AS hall_name
             FROM bookings b
             JOIN users u ON u.id = b.user_id
             LEFT JOIN halls h ON h.id = b.hall_id
             WHERE b.id = :id"
        );
        $bookingStmt->execute([':id' => $id]);
        $bookingRow = $bookingStmt->fetch(PDO::FETCH_ASSOC);
        if (!$bookingRow || !empty($bookingRow['program_completed_at'])) {
            $pdo->rollBack();
            http_response_code(400);
            echo json_encode(['error' => 'This program has already been marked as completed.']);
            exit;
        }

        $scheduledDate = (string) ($bookingRow['end_date'] ?: $bookingRow['event_date'] ?? '');
        $scheduledTime = trim((string) ($bookingRow['event_time'] ?? '')) ?: '23:59:59';
        $scheduledDateTime = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $scheduledDate . ' ' . (strlen($scheduledTime) === 5 ? $scheduledTime . ':00' : $scheduledTime));
        if ($scheduledDateTime === false) {
            $scheduledDateTime = new DateTimeImmutable($scheduledDate ?: 'now');
        }

        if ($actualFinishTime < $scheduledDateTime) {
            $completionStatus = 'Finished Early';
        } elseif ($actualFinishTime == $scheduledDateTime) {
            $completionStatus = 'Finished On Time';
        } else {
            $completionStatus = 'Finished Late';
        }

        $completeStmt = $pdo->prepare(
            "UPDATE bookings
             SET status = 'completed',
                 completion_status = :completion_status,
                 actual_finish_time = :actual_finish_time,
                 guard_remarks = :guard_remarks,
                 finished_by = :finished_by,
                 finished_at = NOW(),
                 program_completed_at = NOW(),
                 remaining_balance_amount = 0,
                 balance_payment_status = 'Fully Paid',
                 updated_at = NOW()
             WHERE id = :id
               AND program_completed_at IS NULL
               AND status IN ('approved', 'confirmed')"
        );
        $completeStmt->execute([
            ':completion_status' => $completionStatus,
            ':actual_finish_time' => $actualFinishTime->format('Y-m-d H:i:s'),
            ':guard_remarks' => $remarks !== '' ? $remarks : null,
            ':finished_by' => $guardId,
            ':id' => $id,
        ]);
        if ($completeStmt->rowCount() === 0) {
            $pdo->rollBack();
            http_response_code(400);
            echo json_encode(['error' => 'This program has already been marked as completed.']);
            exit;
        }

        $reportUpsertStmt = $pdo->prepare(
            "INSERT INTO reports (user_id, booking_id, hall_name, booking_date, booking_time, payment_status, booking_status)
             VALUES (:user_id, :booking_id, :hall_name, :booking_date, :booking_time, 'Fully Paid', 'completed')
             ON DUPLICATE KEY UPDATE
                hall_name = VALUES(hall_name),
                booking_date = VALUES(booking_date),
                booking_time = VALUES(booking_time),
                payment_status = VALUES(payment_status),
                booking_status = VALUES(booking_status)"
        );
        $reportUpsertStmt->execute([
            ':user_id' => (int) ($bookingRow['user_id'] ?? 0),
            ':booking_id' => $id,
            ':hall_name' => (string) ($bookingRow['hall_name'] ?? 'Unknown Hall'),
            ':booking_date' => (string) ($bookingRow['event_date'] ?? date('Y-m-d')),
            ':booking_time' => (string) ($bookingRow['event_time'] ?? ''),
        ]);

        $paymentStatusStmt = $pdo->prepare(
            "UPDATE payments
             SET booking_status = 'completed',
                 payment_status = CASE
                    WHEN LOWER(TRIM(COALESCE(payment_status, ''))) IN ('', 'pending', 'pending payment') THEN 'Fully Paid'
                    ELSE payment_status
                 END,
                 updated_at = NOW()
             WHERE booking_id = :id"
        );
        $paymentStatusStmt->execute([':id' => $id]);

        create_role_notifications(
            $pdo,
            ['admin', 'admin_state_manager'],
            'Program Completed by Guard',
            'The event has been successfully completed and verified by the Guard for booking #' . (int) $id . ' (' . $completionStatus . ').',
            'admin-manage-halls.php?highlight_booking=' . (int) $id,
            'program_completed',
            $id
        );

        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
        $adminEmailCount = 0;
        try {
            $adminEmailCount = send_program_completed_alert_to_admins(
                $pdo,
                $id,
                (string) ($bookingRow['hall_name'] ?? 'Unknown Hall'),
                (string) ($bookingRow['event_name'] ?? 'Event'),
                (string) ($bookingRow['organizer_name'] ?? 'Organizer'),
                (string) ($bookingRow['event_date'] ?? ''),
                $actualFinishTime->format('Y-m-d H:i:s')
            );
        } catch (Throwable $e) {
            error_log('Program completed admin email failed for booking #' . (int) $id . ': ' . $e->getMessage());
        }

        echo json_encode([
            'ok' => true,
            'message' => 'Program marked as completed',
            'completion_status' => $completionStatus,
            'actual_finish_time' => $actualFinishTime->format('Y-m-d H:i:s'),
            'remarks' => $remarks,
            'admin_email_sent' => $adminEmailCount > 0,
        ]);
        exit;
    }

    if ($action === 'refund') {
        if (in_array($currentStatus, ['refunded', 'booking_cancelled', 'booking cancelled'], true)) {
            $pdo->rollBack();
            echo json_encode(['ok' => true, 'message' => 'Already refunded']);
            exit;
        }

        // Update bookings, record journal if provided
        $upd = $pdo->prepare('UPDATE bookings SET status = :status, journal_number = :journal, updated_at = NOW() WHERE id = :id');
        $upd->execute([':status' => 'booking_cancelled', ':journal' => $journal, ':id' => $id]);

        // Insert refund audit record
        $ins = $pdo->prepare('INSERT INTO payment_refunds (booking_id, refunded_by_user_id, journal_number, note, previous_status) VALUES (:bid, :uid, :journal, :note, :prev)');
        $ins->execute([
            ':bid' => $id,
            ':uid' => current_user_id() ?? 0,
            ':journal' => $journal,
            ':note' => $note,
            ':prev' => $currentStatus,
        ]);

        // Attempt to send email receipt to booking user
        $userStmt = $pdo->prepare('SELECT b.user_id, u.email, u.name, h.name AS hall_name, b.event_date, b.end_date, b.event_time, b.total_price, b.payment_amount, b.payment_proof_path, b.journal_number FROM bookings b JOIN users u ON u.id = b.user_id LEFT JOIN halls h ON h.id = b.hall_id WHERE b.id = :id');
        $userStmt->execute([':id' => $id]);
        $userRow = $userStmt->fetch(PDO::FETCH_ASSOC);

        insert_payment_transaction($pdo, [
            'booking_id' => $id,
            'user_id' => (int) ($userRow['user_id'] ?? 0),
            'actor_user_id' => current_user_id(),
            'actor_role' => current_user_role() ?: 'accountant',
            'action_type' => 'refund_processed',
            'action_detail' => 'Processed refund and updated payment status to Refunded and booking status to Booking Cancelled.',
            'amount' => (float) ($userRow['total_price'] ?? 0),
            'previous_status' => $currentStatus,
            'new_status' => 'BOOKING CANCELLED',
            'journal_number' => $journal,
            'reference_number' => $journal,
        ]);

        if ($userRow) {
            try {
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
                    ':user_id' => (int) ($userRow['user_id'] ?? 0),
                    ':booking_id' => $id,
                    ':hall_name' => (string) ($userRow['hall_name'] ?? 'Unknown Hall'),
                    ':booking_date' => (string) ($userRow['event_date'] ?? ''),
                    ':booking_time' => (string) ($userRow['event_time'] ?? ''),
                    ':payment_status' => 'Refunded',
                    ':booking_status' => 'booking_cancelled',
                ]);
            } catch (Throwable $e) {
                error_log('Refund report upsert failed for booking #' . (int) $id . ': ' . $e->getMessage());
            }

            try {
                $paymentMethod = ((float) ($userRow['payment_amount'] ?? 0) > 0
                    || !empty($userRow['payment_proof_path'])
                    || !empty($userRow['journal_number'])) ? 'Online' : 'Cash';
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
                        booking_status = VALUES(booking_status),
                        updated_at = NOW()"
                );
                $paymentUpsertStmt->execute([
                    ':booking_id' => $id,
                    ':user_id' => (int) ($userRow['user_id'] ?? 0),
                    ':amount' => (float) (($userRow['payment_amount'] ?? 0) > 0 ? $userRow['payment_amount'] : ($userRow['total_price'] ?? 0)),
                    ':payment_amount' => ((float) ($userRow['payment_amount'] ?? 0) > 0) ? (float) $userRow['payment_amount'] : null,
                    ':journal_number' => !empty($userRow['journal_number']) ? (string) $userRow['journal_number'] : null,
                    ':payment_proof_path' => !empty($userRow['payment_proof_path']) ? (string) $userRow['payment_proof_path'] : null,
                    ':method' => $paymentMethod,
                    ':payment_status' => 'Refunded',
                    ':booking_status' => 'booking_cancelled',
                ]);
            } catch (Throwable $e) {
                error_log('Refund payment upsert failed for booking #' . (int) $id . ': ' . $e->getMessage());
            }

            try {
                create_notification(
                    $pdo,
                    (int) ($userRow['user_id'] ?? 0),
                    null,
                    'Cancellation Approved',
                    'Your booking cancellation has been approved and refund has been processed.',
                    'my-bookings.php?highlight_booking=' . (int) $id,
                    'booking_cancelled',
                    (int) $id
                );
            } catch (Throwable $e) {
                error_log('Refund processed user notification failed for booking #' . (int) $id . ': ' . $e->getMessage());
            }

            try {
                create_role_notifications(
                    $pdo,
                    ['guard'],
                    'Booking Cancelled',
                    'Booking Cancelled. Hall reservation is no longer valid.',
                    'guard-home.php?highlight_booking=' . (int) $id,
                    'booking_cancelled',
                    (int) $id
                );
            } catch (Throwable $e) {
                error_log('Refund processed guard notification failed for booking #' . (int) $id . ': ' . $e->getMessage());
            }
        }
        if ($userRow && filter_var((string) ($userRow['email'] ?? ''), FILTER_VALIDATE_EMAIL)) {
            $toEmail = (string) $userRow['email'];
            $toName = trim((string) ($userRow['name'] ?? '')) ?: 'User';
            $hallName = trim((string) ($userRow['hall_name'] ?? ''));
            $eventDate = trim((string) ($userRow['event_date'] ?? ''));
            $eventTime = trim((string) ($userRow['event_time'] ?? ''));
            $amount = (float) ($userRow['total_price'] ?? 0.0);
            $subject = 'Refund Processed - RIM Event Booking';
            $body = "Hello {$toName},\n\nA refund has been processed for your booking.\n\nDetails:\nHall: {$hallName}\nEvent Date: {$eventDate}\nEvent Time: {$eventTime}\nAmount: Nu " . number_format($amount, 2) . "\nJournal/Ref: " . ($journal ?: '-') . "\n\nIf you have questions, reply to this email.\n\nRegards,\nRIM Event Booking Team";

            // best-effort send
            try {
                send_app_email($toEmail, $toName, $subject, $body);
            } catch (Throwable $e) {
                // ignore send errors
            }
        }

        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
        echo json_encode(['ok' => true, 'id' => $id, 'new_status' => 'booking_cancelled', 'payment_status' => 'refunded']);
        exit;
    }

    if ($action === 'reject_payment') {
        $userStmt = $pdo->prepare(
            'SELECT b.user_id, u.email, u.name, h.name AS hall_name, b.event_date, b.end_date, b.event_time, b.total_price
             FROM bookings b
             JOIN users u ON u.id = b.user_id
             LEFT JOIN halls h ON h.id = b.hall_id
             WHERE b.id = :id'
        );
        $userStmt->execute([':id' => $id]);
        $userRow = $userStmt->fetch(PDO::FETCH_ASSOC);

        if (!$userRow) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['error' => 'Booking not found']);
            exit;
        }

        $upd = $pdo->prepare(
            "UPDATE bookings
             SET status = 'payment_pending',
                 payment_amount = NULL,
                 advance_paid_amount = 0,
                 remaining_balance_amount = 0,
                 balance_payment_status = 'Not Due',
                 payment_proof_path = NULL,
                 journal_number = NULL,
                 receipt_number = NULL,
                 receipt_amount = 0,
                 receipt_paid_at = NULL,
                 receipt_payment_method = NULL,
                 receipt_payer_name = NULL,
                 receipt_payer_email = NULL,
                 receipt_payer_phone = NULL,
                 admin_notes = :note,
                 updated_at = NOW()
             WHERE id = :id
               AND status IN ('payment_submitted', 'awaiting_accountant_verification')"
        );
        $upd->execute([
            ':note' => $note,
            ':id' => $id,
        ]);

        if ($upd->rowCount() === 0) {
            $pdo->rollBack();
            http_response_code(400);
            echo json_encode(['error' => 'This payment cannot be rejected now']);
            exit;
        }

        $paymentStmt = $pdo->prepare(
            "UPDATE payments
             SET payment_status = 'Payment Rejected',
                 booking_status = 'payment_pending',
                 updated_at = NOW()
             WHERE booking_id = :id"
        );
        $paymentStmt->execute([':id' => $id]);

        $reportStmt = $pdo->prepare(
            "UPDATE reports
             SET payment_status = 'Payment Rejected',
                 booking_status = 'payment_pending'
             WHERE booking_id = :id"
        );
        $reportStmt->execute([':id' => $id]);

        insert_payment_transaction($pdo, [
            'booking_id' => $id,
            'user_id' => (int) ($userRow['user_id'] ?? 0),
            'actor_user_id' => current_user_id(),
            'actor_role' => current_user_role() ?: 'accountant',
            'action_type' => 'payment_rejected',
            'action_detail' => 'Accountant rejected the submitted payment and reset booking to PAYMENT PENDING.',
            'amount' => (float) ($userRow['total_price'] ?? 0),
            'previous_status' => $currentStatus,
            'new_status' => 'Payment Rejected',
            'journal_number' => null,
            'reference_number' => null,
        ]);

        create_notification(
            $pdo,
            (int) ($userRow['user_id'] ?? 0),
            null,
            'Payment Rejected',
            'Your payment was rejected by the accountant. Remarks: ' . (string) $note,
            'my-bookings.php?highlight_booking=' . $id,
            'rejected',
            $id
        );

        create_role_notifications(
            $pdo,
            ['admin', 'admin_state_manager'],
            'Payment Rejected',
            'Accountant rejected payment for booking #' . $id . '.',
            'admin-manage-halls.php?highlight_booking=' . $id,
            'rejected',
            $id
        );

        if ((float) ($userRow['total_price'] ?? 0) > 0 && filter_var((string) ($userRow['email'] ?? ''), FILTER_VALIDATE_EMAIL)) {
            try {
                send_app_email(
                    (string) $userRow['email'],
                    trim((string) ($userRow['name'] ?? '')) ?: 'User',
                    'Payment Rejected - RIM Event Booking',
                    "Hello " . (trim((string) ($userRow['name'] ?? '')) ?: 'User') . ",\n\nYour payment for booking #{$id} was rejected by the accountant.\n\nRemarks: {$note}\n\nPlease submit corrected payment proof from My Bookings.\n\nRegards,\nRIM Event Booking Team"
                );
            } catch (Throwable $e) {
                error_log('Payment rejection email failed for booking #' . $id . ': ' . $e->getMessage());
            }
        }

        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
        echo json_encode([
            'ok' => true,
            'id' => $id,
            'new_status' => 'payment_pending',
            'payment_status' => 'Payment Rejected',
            'message' => 'Payment rejected and sent back to the user for resubmission.',
        ]);
        exit;
    }

    if ($action === 'mark_paid') {
        if (status_in($currentStatus, ['pending_admin_approval', 'payment_confirmed', 'paid', 'approved', 'confirmed'])) {
            $userStmt = $pdo->prepare('SELECT b.user_id, u.email, u.name, h.name AS hall_name, b.event_date, b.end_date, b.event_time, b.total_price, b.payment_amount, b.advance_paid_amount, b.remaining_balance_amount, b.payment_proof_path, b.journal_number FROM bookings b JOIN users u ON u.id = b.user_id LEFT JOIN halls h ON h.id = b.hall_id WHERE b.id = :id');
            $userStmt->execute([':id' => $id]);
            $userRow = $userStmt->fetch(PDO::FETCH_ASSOC);

            if ($userRow) {
                $fullAmount = (float) ($userRow['total_price'] ?? 0);
                $paidAmount = booking_paid_amount($userRow);
                $remainingAmount = max(0.0, $fullAmount - $paidAmount);
                $paymentMethod = ((float) ($userRow['payment_amount'] ?? 0) > 0
                    || (float) ($userRow['advance_paid_amount'] ?? 0) > 0
                    || !empty($userRow['payment_proof_path'])
                    || $journal !== '') ? 'Online' : 'Cash';
                $syncStmt = $pdo->prepare(
                    "INSERT INTO payments (booking_id, user_id, amount, payment_amount, journal_number, payment_proof_path, method, payment_status, booking_status)
                     VALUES (:booking_id, :user_id, :amount, :payment_amount, :journal_number, :payment_proof_path, :method, :payment_status, :booking_status)
                     ON DUPLICATE KEY UPDATE
                        amount = VALUES(amount),
                        payment_amount = VALUES(payment_amount),
                        journal_number = VALUES(journal_number),
                        payment_proof_path = VALUES(payment_proof_path),
                        method = VALUES(method),
                        payment_status = VALUES(payment_status),
                        booking_status = VALUES(booking_status),
                        updated_at = NOW()"
                );
                $syncStmt->execute([
                    ':booking_id' => $id,
                    ':user_id' => (int) ($userRow['user_id'] ?? 0),
                    ':amount' => $fullAmount,
                    ':payment_amount' => $paidAmount > 0 ? $paidAmount : null,
                    ':journal_number' => $journal,
                    ':payment_proof_path' => !empty($userRow['payment_proof_path']) ? (string) $userRow['payment_proof_path'] : null,
                    ':method' => $paymentMethod,
                    ':payment_status' => 'Payment Successful',
                    ':booking_status' => 'admin_booking_approval',
                ]);
            } else {
                $syncStmt = $pdo->prepare(
                    "UPDATE payments
                     SET payment_status = 'Payment Successful',
                         journal_number = :journal,
                         booking_status = :booking_status,
                         updated_at = NOW()
                     WHERE booking_id = :id"
                );
                $syncStmt->execute([
                    ':journal' => $journal,
                    ':booking_status' => 'admin_booking_approval',
                    ':id' => $id,
                ]);
            }

            $bookingSyncStmt = $pdo->prepare(
                "UPDATE bookings
                 SET status = 'admin_booking_approval',
                     journal_number = :journal,
                     payment_amount = :payment_amount,
                     advance_paid_amount = :payment_amount,
                     remaining_balance_amount = :remaining_balance,
                     balance_payment_status = CASE
                        WHEN :remaining_balance_for_status > 0 THEN COALESCE(NULLIF(balance_payment_status, ''), 'Not Due')
                        ELSE 'Fully Paid'
                     END,
                     updated_at = NOW()
                 WHERE id = :id"
            );
            $bookingSyncStmt->execute([
                ':journal' => $journal,
                ':payment_amount' => isset($paidAmount) ? $paidAmount : 0,
                ':remaining_balance' => isset($remainingAmount) ? $remainingAmount : 0,
                ':remaining_balance_for_status' => isset($remainingAmount) ? $remainingAmount : 0,
                ':id' => $id,
            ]);

            $reportSyncStmt = $pdo->prepare("UPDATE reports SET payment_status = 'Payment Successful', booking_status = :booking_status WHERE booking_id = :id");
            $reportSyncStmt->execute([':booking_status' => 'admin_booking_approval', ':id' => $id]);

            insert_payment_transaction($pdo, [
                'booking_id' => $id,
                'user_id' => (int) ($userRow['user_id'] ?? 0),
                'actor_user_id' => current_user_id(),
                'actor_role' => current_user_role() ?: 'accountant',
                'action_type' => 'payment_verified',
                'action_detail' => 'Accountant verified payment and marked booking as Payment Successful.',
                'amount' => $paidAmount,
                'previous_status' => $currentStatus,
                'new_status' => 'ADMIN BOOKING APPROVAL',
                'journal_number' => $journal,
                'reference_number' => $journal,
            ]);

            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
            echo json_encode(['ok' => true, 'message' => 'Payment Verified Successfully']);
            exit;
        }

        // Mark booking as payment successful and send it to admin approval queue.
        // Notify admins that payment has been confirmed by accountant
        $userStmt = $pdo->prepare('SELECT b.user_id, u.email, u.name, h.name AS hall_name, b.event_date, b.end_date, b.event_time, b.total_price, b.payment_amount, b.advance_paid_amount, b.remaining_balance_amount, b.payment_proof_path, b.journal_number FROM bookings b JOIN users u ON u.id = b.user_id LEFT JOIN halls h ON h.id = b.hall_id WHERE b.id = :id');
        $userStmt->execute([':id' => $id]);
        $userRow = $userStmt->fetch(PDO::FETCH_ASSOC);

        $fullAmount = $userRow ? (float) ($userRow['total_price'] ?? 0) : 0.0;
        $paidAmount = $userRow ? booking_paid_amount($userRow) : 0.0;
        $remainingAmount = max(0.0, $fullAmount - $paidAmount);

        $upd = $pdo->prepare(
            "UPDATE bookings
             SET status = :status,
                 journal_number = :journal,
                 payment_amount = :payment_amount,
                 advance_paid_amount = :payment_amount,
                 remaining_balance_amount = :remaining_balance,
                 balance_payment_status = CASE
                    WHEN :remaining_balance_for_status > 0 THEN 'Not Due'
                    ELSE 'Fully Paid'
                 END,
                 updated_at = NOW()
             WHERE id = :id"
        );
        $upd->execute([
            ':status' => 'admin_booking_approval',
            ':journal' => $journal,
            ':payment_amount' => $paidAmount,
            ':remaining_balance' => $remainingAmount,
            ':remaining_balance_for_status' => $remainingAmount,
            ':id' => $id,
        ]);

        if ($userRow) {
            try {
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
                    ':user_id' => (int) ($userRow['user_id'] ?? 0),
                    ':booking_id' => $id,
                    ':hall_name' => (string) ($userRow['hall_name'] ?? 'Unknown Hall'),
                    ':booking_date' => (string) ($userRow['event_date'] ?? ''),
                    ':booking_time' => (string) ($userRow['event_time'] ?? ''),
                    ':payment_status' => 'Payment Successful',
                    ':booking_status' => 'admin_booking_approval',
                ]);
            } catch (Throwable $e) {
                error_log('Payment confirmation report upsert failed for booking #' . (int) $id . ': ' . $e->getMessage());
            }

            try {
                $paymentMethod = ((float) ($userRow['payment_amount'] ?? 0) > 0
                    || (float) ($userRow['advance_paid_amount'] ?? 0) > 0
                    || !empty($userRow['payment_proof_path'])
                    || !empty($userRow['journal_number'])) ? 'Online' : 'Cash';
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
                        booking_status = VALUES(booking_status),
                        updated_at = NOW()"
                );
                $paymentUpsertStmt->execute([
                    ':booking_id' => $id,
                    ':user_id' => (int) ($userRow['user_id'] ?? 0),
                    ':amount' => $fullAmount,
                    ':payment_amount' => $paidAmount > 0 ? $paidAmount : null,
                    ':journal_number' => !empty($userRow['journal_number']) ? (string) $userRow['journal_number'] : null,
                    ':payment_proof_path' => !empty($userRow['payment_proof_path']) ? (string) $userRow['payment_proof_path'] : null,
                    ':method' => $paymentMethod,
                    ':payment_status' => 'Payment Successful',
                    ':booking_status' => 'admin_booking_approval',
                ]);
            } catch (Throwable $e) {
                error_log('Payment confirmation upsert failed for booking #' . (int) $id . ': ' . $e->getMessage());
            }
        }

        insert_payment_transaction($pdo, [
            'booking_id' => $id,
            'user_id' => (int) ($userRow['user_id'] ?? 0),
            'actor_user_id' => current_user_id(),
            'actor_role' => current_user_role() ?: 'accountant',
            'action_type' => 'payment_confirmed',
            'action_detail' => 'Accountant confirmed payment and forwarded booking for admin approval.',
            'amount' => $paidAmount,
            'previous_status' => $currentStatus,
            'new_status' => 'ADMIN BOOKING APPROVAL',
            'journal_number' => $journal,
            'reference_number' => null,
        ]);

        if ($userRow) {
            try {
                create_notification(
                    $pdo,
                    isset($userRow['user_id']) ? (int) $userRow['user_id'] : null,
                    null,
                    'Payment Verified',
                    'Your payment has been verified by the accountant and is waiting for final admin approval.',
                    'my-bookings.php?highlight_booking=' . (int) $id,
                    'payment_confirmed',
                    (int) $id
                );
            } catch (Throwable $e) {
                error_log('Failed to create user payment verified notification for booking #' . (int) $id . ': ' . $e->getMessage());
            }

            try {
                create_role_notifications(
                    $pdo,
                    ['admin', 'admin_state_manager'],
                    'Payment Confirmed by Accountant',
                    'Accountant confirmed payment for booking #' . (int) $id . '. Please approve the booking.' . ($note !== null && $note !== '' ? ' Remarks: ' . $note : ''),
                    'admin-manage-halls.php?highlight_booking=' . (int) $id,
                    'payment_confirmed',
                    (int) $id
                );
            } catch (Throwable $e) {
                error_log('Failed to create admin notification for booking #' . (int) $id . ': ' . $e->getMessage());
            }

            if ((float) ($userRow['total_price'] ?? 0) > 0) {
                try {
                    $adminMailCount = send_payment_confirmed_alert_to_admins(
                        $pdo,
                        (string) ($userRow['name'] ?? ''),
                        (string) ($userRow['email'] ?? ''),
                        (string) ($userRow['hall_name'] ?? ''),
                        (string) ($userRow['event_date'] ?? ''),
                        (string) ($userRow['end_date'] ?? $userRow['event_date'] ?? ''),
                        (string) ($userRow['event_time'] ?? ''),
                        (float) ($userRow['total_price'] ?? 0.0),
                        (string) ($userRow['journal_number'] ?? $journal ?? '')
                    );

                    if ($adminMailCount === 0) {
                        error_log('No admin payment confirmation email sent for booking #' . (int) $id);
                    }
                } catch (Throwable $e) {
                    error_log('Failed to send admin payment confirmation email for booking #' . (int) $id . ': ' . $e->getMessage());
                }
            }
        }

        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
        echo json_encode(['ok' => true, 'id' => $id, 'new_status' => 'admin_booking_approval', 'message' => 'Payment Verified Successfully']);
        exit;
    }

    $pdo->rollBack();
    http_response_code(400);
    echo json_encode(['error' => 'Unknown action']);
    exit;

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['error' => 'Server error: ' . $e->getMessage()]);
    exit;
}
