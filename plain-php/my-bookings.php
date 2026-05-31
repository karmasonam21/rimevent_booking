<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/notifications.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/status.php';

require_login();

$userId = current_user_id();
$success = $_GET['success'] ?? '';
$error = '';
$errors = [];

if (empty($_SESSION['booking_csrf_token'])) {
    $_SESSION['booking_csrf_token'] = bin2hex(random_bytes(24));
}

$bookingCsrfToken = (string) $_SESSION['booking_csrf_token'];

function save_requested_payment_proof(array &$errors): ?string
{
    if (empty($_FILES['payment_proof']) || !is_array($_FILES['payment_proof'])) {
        return null;
    }

    $upload = $_FILES['payment_proof'];
    $errorCode = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($errorCode !== UPLOAD_ERR_OK || empty($upload['tmp_name']) || !is_uploaded_file((string) $upload['tmp_name'])) {
        $errors[] = 'Unable to upload payment proof. Please try again.';
        return null;
    }

    if ((int) ($upload['size'] ?? 0) > 5 * 1024 * 1024) {
        $errors[] = 'Payment proof must be 5 MB or smaller.';
        return null;
    }

    $mimeType = mime_content_type((string) $upload['tmp_name']);
    $extensionsByMime = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    if (!isset($extensionsByMime[$mimeType])) {
        $errors[] = 'Please upload a JPG, PNG, WEBP, or PDF payment proof.';
        return null;
    }

    $uploadDir = __DIR__ . '/uploads/payment-screenshots';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        $errors[] = 'Unable to prepare payment proof upload folder.';
        return null;
    }

    $filename = date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $extensionsByMime[$mimeType];
    $targetPath = $uploadDir . '/' . $filename;
    if (!move_uploaded_file((string) $upload['tmp_name'], $targetPath)) {
        $errors[] = 'Unable to save payment proof. Please try again.';
        return null;
    }

    return 'uploads/payment-screenshots/' . $filename;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $postedToken = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($bookingCsrfToken, $postedToken)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } elseif ($action === 'submit_requested_payment') {
        $bookingId = (int) ($_POST['booking_id'] ?? 0);
        $paymentMethod = trim((string) ($_POST['payment_method'] ?? ''));
        $journalNumber = trim((string) ($_POST['journal_number'] ?? ''));
        $paymentNotes = trim((string) ($_POST['payment_notes'] ?? ''));
        $allowedPaymentMethods = ['Online Payment', 'Cash Payment'];

        if ($bookingId <= 0) {
            $error = 'Invalid booking selected.';
        } elseif (!in_array($paymentMethod, $allowedPaymentMethods, true)) {
            $error = 'Please select a valid payment method.';
        } elseif ($journalNumber === '') {
            $error = 'Journal number is required.';
        } else {
            $proofPath = save_requested_payment_proof($errors);
            if ($proofPath === null && empty($errors)) {
                $errors[] = 'Payment screenshot or receipt is required.';
            }

            if (!empty($errors)) {
                $error = implode(' ', $errors);
            } else {
                $paymentBookingStmt = $pdo->prepare(
                    "SELECT b.*, u.name AS user_name, u.email AS user_email, h.name AS hall_name
                     FROM bookings b
                     JOIN users u ON u.id = b.user_id
                     LEFT JOIN halls h ON h.id = b.hall_id
                     WHERE b.id = :id
                       AND b.user_id = :user_id
                       AND b.status IN ('payment_requested', 'payment_pending')
                     LIMIT 1"
                );
                $paymentBookingStmt->execute([
                    ':id' => $bookingId,
                    ':user_id' => $userId,
                ]);
                $paymentBooking = $paymentBookingStmt->fetch(PDO::FETCH_ASSOC) ?: null;

                if (!$paymentBooking) {
                    $error = 'This payment request is no longer available.';
                } else {
                    $finalAmount = (float) ($paymentBooking['final_amount'] ?? $paymentBooking['total_price'] ?? 0);
                    if ($finalAmount <= 0) {
                        $error = 'Final payable amount is invalid.';
                    } else {
                        $receiptNumber = $journalNumber !== '' ? $journalNumber : 'RIM-' . strtoupper(bin2hex(random_bytes(4)));
                        $payerName = trim((string) ($paymentBooking['contact_name'] ?? '')) ?: (string) ($paymentBooking['user_name'] ?? '');
                        $payerEmail = trim((string) ($paymentBooking['contact_email'] ?? '')) ?: (string) ($paymentBooking['user_email'] ?? '');
                        $payerPhone = trim((string) ($paymentBooking['contact_phone'] ?? ''));

                        $pdo->beginTransaction();
                        try {
                            $bookingUpdateStmt = $pdo->prepare(
                                "UPDATE bookings
                                 SET status = 'payment_submitted',
                                     payment_amount = :payment_amount,
                                     advance_paid_amount = :payment_amount,
                                     remaining_balance_amount = 0.00,
                                     balance_payment_status = 'Fully Paid',
                                     payment_proof_path = :payment_proof_path,
                                     journal_number = :journal_number,
                                     receipt_number = :receipt_number,
                                     receipt_amount = :receipt_amount,
                                     receipt_paid_at = NOW(),
                                     receipt_payment_method = :payment_method,
                                     receipt_payer_name = :payer_name,
                                     receipt_payer_email = :payer_email,
                                     receipt_payer_phone = :payer_phone,
                                     updated_at = NOW()
                                 WHERE id = :id
                                   AND user_id = :user_id
                                   AND status IN ('payment_requested', 'payment_pending')"
                            );
                            $bookingUpdateStmt->execute([
                                ':payment_amount' => $finalAmount,
                                ':payment_proof_path' => $proofPath,
                                ':journal_number' => $journalNumber,
                                ':receipt_number' => $receiptNumber,
                                ':receipt_amount' => $finalAmount,
                                ':payment_method' => $paymentMethod,
                                ':payer_name' => $payerName !== '' ? $payerName : null,
                                ':payer_email' => $payerEmail !== '' ? $payerEmail : null,
                                ':payer_phone' => $payerPhone !== '' ? $payerPhone : null,
                                ':id' => $bookingId,
                                ':user_id' => $userId,
                            ]);

                            if ($bookingUpdateStmt->rowCount() === 0) {
                                throw new RuntimeException('Payment could not be submitted for this booking.');
                            }

                            $paymentStmt = $pdo->prepare(
                                "INSERT INTO payments (booking_id, user_id, amount, payment_amount, gst_amount, journal_number, receipt_number, receipt_paid_at, payer_name, payer_email, payer_phone, payment_proof_path, method, payment_status, booking_status)
                                 VALUES (:booking_id, :user_id, :amount, :payment_amount, :gst_amount, :journal_number, :receipt_number, NOW(), :payer_name, :payer_email, :payer_phone, :payment_proof_path, :method, 'Payment Submitted', 'payment_submitted')
                                 ON DUPLICATE KEY UPDATE
                                    amount = VALUES(amount),
                                    payment_amount = VALUES(payment_amount),
                                    gst_amount = VALUES(gst_amount),
                                    journal_number = VALUES(journal_number),
                                    receipt_number = VALUES(receipt_number),
                                    receipt_paid_at = VALUES(receipt_paid_at),
                                    payer_name = VALUES(payer_name),
                                    payer_email = VALUES(payer_email),
                                    payer_phone = VALUES(payer_phone),
                                    payment_proof_path = VALUES(payment_proof_path),
                                    method = VALUES(method),
                                    payment_status = VALUES(payment_status),
                                    booking_status = VALUES(booking_status)"
                            );
                            $paymentStmt->execute([
                                ':booking_id' => $bookingId,
                                ':user_id' => $userId,
                                ':amount' => $finalAmount,
                                ':payment_amount' => $finalAmount,
                                ':gst_amount' => (float) ($paymentBooking['gst_amount'] ?? 0),
                                ':journal_number' => $journalNumber,
                                ':receipt_number' => $receiptNumber,
                                ':payer_name' => $payerName !== '' ? $payerName : null,
                                ':payer_email' => $payerEmail !== '' ? $payerEmail : null,
                                ':payer_phone' => $payerPhone !== '' ? $payerPhone : null,
                                ':payment_proof_path' => $proofPath,
                                ':method' => $paymentMethod,
                            ]);

                            $reportStmt = $pdo->prepare(
                                "INSERT INTO reports (user_id, booking_id, hall_name, booking_date, booking_time, payment_status, booking_status)
                                 VALUES (:user_id, :booking_id, :hall_name, :booking_date, :booking_time, 'Payment Submitted', 'payment_submitted')
                                 ON DUPLICATE KEY UPDATE
                                    hall_name = VALUES(hall_name),
                                    booking_date = VALUES(booking_date),
                                    booking_time = VALUES(booking_time),
                                    payment_status = VALUES(payment_status),
                                    booking_status = VALUES(booking_status)"
                            );
                            $reportStmt->execute([
                                ':user_id' => $userId,
                                ':booking_id' => $bookingId,
                                ':hall_name' => (string) ($paymentBooking['hall_name'] ?? 'Unknown Hall'),
                                ':booking_date' => (string) ($paymentBooking['event_date'] ?? ''),
                                ':booking_time' => (string) ($paymentBooking['event_time'] ?? ''),
                            ]);

                            insert_payment_transaction($pdo, [
                                'booking_id' => $bookingId,
                                'user_id' => $userId,
                                'actor_user_id' => $userId,
                                'actor_role' => current_user_role() ?: 'user',
                                'action_type' => 'payment_submitted',
                                'action_detail' => 'User submitted payment proof for accountant verification.',
                                'amount' => $finalAmount,
                                'previous_status' => (string) ($paymentBooking['status'] ?? 'payment_pending'),
                                'new_status' => 'Payment Submitted',
                                'journal_number' => $journalNumber,
                                'reference_number' => $receiptNumber,
                            ]);

                            if ($pdo->inTransaction()) {
                                $pdo->commit();
                            }

                            create_notification(
                                $pdo,
                                $userId,
                                null,
                                'Payment Submitted',
                                'Your payment proof has been submitted and is waiting for accountant verification.',
                                'my-bookings.php?highlight_booking=' . $bookingId,
                                'payment_confirmed',
                                $bookingId
                            );
                            create_role_notifications(
                                $pdo,
                                ['accountant'],
                                'Payment Submitted',
                                'Payment proof for booking #' . $bookingId . ' is ready for accountant verification.' . ($paymentNotes !== '' ? ' User note: ' . $paymentNotes : ''),
                                'payments.php?highlight_booking=' . $bookingId,
                                'payment_confirmed',
                                $bookingId
                            );

                            try {
                                send_payment_review_alert_to_accountants(
                                    $pdo,
                                    (string) ($paymentBooking['user_name'] ?? ''),
                                    (string) ($paymentBooking['user_email'] ?? ''),
                                    $payerPhone,
                                    (string) ($paymentBooking['hall_name'] ?? 'Unknown Hall'),
                                    (string) ($paymentBooking['event_date'] ?? ''),
                                    (string) ($paymentBooking['end_date'] ?? $paymentBooking['event_date'] ?? ''),
                                    (string) ($paymentBooking['event_time'] ?? ''),
                                    $finalAmount,
                                    $journalNumber
                                );
                            } catch (Throwable $mailError) {
                                error_log('Payment review email failed for booking #' . $bookingId . ': ' . $mailError->getMessage());
                            }

                            header('Location: my-bookings.php?success=' . urlencode('Payment Submitted Successfully'));
                            exit;
                        } catch (Throwable $paymentError) {
                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }
                            if (stripos($paymentError->getMessage(), 'active transaction') !== false) {
                                header('Location: my-bookings.php?success=' . urlencode('Payment Submitted Successfully'));
                                exit;
                            }
                            $error = 'Unable to submit payment. Please try again.';
                        }
                    }
                }
            }
        }
    } elseif ($action === 'pay_balance') {
        $error = 'Separate balance payments are no longer accepted. Please make the full payment when booking.';
    } elseif ($action === 'cancel_booking') {
        $bookingId = (int) ($_POST['booking_id'] ?? 0);

        if ($bookingId <= 0) {
            $error = 'Invalid booking selected.';
        } else {
            $bookingInfoStmt = $pdo->prepare(
                "SELECT b.id, b.user_id, b.event_date, b.event_time, b.status, b.total_price, b.gst_amount, b.payment_amount, b.payment_proof_path, b.journal_number, h.name AS hall_name,
                        p.payment_status
                 FROM bookings b
                 INNER JOIN halls h ON h.id = b.hall_id
                 LEFT JOIN (
                     SELECT p1.*
                     FROM payments p1
                     INNER JOIN (
                         SELECT booking_id, MAX(id) AS max_id
                         FROM payments
                         GROUP BY booking_id
                     ) latest_payment ON latest_payment.booking_id = p1.booking_id AND latest_payment.max_id = p1.id
                 ) p ON p.booking_id = b.id
                 WHERE b.id = :id AND b.user_id = :user_id"
            );
            $bookingInfoStmt->execute([
                ':id' => $bookingId,
                ':user_id' => $userId,
            ]);
            $bookingInfo = $bookingInfoStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            if ($bookingInfo
                && (float) ($bookingInfo['total_price'] ?? 0) > 0
                && !status_in((string) ($bookingInfo['payment_status'] ?? ''), PAYMENT_STATUS_APPROVED)
            ) {
                $error = 'Only fully paid confirmed bookings can be cancelled.';
            }

            if (empty($error)) {
            $cancelStmt = $pdo->prepare(
                "UPDATE bookings
                 SET status = 'cancellation_requested', updated_at = NOW()
                 WHERE id = :id
                   AND user_id = :user_id
                   AND REPLACE(LOWER(TRIM(status)), ' ', '_') IN ('approved', 'confirmed', 'booking_confirmed')"
            );
            $cancelStmt->execute([
                ':id' => $bookingId,
                ':user_id' => $userId,
            ]);

            if ($cancelStmt->rowCount() > 0) {
                if ($bookingInfo) {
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
                        ':user_id' => (int) ($bookingInfo['user_id'] ?? 0),
                        ':booking_id' => (int) ($bookingInfo['id'] ?? 0),
                        ':hall_name' => (string) ($bookingInfo['hall_name'] ?? 'Unknown Hall'),
                        ':booking_date' => (string) ($bookingInfo['event_date'] ?? ''),
                        ':booking_time' => (string) ($bookingInfo['event_time'] ?? ''),
                        ':payment_status' => ((float) ($bookingInfo['total_price'] ?? 0) > 0) ? 'Payment Successful' : 'No Payment Required',
                        ':booking_status' => 'cancellation_requested',
                    ]);

                    if ((float) ($bookingInfo['total_price'] ?? 0) > 0) {
                        $paymentStatus = status_in((string) ($bookingInfo['payment_status'] ?? ''), PAYMENT_STATUS_APPROVED)
                            ? (string) $bookingInfo['payment_status']
                            : 'Payment Successful';
                        $paymentUpdateStmt = $pdo->prepare(
                            "UPDATE payments
                             SET payment_status = :payment_status,
                                 booking_status = 'cancellation_requested',
                                 updated_at = NOW()
                             WHERE booking_id = :booking_id"
                        );
                        $paymentUpdateStmt->execute([
                            ':payment_status' => $paymentStatus,
                            ':booking_id' => (int) ($bookingInfo['id'] ?? 0),
                        ]);
                    }

                    create_role_notifications(
                        $pdo,
                        ['admin', 'admin_state_manager'],
                        'Cancellation Requested',
                        'A user requested cancellation for booking #' . (int) ($bookingInfo['id'] ?? 0) . ' at ' . (string) ($bookingInfo['hall_name'] ?? 'a hall') . '.',
                        'admin-manage-halls.php?highlight_booking=' . (int) ($bookingInfo['id'] ?? 0),
                        'cancellation_requested',
                        (int) ($bookingInfo['id'] ?? 0)
                    );
                }

                $msg = urlencode('Cancellation request submitted for admin review.');
                header('Location: my-bookings.php?success=' . $msg);
                exit;
            }

            $error = 'This booking cannot be cancelled now.';
            }
        }
    }
}

$currentRole = strtolower((string) current_user_role());
$showBookingTypeFilters = in_array($currentRole, [
    'student_staff_faculty',
    'student',
    'staff',
    'faculty',
    'director',
    'guard',
    'gured',
    'accountant',
    'admin',
], true);

$userStmt = $pdo->prepare('SELECT id, name, email FROM users WHERE id = :id LIMIT 1');
$userStmt->execute([':id' => $userId]);
$user = $userStmt->fetch();

$filterSearch = trim((string) ($_GET['q'] ?? ''));
$filterStatus = strtolower(trim((string) ($_GET['status'] ?? 'all')));
$filterPayment = strtolower(trim((string) ($_GET['payment'] ?? 'all')));
$filterBookingType = strtolower(trim((string) ($_GET['booking_type'] ?? 'all')));
$filterDateFrom = trim((string) ($_GET['date_from'] ?? ''));
$filterDateTo = trim((string) ($_GET['date_to'] ?? ''));

$allowedStatusFilters = ['all', 'pending', 'approved', 'cancelled'];
$allowedPaymentFilters = ['all', 'pending', 'approved', 'partial', 'full', 'balance_due'];
$allowedBookingTypeFilters = ['all', 'internal', 'external'];

if (!in_array($filterStatus, $allowedStatusFilters, true)) {
    $filterStatus = 'all';
}

if (!in_array($filterPayment, $allowedPaymentFilters, true)) {
    $filterPayment = 'all';
}

if (!$showBookingTypeFilters || !in_array($filterBookingType, $allowedBookingTypeFilters, true)) {
    $filterBookingType = 'all';
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDateFrom)) {
    $filterDateFrom = '';
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDateTo)) {
    $filterDateTo = '';
}

$bookingWhere = ['b.user_id = :user_id'];
$bookingParams = [':user_id' => $userId];

if ($filterSearch !== '') {
    $bookingWhere[] = '(h.name LIKE :search OR h.location LIKE :search OR b.event_name LIKE :search)';
    $bookingParams[':search'] = '%' . $filterSearch . '%';
}

    if ($filterStatus === 'pending') {
    $bookingWhere[] = "b.status IN ('pending', 'pending_admin_approval', 'payment_requested', 'payment_pending', 'payment_submitted', 'pending_payment', 'pending_admin_approval', 'awaiting_accountant_verification', 'admin_booking_approval', 'cancellation_requested', 'refund_processing')";
} elseif ($filterStatus === 'approved') {
    $bookingWhere[] = "b.status IN ('approved', 'confirmed', 'payment_confirmed', 'paid')";
} elseif ($filterStatus === 'cancelled') {
    $bookingWhere[] = "b.status IN ('cancelled', 'canceled', 'booking_cancelled', 'rejected', 'refunded')";
}

if ($filterPayment === 'pending') {
    $bookingWhere[] = "(p.payment_status IS NULL OR LOWER(p.payment_status) IN ('pending payment', 'pending', 'payment rejected'))";
} elseif ($filterPayment === 'approved') {
    $bookingWhere[] = "LOWER(p.payment_status) IN ('payment approved', 'payment verified by accountant', 'paid', 'confirmed', 'payment_confirmed', 'payment confirmed', 'approved', 'fully paid', 'completed')";
} elseif ($filterPayment === 'partial') {
    $bookingWhere[] = "(LOWER(p.payment_status) = 'partially paid' OR COALESCE(b.remaining_balance_amount, 0) > 0)";
} elseif ($filterPayment === 'full') {
    $bookingWhere[] = "(LOWER(p.payment_status) = 'fully paid' OR LOWER(b.balance_payment_status) IN ('fully paid', 'paid'))";
} elseif ($filterPayment === 'balance_due') {
    $bookingWhere[] = 'COALESCE(b.remaining_balance_amount, 0) > 0';
}

if ($filterBookingType === 'internal') {
    $bookingWhere[] = 'COALESCE(b.total_price, 0) <= 0';
} elseif ($filterBookingType === 'external') {
    $bookingWhere[] = 'COALESCE(b.total_price, 0) > 0';
}

if ($filterDateFrom !== '') {
    $bookingWhere[] = 'b.event_date >= :date_from';
    $bookingParams[':date_from'] = $filterDateFrom;
}

if ($filterDateTo !== '') {
    $bookingWhere[] = 'b.event_date <= :date_to';
    $bookingParams[':date_to'] = $filterDateTo;
}

$hasBookingFilters = $filterSearch !== ''
    || $filterStatus !== 'all'
    || $filterPayment !== 'all'
    || $filterBookingType !== 'all'
    || $filterDateFrom !== ''
    || $filterDateTo !== '';

$bookingTypeQuery = [
    'q' => $filterSearch,
    'status' => $filterStatus,
    'payment' => $filterPayment,
    'date_from' => $filterDateFrom,
    'date_to' => $filterDateTo,
];
$internalTypeUrl = 'my-bookings.php?' . http_build_query(array_filter($bookingTypeQuery + ['booking_type' => 'internal'], static fn($value) => $value !== '' && $value !== 'all'));
$externalTypeUrl = 'my-bookings.php?' . http_build_query(array_filter($bookingTypeQuery + ['booking_type' => 'external'], static fn($value) => $value !== '' && $value !== 'all'));

$bookingWhereSql = implode(' AND ', $bookingWhere);

$bookingsStmt = $pdo->prepare(
    "SELECT b.id, b.event_date, COALESCE(b.end_date, b.event_date) AS end_date, b.event_time, b.total_price, b.original_amount, b.gst_percentage, b.gst_amount, b.subtotal_amount, b.discount_percentage, b.discount_amount, b.final_amount, b.payment_description, b.payment_requested_at, b.admin_notes, b.payment_amount, b.advance_paid_amount, b.remaining_balance_amount, b.balance_payment_status, b.balance_due_at, b.balance_paid_at, b.balance_receipt_number, b.balance_due_notified_at, b.program_completed_at, b.status, b.created_at, h.name AS hall_name, h.location, p.payment_status
     FROM bookings b
     INNER JOIN halls h ON h.id = b.hall_id
     LEFT JOIN (
         SELECT p1.*
         FROM payments p1
         INNER JOIN (
             SELECT booking_id, MAX(id) AS max_id
             FROM payments
             GROUP BY booking_id
         ) latest_payment ON latest_payment.booking_id = p1.booking_id AND latest_payment.max_id = p1.id
     ) p ON p.booking_id = b.id
     WHERE {$bookingWhereSql}
     ORDER BY b.created_at DESC, b.id DESC"
);
$bookingsStmt->execute($bookingParams);
$bookings = $bookingsStmt->fetchAll();

foreach ($bookings as &$bookingForNotification) {
    $remaining = (float) ($bookingForNotification['remaining_balance_amount'] ?? 0);
    $balanceStatus = strtolower(trim((string) ($bookingForNotification['balance_payment_status'] ?? '')));
    if (false && $remaining > 0 && !in_array($balanceStatus, ['balance due', 'fully paid', 'paid'], true)) {
        $bookingForNotification['balance_payment_status'] = 'Balance Due';
        if (empty($bookingForNotification['balance_due_notified_at'])) {
            create_notification(
                $pdo,
                $userId,
                null,
                'Your remaining hall balance is now due.',
                'The event has ended. Please pay the remaining balance for ' . (string) ($bookingForNotification['hall_name'] ?? 'your hall booking') . '.',
                'my-bookings.php#booking-' . (int) $bookingForNotification['id'],
                'balance_due',
                (int) $bookingForNotification['id']
            );
            $notifyStmt = $pdo->prepare("UPDATE bookings SET balance_payment_status = 'Balance Due', balance_due_notified_at = NOW(), updated_at = NOW() WHERE id = :id AND user_id = :user_id");
            $notifyStmt->execute([
                ':id' => (int) $bookingForNotification['id'],
                ':user_id' => $userId,
            ]);
        }
    }
}
unset($bookingForNotification);

$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Bookings | RIM Event Booking</title>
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
    <style>
        html { font-size: 90%; }

        :root {
            --rim-green: #58b947;
            --rim-green-dark: #3f9633;
            --rim-dark: #2b2d32;
        }

        body {
            font-family: "Times New Roman", Times, serif;
            background: #f3f4f6;
            margin: 0;
            color: #111827;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        a { text-decoration: none; }

        .page-shell {
            padding-top: 7.2rem;
            padding-bottom: 3rem;
            flex: 1;
        }

        .booking-card {
            width: 100vw;
            max-width: 100vw;
            margin: 0;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
            padding: 1.25rem;
            min-height: calc(100vh - 10.2rem);
        }

        .status-msg {
            background: #dcfce7;
            border: 1px solid #86efac;
            color: #14532d;
            padding: 10px;
            border-radius: 6px;
            margin-bottom: 12px;
        }

        .table-wrap {
            overflow-x: auto;
        }

        .booking-filters {
            display: grid;
            grid-template-columns: minmax(210px, 1.4fr) repeat(4, minmax(150px, 0.85fr)) auto;
            gap: 0.65rem;
            align-items: end;
            margin: 1rem 0;
            padding: 0.85rem;
            border: 1px solid #dbe3ee;
            border-radius: 10px;
            background: #f8fafc;
        }

        .booking-filters label {
            display: block;
            margin-bottom: 0.25rem;
            color: #475569;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .booking-filters .form-control,
        .booking-filters .form-select {
            min-height: 40px;
            border-color: #cfd7e2;
            border-radius: 8px;
            font-size: 0.9rem;
        }

        .booking-type-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin: 1rem 0 0;
        }

        .booking-type-tab {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 0.45rem 0.9rem;
            background: #ffffff;
            color: #334155;
            font-weight: 800;
            text-decoration: none;
        }

        .booking-type-tab:hover,
        .booking-type-tab:focus {
            border-color: var(--rim-green);
            color: var(--rim-green);
        }

        .booking-type-tab.active {
            border-color: var(--rim-green);
            background: var(--rim-green);
            color: #ffffff;
        }

        .filter-actions {
            display: flex;
            gap: 0.45rem;
            align-items: center;
        }

        .filter-btn,
        .filter-reset {
            min-height: 40px;
            border-radius: 8px;
            padding: 0.45rem 0.7rem;
            font-weight: 800;
            white-space: nowrap;
        }

        .filter-btn {
            border: 1px solid var(--rim-green);
            background: var(--rim-green);
            color: #fff;
        }

        .filter-reset {
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #334155;
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            padding: 0.2rem 0.6rem;
            font-size: 0.78rem;
            font-weight: 600;
            border: 1px solid transparent;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }

        .status-pill.available,
        .status-pill.confirmed {
            background: #dcfce7;
            border-color: #86efac;
            color: #166534;
        }

        .status-pill.pending {
            background: #fef9c3;
            border-color: #fde68a;
            color: #854d0e;
        }

        .status-pill.paid {
            background: #dbeafe;
            border-color: #93c5fd;
            color: #1d4ed8;
        }

        .status-pill.partial {
            background: #fef3c7;
            border-color: #fbbf24;
            color: #92400e;
        }

        .status-pill.not-approved {
            background: #fee2e2;
            border-color: #fecaca;
            color: #991b1b;
        }

        .status-pill.cancelled {
            background: #f3f4f6;
            border-color: #d1d5db;
            color: #374151;
        }

        .balance-details-cell {
            background: #f8fafc;
            border-top: 0;
        }

        .balance-card {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem;
            border: 1px solid #b8dfaf;
            border-radius: 10px;
            background: #eef8eb;
            overflow-x: auto;
        }

        .balance-card-head {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            flex: 0 0 auto;
        }

        .balance-card-title {
            margin: 0;
            font-weight: 800;
            color: #214a18;
        }

        .balance-grid {
            display: flex;
            align-items: stretch;
            gap: 0.6rem;
            flex: 1 0 auto;
        }

        .balance-metric {
            background: rgba(255, 255, 255, 0.78);
            border: 1px solid #d8efd2;
            border-radius: 8px;
            padding: 0.55rem 0.65rem;
            min-width: 130px;
        }

        .balance-metric small {
            display: block;
            color: #56704f;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .balance-metric strong {
            display: block;
            margin-top: 0.25rem;
            color: #111827;
        }

        .payment-tracker {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .tracker-step {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.35rem 0.6rem;
            border-radius: 999px;
            background: #ffffff;
            color: #475569;
            border: 1px solid #dbe3ee;
            font-size: 0.82rem;
            font-weight: 700;
        }

        .tracker-step.done {
            color: #166534;
            border-color: #86efac;
            background: #dcfce7;
        }

        .tracker-step.pending {
            color: #854d0e;
            border-color: #fde68a;
            background: #fef9c3;
        }

        .balance-pay-btn {
            border: 0;
            border-radius: 999px;
            background: linear-gradient(90deg, var(--rim-green), var(--rim-green-dark));
            color: #ffffff;
            min-height: 36px;
            padding: 0.45rem 0.9rem;
            font-weight: 800;
            white-space: nowrap;
        }

        .balance-pay-btn:disabled {
            background: #9ca3af;
            cursor: not-allowed;
        }

        .details-btn {
            border: 1px solid var(--rim-green);
            background: #fff;
            color: var(--rim-green-dark);
            border-radius: 6px;
            padding: 0.32rem 0.6rem;
            font-size: 0.86rem;
            line-height: 1.2;
            font-weight: 700;
        }

        .details-btn:hover,
        .details-btn:focus,
        .details-btn.is-open {
            background: var(--rim-green);
            color: #fff;
        }

        .balance-overlay,
        .balance-processing-overlay,
        .balance-success-overlay {
            position: fixed;
            inset: 0;
            z-index: 3000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            background: rgba(15, 23, 42, 0.66);
        }

        .balance-overlay.is-open,
        .balance-processing-overlay.is-open,
        .balance-success-overlay.is-open {
            display: flex;
        }

        .balance-modal {
            width: min(100%, 980px);
            max-height: 92vh;
            display: grid;
            grid-template-columns: 290px minmax(0, 1fr);
            overflow: auto;
            border: 4px solid var(--rim-green);
            border-radius: 14px;
            background: #ffffff;
            box-shadow: 0 28px 70px rgba(8, 13, 29, 0.42);
        }

        .balance-modal-side {
            padding: 1rem;
            background: linear-gradient(160deg, #4aa23d 0%, #4ba63e 58%, #58b947 100%);
            color: #ffffff;
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
        }

        .balance-brand {
            display: flex;
            align-items: center;
            gap: 0.58rem;
            font-family: "Times New Roman", Times, serif;
            font-size: 1.45rem;
            line-height: 1.05;
        }

        .balance-brand img {
            width: 36px;
            height: 36px;
            object-fit: contain;
            border-radius: 9px;
            background: rgba(255,255,255,0.94);
            padding: 0.22rem;
        }

        .balance-modal-amount,
        .balance-modal-contact {
            background: rgba(255,255,255,0.94);
            color: #111827;
            border-radius: 10px;
            padding: 0.9rem;
        }

        .balance-modal-amount small {
            display: block;
            color: #475569;
            font-weight: 700;
        }

        .balance-modal-amount strong {
            display: block;
            font-size: 2rem;
            line-height: 1;
            margin-top: 0.35rem;
        }

        .balance-modal-main {
            padding: 0.9rem 1.25rem 1.1rem;
            background: #ffffff;
        }

        .balance-modal-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            margin-bottom: 0.85rem;
            padding-bottom: 0.65rem;
            border-bottom: 1px solid #eceff4;
        }

        .balance-close {
            border: 0;
            background: transparent;
            color: #374151;
            width: 34px;
            height: 34px;
            border-radius: 999px;
        }

        .balance-close:hover,
        .balance-close:focus {
            background: #f3f4f6;
        }

        .balance-methods {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            margin-bottom: 0.85rem;
            color: #334155;
            font-size: 0.88rem;
        }

        .balance-qr-card {
            display: flex;
            align-items: center;
            gap: 0.9rem;
            margin-bottom: 1rem;
            padding: 0.85rem;
            border: 1px solid #eceff4;
            border-radius: 10px;
            background: #fafbff;
        }

        .balance-qr-card img {
            width: 132px;
            height: 132px;
            border: 1px solid #dbe0ea;
            border-radius: 8px;
            object-fit: cover;
            background: #ffffff;
        }

        .balance-payment-panel {
            padding: 0.85rem;
            border: 1px solid #eceff4;
            border-radius: 10px;
            background: #ffffff;
        }

        .balance-payment-panel label {
            display: block;
            margin-bottom: 0.45rem;
            font-weight: 800;
        }

        .balance-payment-panel input {
            width: 100%;
            min-height: 44px;
            margin-bottom: 0.65rem;
            border: 1px solid #c6cedb;
            border-radius: 8px;
            padding: 0.55rem 0.7rem;
        }

        .balance-submit-btn {
            width: 100%;
            min-height: 44px;
            border: 0;
            border-radius: 9px;
            background: #080d27;
            color: #ffffff;
            font-weight: 800;
        }

        .payment-request-overlay {
            position: fixed;
            inset: 0;
            z-index: 3050;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            background: rgba(15, 23, 42, 0.68);
            backdrop-filter: blur(7px);
        }

        .payment-request-overlay.is-open {
            display: flex;
            animation: fadeIn 180ms ease both;
        }

        .payment-request-modal {
            width: min(100%, 980px);
            max-height: 92vh;
            overflow: auto;
            border-radius: 12px;
            background: #ffffff;
            box-shadow: 0 28px 72px rgba(15, 23, 42, 0.34);
            display: grid;
            grid-template-columns: 0.95fr 1.25fr;
            animation: modalRise 220ms ease both;
        }

        .payment-request-summary {
            padding: 1.25rem;
            background: #0f172a;
            color: #ffffff;
        }

        .payment-request-summary h2,
        .payment-request-form h2 {
            margin: 0 0 0.35rem;
            font-size: 1.15rem;
            font-weight: 900;
        }

        .payment-request-summary p {
            margin: 0;
            color: rgba(255,255,255,0.76);
        }

        .payment-qr-card {
            margin-top: 1rem;
            padding: 0.85rem;
            border: 1px solid rgba(255,255,255,0.16);
            border-radius: 10px;
            background: rgba(255,255,255,0.08);
        }

        .payment-qr-card img {
            display: block;
            width: min(190px, 100%);
            aspect-ratio: 1;
            margin: 0 auto 0.7rem;
            border-radius: 8px;
            object-fit: cover;
            background: #ffffff;
            padding: 0.35rem;
        }

        .payment-qr-card strong {
            display: block;
            color: #ffffff;
            text-align: center;
        }

        .payment-qr-card span {
            display: block;
            margin-top: 0.2rem;
            color: rgba(255,255,255,0.72);
            text-align: center;
            font-size: 0.85rem;
        }

        .payment-summary-list {
            margin-top: 1rem;
            border: 1px solid rgba(255,255,255,0.14);
            border-radius: 10px;
            overflow: hidden;
        }

        .payment-summary-list div {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            padding: 0.72rem 0.85rem;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .payment-summary-list div:last-child {
            border-bottom: 0;
        }

        .payment-summary-list .final {
            background: rgba(88, 185, 71, 0.18);
            color: #bbf7d0;
            font-size: 1.05rem;
            font-weight: 900;
        }

        .payment-request-form {
            padding: 1.25rem;
        }

        .payment-close-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .payment-close-btn {
            width: 38px;
            height: 38px;
            border: 1px solid #dbe3ee;
            border-radius: 10px;
            background: #ffffff;
            color: #334155;
        }

        .payment-field-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.85rem;
        }

        .payment-field-grid .full {
            grid-column: 1 / -1;
        }

        .payment-form-field label {
            display: block;
            margin-bottom: 0.35rem;
            color: #475569;
            font-size: 0.82rem;
            font-weight: 800;
        }

        .payment-form-field input,
        .payment-form-field select,
        .payment-form-field textarea {
            width: 100%;
            min-height: 44px;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            padding: 0.58rem 0.72rem;
            outline: none;
            transition: border-color 160ms ease, box-shadow 160ms ease;
        }

        .payment-form-field input:focus,
        .payment-form-field select:focus,
        .payment-form-field textarea:focus {
            border-color: var(--rim-green);
            box-shadow: 0 0 0 3px rgba(88, 185, 71, 0.16);
        }

        .payment-proof-drop {
            border: 1px dashed #94a3b8;
            border-radius: 10px;
            padding: 0.85rem;
            background: #f8fafc;
        }

        .payment-preview {
            display: none;
            margin-top: 0.65rem;
            padding: 0.65rem;
            border-radius: 8px;
            background: #ffffff;
            border: 1px solid #dbe3ee;
        }

        .payment-preview.is-visible {
            display: block;
        }

        .payment-preview img {
            display: block;
            max-width: 100%;
            max-height: 180px;
            object-fit: contain;
            border-radius: 6px;
        }

        .payment-upload-progress {
            display: none;
            height: 7px;
            margin-top: 0.65rem;
            overflow: hidden;
            border-radius: 999px;
            background: #e2e8f0;
        }

        .payment-upload-progress.is-active {
            display: block;
        }

        .payment-upload-progress span {
            display: block;
            width: 45%;
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, var(--rim-green), #2563eb);
            animation: uploadSweep 980ms ease-in-out infinite;
        }

        .payment-modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 0.65rem;
            margin-top: 1rem;
        }

        .payment-submit-btn,
        .payment-cancel-btn {
            min-height: 42px;
            border-radius: 9px;
            padding: 0.55rem 0.95rem;
            font-weight: 900;
        }

        .payment-submit-btn {
            border: 1px solid var(--rim-green);
            background: var(--rim-green);
            color: #ffffff;
        }

        .payment-cancel-btn {
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #334155;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes modalRise {
            from { opacity: 0; transform: translateY(14px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        @keyframes uploadSweep {
            0% { transform: translateX(-120%); }
            100% { transform: translateX(240%); }
        }

        .balance-processing-card,
        .balance-success-card {
            width: min(100%, 560px);
            border-radius: 14px;
            background: #ffffff;
            text-align: center;
            padding: 2rem 1.2rem 1.35rem;
            box-shadow: 0 20px 45px rgba(10, 14, 29, 0.34);
        }

        .balance-success-card {
            background: linear-gradient(165deg, #02a84f 0%, #06b15b 100%);
            color: #ffffff;
        }

        .balance-spinner {
            width: 68px;
            height: 68px;
            margin: 1rem auto;
            border-radius: 50%;
            border: 6px solid #f3d66a;
            border-top-color: #ffcc00;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        .status-pill.none {
            background: #e5e7eb;
            border-color: #cbd5e1;
            color: #475569;
        }

        .action-group {
            display: flex;
            align-items: center;
            gap: 0.45rem;
        }

        .edit-btn {
            border: 1px solid #2563eb;
            background: #fff;
            color: #2563eb;
            border-radius: 6px;
            padding: 0.3rem 0.65rem;
            font-size: 0.8rem;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .edit-btn:hover,
        .edit-btn:focus {
            background: #2563eb;
            color: #fff;
        }

        .edit-btn[aria-disabled="true"] {
            border-color: #9ca3af;
            color: #9ca3af;
            cursor: not-allowed;
            pointer-events: none;
        }

        .cancel-btn {
            border: 1px solid #dc2626;
            background: #fff;
            color: #dc2626;
            border-radius: 6px;
            padding: 0.3rem 0.65rem;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .cancel-btn:hover,
        .cancel-btn:focus {
            background: #dc2626;
            color: #fff;
        }

        .cancel-btn[disabled] {
            border-color: #9ca3af;
            color: #9ca3af;
            cursor: not-allowed;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: #fff;
            border: 1px solid #e5e7eb;
        }

        th,
        td {
            text-align: left;
            padding: 10px;
            border-bottom: 1px solid #e5e7eb;
            font-size: 14px;
            white-space: nowrap;
        }

        th { background: #f9fafb; }

        .footer {
            background: var(--rim-dark);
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
            text-decoration: none;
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

        @media (max-width: 767px) {
            .booking-card {
                padding: 1rem;
            }

            .booking-filters {
                grid-template-columns: 1fr;
            }

            .filter-actions {
                justify-content: flex-start;
                flex-wrap: wrap;
            }

            .balance-grid {
                flex-direction: column;
            }

            .balance-card {
                align-items: stretch;
                flex-direction: column;
            }

            .balance-modal {
                grid-template-columns: 1fr;
            }

            .payment-request-modal,
            .payment-field-grid {
                grid-template-columns: 1fr;
            }

            .balance-qr-card {
                display: grid;
                justify-items: center;
                text-align: center;
            }
        }
    </style>
    <?php if (is_logged_in() && (string) current_user_role() === 'accountant'): ?>
        <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <?php endif; ?>
    <link rel="stylesheet" href="navbar.css">
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php $activePage = 'my-bookings'; ?>
    <?php if (is_logged_in() && (string) current_user_role() === 'guard'): ?>
        <?php require __DIR__ . '/guard-navbar.php'; ?>
    <?php elseif (is_logged_in() && (string) current_user_role() === 'accountant'): ?>
        <?php require __DIR__ . '/accountant-navbar.php'; ?>
    <?php else: ?>
        <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
            <div class="container">
                <a class="navbar-brand d-flex align-items-center gap-2" href="home.php">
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
                    <?php require __DIR__ . '/public-navbar-links.php'; ?>
                </div>
            </div>
        </nav>
    <?php endif; ?>

    <main class="page-shell">
        <div class="booking-card">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h1 class="h3 mb-1">My Bookings</h1>
                        <div class="text-muted">
                            <?php echo htmlspecialchars((string) ($user['name'] ?? 'User'), ENT_QUOTES, 'UTF-8'); ?>
                            (<?php echo htmlspecialchars((string) ($user['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>)
                        </div>
                    </div>
                    <a href="book.php" class="btn btn-outline-success">New Booking</a>
                </div>

                <?php if ($success !== ''): ?>
                    <div class="status-msg"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>

                <?php if ($error !== ''): ?>
                    <div class="status-msg" style="background:#fee2e2;border-color:#fecaca;color:#7f1d1d;">
                        <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <?php if ($showBookingTypeFilters): ?>
                    <div class="booking-type-tabs" aria-label="Booking payment requirement filters">
                        <a class="booking-type-tab <?php echo $filterBookingType === 'internal' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($internalTypeUrl, ENT_QUOTES, 'UTF-8'); ?>">Internal</a>
                        <a class="booking-type-tab <?php echo $filterBookingType === 'external' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($externalTypeUrl, ENT_QUOTES, 'UTF-8'); ?>">External</a>
                    </div>
                <?php endif; ?>

                <form class="booking-filters" method="get" action="my-bookings.php">
                    <?php if ($filterBookingType !== 'all'): ?>
                        <input type="hidden" name="booking_type" value="<?php echo htmlspecialchars($filterBookingType, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php endif; ?>
                    <div>
                        <label for="bookingFilterSearch">Search</label>
                        <input id="bookingFilterSearch" class="form-control" type="search" name="q" value="<?php echo htmlspecialchars($filterSearch, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Hall, location, event">
                    </div>
                    <div>
                        <label for="bookingFilterStatus">Status</label>
                        <select id="bookingFilterStatus" class="form-select" name="status">
                            <option value="all" <?php echo $filterStatus === 'all' ? 'selected' : ''; ?>>All status</option>
                            <option value="pending" <?php echo $filterStatus === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="approved" <?php echo $filterStatus === 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="cancelled" <?php echo $filterStatus === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>
                    <div>
                        <label for="bookingFilterPayment">Payment</label>
                        <select id="bookingFilterPayment" class="form-select" name="payment">
                            <option value="all" <?php echo $filterPayment === 'all' ? 'selected' : ''; ?>>All payments</option>
                            <option value="pending" <?php echo $filterPayment === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="approved" <?php echo $filterPayment === 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="partial" <?php echo $filterPayment === 'partial' ? 'selected' : ''; ?>>Partially paid</option>
                            <option value="full" <?php echo $filterPayment === 'full' ? 'selected' : ''; ?>>Fully paid</option>
                            <option value="balance_due" <?php echo $filterPayment === 'balance_due' ? 'selected' : ''; ?>>Balance due</option>
                        </select>
                    </div>
                    <div>
                        <label for="bookingFilterFrom">From</label>
                        <input id="bookingFilterFrom" class="form-control" type="date" name="date_from" value="<?php echo htmlspecialchars($filterDateFrom, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div>
                        <label for="bookingFilterTo">To</label>
                        <input id="bookingFilterTo" class="form-control" type="date" name="date_to" value="<?php echo htmlspecialchars($filterDateTo, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="filter-actions">
                        <button class="filter-btn" type="submit">Filter</button>
                        <?php if ($hasBookingFilters): ?>
                            <a class="filter-reset" href="my-bookings.php">Reset</a>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if (empty($bookings)): ?>
                    <p class="mb-0"><?php echo $hasBookingFilters ? 'No bookings match your filters.' : 'No bookings yet.'; ?></p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Hall</th>
                                    <th>Location</th>
                                    <th>Booking Date</th>
                                    <th>Event Date</th>
                                    <th>Time</th>
                                    <th>Payment</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $booking): ?>
                                    <?php
                                        $status = strtolower((string) ($booking['status'] ?? ''));
                                        $statusLabel = $status === '' ? 'unknown' : str_replace(['-', '_'], ' ', $status);
                                        $statusClass = in_array($status, ['approved', 'confirmed', 'payment_confirmed', 'booking confirmed'], true)
                                            ? 'confirmed'
                                            : (in_array($status, ['paid', 'awaiting_accountant_verification', 'payment_submitted', 'admin_booking_approval'], true) ? 'paid' : (in_array($status, ['pending_payment', 'pending', 'pending_admin_approval', 'payment_requested', 'payment_pending', 'cancellation_requested', 'refund_processing'], true) ? 'pending' : (in_array($status, ['cancelled', 'canceled', 'booking_cancelled'], true) ? 'cancelled' : 'pending')));
                                        $paymentStatusRaw = strtolower(trim((string) ($booking['payment_status'] ?? '')));
                                        $bookingAmount = (float) ($booking['total_price'] ?? 0);
                                        $isInternalBooking = $bookingAmount <= 0;
                                        $isExternalBooking = !$isInternalBooking;
                                        $isFreeBooking = $isInternalBooking || $paymentStatusRaw === '-' || $paymentStatusRaw === '';
                                        if ($status === 'pending_payment' && $isFreeBooking) {
                                            $statusLabel = 'pending admin approval';
                                        } elseif ($status === 'pending_admin_approval') {
                                            $statusLabel = 'pending admin review';
                                        } elseif (in_array($status, ['approved', 'confirmed', 'booking confirmed'], true)) {
                                            $statusLabel = 'booking confirmed';
                                        } elseif ($status === 'admin_booking_approval') {
                                            $statusLabel = 'admin booking approval';
                                        } elseif (in_array($status, ['payment_requested', 'payment_pending'], true)) {
                                            $statusLabel = 'payment pending';
                                        } elseif ($status === 'payment_submitted') {
                                            $statusLabel = 'payment under verification';
                                        } elseif ($status === 'cancellation_requested') {
                                            $statusLabel = 'cancellation requested';
                                        } elseif ($status === 'refund_processing') {
                                            $statusLabel = 'refund processing';
                                        } elseif ($status === 'booking_cancelled') {
                                            $statusLabel = 'booking cancelled';
                                        }
                                        if ($isInternalBooking) {
                                            $paymentClass = '';
                                            $paymentLabel = '-';
                                        } elseif (in_array($status, ['approved', 'confirmed', 'booking confirmed', 'payment_confirmed'], true)) {
                                            $paymentClass = 'paid';
                                            $paymentLabel = 'PAYMENT SUCCESSFUL';
                                        } elseif ($paymentStatusRaw === '-' || $paymentStatusRaw === '') {
                                            $paymentClass = '';
                                            $paymentLabel = '';
                                        } elseif ($paymentStatusRaw === 'payment approved' || $paymentStatusRaw === 'payment verified by accountant') {
                                            $paymentClass = 'paid';
                                            $paymentLabel = 'PAYMENT SUCCESSFUL';
                                        } elseif ($paymentStatusRaw === 'payment submitted') {
                                            $paymentClass = 'pending';
                                            $paymentLabel = 'PAYMENT UNDER VERIFICATION';
                                        } elseif ($paymentStatusRaw === 'payment rejected') {
                                            $paymentClass = 'cancelled';
                                            $paymentLabel = 'Payment Rejected';
                                        } elseif ($paymentStatusRaw === 'partially paid') {
                                            $paymentClass = 'paid';
                                            $paymentLabel = 'Paid';
                                        } elseif (in_array($paymentStatusRaw, ['fully paid', 'paid', 'completed', 'confirmed', 'payment_confirmed', 'payment confirmed', 'approved'], true)) {
                                            $paymentClass = 'paid';
                                            $paymentLabel = $paymentStatusRaw === 'fully paid' ? 'Fully Paid' : 'Paid';
                                        } elseif ($paymentStatusRaw === 'balance payment submitted') {
                                            $paymentClass = 'paid';
                                            $paymentLabel = 'Paid';
                                        } elseif ($paymentStatusRaw === 'pending payment') {
                                            $paymentClass = 'pending';
                                            $paymentLabel = 'PENDING PAYMENT';
                                        } elseif (in_array($paymentStatusRaw, ['cancelled', 'refunded'], true)) {
                                            $paymentClass = 'cancelled';
                                            $paymentLabel = ucwords(str_replace(['_', '-'], ' ', $paymentStatusRaw));
                                        } else {
                                            $paymentClass = 'pending';
                                            $paymentLabel = ucwords(str_replace(['_', '-'], ' ', $booking['payment_status'] ?? ''));
                                        }
                                        $canPayRequested = in_array($status, ['payment_requested', 'payment_pending'], true) && (float) ($booking['final_amount'] ?? $booking['total_price'] ?? 0) > 0;
                                        $accountantRemarks = trim((string) ($booking['admin_notes'] ?? ''));
                                        $canEdit = !$isExternalBooking && in_array($status, ['pending', 'pending_admin_approval', 'pending_payment', 'pending_admin_approval', 'payment_requested', 'payment_pending'], true);
                                        $canViewBooking = in_array($status, ['approved', 'confirmed', 'booking confirmed', 'booking_confirmed'], true);
                                        $canCancel = in_array($status, ['approved', 'confirmed', 'booking confirmed'], true);
                                        $totalAmount = (float) ($booking['total_price'] ?? 0);
                                        $advancePaid = (float) ($booking['advance_paid_amount'] ?? 0);
                                        if ($advancePaid <= 0) {
                                            $advancePaid = (float) ($booking['payment_amount'] ?? 0);
                                        }
                                        $remainingBalance = (float) ($booking['remaining_balance_amount'] ?? 0);
                                        if ($remainingBalance <= 0 && $totalAmount > $advancePaid) {
                                            $remainingBalance = max(0.0, $totalAmount - $advancePaid);
                                        }
                                        $eventEndValue = trim((string) ($booking['end_date'] ?: $booking['event_date'])) . ' ' . trim((string) ($booking['event_time'] ?: '23:59'));
                                        $eventEnded = strtotime($eventEndValue) !== false && strtotime($eventEndValue) <= time();
                                        $balanceStatusRaw = strtolower(trim((string) ($booking['balance_payment_status'] ?? 'Not Due')));
                                        $balanceSubmitted = in_array($balanceStatusRaw, ['balance payment submitted', 'pending confirmation', 'awaiting accountant confirmation'], true);
                                        $balanceFullyPaid = $totalAmount > 0 && $remainingBalance <= 0 && ($advancePaid >= $totalAmount || in_array($balanceStatusRaw, ['fully paid', 'paid'], true));
                                        $balanceDue = $remainingBalance > 0 && !$balanceFullyPaid && !$balanceSubmitted;
                                        $dueDateLabel = $booking['balance_due_at'] ?: $eventEndValue;
                                        $showPaymentRequestCard = $canPayRequested;
                                        $canViewVoucher = in_array($status, ['approved', 'confirmed', 'booking confirmed'], true) && in_array($paymentStatusRaw, [
                                            'payment approved',
                                            'payment verified by accountant',
                                            'payment successful',
                                            'payment_successful',
                                            'paid',
                                            'confirmed',
                                            'payment_confirmed',
                                            'payment confirmed',
                                            'approved',
                                            'fully paid',
                                        ], true);
                                        $showBalanceCard = false;
                                    ?>
                                    <tr id="booking-<?php echo (int) ($booking['id'] ?? 0); ?>" data-booking-id="<?php echo (int) ($booking['id'] ?? 0); ?>">
                                        <td><?php echo htmlspecialchars((string) ($booking['hall_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($booking['location'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($booking['created_at'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($booking['event_date'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($booking['event_time'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td>
                                            <?php if ($isInternalBooking): ?>
                                                <span class="date-time">-</span>
                                            <?php elseif ($paymentLabel !== ''): ?>
                                                <span class="status-pill <?php echo htmlspecialchars($paymentClass, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($paymentLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php else: ?>
                                                <span class="date-time">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status-pill <?php echo htmlspecialchars($statusClass, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                        </td>
                                        <td>
                                            <div class="action-group">
                                                <?php if ($showBalanceCard): ?>
                                                    <button type="button" class="details-btn" data-balance-details-toggle data-target="balance-details-<?php echo (int) $booking['id']; ?>">Details</button>
                                                <?php endif; ?>

                                                <?php if ($canEdit): ?>
                                                    <a class="edit-btn" href="book.php?booking_id=<?php echo (int) $booking['id']; ?>">Edit</a>
                                                <?php elseif (!$isExternalBooking && !$canViewBooking): ?>
                                                    <span class="edit-btn" aria-disabled="true">Edit</span>
                                                <?php endif; ?>

                                                <?php if ($canViewVoucher): ?>
                                                    <a class="details-btn" href="voucher.php?id=<?php echo (int) $booking['id']; ?>"><i class="bi bi-eye"></i> View</a>
                                                <?php endif; ?>

                                                <?php if ($canPayRequested): ?>
                                                    <button
                                                        class="details-btn"
                                                        type="button"
                                                        data-payment-open
                                                        data-booking-id="<?php echo (int) $booking['id']; ?>"
                                                        data-hall="<?php echo htmlspecialchars((string) ($booking['hall_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-description="<?php echo htmlspecialchars((string) ($booking['payment_description'] ?? 'Please complete your hall booking payment.'), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-original="<?php echo htmlspecialchars(number_format((float) ($booking['original_amount'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-gst-rate="<?php echo htmlspecialchars(number_format((float) ($booking['gst_percentage'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-gst-amount="<?php echo htmlspecialchars(number_format((float) ($booking['gst_amount'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-discount-rate="<?php echo htmlspecialchars(number_format((float) ($booking['discount_percentage'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-discount-amount="<?php echo htmlspecialchars(number_format((float) ($booking['discount_amount'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-final="<?php echo htmlspecialchars(number_format((float) ($booking['final_amount'] ?? $booking['total_price'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                    >Pay Now</button>
                                                <?php endif; ?>

                                                <?php if ($canCancel): ?>
                                                    <form method="post" action="my-bookings.php" onsubmit="return rimBookingConfirmSubmit(event, this, 'Request cancellation for this confirmed booking?');" class="m-0">
                                                        <input type="hidden" name="action" value="cancel_booking">
                                                        <input type="hidden" name="booking_id" value="<?php echo (int) $booking['id']; ?>">
                                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($bookingCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                                        <button type="submit" class="cancel-btn">Cancel Booking</button>
                                                    </form>
                                                <?php else: ?>
                                                    <button type="button" class="cancel-btn" disabled>Cancel</button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php if ($showPaymentRequestCard): ?>
                                    <tr>
                                        <td colspan="8" class="balance-details-cell">
                                            <div class="balance-card">
                                                <div class="balance-card-head">
                                                    <div>
                                                        <p class="balance-card-title">Payment Request</p>
                                                        <p class="mb-0 text-muted"><?php echo htmlspecialchars((string) ($booking['payment_description'] ?? 'Please complete your hall booking payment.'), ENT_QUOTES, 'UTF-8'); ?></p>
                                                        <?php if ($paymentStatusRaw === 'payment rejected' && $accountantRemarks !== ''): ?>
                                                            <p class="mb-0 text-danger">Accountant remarks: <?php echo htmlspecialchars($accountantRemarks, ENT_QUOTES, 'UTF-8'); ?></p>
                                                        <?php endif; ?>
                                                    </div>
                                                    <button
                                                        class="balance-pay-btn"
                                                        type="button"
                                                        data-payment-open
                                                        data-booking-id="<?php echo (int) $booking['id']; ?>"
                                                        data-hall="<?php echo htmlspecialchars((string) ($booking['hall_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-description="<?php echo htmlspecialchars((string) ($booking['payment_description'] ?? 'Please complete your hall booking payment.'), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-original="<?php echo htmlspecialchars(number_format((float) ($booking['original_amount'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-gst-rate="<?php echo htmlspecialchars(number_format((float) ($booking['gst_percentage'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-gst-amount="<?php echo htmlspecialchars(number_format((float) ($booking['gst_amount'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-discount-rate="<?php echo htmlspecialchars(number_format((float) ($booking['discount_percentage'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-discount-amount="<?php echo htmlspecialchars(number_format((float) ($booking['discount_amount'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-final="<?php echo htmlspecialchars(number_format((float) ($booking['final_amount'] ?? $booking['total_price'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                    >Pay Now</button>
                                                </div>
                                                <div class="balance-grid">
                                                    <div class="balance-metric"><small>Original Amount</small><strong>Nu <?php echo number_format((float) ($booking['original_amount'] ?? 0), 2); ?></strong></div>
                                                    <div class="balance-metric"><small>GST</small><strong><?php echo number_format((float) ($booking['gst_percentage'] ?? 0), 2); ?>% / Nu <?php echo number_format((float) ($booking['gst_amount'] ?? 0), 2); ?></strong></div>
                                                    <div class="balance-metric"><small>Subtotal</small><strong>Nu <?php echo number_format((float) ($booking['subtotal_amount'] ?? 0), 2); ?></strong></div>
                                                    <div class="balance-metric"><small>Discount</small><strong><?php echo number_format((float) ($booking['discount_percentage'] ?? 0), 2); ?>% / Nu <?php echo number_format((float) ($booking['discount_amount'] ?? 0), 2); ?></strong></div>
                                                    <div class="balance-metric"><small>Final Amount to Pay</small><strong>Nu <?php echo number_format((float) ($booking['final_amount'] ?? $booking['total_price'] ?? 0), 2); ?></strong></div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                    <?php if ($showBalanceCard): ?>
                                    <tr id="balance-details-<?php echo (int) $booking['id']; ?>" hidden>
                                        <td colspan="8" class="balance-details-cell">
                                            <div class="balance-card">
                                                <div class="balance-card-head">
                                                    <div>
                                                        <p class="balance-card-title">Booking Details &amp; Payment Summary</p>
                                                        <div class="payment-tracker mt-2">
                                                            <span class="tracker-step done"><i class="bi bi-check-circle-fill"></i>Advance Paid</span>
                                                            <span class="tracker-step <?php echo $eventEnded ? 'done' : 'pending'; ?>"><i class="bi <?php echo $eventEnded ? 'bi-check-circle-fill' : 'bi-hourglass-split'; ?>"></i>Event Completed</span>
                                                            <span class="tracker-step <?php echo $balanceDue || $balanceSubmitted ? 'pending' : ($balanceFullyPaid ? 'done' : ''); ?>"><i class="bi <?php echo $balanceFullyPaid ? 'bi-check-circle-fill' : 'bi-hourglass-split'; ?>"></i><?php echo $balanceFullyPaid ? 'Fully Paid' : ($balanceSubmitted ? 'Waiting Confirmation' : 'Balance Pending'); ?></span>
                                                        </div>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        class="balance-pay-btn"
                                                        data-balance-pay
                                                        data-booking-id="<?php echo (int) $booking['id']; ?>"
                                                        data-amount="<?php echo htmlspecialchars(number_format($remainingBalance, 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-hall="<?php echo htmlspecialchars((string) ($booking['hall_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                        data-due="<?php echo htmlspecialchars((string) $dueDateLabel, ENT_QUOTES, 'UTF-8'); ?>"
                                                        <?php echo $balanceDue ? '' : 'disabled'; ?>
                                                    >
                                                        <?php echo $balanceDue ? 'Pay Remaining Balance' : ($balanceFullyPaid ? 'Balance Paid' : ($balanceSubmitted ? 'Waiting Confirmation' : 'No Balance Due')); ?>
                                                    </button>
                                                </div>

                                                <div class="balance-grid">
                                                    <div class="balance-metric"><small>Total Amount</small><strong>Nu <?php echo number_format($totalAmount, 2); ?></strong></div>
                                                    <div class="balance-metric"><small>Advance Paid</small><strong>Nu <?php echo number_format($advancePaid, 2); ?></strong></div>
                                                    <div class="balance-metric"><small>Remaining Balance</small><strong>Nu <?php echo number_format($remainingBalance, 2); ?></strong></div>
                                                    <div class="balance-metric"><small>Due Date</small><strong><?php echo htmlspecialchars((string) $dueDateLabel, ENT_QUOTES, 'UTF-8'); ?></strong></div>
                                                    <div class="balance-metric"><small>Payment Status</small><strong><?php echo htmlspecialchars($balanceFullyPaid ? 'Fully Paid' : ($balanceSubmitted ? 'Waiting for Accountant Confirmation' : ($balanceDue ? 'Balance Due' : 'Partially Paid')), ENT_QUOTES, 'UTF-8'); ?></strong></div>
                                                </div>
                                                <?php if ($balanceFullyPaid && !empty($booking['balance_receipt_number'])): ?>
                                                    <div class="balance-metric">
                                                        <small>Final Receipt / Invoice</small>
                                                        <strong><?php echo htmlspecialchars((string) $booking['balance_receipt_number'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
        </div>
    </main>

    <div class="payment-request-overlay" id="paymentRequestOverlay" aria-hidden="true">
        <div class="payment-request-modal" role="dialog" aria-modal="true" aria-labelledby="paymentRequestTitle">
            <aside class="payment-request-summary">
                <h2>Payment Summary</h2>
                <p id="paymentSummaryDescription">Please complete your hall booking payment.</p>
                <div class="payment-qr-card">
                    <img src="images/qrcode.jpeg" alt="Online payment QR code">
                    <strong>Online Payment QR</strong>
                    <span>Scan this code for online payment, then submit the receipt below.</span>
                </div>
                <div class="payment-summary-list">
                    <div><span>Original Amount</span><strong id="summaryOriginal">Nu 0.00</strong></div>
                    <div><span>GST <span id="summaryGstRate">0.00%</span></span><strong id="summaryGstAmount">Nu 0.00</strong></div>
                    <div><span>Discount <span id="summaryDiscountRate">0.00%</span></span><strong id="summaryDiscountAmount">Nu 0.00</strong></div>
                    <div class="final"><span>Final Amount to Pay</span><strong id="summaryFinal">Nu 0.00</strong></div>
                </div>
            </aside>
            <section class="payment-request-form">
                <div class="payment-close-row">
                    <div>
                        <h2 id="paymentRequestTitle">Submit Payment</h2>
                        <div class="text-muted" id="paymentRequestHall">-</div>
                    </div>
                    <button class="payment-close-btn" type="button" data-payment-close aria-label="Cancel Payment"><i class="bi bi-x-lg"></i></button>
                </div>
                <form id="requestedPaymentForm" method="post" action="my-bookings.php" enctype="multipart/form-data" novalidate>
                    <input type="hidden" name="action" value="submit_requested_payment">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($bookingCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="booking_id" id="paymentBookingId" value="">
                    <div class="payment-field-grid">
                        <div class="payment-form-field">
                            <label for="paymentMethod">Payment Method</label>
                            <select id="paymentMethod" name="payment_method" required>
                                <option value="">Select method</option>
                                <option value="Online Payment">Online Payment</option>
                                <option value="Cash Payment">Cash Payment</option>
                            </select>
                        </div>
                        <div class="payment-form-field">
                            <label for="paymentJournalNumber">Journal Number</label>
                            <input id="paymentJournalNumber" name="journal_number" type="text" required autocomplete="off" placeholder="Enter journal number">
                        </div>
                        <div class="payment-form-field full">
                            <label for="paymentProof">Payment Screenshot / Receipt</label>
                            <div class="payment-proof-drop">
                                <input id="paymentProof" name="payment_proof" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" required>
                                <div class="small text-muted mt-2">JPG, PNG, WEBP, or PDF. Maximum 5 MB.</div>
                                <div class="payment-upload-progress" id="paymentUploadProgress"><span></span></div>
                                <div class="payment-preview" id="paymentPreview"></div>
                            </div>
                        </div>
                        <div class="payment-form-field full">
                            <label for="paymentNotes">Payment Notes (optional)</label>
                            <textarea id="paymentNotes" name="payment_notes" rows="3" placeholder="Optional note for accountant"></textarea>
                        </div>
                    </div>
                    <div class="payment-modal-actions">
                        <button class="payment-cancel-btn" type="button" data-payment-close>Cancel Payment</button>
                        <button class="payment-submit-btn" type="submit">Submit Payment</button>
                    </div>
                </form>
            </section>
        </div>
    </div>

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
    <script>
        (function () {
            var overlay = document.getElementById('paymentRequestOverlay');
            var form = document.getElementById('requestedPaymentForm');
            var bookingIdInput = document.getElementById('paymentBookingId');
            var proofInput = document.getElementById('paymentProof');
            var preview = document.getElementById('paymentPreview');
            var progress = document.getElementById('paymentUploadProgress');
            var maxUploadSize = 5 * 1024 * 1024;
            var allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

            function money(value) {
                return 'Nu ' + (Number(value) || 0).toFixed(2);
            }

            function setText(id, value) {
                var el = document.getElementById(id);
                if (el) el.textContent = value;
            }

            function closePayment() {
                if (!overlay) return;
                overlay.classList.remove('is-open');
                overlay.setAttribute('aria-hidden', 'true');
                if (form) form.reset();
                if (preview) {
                    preview.classList.remove('is-visible');
                    preview.innerHTML = '';
                }
                if (progress) progress.classList.remove('is-active');
            }

            function openPayment(button) {
                if (!overlay || !bookingIdInput) return;
                bookingIdInput.value = button.dataset.bookingId || '';
                setText('paymentRequestHall', button.dataset.hall || '-');
                setText('paymentSummaryDescription', button.dataset.description || 'Please complete your hall booking payment.');
                setText('summaryOriginal', money(button.dataset.original));
                setText('summaryGstRate', (Number(button.dataset.gstRate) || 0).toFixed(2) + '%');
                setText('summaryGstAmount', money(button.dataset.gstAmount));
                setText('summaryDiscountRate', (Number(button.dataset.discountRate) || 0).toFixed(2) + '%');
                setText('summaryDiscountAmount', money(button.dataset.discountAmount));
                setText('summaryFinal', money(button.dataset.final));
                overlay.classList.add('is-open');
                overlay.setAttribute('aria-hidden', 'false');
                var method = document.getElementById('paymentMethod');
                if (method) method.focus();
            }

            document.addEventListener('click', function (event) {
                var openButton = event.target.closest && event.target.closest('[data-payment-open]');
                if (openButton) {
                    event.preventDefault();
                    openPayment(openButton);
                    return;
                }

                if (event.target.closest && event.target.closest('[data-payment-close]')) {
                    event.preventDefault();
                    closePayment();
                }
            });

            if (overlay) {
                overlay.addEventListener('click', function (event) {
                    if (event.target === overlay) closePayment();
                });
            }

            if (proofInput) {
                proofInput.addEventListener('change', function () {
                    var file = proofInput.files && proofInput.files[0] ? proofInput.files[0] : null;
                    if (preview) {
                        preview.classList.remove('is-visible');
                        preview.innerHTML = '';
                    }
                    if (progress) progress.classList.remove('is-active');
                    if (!file) return;

                    if (!allowedTypes.includes(file.type) || file.size > maxUploadSize) {
                        alert(file.size > maxUploadSize ? 'Payment proof must be 5 MB or smaller.' : 'Only image or PDF payment proof is allowed.');
                        proofInput.value = '';
                        return;
                    }

                    if (progress) progress.classList.add('is-active');
                    window.setTimeout(function () {
                        if (progress) progress.classList.remove('is-active');
                    }, 900);

                    if (!preview) return;
                    preview.classList.add('is-visible');
                    if (file.type.indexOf('image/') === 0) {
                        var image = document.createElement('img');
                        image.alt = 'Payment proof preview';
                        image.src = URL.createObjectURL(file);
                        preview.appendChild(image);
                    } else {
                        preview.innerHTML = '<strong>PDF selected:</strong> ' + file.name;
                    }
                });
            }

            if (form) {
                form.addEventListener('submit', function (event) {
                    var method = document.getElementById('paymentMethod');
                    var journal = document.getElementById('paymentJournalNumber');
                    var file = proofInput && proofInput.files ? proofInput.files[0] : null;
                    if (!bookingIdInput.value || !method.value || !journal.value.trim() || !file) {
                        event.preventDefault();
                        alert('Please complete payment method, journal number, and receipt upload before submitting.');
                        return;
                    }
                    if (!allowedTypes.includes(file.type) || file.size > maxUploadSize) {
                        event.preventDefault();
                        alert(file.size > maxUploadSize ? 'Payment proof must be 5 MB or smaller.' : 'Only image or PDF payment proof is allowed.');
                    }
                });
            }

            window.rimBookingConfirmSubmit = function (event, submitForm, message) {
                if (event) {
                    event.preventDefault();
                }

                var confirmAction = window.rimConfirm
                    ? window.rimConfirm(message)
                    : Promise.resolve(window.confirm(message));

                confirmAction.then(function (confirmed) {
                    if (confirmed && submitForm) {
                        HTMLFormElement.prototype.submit.call(submitForm);
                    }
                });

                return false;
            };
        })();
    </script>
</body>
</html>
