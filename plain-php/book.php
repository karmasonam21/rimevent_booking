<?php
declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/notifications.php';

error_reporting(E_ALL);
$isAjaxBookingRequest = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
    && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest';
ini_set('display_errors', $isAjaxBookingRequest ? '0' : '1');
ini_set('log_errors', '1');

if ($isAjaxBookingRequest) {
    ob_start();
}

function booking_is_ajax_request(): bool
{
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest';
}

function booking_json_response(array $payload, int $statusCode = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($statusCode);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

function respond_with_redirect_or_json(string $url, string $message = ''): void
{
    if (booking_is_ajax_request()) {
        booking_json_response([
            'success' => true,
            'ok' => true,
            'message' => $message !== '' ? $message : 'Booking submitted successfully',
            'redirect' => $url,
        ]);
    }

    header('Location: ' . $url);
    exit;
}

function respond_with_error_json(string $message, int $statusCode = 422): void
{
    if (booking_is_ajax_request()) {
        booking_json_response([
            'success' => false,
            'ok' => false,
            'message' => $message,
            'error' => $message,
        ], $statusCode);
    }
}

set_exception_handler(static function (Throwable $exception): void {
    error_log('Booking submit failed: ' . $exception->getMessage());

    if (booking_is_ajax_request()) {
        booking_json_response([
            'success' => false,
            'ok' => false,
            'message' => 'Booking failed: ' . $exception->getMessage(),
            'error' => $exception->getMessage(),
        ], 500);
    }

    http_response_code(500);
    echo 'Booking failed: ' . htmlspecialchars($exception->getMessage(), ENT_QUOTES, 'UTF-8');
    exit;
});

if (!is_logged_in() && booking_is_ajax_request()) {
    booking_json_response([
        'success' => false,
        'ok' => false,
        'message' => 'Your session expired. Please sign in again.',
        'error' => 'Unauthenticated',
        'redirect' => 'login.php',
    ], 401);
}

require_login();

$bookingId = (int) ($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0);
$hallId = (int) ($_GET['hall_id'] ?? $_POST['hall_id'] ?? 0);
$eventDate = (string) ($_GET['event_date'] ?? $_POST['event_date'] ?? '');
$numberOfDays = (int) ($_POST['number_of_days'] ?? $_GET['number_of_days'] ?? 1);
$numberOfDays = $numberOfDays < 1 ? 1 : $numberOfDays;

// Check if user is from "other agency" (others role)
$currentUserRoleKey = strtolower(trim((string) (current_user_role() ?? '')));
$isOthersUser = in_array($currentUserRoleKey, ['others', 'other', 'agency', 'external_agency'], true);

// Calculate end date from event date and number of days
if (!empty($eventDate)) {
    try {
        $startDateObj = DateTime::createFromFormat('Y-m-d', $eventDate);
        if ($startDateObj) {
            $endDateObj = clone $startDateObj;
            $endDateObj->modify('+' . ($numberOfDays - 1) . ' days');
            $endDate = $endDateObj->format('Y-m-d');
        } else {
            $endDate = (string) ($_GET['end_date'] ?? $_POST['end_date'] ?? $eventDate);
        }
    } catch (Exception $e) {
        $endDate = (string) ($_GET['end_date'] ?? $_POST['end_date'] ?? $eventDate);
    }
} else {
    $endDate = (string) ($_GET['end_date'] ?? $_POST['end_date'] ?? '');
}

$eventTime = (string) ($_POST['event_time'] ?? $_GET['event_time'] ?? '');
$paymentOption = (string) ($_POST['payment_option'] ?? '');
$paymentConfirmed = (string) ($_POST['payment_confirmed'] ?? '') === '1';
$journalNumber = trim((string) ($_POST['journal_number'] ?? $_GET['journal_number'] ?? ''));
$paymentMethod = trim((string) ($_POST['payment_method'] ?? ''));
$bookingFor = (string) ($_POST['booking_for'] ?? $_GET['booking_for'] ?? 'yourself');
$bookingFor = in_array($bookingFor, ['yourself', 'others'], true) ? $bookingFor : 'yourself';
if ($isOthersUser) {
    $bookingFor = 'others';
}
$errors = [];
$defaultGstRatePercent = 5.0;

$isEditMode = false;
$editableBooking = null;

function booking_lock_name(int $hallId, string $eventDate, string $endDate, string $eventTime): string
{
    return 'rim_booking_' . sha1('hall|' . $hallId);
}

function acquire_booking_lock(PDO $pdo, string $lockName): bool
{
    $stmt = $pdo->prepare('SELECT GET_LOCK(:lock_name, 10)');
    $stmt->execute([':lock_name' => $lockName]);

    return (int) $stmt->fetchColumn() === 1;
}

function release_booking_lock(PDO $pdo, ?string $lockName): void
{
    if ($lockName === null || $lockName === '') {
        return;
    }

    $stmt = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
    $stmt->execute([':lock_name' => $lockName]);
}

function save_payment_screenshot_upload(array &$errors): ?string
{
    if (empty($_FILES['payment_screenshot']) || !is_array($_FILES['payment_screenshot'])) {
        return null;
    }

    $upload = $_FILES['payment_screenshot'];
    $errorCode = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($errorCode !== UPLOAD_ERR_OK || empty($upload['tmp_name']) || !is_uploaded_file((string) $upload['tmp_name'])) {
        $errors[] = 'Unable to upload payment screenshot. Please try again.';
        return null;
    }

    if ((int) ($upload['size'] ?? 0) > 5 * 1024 * 1024) {
        $errors[] = 'Payment screenshot must be 5 MB or smaller.';
        return null;
    }

    $mimeType = mime_content_type((string) $upload['tmp_name']);
    $extensionsByMime = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($extensionsByMime[$mimeType])) {
        $errors[] = 'Please upload a JPG, PNG, or WEBP payment screenshot.';
        return null;
    }

    $uploadDir = __DIR__ . '/uploads/payment-screenshots';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        $errors[] = 'Unable to prepare payment screenshot upload folder.';
        return null;
    }

    $filename = date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $extensionsByMime[$mimeType];
    $targetPath = $uploadDir . '/' . $filename;
    if (!move_uploaded_file((string) $upload['tmp_name'], $targetPath)) {
        $errors[] = 'Unable to save payment screenshot. Please try again.';
        return null;
    }

    return 'uploads/payment-screenshots/' . $filename;
}

function sync_booking_payment_bucket(PDO $pdo, bool $noPaymentRequired, array $data): void
{
    if ($noPaymentRequired) {
        $deleteStmt = $pdo->prepare('DELETE FROM paid_booking_records WHERE booking_id = :booking_id');
        $deleteStmt->execute([':booking_id' => $data['booking_id']]);
        return;
    }

    $targetTable = 'paid_booking_records';

    $columns = [
        'booking_id',
        'user_id',
        'hall_id',
        'hall_name',
        'event_date',
        'end_date',
        'event_time',
        'booking_for',
        'booking_from_others',
        'event_name',
        'contact_name',
        'contact_email',
        'booking_status',
    ];

    if (!$noPaymentRequired) {
        $columns = array_merge($columns, [
        'contact_phone',
        'agency_name',
        'total_price',
        'gst_amount',
        'payment_amount',
        'payment_status',
        'journal_number',
        'receipt_number',
        'receipt_amount',
        'receipt_paid_at',
        'receipt_payment_method',
        'receipt_payer_name',
        'receipt_payer_email',
        'receipt_payer_phone',
        ]);
    }

    $columnSql = implode(', ', $columns);
    $valueSql = ':' . implode(', :', $columns);
    $updateSql = implode(', ', array_map(static fn (string $column): string => "{$column} = VALUES({$column})", array_slice($columns, 1)));

    $stmt = $pdo->prepare(
        "INSERT INTO {$targetTable} ({$columnSql})
         VALUES ({$valueSql})
         ON DUPLICATE KEY UPDATE {$updateSql}, updated_at = NOW()"
    );

    $params = [];
    foreach ($columns as $column) {
        $params[':' . $column] = $data[$column] ?? null;
    }

    $stmt->execute($params);
}

$typeKeyColumnExists = (bool) $pdo->query("SHOW COLUMNS FROM halls LIKE 'type_key'")->fetch();
$gstRateColumnExists = (bool) $pdo->query("SHOW COLUMNS FROM halls LIKE 'gst_rate'")->fetch();
$gstRateSelectSql = $gstRateColumnExists ? 'gst_rate' : '5.00 AS gst_rate';
$hallsSelectSql = $typeKeyColumnExists
    ? "SELECT id, name, location, price, status, type_key, {$gstRateSelectSql} FROM halls WHERE LOWER(TRIM(status)) = 'available' ORDER BY name ASC"
    : "SELECT id, name, location, price, status, NULL AS type_key, {$gstRateSelectSql} FROM halls WHERE LOWER(TRIM(status)) = 'available' ORDER BY name ASC";

$hallLookupSql = $typeKeyColumnExists
    ? "SELECT id, price, status, type_key, {$gstRateSelectSql} FROM halls WHERE id = :id LIMIT 1"
    : "SELECT id, price, status, NULL AS type_key, {$gstRateSelectSql} FROM halls WHERE id = :id LIMIT 1";

$hallsStmt = $pdo->query($hallsSelectSql);
$halls = $hallsStmt->fetchAll();

$hallTypeById = [];
$hallPriceById = [];
$hallStatusById = [];
$hallGstRateById = [];
foreach ($halls as $hallOption) {
    $hallTypeById[(int) $hallOption['id']] = strtolower(trim((string) ($hallOption['type_key'] ?? '')));
    $hallPriceById[(int) $hallOption['id']] = (float) ($hallOption['price'] ?? 0);
    $hallStatusById[(int) $hallOption['id']] = strtolower(trim((string) ($hallOption['status'] ?? 'available')));
    $hallGstRateById[(int) $hallOption['id']] = max(0.0, min(100.0, (float) ($hallOption['gst_rate'] ?? $defaultGstRatePercent)));
}

if ($hallId > 0 && !array_key_exists($hallId, $hallStatusById)) {
    $selectedHallStmt = $pdo->prepare($hallLookupSql);
    $selectedHallStmt->execute([':id' => $hallId]);
    $selectedHall = $selectedHallStmt->fetch();

    if ($selectedHall) {
        array_unshift($halls, $selectedHall);
        $hallTypeById[$hallId] = strtolower(trim((string) ($selectedHall['type_key'] ?? '')));
        $hallPriceById[$hallId] = (float) ($selectedHall['price'] ?? 0);
        $hallStatusById[$hallId] = strtolower(trim((string) ($selectedHall['status'] ?? '')));
        $hallGstRateById[$hallId] = max(0.0, min(100.0, (float) ($selectedHall['gst_rate'] ?? $defaultGstRatePercent)));
    }
}

$hallTypeLabels = [
    'mph' => 'MPH',
    'auditorium' => 'Auditorium',
    'class-room' => 'Class Room',
    'class-rooms' => 'Class Room',
    'it-labs' => 'IT Labs',
    'other' => 'Others',
    'others' => 'Others',
];

$currentUserProfileStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = :id LIMIT 1');
$currentUserProfileStmt->execute([':id' => (int) current_user_id()]);
$currentUserProfile = $currentUserProfileStmt->fetch() ?: [];

$currentUserName = trim((string) ($currentUserProfile['name'] ?? current_user_display_name()));
$currentUserEmail = trim((string) ($currentUserProfile['email'] ?? ''));

// Handle booking for yourself vs others
$bookingForOthers = $bookingFor === 'others';
$contactNameDefault = $isOthersUser ? $currentUserName : '';
$contactEmailDefault = $isOthersUser ? $currentUserEmail : '';
$contactName = $bookingForOthers ? trim((string) ($_POST['contact_name'] ?? $contactNameDefault)) : $currentUserName;
$contactEmail = $bookingForOthers ? trim((string) ($_POST['contact_email'] ?? $contactEmailDefault)) : $currentUserEmail;
$contactPhone = trim((string) ($_POST['contact_phone'] ?? ''));
$agencyName = trim((string) ($_POST['agency_name'] ?? ''));
$eventName = trim((string) ($_POST['event_name'] ?? ''));
$guestCount = max(0, (int) ($_POST['guest_count'] ?? 0));
$specialInstructions = trim((string) ($_POST['special_instructions'] ?? ''));

// For display when booking for yourself
$displayName = $bookingForOthers ? $contactName : $currentUserName;
$displayEmail = $bookingForOthers ? $contactEmail : $currentUserEmail;

$internalUsersRoles = ['student_staff_faculty', 'student', 'staff', 'faculty', 'director', 'guard', 'admin', 'admin_state_manager', 'accountant'];
// Show price if: not internal user booking for self, OR booking for others
$shouldShowPrice = !($bookingFor === 'yourself' && in_array($currentUserRoleKey, $internalUsersRoles, true)) || $bookingForOthers;
$existingPaymentProofPath = '';

$selectedHallStatus = $hallStatusById[$hallId] ?? '';
$selectedHallUnavailable = $hallId > 0 && $selectedHallStatus !== '' && $selectedHallStatus !== 'available';
$selectedHallStatusLabel = $selectedHallUnavailable ? 'Not Available' : 'Available';
$disableBooking = $selectedHallUnavailable;
$submitDisabledAttr = $disableBooking ? 'disabled aria-disabled="true"' : '';
$submitBtnClass = 'submit-btn' . ($disableBooking ? ' disabled' : '');

$selectedHallTypeAtLoad = $hallTypeById[$hallId] ?? '';
$isOthersHallAtLoad = in_array($selectedHallTypeAtLoad, ['others', 'other'], true);
$requiresOthersPaymentAtLoad = $isOthersUser && $isOthersHallAtLoad;
if ($paymentOption === '') {
    $paymentOption = 'full';
}

if ($bookingId > 0) {
    $editableStmt = $pdo->prepare(
                                "SELECT id, user_id, hall_id, event_date, end_date, event_time, status, payment_proof_path,
                                        original_amount, gst_percentage, gst_amount, subtotal_amount, discount_percentage, discount_amount, final_amount, payment_description,
                                        booking_for, event_name, guest_count, special_instructions,
                                        contact_name, contact_email, contact_phone, agency_name
         FROM bookings
         WHERE id = :id
           AND user_id = :user_id
         LIMIT 1"
    );
    $editableStmt->execute([
        ':id' => $bookingId,
        ':user_id' => current_user_id(),
    ]);
    $editableBooking = $editableStmt->fetch() ?: null;

    if (!$editableBooking) {
        $errors[] = 'Booking not found.';
    } else {
        $bookingStatus = strtolower((string) ($editableBooking['status'] ?? ''));
        $bookingEventDate = (string) ($editableBooking['event_date'] ?? '');
        $bookingEndDate = (string) ($editableBooking['end_date'] ?? $bookingEventDate);
        $canEditBooking = in_array($bookingStatus, ['pending', 'pending_admin_approval', 'pending_payment', 'pending_admin_approval', 'payment_requested', 'payment_pending'], true);

        if ($canEditBooking) {
            $isEditMode = true;

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $hallId = (int) ($editableBooking['hall_id'] ?? 0);
                $eventDate = $bookingEventDate;
                $endDate = $bookingEndDate;
                $eventTime = (string) ($editableBooking['event_time'] ?? '');
                $bookingFor = (string) ($editableBooking['booking_for'] ?? $bookingFor);
                $eventName = trim((string) ($editableBooking['event_name'] ?? ''));
                $guestCount = (int) ($editableBooking['guest_count'] ?? 0);
                $specialInstructions = trim((string) ($editableBooking['special_instructions'] ?? ''));
                $agencyName = trim((string) ($editableBooking['agency_name'] ?? ''));
                $contactName = trim((string) ($editableBooking['contact_name'] ?? $contactName));
                $contactEmail = trim((string) ($editableBooking['contact_email'] ?? $contactEmail));
                $contactPhone = trim((string) ($editableBooking['contact_phone'] ?? $contactPhone));
            }

            $existingPaymentProofPath = trim((string) ($editableBooking['payment_proof_path'] ?? ''));
        } else {
            $errors[] = in_array($bookingStatus, ['confirmed', 'booking confirmed', 'booking_confirmed'], true)
                ? 'Booking has already been confirmed and cannot be edited.'
                : 'Only pending or payment requested booking requests can be edited.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($hallId <= 0) {
        $errors[] = 'Please select a hall.';
    }

    // Validate booking for others fields
    if (empty($eventName)) {
        $errors[] = 'Please provide an event title or purpose.';
    }

    if ($bookingFor === 'others') {
        if (empty($agencyName)) {
            $errors[] = 'Please provide the agency or organization name.';
        }
        if (empty($contactName)) {
            $errors[] = 'Please provide the name of the person booking for.';
        }
        if (empty($contactEmail) || !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please provide a valid email address for the booking.';
        }
        if (empty($contactPhone)) {
            $errors[] = 'Please provide a phone number for the booking.';
        }
    }

    $dateObj = DateTime::createFromFormat('Y-m-d', $eventDate);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $eventDate) {
        $errors[] = 'Please provide a valid event date.';
    }

    if ($numberOfDays < 1) {
        $errors[] = 'Number of days must be at least 1.';
    }

    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $eventTime)) {
        $errors[] = 'Please provide a valid event time.';
    }

    if (empty($errors)) {
        $hallStmt = $pdo->prepare($hallLookupSql);
        $hallStmt->execute([':id' => $hallId]);
        $hall = $hallStmt->fetch();

        if (!$hall || $hall['status'] !== 'available') {
            $errors[] = 'Selected hall is not available.';
        } else {
            $selectedHallTypeKey = strtolower(trim((string) ($hall['type_key'] ?? '')));
            $isOthersHall = in_array($selectedHallTypeKey, ['others', 'other'], true);
            // Require payment when the booking is for others.
            $requiresOthersPayment = ($isOthersUser && $isOthersHall) || $bookingForOthers;
            $paymentAmount = null;
            $paymentProofPath = null;

            // Don't charge if internal user booking for self (not booking for others).
            $doNotChargeUser = $bookingFor === 'yourself' && in_array($currentUserRoleKey, $internalUsersRoles, true);
            if ($doNotChargeUser) {
                $payableTotalPrice = 0.0;
                $paymentAmount = 0.0;
            }

            $bookingLockName = booking_lock_name($hallId, $eventDate, $endDate, $eventTime);
            if (!acquire_booking_lock($pdo, $bookingLockName)) {
                $errors[] = 'Could not verify venue availability. Please try again.';
            }

            if (empty($errors)) {
            if ($isEditMode) {
                $existingStmt = $pdo->prepare(
                    "SELECT id FROM bookings
                     WHERE hall_id = :hall_id
                       AND status NOT IN ('rejected', 'cancelled', 'canceled', 'booking_cancelled', 'refund_processing')
                       AND :event_date <= COALESCE(end_date, event_date)
                       AND :end_date >= event_date
                       AND id <> :booking_id
                     LIMIT 1
                     FOR UPDATE"
                );
                $existingStmt->execute([
                    ':hall_id' => $hallId,
                    ':event_date' => $eventDate,
                    ':end_date' => $endDate,
                    ':booking_id' => $bookingId,
                ]);
            } else {
                $existingStmt = $pdo->prepare(
                    "SELECT id FROM bookings
                     WHERE hall_id = :hall_id
                       AND status NOT IN ('rejected', 'cancelled', 'canceled', 'booking_cancelled', 'refund_processing')
                       AND :event_date <= COALESCE(end_date, event_date)
                       AND :end_date >= event_date
                     LIMIT 1
                     FOR UPDATE"
                );
                $existingStmt->execute([
                    ':hall_id' => $hallId,
                    ':event_date' => $eventDate,
                    ':end_date' => $endDate,
                ]);
            }
            }

            if (empty($errors) && $existingStmt->fetch()) {
                $errors[] = 'This venue is already booked for one or more selected days.';
                $daysCount = (int) $dateObj->diff($endDateObj)->days + 1;
                release_booking_lock($pdo, $bookingLockName);
            } elseif (empty($errors)) {
                $daysCount = (int) $dateObj->diff($endDateObj)->days + 1;
                $baseTotalPrice = round((float) $hall['price'] * $daysCount, 2);
                $gstRate = max(0.0, min(100.0, (float) ($hall['gst_rate'] ?? $defaultGstRatePercent))) / 100;
                $gstAmount = round($baseTotalPrice * $gstRate, 2);
                $grandTotalPrice = round($baseTotalPrice + $gstAmount, 2);

                if ($requiresOthersPayment) {
                    $paymentAmount = $grandTotalPrice;
                    $payableTotalPrice = $paymentAmount;
                    $paymentProofPath = '';

                    if ($paymentConfirmed) {
                        if ($journalNumber === '') {
                            $journalNumber = 'SCREENSHOT-' . strtoupper(bin2hex(random_bytes(4)));
                        }

                        $uploadedPaymentScreenshotPath = save_payment_screenshot_upload($errors);
                        if ($uploadedPaymentScreenshotPath === null && empty($errors) && $journalNumber === '') {
                            $errors[] = 'Please upload the payment screenshot.';
                        }
                        $paymentProofPath = $uploadedPaymentScreenshotPath ?? ($journalNumber !== '' ? 'journal_reference' : '');
                    } elseif ($paymentMethod === 'cash') {
                        // Accept cash payment option: mark as pending cash payment for admin confirmation
                        $paymentProofPath = 'cash_pending';
                        // journalNumber may contain receipt/ref from user; allow empty
                    }
                    // Allow booking to proceed - payment summary will be shown to user
                } elseif ($doNotChargeUser || $baseTotalPrice <= 0.0) {
                    $payableTotalPrice = 0.0;
                    $paymentAmount = 0.0;
                    $gstAmount = 0.0;
                    $grandTotalPrice = 0.0;
                } else {
                    $payableTotalPrice = $grandTotalPrice;
                }

                $noPaymentRequired = $payableTotalPrice <= 0.0;
                if ($noPaymentRequired) {
                    $paymentAmount = null;
                    $paymentProofPath = null;
                    $journalNumber = '';
                }

                $paymentRequired = !$noPaymentRequired && $requiresOthersPayment;
                $existingWorkflowStatus = strtolower((string) ($editableBooking['status'] ?? ''));
                $isExternalPaymentRequestPayment = $paymentRequired && $isEditMode && in_array($existingWorkflowStatus, ['payment_requested', 'payment_pending'], true);
                $isNewAdminReviewBeforePayment = !$noPaymentRequired && !$isEditMode;
                $isNewExternalReviewBooking = $requiresOthersPayment && !$isEditMode;

                if ($isExternalPaymentRequestPayment) {
                    if (!$paymentConfirmed) {
                        $errors[] = 'Please complete the requested payment before submitting.';
                    }
                    $baseTotalPrice = max(0.0, (float) ($editableBooking['original_amount'] ?? $baseTotalPrice));
                    $gstAmount = max(0.0, (float) ($editableBooking['gst_amount'] ?? $gstAmount));
                    $grandTotalPrice = max(0.0, (float) ($editableBooking['final_amount'] ?? $grandTotalPrice));
                    $payableTotalPrice = $grandTotalPrice;
                    $paymentAmount = $paymentConfirmed ? $grandTotalPrice : null;
                }

                if ($isNewAdminReviewBeforePayment) {
                    $paymentConfirmed = false;
                    $workflowStatus = 'pending_admin_review';
                } elseif ($isExternalPaymentRequestPayment && $paymentConfirmed) {
                    $workflowStatus = 'payment_submitted';
                } else {
                    $workflowStatus = $paymentRequired
                        ? 'pending_payment'
                        : 'pending_admin_approval';
                }

                $advancePaidAmount = ($paymentRequired && $paymentConfirmed) ? (float) $grandTotalPrice : 0.0;
                $remainingBalanceAmount = 0.0;
                $bookingPaymentStatus = $noPaymentRequired
                    ? 'No Payment Required'
                    : ($paymentConfirmed ? 'Payment Submitted' : ($isNewAdminReviewBeforePayment ? 'Awaiting Admin Review' : 'Pending Payment'));
                $balancePaymentStatus = $paymentConfirmed ? 'Fully Paid' : 'Not Due';

                $bookingFromOthersFlag = $bookingFor === 'others' ? 1 : 0;
                $bookedByUserId = (int) current_user_id();
                $paymentProofPathValue = trim((string) $paymentProofPath);
                $hasPaymentArtifact = $paymentProofPathValue !== ''
                    || (($paymentAmount !== null) && (float) $paymentAmount > 0)
                    || $journalNumber !== '';
                $receiptMethod = $paymentMethod !== '' ? strtolower($paymentMethod) : ($hasPaymentArtifact ? 'online' : 'cash');
                $hasReceipt = (float) $payableTotalPrice > 0
                    && (($paymentAmount !== null && (float) $paymentAmount > 0) || $journalNumber !== '' || in_array($receiptMethod, ['online', 'cash'], true));
                $receiptNumber = $hasReceipt
                    ? ($journalNumber !== '' ? $journalNumber : 'RIM-' . strtoupper(bin2hex(random_bytes(4))))
                    : null;
                $receiptAmount = $hasReceipt ? (float) $payableTotalPrice : 0.0;
                $receiptPaidAtSql = $hasReceipt ? 'NOW()' : 'NULL';
                $receiptPaidAtValue = $hasReceipt ? date('Y-m-d H:i:s') : null;
                $receiptPayerName = $hasReceipt ? ($bookingFromOthersFlag ? $contactName : $currentUserName) : null;
                $receiptPayerEmail = $hasReceipt ? ($bookingFromOthersFlag ? $contactEmail : $currentUserEmail) : null;
                $receiptPayerPhone = $hasReceipt ? ($bookingFromOthersFlag ? $contactPhone : '') : null;

                if ($isNewAdminReviewBeforePayment) {
                    $paymentAmount = null;
                    $paymentProofPath = null;
                    $paymentProofPathValue = '';
                    $journalNumber = '';
                    $advancePaidAmount = 0.0;
                    $remainingBalanceAmount = 0.0;
                    $balancePaymentStatus = 'Not Due';
                    $hasPaymentArtifact = false;
                    $hasReceipt = false;
                    $receiptNumber = null;
                    $receiptAmount = 0.0;
                    $receiptPaidAtSql = 'NULL';
                    $receiptPaidAtValue = null;
                    $receiptMethod = null;
                    $receiptPayerName = null;
                    $receiptPayerEmail = null;
                    $receiptPayerPhone = null;
                }

                if ($noPaymentRequired) {
                    $paymentAmount = null;
                    $advancePaidAmount = 0.0;
                    $remainingBalanceAmount = 0.0;
                    $balancePaymentStatus = 'Not Due';
                    $paymentProofPath = null;
                    $paymentProofPathValue = '';
                    $journalNumber = '';
                    $hasPaymentArtifact = false;
                    $hasReceipt = false;
                    $receiptNumber = null;
                    $receiptAmount = 0.0;
                    $receiptPaidAtSql = 'NULL';
                    $receiptPaidAtValue = null;
                    $receiptMethod = null;
                    $receiptPayerName = null;
                    $receiptPayerEmail = null;
                    $receiptPayerPhone = null;
                }

                if (!empty($errors)) {
                    // Stop before DB writes if payment validation/upload failed.
                    release_booking_lock($pdo, $bookingLockName);
                } elseif ($isEditMode) {
                    $updateStmt = $pdo->prepare(
                        "UPDATE bookings
                         SET hall_id = :hall_id,
                             event_date = :event_date,
                             end_date = :end_date,
                             event_time = :event_time,
                             booking_for = :booking_for,
                             booking_from_others = :booking_from_others,
                             event_name = :event_name,
                             guest_count = :guest_count,
                             special_instructions = :special_instructions,
                             total_price = :total_price,
                             gst_amount = :gst_amount,
                             payment_amount = :payment_amount,
                             advance_paid_amount = :advance_paid_amount,
                             remaining_balance_amount = :remaining_balance_amount,
                             balance_payment_status = :balance_payment_status,
                             balance_due_at = :balance_due_at,
                             payment_proof_path = :payment_proof_path,
                             journal_number = :journal_number,
                             receipt_number = :receipt_number,
                             receipt_amount = :receipt_amount,
                             receipt_paid_at = {$receiptPaidAtSql},
                             receipt_payment_method = :receipt_payment_method,
                             receipt_payer_name = :receipt_payer_name,
                             receipt_payer_email = :receipt_payer_email,
                             receipt_payer_phone = :receipt_payer_phone,
                             contact_name = :contact_name,
                             contact_email = :contact_email,
                             contact_phone = :contact_phone,
                             agency_name = :agency_name,
                             status = :status,
                             updated_at = NOW()
                         WHERE id = :id
                           AND user_id = :user_id
                           AND status IN ('pending', 'pending_admin_approval', 'payment_requested', 'payment_pending', 'approved', 'confirmed')"
                    );
                    $updateStmt->execute([
                        ':hall_id' => $hallId,
                        ':event_date' => $eventDate,
                        ':end_date' => $endDate,
                        ':event_time' => $eventTime,
                        ':booking_for' => $bookingFor,
                        ':booking_from_others' => $bookingFromOthersFlag,
                        ':event_name' => $eventName !== '' ? $eventName : null,
                        ':guest_count' => $guestCount > 0 ? $guestCount : null,
                        ':special_instructions' => $specialInstructions !== '' ? $specialInstructions : null,
                        ':total_price' => $grandTotalPrice,
                        ':gst_amount' => $gstAmount,
                        ':payment_amount' => $paymentAmount,
                        ':advance_paid_amount' => $advancePaidAmount,
                        ':remaining_balance_amount' => $remainingBalanceAmount,
                        ':balance_payment_status' => $balancePaymentStatus,
                        ':balance_due_at' => $remainingBalanceAmount > 0 ? ($endDate . ' ' . $eventTime . ':00') : null,
                        ':payment_proof_path' => $paymentProofPath,
                        ':journal_number' => $journalNumber !== '' ? $journalNumber : null,
                        ':receipt_number' => $receiptNumber,
                        ':receipt_amount' => $receiptAmount,
                        ':receipt_payment_method' => $hasReceipt ? $receiptMethod : null,
                        ':receipt_payer_name' => $receiptPayerName !== '' ? $receiptPayerName : null,
                        ':receipt_payer_email' => $receiptPayerEmail !== '' ? $receiptPayerEmail : null,
                        ':receipt_payer_phone' => $receiptPayerPhone !== '' ? $receiptPayerPhone : null,
                        ':contact_name' => $contactName !== '' ? $contactName : null,
                        ':contact_email' => $contactEmail !== '' ? $contactEmail : null,
                        ':contact_phone' => $contactPhone !== '' ? $contactPhone : null,
                        ':agency_name' => $agencyName !== '' ? $agencyName : null,
                        ':status' => $workflowStatus,
                        ':id' => $bookingId,
                        ':user_id' => current_user_id(),
                    ]);

                    $reportPaymentStatus = $bookingPaymentStatus;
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
                        ':user_id' => current_user_id(),
                        ':booking_id' => $bookingId,
                        ':hall_name' => (string) ($hall['name'] ?? 'Unknown Hall'),
                        ':booking_date' => $eventDate,
                        ':booking_time' => $eventTime,
                        ':payment_status' => $reportPaymentStatus,
                        ':booking_status' => $workflowStatus,
                    ]);

                    $paymentStatus = $bookingPaymentStatus;
                    if ($noPaymentRequired) {
                        $deletePaymentStmt = $pdo->prepare('DELETE FROM payments WHERE booking_id = :booking_id');
                        $deletePaymentStmt->execute([':booking_id' => $bookingId]);
                    } else {
                        $paymentMethod = $hasPaymentArtifact ? 'Online' : 'Cash';
                        $paymentUpsertStmt = $pdo->prepare(
                            "INSERT INTO payments (booking_id, user_id, amount, payment_amount, gst_amount, journal_number, receipt_number, receipt_paid_at, payer_name, payer_email, payer_phone, payment_proof_path, method, payment_status, booking_status)
                             VALUES (:booking_id, :user_id, :amount, :payment_amount, :gst_amount, :journal_number, :receipt_number, {$receiptPaidAtSql}, :payer_name, :payer_email, :payer_phone, :payment_proof_path, :method, :payment_status, :booking_status)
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
                        $paymentUpsertStmt->execute([
                            ':booking_id' => $bookingId,
                            ':user_id' => current_user_id(),
                            ':amount' => $grandTotalPrice,
                            ':payment_amount' => $paymentAmount > 0 ? $paymentAmount : null,
                            ':gst_amount' => $gstAmount,
                            ':journal_number' => $journalNumber !== '' ? $journalNumber : null,
                            ':receipt_number' => $receiptNumber,
                            ':payer_name' => $receiptPayerName !== null && $receiptPayerName !== '' ? $receiptPayerName : null,
                            ':payer_email' => $receiptPayerEmail !== null && $receiptPayerEmail !== '' ? $receiptPayerEmail : null,
                            ':payer_phone' => $receiptPayerPhone !== null && $receiptPayerPhone !== '' ? $receiptPayerPhone : null,
                            ':payment_proof_path' => $paymentProofPathValue !== '' ? $paymentProofPathValue : null,
                            ':method' => $paymentMethod,
                            ':payment_status' => $paymentStatus,
                            ':booking_status' => $workflowStatus,
                        ]);
                    }
                    sync_booking_payment_bucket($pdo, $noPaymentRequired, [
                        'booking_id' => $bookingId,
                        'user_id' => (int) current_user_id(),
                        'hall_id' => $hallId,
                        'hall_name' => (string) ($hall['name'] ?? 'Unknown Hall'),
                        'event_date' => $eventDate,
                        'end_date' => $endDate,
                        'event_time' => $eventTime,
                        'booking_for' => $bookingFor,
                        'booking_from_others' => $bookingFromOthersFlag,
                        'event_name' => $eventName !== '' ? $eventName : null,
                        'contact_name' => $contactName !== '' ? $contactName : null,
                        'contact_email' => $contactEmail !== '' ? $contactEmail : null,
                        'contact_phone' => $contactPhone !== '' ? $contactPhone : null,
                        'agency_name' => $agencyName !== '' ? $agencyName : null,
                        'total_price' => $grandTotalPrice,
                        'gst_amount' => $gstAmount,
                        'payment_amount' => $payableTotalPrice,
                        'payment_status' => $paymentStatus,
                        'booking_status' => $workflowStatus,
                        'journal_number' => $journalNumber !== '' ? $journalNumber : null,
                        'receipt_number' => $receiptNumber,
                        'receipt_amount' => $receiptAmount,
                        'receipt_paid_at' => $receiptPaidAtValue,
                        'receipt_payment_method' => $hasReceipt ? $receiptMethod : null,
                        'receipt_payer_name' => $receiptPayerName !== '' ? $receiptPayerName : null,
                        'receipt_payer_email' => $receiptPayerEmail !== '' ? $receiptPayerEmail : null,
                        'receipt_payer_phone' => $receiptPayerPhone !== '' ? $receiptPayerPhone : null,
                    ]);
                    release_booking_lock($pdo, $bookingLockName);

                    if ($requiresOthersPayment && $paymentConfirmed) {
                        create_role_notifications(
                            $pdo,
                            ['accountant'],
                            'Agency Payment Submitted',
                            sprintf(
                                '%s submitted payment details for %s on %s (%s).',
                                $currentUserName !== '' ? $currentUserName : 'A user',
                                (string) ($hall['name'] ?? 'a hall'),
                                $eventDate,
                                $eventTime !== '' ? $eventTime : 'time not set'
                            ),
                            'payments.php?highlight_booking=' . $bookingId,
                            'payment_confirmed',
                            $bookingId
                        );

                        $accountantMailCount = send_payment_review_alert_to_accountants(
                            $pdo,
                            $currentUserName,
                            $currentUserEmail,
                            $contactPhone,
                            (string) ($hall['name'] ?? 'Unknown Hall'),
                            $eventDate,
                            $endDate,
                            $eventTime,
                            (float) $payableTotalPrice,
                            $journalNumber !== '' ? $journalNumber : '-'
                        );

                        if ($accountantMailCount === 0) {
                            error_log('No accountant payment review email sent for booking update by: ' . $currentUserEmail);
                        }
                    } elseif (!$paymentRequired) {
                        $mailSent = $paymentConfirmed
                            ? send_hall_payment_received_email($currentUserEmail, $currentUserName, $hall['name'] ?? 'Unknown Hall', $eventDate, $endDate, $eventTime, (float) $payableTotalPrice, $journalNumber)
                            : send_booking_confirmation_email($currentUserEmail, $currentUserName, $hall['name'] ?? 'Unknown Hall', $eventDate, $eventTime);

                        if (!$mailSent) {
                            error_log('Booking update email failed to send for: ' . $currentUserEmail);
                        }
                    }

                    $msg = urlencode($paymentRequired
                        ? ($paymentConfirmed ? 'Payment successful. Booking confirmed.' : 'Booking updated and saved as Pending Payment.')
                        : 'Booking request updated successfully. Awaiting admin approval.');
                    respond_with_redirect_or_json('my-bookings.php?success=' . $msg, rawurldecode($msg));
                } else {

                $insertStmt = $pdo->prepare(
                    "INSERT INTO bookings (user_id, hall_id, event_date, end_date, event_time, booking_for, booking_from_others, event_name, guest_count, special_instructions, total_price, gst_amount, payment_amount, advance_paid_amount, remaining_balance_amount, balance_payment_status, balance_due_at, payment_proof_path, journal_number, receipt_number, receipt_amount, receipt_paid_at, receipt_payment_method, receipt_payer_name, receipt_payer_email, receipt_payer_phone, contact_name, contact_email, contact_phone, agency_name, status, created_at, updated_at)
                     VALUES (:user_id, :hall_id, :event_date, :end_date, :event_time, :booking_for, :booking_from_others, :event_name, :guest_count, :special_instructions, :total_price, :gst_amount, :payment_amount, :advance_paid_amount, :remaining_balance_amount, :balance_payment_status, :balance_due_at, :payment_proof_path, :journal_number, :receipt_number, :receipt_amount, {$receiptPaidAtSql}, :receipt_payment_method, :receipt_payer_name, :receipt_payer_email, :receipt_payer_phone, :contact_name, :contact_email, :contact_phone, :agency_name, :status, NOW(), NOW())"
                );
                $insertStmt->execute([
                    ':user_id' => current_user_id(),
                    ':hall_id' => $hallId,
                    ':event_date' => $eventDate,
                    ':end_date' => $endDate,
                    ':event_time' => $eventTime,
                    ':booking_for' => $bookingFor,
                    ':booking_from_others' => $bookingFromOthersFlag,
                    ':event_name' => $eventName !== '' ? $eventName : null,
                    ':guest_count' => $guestCount > 0 ? $guestCount : null,
                    ':special_instructions' => $specialInstructions !== '' ? $specialInstructions : null,
                    ':total_price' => $grandTotalPrice,
                    ':gst_amount' => $gstAmount,
                    ':payment_amount' => $paymentAmount,
                    ':advance_paid_amount' => $advancePaidAmount,
                    ':remaining_balance_amount' => $remainingBalanceAmount,
                    ':balance_payment_status' => $balancePaymentStatus,
                    ':balance_due_at' => $remainingBalanceAmount > 0 ? ($endDate . ' ' . $eventTime . ':00') : null,
                    ':payment_proof_path' => $paymentProofPath,
                    ':journal_number' => $journalNumber !== '' ? $journalNumber : null,
                    ':receipt_number' => $receiptNumber,
                    ':receipt_amount' => $receiptAmount,
                    ':receipt_payment_method' => $hasReceipt ? $receiptMethod : null,
                    ':receipt_payer_name' => $receiptPayerName !== '' ? $receiptPayerName : null,
                    ':receipt_payer_email' => $receiptPayerEmail !== '' ? $receiptPayerEmail : null,
                    ':receipt_payer_phone' => $receiptPayerPhone !== '' ? $receiptPayerPhone : null,
                    ':contact_name' => $contactName !== '' ? $contactName : null,
                    ':contact_email' => $contactEmail !== '' ? $contactEmail : null,
                    ':contact_phone' => $contactPhone !== '' ? $contactPhone : null,
                    ':agency_name' => $agencyName !== '' ? $agencyName : null,
                    ':status' => $workflowStatus,
                ]);

                $newBookingId = (int) $pdo->lastInsertId();
                if ($isNewAdminReviewBeforePayment) {
                    $deletePaymentStmt = $pdo->prepare('DELETE FROM payments WHERE booking_id = :booking_id');
                    $deletePaymentStmt->execute([':booking_id' => $newBookingId]);
                }
                $adminBookingType = ($bookingFor === 'others' || $isNewExternalReviewBooking || (float) $grandTotalPrice > 0)
                    ? 'external'
                    : 'internal';
                $adminManageBookingUrl = 'admin-manage-halls.php?booking_type=' . $adminBookingType . '&highlight_booking=' . $newBookingId;
                $reportPaymentStatus = $bookingPaymentStatus;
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
                    ':user_id' => current_user_id(),
                    ':booking_id' => $newBookingId,
                    ':hall_name' => (string) ($hall['name'] ?? 'Unknown Hall'),
                    ':booking_date' => $eventDate,
                    ':booking_time' => $eventTime,
                    ':payment_status' => $reportPaymentStatus,
                    ':booking_status' => $workflowStatus,
                ]);

                $paymentStatus = $bookingPaymentStatus;
                if (!$noPaymentRequired && !$isNewAdminReviewBeforePayment) {
                    $paymentMethod = $hasPaymentArtifact ? 'Online' : 'Cash';
                    $paymentUpsertStmt = $pdo->prepare(
                        "INSERT INTO payments (booking_id, user_id, amount, payment_amount, gst_amount, journal_number, receipt_number, receipt_paid_at, payer_name, payer_email, payer_phone, payment_proof_path, method, payment_status, booking_status)
                         VALUES (:booking_id, :user_id, :amount, :payment_amount, :gst_amount, :journal_number, :receipt_number, {$receiptPaidAtSql}, :payer_name, :payer_email, :payer_phone, :payment_proof_path, :method, :payment_status, :booking_status)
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
                    $paymentUpsertStmt->execute([
                        ':booking_id' => $newBookingId,
                        ':user_id' => current_user_id(),
                        ':amount' => $grandTotalPrice,
                        ':payment_amount' => $paymentAmount > 0 ? $paymentAmount : null,
                        ':gst_amount' => $gstAmount,
                        ':journal_number' => $journalNumber !== '' ? $journalNumber : null,
                        ':receipt_number' => $receiptNumber,
                        ':payer_name' => $receiptPayerName !== null && $receiptPayerName !== '' ? $receiptPayerName : null,
                        ':payer_email' => $receiptPayerEmail !== null && $receiptPayerEmail !== '' ? $receiptPayerEmail : null,
                        ':payer_phone' => $receiptPayerPhone !== null && $receiptPayerPhone !== '' ? $receiptPayerPhone : null,
                        ':payment_proof_path' => $paymentProofPathValue !== '' ? $paymentProofPathValue : null,
                        ':method' => $paymentMethod,
                        ':payment_status' => $paymentStatus,
                        ':booking_status' => $workflowStatus,
                    ]);
                }
                if (!$isNewAdminReviewBeforePayment) {
                sync_booking_payment_bucket($pdo, $noPaymentRequired, [
                    'booking_id' => $newBookingId,
                    'user_id' => (int) current_user_id(),
                    'hall_id' => $hallId,
                    'hall_name' => (string) ($hall['name'] ?? 'Unknown Hall'),
                    'event_date' => $eventDate,
                    'end_date' => $endDate,
                    'event_time' => $eventTime,
                    'booking_for' => $bookingFor,
                    'booking_from_others' => $bookingFromOthersFlag,
                    'event_name' => $eventName !== '' ? $eventName : null,
                    'contact_name' => $contactName !== '' ? $contactName : null,
                    'contact_email' => $contactEmail !== '' ? $contactEmail : null,
                    'contact_phone' => $contactPhone !== '' ? $contactPhone : null,
                    'agency_name' => $agencyName !== '' ? $agencyName : null,
                    'total_price' => $grandTotalPrice,
                    'gst_amount' => $gstAmount,
                    'payment_amount' => $payableTotalPrice,
                    'payment_status' => $paymentStatus,
                    'booking_status' => $workflowStatus,
                    'journal_number' => $journalNumber !== '' ? $journalNumber : null,
                    'receipt_number' => $receiptNumber,
                    'receipt_amount' => $receiptAmount,
                    'receipt_paid_at' => $receiptPaidAtValue,
                    'receipt_payment_method' => $hasReceipt ? $receiptMethod : null,
                    'receipt_payer_name' => $receiptPayerName !== '' ? $receiptPayerName : null,
                    'receipt_payer_email' => $receiptPayerEmail !== '' ? $receiptPayerEmail : null,
                    'receipt_payer_phone' => $receiptPayerPhone !== '' ? $receiptPayerPhone : null,
                ]);
                }
                release_booking_lock($pdo, $bookingLockName);

                if ($isNewAdminReviewBeforePayment) {
                    create_notification(
                        $pdo,
                        (int) current_user_id(),
                        null,
                        'Booking Submitted',
                        'Your booking has been submitted and is pending admin review.',
                        'my-bookings.php?highlight_booking=' . $newBookingId,
                        'new_booking',
                        $newBookingId
                    );

                    create_role_notifications(
                        $pdo,
                        ['admin', 'admin_state_manager'],
                        $isNewExternalReviewBooking ? 'External Booking Pending Review' : 'Booking Pending Review',
                        sprintf(
                            '%s submitted a booking for %s on %s (%s).',
                            $currentUserName !== '' ? $currentUserName : 'A user',
                            (string) ($hall['name'] ?? 'a hall'),
                            $eventDate,
                            $eventTime !== '' ? $eventTime : 'time not set'
                        ),
                        $adminManageBookingUrl,
                        'new_booking',
                        $newBookingId
                    );
                } elseif ($requiresOthersPayment && $paymentConfirmed) {
                    create_role_notifications(
                        $pdo,
                        ['accountant'],
                        'Agency Payment Submitted',
                        sprintf(
                            '%s submitted payment details for %s on %s (%s).',
                            $currentUserName !== '' ? $currentUserName : 'A user',
                            (string) ($hall['name'] ?? 'a hall'),
                            $eventDate,
                            $eventTime !== '' ? $eventTime : 'time not set'
                        ),
                        'payments.php?highlight_booking=' . $newBookingId,
                        'payment_confirmed',
                        $newBookingId
                    );

                    $accountantMailCount = send_payment_review_alert_to_accountants(
                        $pdo,
                        $currentUserName,
                        $currentUserEmail,
                        $contactPhone,
                        (string) ($hall['name'] ?? 'Unknown Hall'),
                        $eventDate,
                        $endDate,
                        $eventTime,
                        (float) $payableTotalPrice,
                        $journalNumber !== '' ? $journalNumber : '-'
                    );

                    if ($accountantMailCount === 0) {
                        error_log('No accountant payment review email sent for booking by: ' . $currentUserEmail);
                    }
                } elseif (!$paymentRequired) {
                    $notificationTitle = 'New Booking Request';
                    $notificationMessage = sprintf(
                        '%s submitted a booking for %s on %s (%s).',
                        $currentUserName !== '' ? $currentUserName : 'A user',
                        (string) ($hall['name'] ?? 'a hall'),
                        $eventDate,
                        $eventTime !== '' ? $eventTime : 'time not set'
                    );

                    // Notify admins directly and link them to the Manage Halls page for quick review
                    create_role_notifications(
                        $pdo,
                        ['admin', 'admin_state_manager'],
                        $notificationTitle,
                        $notificationMessage,
                        $adminManageBookingUrl,
                        'new_booking',
                        $newBookingId
                    );

                    // Keep dashboard role notifications pointing to the index/dashboard landing
                    create_role_notifications(
                        $pdo,
                        ['dashboard'],
                        $notificationTitle,
                        $notificationMessage,
                        'index.php?highlight_booking=' . $newBookingId,
                        'new_booking',
                        $newBookingId
                    );

                    $adminMailCount = send_new_booking_alert_to_admins(
                        $pdo,
                        $currentUserName,
                        $currentUserEmail,
                        (string) ($hall['name'] ?? 'Unknown Hall'),
                        $eventDate,
                        $endDate,
                        $eventTime
                    );

                    if ($adminMailCount === 0) {
                        error_log('No admin booking alert email sent for booking by: ' . $currentUserEmail);
                    }
                }

                if (!$paymentRequired) {
                    $mailSent = $paymentConfirmed
                        ? send_hall_payment_received_email($currentUserEmail, $currentUserName, $hall['name'] ?? 'Unknown Hall', $eventDate, $endDate, $eventTime, (float) $payableTotalPrice, $journalNumber)
                        : send_booking_confirmation_email($currentUserEmail, $currentUserName, $hall['name'] ?? 'Unknown Hall', $eventDate, $eventTime);

                    if (!$mailSent) {
                        error_log('Booking confirmation email failed to send for: ' . $currentUserEmail);
                    }
                }

                if ($paymentRequired) {
                    if ($paymentConfirmed) {
                        $redirectMessage = $isExternalPaymentRequestPayment
                            ? 'Payment submitted successfully. Waiting for accountant verification.'
                            : 'Payment successful. Booking confirmed.';
                        respond_with_redirect_or_json('my-bookings.php?success=' . urlencode($redirectMessage), $redirectMessage);
                    } elseif ($isNewAdminReviewBeforePayment) {
                        $pendingReviewUrl = current_user_role() === 'admin'
                            ? $adminManageBookingUrl . '&booking_action=pending'
                            : 'my-bookings.php?success=' . urlencode('Booking submitted successfully and sent to admin.');
                        respond_with_redirect_or_json($pendingReviewUrl, 'Booking submitted successfully and sent to admin.');
                    } else {
                        $redirectUrl = 'hall-detail.php'
                            . '?hall_id=' . (int) $hallId
                            . '&type=others'
                            . '&event_date=' . urlencode($eventDate)
                            . '&end_date=' . urlencode($endDate)
                            . '&event_time=' . urlencode($eventTime)
                            . '&booking_for=others'
                            . '&contact_name=' . urlencode($contactName)
                            . '&contact_email=' . urlencode($contactEmail)
                            . '&contact_phone=' . urlencode($contactPhone)
                            . '&agency_name=' . urlencode($agencyName)
                            . '&event_name=' . urlencode($eventName)
                            . '&guest_count=' . urlencode((string) $guestCount)
                            . '&special_instructions=' . urlencode($specialInstructions)
                            . '&open_payment=1';
                        respond_with_redirect_or_json($redirectUrl, 'Redirecting to payment flow');
                    }
                } else {
                    $msg = urlencode($paymentConfirmed ? 'Payment successful. Booking confirmed.' : 'Booking submitted successfully and sent to admin.');
                    $redirectUrl = (!$paymentConfirmed && $workflowStatus === 'pending_admin_approval' && current_user_role() === 'admin')
                        ? $adminManageBookingUrl . '&booking_action=pending'
                        : 'my-bookings.php?success=' . $msg;
                    respond_with_redirect_or_json($redirectUrl, rawurldecode($msg));
                }
                exit;
                }
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
    && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest'
    && !empty($errors)
) {
    respond_with_error_json(implode(' ', $errors), 422);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Hall</title>
    <style>
        html { font-size: 90%; }
        :root {
            --rim-ink: #233147;
            --rim-muted: #7b8798;
            --rim-border: #cdd4dd;
            --rim-paper: #f2f4f7;
            --rim-accent: #58b947;
            --rim-accent-end: #3f9633;
            --rim-accent-dark: #4aa23d;
            --rim-accent-end-dark: #357e2c;
        }

        body {
            font-family: "Times New Roman", Times, serif;
            background: var(--rim-paper);
            margin: 0;
            color: var(--rim-ink);
        }

        .hero {
            min-height: 240px;
            background-image: linear-gradient(rgba(26, 20, 14, 0.45), rgba(26, 20, 14, 0.45)),
                url('https://images.unsplash.com/photo-1559339352-11d035aa65de?auto=format&fit=crop&w=1900&q=80');
            background-size: cover;
            background-position: center;
            display: flex;
            align-items: center;
        }

        .hero-inner {
            width: min(980px, 92vw);
            margin: 0 auto;
            color: #ffffff;
        }

        .hero-title {
            margin: 0;
            font-size: clamp(2rem, 4.2vw, 3.2rem);
            line-height: 1;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }

        .hero-subtitle {
            margin: 0.5rem 0 0;
            font-size: 1.2rem;
            color: rgba(255, 255, 255, 0.9);
        }

        .wrap {
            max-width: 980px;
            margin: 32px auto 48px;
            padding: 0 16px;
        }

        .card {
            background: transparent;
            border: 0;
            border-radius: 10px;
            padding: 0;
        }

        .error {
            background: #fee2e2;
            color: #7f1d1d;
            border: 1px solid #fca5a5;
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 18px;
            font-weight: 500;
            animation: slideDown 0.3s ease-out;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .error div {
            margin-bottom: 6px;
        }

        .error div:last-child {
            margin-bottom: 0;
        }

        .availability-message {
            display: none;
            max-width: 560px;
            margin: 14px auto 0;
            padding: 0.8rem 1rem;
            border-radius: 8px;
            font-weight: 700;
            text-align: left;
            transition: background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease;
        }

        .availability-message.is-error {
            display: block;
            background: #fee2e2;
            border: 1px solid #fca5a5;
            color: #7f1d1d;
        }

        .availability-message.is-success {
            display: block;
            background: #dcfce7;
            border: 1px solid #86efac;
            color: #166534;
        }

        .availability-message.is-loading {
            display: block;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1d4ed8;
        }

        .top-actions {
            margin: 0 0 18px;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border: 1px solid var(--rim-border);
            border-radius: 999px;
            color: #1f2937;
            text-decoration: none;
            font-size: 1rem;
            line-height: 1;
            background: #ffffff;
        }

        .back-btn:hover,
        .back-btn:focus {
            background: #f3f4f6;
            color: #111827;
        }

        .form-grid {
            display: grid;
            gap: 16px;
        }

        .field {
            display: block;
        }

        .field.two {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .label {
            display: block;
            margin: 0 0 6px;
            color: #9aa3b2;
            text-transform: uppercase;
            letter-spacing: 0.13em;
            font-size: 0.72rem;
        }

        input,
        select,
        textarea {
            width: 100%;
            min-height: 44px;
            box-sizing: border-box;
            padding: 0 12px;
            margin: 0;
            border: 1px solid var(--rim-border);
            background: #f6f7f9;
            color: var(--rim-ink);
            font-size: 1.02rem;
        }

        textarea {
            min-height: 96px;
            padding-top: 10px;
            resize: vertical;
        }

        input[readonly] {
            color: #4b5563;
            background: #eef1f5;
        }

        .submit-btn {
            width: 280px;
            max-width: 100%;
            min-height: 48px;
            border: 0;
            background: linear-gradient(90deg, var(--rim-accent) 0%, var(--rim-accent-end) 100%);
            color: #fff;
            cursor: pointer;
            margin-top: 10px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            font-weight: 700;
            border-radius: 999px;
        }

        .submit-btn.disabled,
        .submit-btn:disabled {
            background: #9ca3af;
            cursor: not-allowed;
        }

        .submit-btn:hover,
        .submit-btn:focus {
            background: linear-gradient(90deg, var(--rim-accent-dark) 0%, var(--rim-accent-end-dark) 100%);
        }

        .hint {
            margin: 0 0 10px;
            color: #697386;
            font-size: 0.95rem;
        }

        .payment-field {
            background: #eef8eb;
            border: 1px solid #b8dfaf;
            border-radius: 6px;
            padding: 12px;
        }

        .payment-field .label {
            margin-bottom: 8px;
            color: #3f5f38;
        }

        .payment-field .hint {
            margin: 8px 0 0;
            color: #45623d;
            font-size: 0.9rem;
        }

        .payment-overlay,
        .gateway-overlay,
        .processing-overlay,
        .success-overlay {
            position: fixed;
            inset: 0;
            z-index: 3000;
            padding: 1.5rem;
            overflow-y: auto;
            background: linear-gradient(135deg, #5267e9 0%, #7434a9 100%);
        }

        .payment-overlay.is-open,
        .gateway-overlay.is-open,
        .processing-overlay.is-open,
        .success-overlay.is-open {
            display: grid !important;
            place-items: center;
        }

        .payment-modal {
            box-sizing: border-box;
            width: min(100%, 520px) !important;
            max-height: calc(100vh - 2rem);
            margin: 0 auto !important;
            padding: 1.25rem 1.3rem 1.15rem !important;
            background: #ffffff !important;
            border-radius: 16px !important;
            color: #111827;
            text-align: left;
            overflow-y: auto;
            box-shadow: 0 24px 70px rgba(15, 23, 42, 0.3);
            position: relative;
        }

        .payment-close,
        .gateway-close {
            border: 0;
            background: transparent;
            color: #334155;
            cursor: pointer;
            border-radius: 999px;
            min-width: 36px;
            min-height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .payment-close {
            position: absolute;
            top: 0.75rem;
            right: 0.75rem;
            font-size: 1.35rem;
        }

        .pay-brand-icon {
            width: 64px;
            height: 52px;
            margin: 0 auto 1rem;
            border-radius: 8px;
            background: linear-gradient(180deg, #1677ff, #0057db);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.35rem;
            box-shadow: 0 10px 24px rgba(22, 119, 255, 0.28);
        }

        .pay-brand-icon img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }

        .payment-modal h2 {
            margin: 0;
            font-family: "Times New Roman", Times, serif;
            font-size: 1.35rem;
            font-weight: 800;
            color: #111827;
        }

        .payment-subtitle {
            margin: 0.45rem 0 0.9rem;
            color: #64748b;
            font-family: "Times New Roman", Times, serif;
            font-size: 0.82rem;
        }

        .payment-event-name {
            margin: 0 0 0.85rem;
            font-family: "Times New Roman", Times, serif;
            font-size: 1.05rem;
            font-weight: 800;
            color: #111827;
        }

        .payment-info {
            margin-top: 0.65rem !important;
            text-align: left;
            display: grid;
            gap: 0.45rem;
            color: #475569;
            font-family: "Times New Roman", Times, serif;
            font-size: 0.78rem;
        }

        .payment-info-item {
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.45rem;
            min-width: 0;
        }

        .payment-info-item i {
            color: #5267e9;
            flex: 0 0 auto;
        }

        .payment-divider {
            height: 1px !important;
            margin: 0.9rem 0 !important;
            background: #dbe3ee !important;
        }

        .payment-summary {
            display: flex !important;
            justify-content: space-between !important;
            gap: 1rem;
            font-family: "Times New Roman", Times, serif;
            color: #111827;
            font-weight: 800;
            font-size: 0.86rem;
        }

        .payment-summary p {
            margin: 0;
        }

        .payment-cta {
            width: 100%;
            min-height: 48px;
            margin-top: 1.2rem !important;
            padding: 0.8rem 1rem !important;
            border-radius: 999px !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            background: linear-gradient(90deg, #5267e9, #7434a9) !important;
            color: #ffffff !important;
            font-family: "Times New Roman", Times, serif;
            font-weight: 800;
            text-decoration: none !important;
            box-shadow: 0 14px 28px rgba(82, 103, 233, 0.3);
        }

        .payment-secured {
            margin: 0.9rem 0 0;
            color: #64748b;
            font-family: "Times New Roman", Times, serif;
            font-size: 0.76rem;
        }

        .gateway-shell {
            width: min(100%, 960px) !important;
            min-height: 560px;
            margin: 0 auto !important;
            padding: 0 !important;
            background: #ffffff !important;
            border-radius: 12px !important;
            overflow: hidden;
            display: grid;
            grid-template-columns: 280px minmax(0, 1fr);
            box-shadow: 0 28px 90px rgba(15, 23, 42, 0.35);
        }

        .gateway-left {
            float: none !important;
            width: auto !important;
            padding: 1.1rem !important;
            background: linear-gradient(160deg, #5470ee 0%, #5b6eea 58%, #6e3bbb 100%);
            color: #ffffff;
            min-height: 100%;
            display: flex;
            flex-direction: column;
            gap: 0.9rem;
            position: relative;
        }

        .gateway-brand {
            display: inline-flex;
            align-items: center;
            gap: 0.55rem;
            font-family: "Times New Roman", Times, serif;
            font-weight: 800;
        }

        .gateway-brand-mark {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.92);
            padding: 0.25rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
        }

        .gateway-brand-mark img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }

        .gateway-summary-card,
        .gateway-account-card {
            background: rgba(255, 255, 255, 0.94);
            color: #111827;
            border-radius: 8px;
            padding: 0.9rem;
            font-family: "Times New Roman", Times, serif;
            box-shadow: 0 12px 24px rgba(15, 23, 42, 0.14);
        }

        .gateway-summary-title {
            margin: 0 0 0.4rem;
            color: #475569;
            font-size: 0.78rem;
            font-weight: 700;
        }

        .gateway-summary-amount {
            margin: 0;
            color: #111827;
            font-size: 1.25rem;
            font-weight: 900;
        }

        .gateway-account-card {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.78rem;
            font-weight: 800;
        }

        .gateway-illustration {
            margin-top: auto;
            min-height: 170px;
            border-radius: 10px;
            background:
                linear-gradient(135deg, transparent 55%, rgba(255,255,255,0.16) 55%),
                linear-gradient(45deg, rgba(255,255,255,0.15), rgba(255,255,255,0));
            position: relative;
        }

        .gateway-illustration::before,
        .gateway-illustration::after {
            content: "";
            position: absolute;
            border: 2px solid rgba(255,255,255,0.65);
            border-radius: 10px;
        }

        .gateway-illustration::before {
            width: 82px;
            height: 58px;
            left: 34px;
            bottom: 28px;
            transform: skewY(-12deg);
        }

        .gateway-illustration::after {
            width: 46px;
            height: 46px;
            right: 52px;
            bottom: 72px;
            border-radius: 50%;
        }

        .gateway-secured {
            margin: 0;
            color: rgba(255,255,255,0.85);
            font-family: "Times New Roman", Times, serif;
            font-size: 0.75rem;
        }

        .gateway-main {
            margin-left: 0 !important;
            padding: 1.05rem 1.3rem 1.5rem !important;
            min-width: 0;
            font-family: "Times New Roman", Times, serif;
        }

        .gateway-topbar {
            display: flex !important;
            justify-content: space-between !important;
            align-items: center !important;
            margin-bottom: 1rem !important;
            color: #111827;
        }

        .gateway-title {
            margin: 0;
            font-size: 0.92rem;
            font-weight: 900;
        }

        .gateway-options-grid {
            width: min(100%, 460px);
            margin: 0 auto;
            display: grid;
            gap: 1rem;
        }

        .gateway-mode-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            color: #475569;
            font-size: 0.78rem;
            font-weight: 800;
        }

        .gateway-methods {
            display: flex;
            align-items: center;
            gap: 1rem;
            flex-wrap: wrap;
            font-size: 0.84rem;
            color: #334155;
        }

        .gateway-qr-card {
            display: grid;
            grid-template-columns: 160px minmax(0, 1fr);
            gap: 1rem;
            align-items: center;
            background: #f8fafc;
            border: 1px solid #edf2f7;
            border-radius: 8px;
            padding: 1rem;
        }

        .gateway-qr {
            width: 150px;
            aspect-ratio: 1;
            border: 8px solid #ffffff;
            border-radius: 6px;
            display: block;
            object-fit: cover;
            background: #ffffff;
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.12);
        }

        .gateway-upi-logos {
            display: block;
            width: min(160px, 100%);
            height: auto;
            margin-top: 0.5rem;
            object-fit: contain;
        }

        .gateway-upi-panel,
        #gatewayCashPanel {
            margin-top: 0 !important;
            display: grid;
            gap: 0.55rem;
        }

        .gateway-upi-panel label,
        #gatewayCashPanel label {
            color: #334155;
            font-weight: 800;
            font-size: 0.82rem;
        }

        .gateway-screenshot-input {
            background: #ffffff;
            color: #334155;
        }

        .gateway-upi-panel input,
        #gatewayCashPanel input {
            width: 100%;
            min-height: 48px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 0.75rem 0.85rem;
            font: inherit;
            box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.08);
        }

        .gateway-upi-panel button,
        #gatewayCashPanel button {
            width: 100%;
            min-height: 48px;
            margin-top: 0.15rem !important;
            border: 0;
            border-radius: 8px;
            background: #030712;
            color: #ffffff;
            font-weight: 900;
        }

        /* Match the hall detail "Book This Hall" payment flow */
        .payment-overlay {
            background: linear-gradient(120deg, rgba(57, 109, 247, 0.86), rgba(109, 60, 188, 0.86)) !important;
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1200;
            padding: 1rem;
        }

        .payment-overlay.is-open {
            display: flex !important;
            place-items: initial;
        }

        .payment-modal {
            width: 100% !important;
            max-width: 520px !important;
            max-height: calc(100vh - 2rem);
            box-sizing: border-box;
            background: #fff !important;
            border-radius: 16px !important;
            border: 1px solid #e8ebf3;
            box-shadow: 0 20px 45px rgba(10, 14, 29, 0.35);
            padding: 1.25rem 1.3rem 1.15rem !important;
            position: relative;
            color: #111827;
            text-align: left;
            overflow-y: auto;
        }

        .payment-icon {
            width: 50px;
            height: 50px;
            margin: 0 auto 0.55rem;
            border-radius: 13px;
            display: grid;
            place-items: center;
            background: linear-gradient(140deg, #dbe8ff, #edf3ff);
            color: var(--rim-accent);
            font-size: 1.45rem;
        }

        .payment-title {
            text-align: center;
            font-family: "Times New Roman", Times, serif;
            font-size: 1.35rem;
            font-weight: 800;
            margin: 0;
        }

        .payment-subtitle {
            text-align: center;
            color: #6b7280;
            margin: 0.35rem 0 0.55rem;
            font-family: "Times New Roman", Times, serif;
            font-size: 0.9rem;
        }

        .payment-event-name {
            text-align: center;
            font-size: 1.35rem;
            font-family: "Times New Roman", Times, serif;
            font-weight: 800;
            line-height: 1.15;
            margin: 0 0 0.65rem;
        }

        .payment-summary {
            display: grid !important;
            grid-template-columns: 1fr 1fr;
            gap: 0.5rem 1rem;
            margin-bottom: 1rem;
            font-family: "Times New Roman", Times, serif;
            color: #111827;
            font-weight: 700;
            font-size: 0.95rem;
        }

        .payment-summary p {
            margin: 0;
        }

        .payment-cta {
            box-sizing: border-box;
            width: 100%;
            min-height: 50px;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            background: linear-gradient(90deg, var(--rim-accent), var(--rim-accent-end)) !important;
            box-shadow: 0 7px 20px rgba(63, 150, 51, 0.28);
            font-family: "Times New Roman", Times, serif;
            font-size: 1rem;
            font-weight: 800;
            text-decoration: none !important;
        }

        .payment-secure {
            text-align: center;
            color: #6b7280;
            margin: 0.7rem 0 0;
            font-size: 0.92rem;
        }

        .gateway-overlay {
            background: rgba(17, 24, 39, 0.62) !important;
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1300;
            padding: 1rem;
        }

        .gateway-overlay.is-open {
            display: flex !important;
            place-items: initial;
        }

        .gateway-shell {
            width: min(980px, 100%) !important;
            min-height: 520px;
            border-radius: 14px;
            overflow: hidden;
            display: grid;
            grid-template-columns: 290px 1fr;
            background: #fff;
            border: 4px solid #58b947;
            box-shadow: 0 26px 60px rgba(10, 14, 29, 0.42);
        }

        .gateway-left {
            background: linear-gradient(160deg, #4aa23d 0%, #4ba63e 60%, #58b947 100%);
            color: #fff;
            padding: 1rem 0.95rem;
            display: flex;
            flex-direction: column;
            gap: 0.7rem;
        }

        .gateway-brand {
            font-family: "Times New Roman", Times, serif;
            font-size: 1.5rem;
        }

        .gateway-brand-mark {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            background: rgba(255, 255, 255, 0.92);
        }

        .gateway-brand-mark img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .gateway-user-chip {
            background: rgba(255, 255, 255, 0.93);
            color: #111827;
            border-radius: 10px;
            padding: 0.8rem 0.85rem;
        }

        .gateway-left-footer {
            margin-top: auto;
            color: rgba(255, 255, 255, 0.9);
            font-size: 0.87rem;
        }

        .gateway-main {
            padding: 0.7rem 1.25rem 1rem;
            background: #fff;
        }

        .gateway-topbar-title,
        .gateway-section-title {
            margin: 0;
            font-weight: 700;
            color: #374151;
        }

        .gateway-section-title {
            margin-bottom: 0.45rem;
            font-size: 0.95rem;
        }

        .gateway-qr-card {
            border: 1px solid #eceff4;
            border-radius: 10px;
            background: #fafbff;
            padding: 0.8rem;
            display: flex;
            align-items: center;
            gap: 0.9rem;
            margin-bottom: 1rem;
        }

        .gateway-qr-text {
            color: #4b5563;
            font-size: 0.9rem;
        }

        .gateway-qr-image {
            width: 128px;
            height: 128px;
            border-radius: 8px;
            object-fit: cover;
            background: #fff;
            border: 1px solid #dbe0ea;
        }

        .gateway-apps {
            display: flex;
            gap: 0.35rem;
            flex-wrap: wrap;
            margin-top: 0.35rem;
        }

        .gateway-app-badge {
            background: #e9efff;
            border: 1px solid #d8e4ff;
            color: #2347b6;
            padding: 0.12rem 0.45rem;
            border-radius: 999px;
            font-size: 0.77rem;
            font-weight: 700;
        }

        .gateway-upi-label {
            display: block;
            font-weight: 700;
            margin-bottom: 0.4rem;
        }

        .gateway-upi-input {
            width: 100%;
            min-height: 44px;
            border-radius: 8px;
            border: 1px solid #c6cedb;
            padding: 0.5rem 0.65rem;
            margin-bottom: 0.65rem;
        }

        .gateway-pay-btn {
            width: 100%;
            border: 0;
            min-height: 44px;
            border-radius: 9px;
            background: #080d27;
            color: #fff;
            font-weight: 700;
        }

        .processing-overlay {
            background: rgba(13, 18, 34, 0.64) !important;
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1400;
            padding: 1rem;
        }

        .success-overlay {
            background: rgba(17, 24, 39, 0.6) !important;
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1500;
            padding: 1rem;
        }

        .processing-overlay.is-open,
        .success-overlay.is-open {
            display: flex !important;
            place-items: initial;
        }

        .processing-card {
            width: min(560px, 100%);
            background: #fff;
            border-radius: 14px;
            padding: 2rem 1.2rem 1.35rem;
            text-align: center;
            box-shadow: 0 18px 40px rgba(10, 14, 29, 0.35);
        }

        .processing-card h3 {
            font-size: 2rem;
            margin-bottom: 0.35rem;
            font-family: "Times New Roman", Times, serif;
        }

        .processing-card p {
            color: #4b5563;
            margin-bottom: 1.2rem;
        }

        .processing-spinner {
            width: 68px;
            height: 68px;
            border-radius: 50%;
            border: 6px solid #f3d66a;
            border-top-color: #ffcc00;
            margin: 0 auto 1rem;
            animation: spin 1s linear infinite;
        }

        .success-panel {
            width: min(930px, 100%);
            background: linear-gradient(165deg, #02a84f 0%, #06b15b 100%);
            border-radius: 12px;
            color: #fff;
            padding: 1.35rem 1rem 1.15rem;
            box-shadow: 0 20px 45px rgba(6, 120, 50, 0.45);
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }

        .success-headline {
            text-align: center;
            margin-bottom: 0.8rem;
        }

        .success-headline small {
            display: block;
            opacity: 0.85;
        }

        .success-headline h3 {
            margin: 0;
            font-size: 2rem;
            font-family: "Times New Roman", Times, serif;
        }

        .success-receipt {
            background: #fff;
            color: #111827;
            border-radius: 10px;
            max-width: 420px;
            margin: 0.75rem auto 0.65rem;
            padding: 0.9rem 1rem;
        }

        .success-receipt-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 0.45rem;
        }

        .success-receipt-row p {
            margin: 0;
        }

        .success-receipt-small {
            color: #6b7280;
            font-size: 0.86rem;
        }

        .success-secure {
            text-align: center;
            margin: 0;
        }

        .success-loading {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.55rem;
            margin: 0.15rem auto 0.75rem;
            color: rgba(255, 255, 255, 0.94);
            font-size: 0.9rem;
            font-weight: 700;
        }

        .success-loading-dot {
            width: 18px;
            height: 18px;
            border-radius: 999px;
            border: 3px solid rgba(255, 255, 255, 0.36);
            border-top-color: #ffffff;
            animation: spin 0.8s linear infinite;
        }

        .processing-modal,
        .success-modal,
        .booking-confirmed-modal {
            width: min(100%, 640px) !important;
            margin: 0 auto !important;
            padding: 1.5rem !important;
            background: #ffffff !important;
            border-radius: 12px !important;
            box-shadow: 0 28px 80px rgba(15, 23, 42, 0.28);
            font-family: "Times New Roman", Times, serif;
            text-align: center;
        }

        .processing-modal {
            min-height: 260px;
            display: grid;
            place-items: center;
            overflow: hidden;
            position: relative;
        }

        .processing-modal::before {
            content: "";
            position: absolute;
            left: -6%;
            right: 24%;
            bottom: 38px;
            height: 66px;
            background: linear-gradient(90deg, rgba(82,103,233,0), rgba(82,103,233,0.85), rgba(82,103,233,0));
            border-radius: 999px;
            transform: skewX(-12deg);
        }

        .processing-modal::after {
            content: "";
            position: absolute;
            right: 30%;
            bottom: 64px;
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: radial-gradient(circle at 35% 35%, #fde68a, #facc15 62%, #eab308);
            box-shadow: 0 10px 24px rgba(234, 179, 8, 0.28);
        }

        .processing-content {
            position: relative;
            z-index: 1;
            align-self: start;
            margin-top: 1rem;
        }

        .processing-content h3,
        .success-modal h3,
        .booking-confirmed-modal h2 {
            margin: 0 0 0.6rem;
            font-weight: 900;
            color: #111827;
        }

        .processing-content p {
            margin: 0;
            color: #475569;
            font-size: 0.86rem;
        }

        .processing-secured {
            position: absolute;
            z-index: 1;
            bottom: 1rem;
            color: #64748b;
            font-size: 0.75rem;
        }

        .success-modal {
            min-height: 560px;
            background: #079b55 !important;
            color: #ffffff;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 1.4rem;
        }

        .success-modal h3,
        .success-modal p {
            color: #ffffff;
            margin: 0;
        }

        .success-check {
            width: 78px;
            height: 78px;
            border-radius: 50%;
            border: 7px solid #a3e635;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin: 0.85rem auto 0.95rem;
            color: #d9f99d;
            font-size: 2.1rem;
            box-shadow: 0 0 0 10px rgba(163, 230, 53, 0.12);
        }

        .payment-receipt-card {
            width: min(100%, 280px);
            background: rgba(255,255,255,0.92);
            color: #111827;
            border-radius: 8px;
            padding: 1rem;
            text-align: left;
            box-shadow: 0 16px 34px rgba(15, 23, 42, 0.2);
        }

        .payment-receipt-row {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            font-weight: 800;
            margin-bottom: 0.75rem;
        }

        .payment-receipt-card small {
            display: block;
            color: #475569;
            margin-top: 0.45rem;
            word-break: break-word;
        }

        .booking-confirmed-modal {
            width: min(100%, 560px) !important;
        }

        .booking-confirmed-icon {
            width: 64px;
            height: 64px;
            margin: 0 auto 1rem;
            border-radius: 50%;
            background: #198754;
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
        }

        .booking-confirmed-modal h2 {
            font-size: clamp(2rem, 7vw, 3rem);
        }

        .booking-confirmed-modal > p {
            color: #64748b;
            margin: 0 0 1.4rem;
        }

        .booking-details-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1.25rem;
            text-align: left;
        }

        .booking-details-card {
            border-radius: 10px;
            background: #f8fafc;
            padding: 1rem;
        }

        .booking-details-card h3 {
            margin: 0 0 0.8rem;
            font-size: 0.95rem;
            font-weight: 900;
            color: #111827;
        }

        .booking-details-card p {
            margin: 0.45rem 0;
            color: #334155;
            font-size: 0.86rem;
            word-break: break-word;
        }

        @media (max-width: 640px) {
            .booking-details-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 760px) {
            .gateway-shell {
                grid-template-columns: 1fr;
                min-height: auto;
            }

            .gateway-left {
                min-height: auto;
            }

            .gateway-illustration {
                display: none;
            }

            .gateway-qr-card {
                grid-template-columns: 1fr;
                justify-items: center;
                text-align: center;
            }
        }

        /* Reservations payment flow: keep the modal, gateway, processing, and success screens visually consistent. */
        .payment-overlay {
            background: linear-gradient(120deg, rgba(42, 69, 175, 0.84), rgba(86, 53, 167, 0.84)) !important;
            backdrop-filter: blur(2px);
            align-items: center !important;
            justify-content: center !important;
            padding: 1rem !important;
        }

        .payment-modal {
            width: min(100%, 520px) !important;
            max-height: calc(100vh - 2rem);
            padding: 1.35rem 1.35rem 1.15rem !important;
            border: 1px solid #e6edf4 !important;
            border-radius: 16px !important;
            background: #ffffff !important;
            box-shadow: 0 26px 70px rgba(9, 16, 35, 0.34) !important;
            color: #111827 !important;
            font-family: "Times New Roman", Times, serif !important;
            overflow-y: auto;
        }

        .payment-close {
            width: 34px !important;
            height: 34px !important;
            min-width: 34px !important;
            min-height: 34px !important;
            top: 0.72rem !important;
            right: 0.78rem !important;
            color: #4b5563 !important;
            font-size: 1rem !important;
        }

        .payment-close:hover,
        .payment-close:focus {
            background: #f3f4f6 !important;
            color: #111827 !important;
        }

        .payment-icon {
            width: 54px !important;
            height: 54px !important;
            margin: 0 auto 0.55rem !important;
            border-radius: 14px !important;
            background: #eaf5e8 !important;
            color: #4aa23d !important;
            padding: 0.45rem !important;
            font-size: 1.55rem !important;
        }

        .payment-icon img {
            width: 100% !important;
            height: 100% !important;
            object-fit: contain !important;
            display: block !important;
        }

        .payment-title {
            margin: 0 !important;
            color: #111827 !important;
            font-family: "Times New Roman", Times, serif !important;
            font-size: clamp(1.55rem, 4vw, 2rem) !important;
            line-height: 1.05 !important;
            font-weight: 700 !important;
            text-align: center !important;
        }

        .payment-subtitle {
            margin: 0.4rem 0 0.6rem !important;
            color: #64748b !important;
            font-family: "Times New Roman", Times, serif !important;
            font-size: 0.95rem !important;
            text-align: center !important;
        }

        .payment-event-name {
            margin: 0 0 0.75rem !important;
            color: #111827 !important;
            font-family: "Times New Roman", Times, serif !important;
            font-size: clamp(1.35rem, 4vw, 1.8rem) !important;
            line-height: 1.08 !important;
            font-weight: 700 !important;
            text-align: center !important;
        }

        .payment-info {
            display: grid !important;
            gap: 0.42rem !important;
            margin: 0 0 0.85rem !important;
            color: #475569 !important;
            font-size: 0.9rem !important;
        }

        .payment-info-item {
            display: flex !important;
            align-items: flex-start !important;
            gap: 0.5rem !important;
            margin: 0 !important;
        }

        .payment-info-item i {
            color: #4aa23d !important;
            margin-top: 0.1rem;
        }

        .payment-divider {
            height: 1px !important;
            border: 0 !important;
            background: #dbe3ee !important;
            margin: 0.75rem 0 0.7rem !important;
        }

        .payment-summary {
            display: grid !important;
            grid-template-columns: 1fr 1fr !important;
            gap: 0.45rem 1rem !important;
            margin: 0 0 1rem !important;
            color: #111827 !important;
            font-family: "Times New Roman", Times, serif !important;
            font-size: 0.98rem !important;
            font-weight: 700 !important;
        }

        .payment-summary p {
            margin: 0 !important;
        }

        .payment-cta {
            width: 100% !important;
            min-height: 54px !important;
            margin: 0.95rem 0 0 !important;
            padding: 0.9rem 1rem !important;
            border-radius: 999px !important;
            background: linear-gradient(90deg, #58b947, #3f9633) !important;
            color: #ffffff !important;
            font-family: "Times New Roman", Times, serif !important;
            font-size: 1.08rem !important;
            font-weight: 800 !important;
            box-shadow: 0 16px 28px rgba(63, 150, 51, 0.24) !important;
        }

        .payment-cta:hover,
        .payment-cta:focus {
            background: linear-gradient(90deg, #4aa23d, #357e2c) !important;
            color: #ffffff !important;
        }

        .payment-secure {
            margin: 0.68rem 0 0 !important;
            color: #64748b !important;
            font-size: 0.88rem !important;
            text-align: center !important;
        }

        .gateway-overlay {
            background: rgba(15, 23, 42, 0.66) !important;
            align-items: center !important;
            justify-content: center !important;
            padding: 1rem !important;
        }

        .gateway-shell {
            width: min(100%, 980px) !important;
            min-height: 520px !important;
            border: 4px solid #58b947 !important;
            border-radius: 14px !important;
            background: #ffffff !important;
            box-shadow: 0 28px 70px rgba(8, 13, 29, 0.42) !important;
            display: grid !important;
            grid-template-columns: 290px minmax(0, 1fr) !important;
            overflow: hidden !important;
            font-family: "Times New Roman", Times, serif !important;
        }

        .gateway-left {
            padding: 1rem !important;
            background: linear-gradient(160deg, #4aa23d 0%, #4ba63e 58%, #58b947 100%) !important;
            color: #ffffff !important;
            display: flex !important;
            flex-direction: column !important;
            gap: 0.85rem !important;
        }

        .gateway-brand {
            display: flex !important;
            align-items: center !important;
            gap: 0.58rem !important;
            margin: 0 0 0.25rem !important;
            color: #ffffff !important;
            font-family: "Times New Roman", Times, serif !important;
            font-size: 1.45rem !important;
            font-weight: 700 !important;
            line-height: 1.05 !important;
        }

        .gateway-brand-mark {
            width: 36px !important;
            height: 36px !important;
            border-radius: 9px !important;
            background: rgba(255, 255, 255, 0.94) !important;
            padding: 0.22rem !important;
        }

        .gateway-summary-card,
        .gateway-user-chip {
            background: rgba(255, 255, 255, 0.94) !important;
            color: #111827 !important;
            border-radius: 10px !important;
            padding: 0.9rem !important;
            box-shadow: 0 12px 24px rgba(15, 23, 42, 0.12) !important;
        }

        .gateway-summary-title {
            margin: 0 0 0.38rem !important;
            color: #475569 !important;
            font-size: 0.86rem !important;
            font-weight: 700 !important;
        }

        .gateway-summary-amount {
            margin: 0 !important;
            color: #111827 !important;
            font-size: clamp(1.55rem, 4vw, 2rem) !important;
            line-height: 1 !important;
            font-weight: 800 !important;
        }

        .gateway-user-chip {
            display: flex !important;
            justify-content: space-between !important;
            align-items: center !important;
            gap: 0.75rem !important;
            font-size: 0.92rem !important;
        }

        .gateway-user-chip p {
            margin: 0 !important;
        }

        .gateway-left-footer {
            margin: auto 0 0 !important;
            color: rgba(255, 255, 255, 0.92) !important;
            font-size: 0.88rem !important;
        }

        .gateway-left-footer strong {
            font-family: "Times New Roman", Times, serif !important;
            font-size: 1rem !important;
        }

        .gateway-main {
            padding: 0.8rem 1.25rem 1.05rem !important;
            background: #ffffff !important;
            min-width: 0 !important;
        }

        .gateway-topbar {
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 0.75rem !important;
            margin: 0 0 0.75rem !important;
            padding-bottom: 0.62rem !important;
            border-bottom: 1px solid #eceff4 !important;
        }

        .gateway-topbar-title {
            margin: 0 !important;
            color: #374151 !important;
            font-size: 0.98rem !important;
            font-weight: 800 !important;
        }

        .gateway-close {
            width: 34px !important;
            height: 34px !important;
            min-width: 34px !important;
            min-height: 34px !important;
            color: #374151 !important;
            border-radius: 999px !important;
        }

        .gateway-close:hover,
        .gateway-close:focus {
            background: #f3f4f6 !important;
        }

        .gateway-section-title {
            margin: 0 0 0.48rem !important;
            color: #374151 !important;
            font-size: 0.95rem !important;
            font-weight: 800 !important;
        }

        .gateway-methods {
            display: flex !important;
            align-items: center !important;
            gap: 1rem !important;
            flex-wrap: wrap !important;
            color: #334155 !important;
            font-size: 0.88rem !important;
            margin-bottom: 0.85rem !important;
        }

        .gateway-methods label {
            display: inline-flex !important;
            align-items: center !important;
            gap: 0.4rem !important;
            margin: 0 !important;
        }

        .gateway-qr-card {
            display: flex !important;
            align-items: center !important;
            gap: 0.9rem !important;
            margin: 0 0 1rem !important;
            padding: 0.85rem !important;
            border: 1px solid #eceff4 !important;
            border-radius: 10px !important;
            background: #fafbff !important;
        }

        .gateway-qr-image {
            width: 132px !important;
            height: 132px !important;
            border: 1px solid #dbe0ea !important;
            border-radius: 8px !important;
            background: #ffffff !important;
            object-fit: cover !important;
        }

        .gateway-qr-text {
            color: #4b5563 !important;
            font-size: 0.92rem !important;
            line-height: 1.35 !important;
        }

        .gateway-apps {
            display: flex !important;
            flex-wrap: wrap !important;
            gap: 0.35rem !important;
            margin-top: 0.45rem !important;
        }

        .gateway-app-badge {
            padding: 0.14rem 0.48rem !important;
            border: 1px solid #d8e4ff !important;
            border-radius: 999px !important;
            background: #e9efff !important;
            color: #2347b6 !important;
            font-size: 0.76rem !important;
            font-weight: 800 !important;
        }

        .gateway-upi-panel,
        #gatewayCashPanel {
            margin-top: 0 !important;
            padding: 0.85rem !important;
            border: 1px solid #eceff4 !important;
            border-radius: 10px !important;
            background: #ffffff !important;
        }

        .gateway-upi-label {
            display: block !important;
            margin: 0 0 0.45rem !important;
            color: #111827 !important;
            font-size: 0.9rem !important;
            font-weight: 800 !important;
        }

        .gateway-upi-input {
            width: 100% !important;
            min-height: 44px !important;
            margin: 0 0 0.65rem !important;
            padding: 0.55rem 0.7rem !important;
            border: 1px solid #c6cedb !important;
            border-radius: 8px !important;
            background: #ffffff !important;
            color: #111827 !important;
            font: inherit !important;
        }

        .gateway-pay-btn {
            width: 100% !important;
            min-height: 44px !important;
            border: 0 !important;
            border-radius: 9px !important;
            background: #080d27 !important;
            color: #ffffff !important;
            font-weight: 800 !important;
        }

        .gateway-pay-btn:hover,
        .gateway-pay-btn:focus {
            background: #131a3f !important;
        }

        .processing-overlay,
        .success-overlay {
            background: rgba(15, 23, 42, 0.66) !important;
            align-items: center !important;
            justify-content: center !important;
            padding: 1rem !important;
        }

        .processing-card {
            width: min(100%, 560px) !important;
            padding: 2rem 1.2rem 1.35rem !important;
            border-radius: 14px !important;
            background: #ffffff !important;
            text-align: center !important;
            box-shadow: 0 20px 45px rgba(10, 14, 29, 0.34) !important;
        }

        .processing-card h3,
        .success-headline h3 {
            font-family: "Times New Roman", Times, serif !important;
            font-size: clamp(1.65rem, 5vw, 2rem) !important;
            font-weight: 700 !important;
            line-height: 1.05 !important;
        }

        .processing-spinner {
            width: 68px !important;
            height: 68px !important;
            border: 6px solid #f3d66a !important;
            border-top-color: #ffcc00 !important;
        }

        .success-panel {
            width: min(100%, 930px) !important;
            padding: 1.35rem 1rem 1.15rem !important;
            border-radius: 12px !important;
            background: linear-gradient(165deg, #02a84f 0%, #06b15b 100%) !important;
            color: #ffffff !important;
            box-shadow: 0 20px 45px rgba(6, 120, 50, 0.45) !important;
            display: flex !important;
            flex-direction: column !important;
            align-items: center !important;
            text-align: center !important;
        }

        .success-receipt {
            max-width: 420px !important;
            border-radius: 10px !important;
        }

        @media (max-width: 760px) {
            .payment-summary {
                grid-template-columns: 1fr !important;
            }

            .gateway-shell {
                grid-template-columns: 1fr !important;
                min-height: 0 !important;
                max-height: 92vh !important;
                overflow: auto !important;
            }

            .gateway-left {
                min-height: 0 !important;
            }

            .gateway-qr-card {
                display: grid !important;
                grid-template-columns: 1fr !important;
                justify-items: center !important;
                text-align: center !important;
            }
        }

        .amount-line {
            margin: 8px 0 10px;
            color: #214a18;
            font-size: 0.95rem;
            font-weight: 700;
        }

        .file-note {
            margin-top: 8px;
            color: #45623d;
            font-size: 0.86rem;
        }

        @media (max-width: 760px) {
            .field.two {
                grid-template-columns: 1fr;
                gap: 16px;
            }

            .hero {
                min-height: 200px;
            }
        }
    </style>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <header class="hero">
        <div class="hero-inner">
            <h1 class="hero-title">Reservations &amp; Booking</h1>
            <p class="hero-subtitle">Please fill out this form to make a reservation</p>
        </div>
    </header>

    <div class="wrap">
        <div class="card">
            <div class="top-actions">
                <a class="back-btn" href="halls.php" aria-label="Go back">&larr;</a>
            </div>

            <p class="hint"><?php echo $isEditMode ? 'Update your pending booking request details below.' : 'Book Now and Book This Hall use this same reservation form.'; ?></p>

            <?php if (!empty($errors)): ?>
                <div class="error">
                    <?php foreach ($errors as $error): ?>
                        <div><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="book.php" class="form-grid" id="bookingForm">
                <?php if ($isEditMode): ?>
                    <input type="hidden" name="booking_id" value="<?php echo (int) $bookingId; ?>">
                <?php endif; ?>

                <!-- Booking For Toggle Section - Removed for Other Agency users -->
                <?php if (!$isOthersUser): ?>
                <div class="field" style="grid-column: 1/-1; margin-bottom: 20px; padding-bottom: 20px; border-bottom: 1px solid #e0e0e0;">
                    <label class="label">Booking for:</label>
                    <div style="display: flex; gap: 20px; margin-top: 12px;">
                        <label style="display: flex; align-items: center; cursor: pointer; font-weight: normal;">
                            <input type="radio" name="booking_for" value="yourself" <?php echo $bookingFor === 'yourself' ? 'checked' : ''; ?> required style="margin-right: 8px;">
                            <span>Yourself</span>
                        </label>
                        <label style="display: flex; align-items: center; cursor: pointer; font-weight: normal;">
                            <input type="radio" name="booking_for" value="others" <?php echo $bookingFor === 'others' ? 'checked' : ''; ?> required style="margin-right: 8px;">
                            <span>Others</span>
                        </label>
                    </div>
                <?php if (!$shouldShowPrice): ?>
                    <p class="hint">As an internal user booking for yourself, this reservation does not require payment.</p>
                <?php endif; ?>
                </div>
                <?php else: ?>
                <!-- For Other Agency users, force booking as others with payment required -->
                <input type="hidden" name="booking_for" value="others">
                <div class="field" style="grid-column: 1/-1; margin-bottom: 20px; padding-bottom: 20px; border-bottom: 1px solid #e0e0e0;">
                    <p class="hint"><strong>As an external agency, this booking requires payment. Please provide contact details below.</strong></p>
                </div>
                <?php endif; ?>

                <div class="field" id="agencyField" style="<?php echo ($bookingFor === 'others' || $isOthersUser) ? '' : 'display:none;'; ?>">
                    <label class="label" for="agency_name">Agency Name</label>
                    <input id="agency_name" type="text" name="agency_name" value="<?php echo htmlspecialchars($agencyName, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Agency or organization name" <?php echo ($bookingFor === 'others' || $isOthersUser) ? 'required' : ''; ?>>
                </div>

                <div class="field two">
                    <div>
                    <label class="label" for="display_name" id="displayNameLabel"><?php echo ($bookingFor === 'others' || $isOthersUser) ? 'Representative Name' : 'Name'; ?></label>
                        <input id="display_name" type="text" name="contact_name" value="<?php echo htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8'); ?>" data-self-value="<?php echo htmlspecialchars($currentUserName, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Enter full name" <?php echo ($bookingFor === 'others' || $isOthersUser) ? 'required' : 'readonly'; ?>>
                    </div>

                    <div id="contactPhoneField" style="<?php echo ($bookingFor === 'others' || $isOthersUser) ? '' : 'display:none;'; ?>">
                        <label class="label" for="contact_phone">Phone Number</label>
                        <input id="contact_phone" type="tel" name="contact_phone" value="<?php echo htmlspecialchars($contactPhone, ENT_QUOTES, 'UTF-8'); ?>" placeholder="+975 XXXXXXXX" <?php echo ($bookingFor === 'others' || $isOthersUser) ? 'required' : ''; ?>>
                    </div>
                </div>

                <div class="field">
                    <label class="label" for="display_email">Email</label>
                    <input id="display_email" type="email" name="contact_email" value="<?php echo htmlspecialchars($displayEmail, ENT_QUOTES, 'UTF-8'); ?>" data-self-value="<?php echo htmlspecialchars($currentUserEmail, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Enter email address" <?php echo ($bookingFor === 'others' || $isOthersUser) ? 'required' : 'readonly'; ?>>
                </div>

                <div class="field">
                    <label class="label" for="event_name">Purpose of Booking</label>
                    <textarea id="event_name" name="event_name" placeholder="Describe the purpose of this booking" required><?php echo htmlspecialchars($eventName, ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>

                <div class="field two">
                    <div>
                        <label class="label" for="event_type">Event Type</label>
                        <select id="event_type">
                            <option value="">Select event type</option>
                            <?php foreach (['Conference', 'Workshop', 'Seminar', 'Meeting', 'Training', 'Cultural Event', 'Other'] as $eventTypeOption): ?>
                                <option value="<?php echo htmlspecialchars($eventTypeOption, ENT_QUOTES, 'UTF-8'); ?>" <?php echo str_contains($specialInstructions, 'Event Type: ' . $eventTypeOption) ? 'selected' : ''; ?>><?php echo htmlspecialchars($eventTypeOption, ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="guest_count">Expected Attendees</label>
                        <input id="guest_count" type="number" name="guest_count" min="1" value="<?php echo $guestCount > 0 ? (int) $guestCount : ''; ?>" placeholder="Number of people">
                    </div>
                </div>
                <input type="hidden" name="special_instructions" id="special_instructions" value="<?php echo htmlspecialchars($specialInstructions, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="field">
                    <label class="label" for="hall_id">Venue Type / Hall</label>
                    <select id="hall_id" name="hall_id" required>
                        <option value="">Please choose an option</option>
                        <?php foreach ($halls as $hallOption): ?>
                            <?php
                                $hallOptionTypeKey = strtolower(trim((string) ($hallOption['type_key'] ?? '')));
                                $hallOptionTypeLabel = $hallTypeLabels[$hallOptionTypeKey] ?? 'Hall';
                                $hallOptionStatus = strtolower(trim((string) ($hallOption['status'] ?? 'available')));
                                $isHallOptionAvailable = $hallOptionStatus === 'available';
                                $hallOptionStatusSuffix = $isHallOptionAvailable ? '' : ' - Not Available';
                            ?>
                            <option
                                value="<?php echo (int) $hallOption['id']; ?>"
                                data-status="<?php echo htmlspecialchars($hallOptionStatus, ENT_QUOTES, 'UTF-8'); ?>"
                                data-price="<?php echo htmlspecialchars(number_format((float) $hallOption['price'], 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                data-gst-rate="<?php echo htmlspecialchars(number_format(max(0.0, min(100.0, (float) ($hallOption['gst_rate'] ?? $defaultGstRatePercent))), 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>"
                                <?php echo ($hallId === (int) $hallOption['id']) ? 'selected' : ''; ?>
                                <?php echo $isHallOptionAvailable ? '' : 'disabled'; ?>
                            >
                                <?php echo htmlspecialchars($hallOptionTypeLabel . ' - ' . (string) $hallOption['name'] . ' - ' . (string) $hallOption['location'] . ($shouldShowPrice ? ' (Nu ' . number_format((float) $hallOption['price'], 2) . ')' : '') . $hallOptionStatusSuffix, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($selectedHallUnavailable): ?>
                        <div class="error" style="margin-top: 10px;">
                            Selected hall is currently <strong><?php echo htmlspecialchars($selectedHallStatusLabel, ENT_QUOTES, 'UTF-8'); ?></strong>. Please choose another hall.
                        </div>
                    <?php endif; ?>
                </div>

                <div class="field two">
                    <div>
                        <label class="label" for="event_date">Event Date</label>
                        <input id="event_date" type="date" name="event_date" value="<?php echo htmlspecialchars($eventDate, ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>
                    <div>
                        <label class="label" for="number_of_days">Number of Days</label>
                        <input id="number_of_days" type="number" name="number_of_days" min="1" value="1" required>
                    </div>
                </div>

                <input type="hidden" id="end_date" name="end_date">

                <div class="field two">
                    <div>
                        <label class="label" for="event_time">Time</label>
                        <input id="event_time" type="time" name="event_time" value="<?php echo htmlspecialchars($eventTime, ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>
                    <div></div>
                </div>

                <!-- Inline total pill shown when booking for Others -->
                <div id="totalAmountPill" style="display:none;margin-top:12px;padding:10px 14px;background:#dff6e6;border:1px solid #b8e6c0;border-radius:999px;color:#114e1a;font-weight:700;max-width:320px;">
                    Total Amount (Incl. GST): <span id="totalAmountPillValue">Nu 0.00</span>
                </div>

                <div class="field" style="grid-column: 1/-1;">
                    <div id="availabilityMessage" class="availability-message" role="status" aria-live="polite"></div>
                </div>

                <!-- Payment Summary Section -->
                <div class="field" style="grid-column: 1/-1; margin-top: 20px;">
                    <div id="paymentSummary" class="payment-field" style="display: none;">
                        <label class="label" style="margin-bottom: 12px;">Payment Summary</label>
                        <div style="font-size: 0.95rem; line-height: 1.8;">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                <span>Price per day:</span>
                                <span id="pricePerDay" style="font-weight: 600;">Nu 0.00</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                <span>Number of days:</span>
                                <span id="daysDisplay" style="font-weight: 600;">1</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                <span>GST (<span id="gstRateDisplay"><?php echo number_format((float) ($hallGstRateById[$hallId] ?? $defaultGstRatePercent), 2); ?></span>%):</span>
                                <span id="gstAmountDisplay" style="font-weight: 600;">Nu 0.00</span>
                            </div>
                            <hr style="margin: 12px 0; border: none; border-top: 1px solid #a7f3d0;">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 12px;">
                                <span style="font-weight: 600;">Total Price (Incl. GST):</span>
                                <span id="totalPriceDisplay" style="font-weight: 700; font-size: 1.05rem;">Nu 0.00</span>
                            </div>
                            <div id="paymentAmountSection" style="display: none; padding-top: 12px; border-top: 1px solid #a7f3d0;">
                                <div style="display: flex; justify-content: space-between;">
                                    <span style="font-weight: 600; color: #214a18;">Payment Due:</span>
                                    <span id="paymentAmountDisplay" style="font-weight: 700; font-size: 1.1rem; color: #214a18;">Nu 0.00</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="field" style="grid-column: 1/-1; text-align: center; margin-top: 20px;">
                    <?php if ($isOthersUser): ?>
                        <button id="confirmBookingBtn" type="submit" class="<?php echo $submitBtnClass; ?>" style="display:block;" <?php echo $submitDisabledAttr; ?>>
                            CONFIRM BOOKING
                        </button>
                    <?php else: ?>
                        <button id="requestVenueBtn" type="submit" class="<?php echo $submitBtnClass; ?>" <?php echo $bookingFor === 'yourself' ? 'style="display:block;"' : 'style="display:none;"'; ?> <?php echo $submitDisabledAttr; ?>>
                            REQUEST VENUE
                        </button>
                        <button id="confirmBookingBtn" type="submit" class="<?php echo $submitBtnClass; ?>" <?php echo $bookingFor === 'others' ? 'style="display:block;"' : 'style="display:none;"'; ?> <?php echo $submitDisabledAttr; ?>>
                            CONFIRM BOOKING
                        </button>
                    <?php endif; ?>
                </div>

            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            (function () {
                var isOthersDashboardUser = <?php echo $isOthersUser ? 'true' : 'false'; ?>;
                var bookingForm = document.getElementById('bookingForm');
            var hallSelect = document.getElementById('hall_id');
            var eventDateInput = document.getElementById('event_date');
            var endDateInput = document.getElementById('end_date');
            var eventTimeInput = document.getElementById('event_time');
            var numberOfDaysInput = document.getElementById('number_of_days');
            var bookingForRadios = document.querySelectorAll('input[name="booking_for"]');
            var paymentOverlay = document.getElementById('paymentOverlay');
            var paymentProceedBtn = document.getElementById('paymentProceedBtn');
            var confirmBookingBtn = document.getElementById('confirmBookingBtn');
            var requestVenueBtn = document.getElementById('requestVenueBtn');
            var availabilityMessage = document.getElementById('availabilityMessage');
            var paymentVenueName = document.getElementById('paymentVenueName');
            var paymentDateRange = document.getElementById('paymentDateRange');
            var paymentVenueLocation = document.getElementById('paymentVenueLocation');
            var paymentDays = document.getElementById('paymentDays');
            var paymentSubtotal = document.getElementById('paymentSubtotal');
            var paymentGst = document.getElementById('paymentGst');
            var paymentTotal = document.getElementById('paymentTotal');
            var paymentPayable = document.getElementById('paymentPayable');
            var paymentTotalCta = document.getElementById('paymentTotalCta');
            var gatewayOverlay = document.getElementById('gatewayOverlay');
            var gatewayAmount = document.getElementById('gatewayAmount');
            var gatewayPhone = document.getElementById('gatewayPhone');
            var gatewayBookingForm = document.getElementById('gatewayBookingForm');
            var gatewayHallId = document.getElementById('gatewayHallId');
            var gatewayEventDate = document.getElementById('gatewayEventDate');
            var gatewayEndDate = document.getElementById('gatewayEndDate');
            var gatewayNumberOfDays = document.getElementById('gatewayNumberOfDays');
            var gatewayEventTime = document.getElementById('gatewayEventTime');
            var gatewayBookingFor = document.getElementById('gatewayBookingFor');
            var gatewayBookingId = document.getElementById('gatewayBookingId');
            var gatewayEventName = document.getElementById('gatewayEventName');
            var gatewayAgencyName = document.getElementById('gatewayAgencyName');
            var gatewayGuestCount = document.getElementById('gatewayGuestCount');
            var gatewaySpecialInstructions = document.getElementById('gatewaySpecialInstructions');
            var gatewayContactName = document.getElementById('gatewayContactName');
            var gatewayContactEmail = document.getElementById('gatewayContactEmail');
            var gatewayContactPhone = document.getElementById('gatewayContactPhone');
            var eventTypeInput = document.getElementById('event_type');
            var specialInstructionsInput = document.getElementById('special_instructions');
            var isBookingSubmitting = false;

            if (!bookingForm || !hallSelect || !eventDateInput || !endDateInput || !eventTimeInput || !paymentOverlay || !paymentProceedBtn) {
                return;
            }

            function formatCurrency(amount) {
                return 'Nu ' + Number(amount).toFixed(2);
            }

            function getOptionGstRate(option) {
                var rate = option && option.dataset && option.dataset.gstRate ? parseFloat(option.dataset.gstRate) : <?php echo json_encode($defaultGstRatePercent); ?>;
                if (!Number.isFinite(rate) || rate < 0) {
                    rate = <?php echo json_encode($defaultGstRatePercent); ?>;
                }
                return Math.min(rate, 100);
            }

            function getSelectedBookingFor() {
                if (isOthersDashboardUser) {
                    return 'others';
                }
                var checkedBookingFor = document.querySelector('input[name="booking_for"]:checked');
                var bookingForField = bookingForm.querySelector('input[name="booking_for"]');
                return checkedBookingFor ? checkedBookingFor.value : (bookingForField ? bookingForField.value : 'yourself');
            }

            function getBookingFieldValue(fieldName, fallbackId) {
                var field = bookingForm.querySelector('[name="' + fieldName + '"]');
                if (!field && fallbackId) {
                    field = document.getElementById(fallbackId);
                }

                return field && typeof field.value === 'string' ? field.value.trim() : '';
            }

            function syncSpecialInstructions() {
                if (specialInstructionsInput && eventTypeInput) {
                    specialInstructionsInput.value = eventTypeInput.value ? 'Event Type: ' + eventTypeInput.value : '';
                }
            }

            function setBookingButtonLoading(button) {
                if (!button) {
                    return;
                }
                if (!button.dataset.originalText) {
                    button.dataset.originalText = button.textContent.trim();
                }
                button.disabled = true;
                button.setAttribute('aria-disabled', 'true');
                button.textContent = 'Submitting...';
            }

            function resetBookingButton(button) {
                if (!button) {
                    return;
                }
                button.disabled = false;
                button.removeAttribute('aria-disabled');
                if (button.dataset.originalText) {
                    button.textContent = button.dataset.originalText;
                }
            }

            async function submitBookingViaAjax(button) {
                if (!bookingForm) {
                    if (button) {
                        resetBookingButton(button);
                    }
                    return;
                }

                try {
                    var formData = new FormData(bookingForm);
                    var response = await fetch(bookingForm.action || 'book.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: formData
                    });

                    var json = null;
                    try {
                        json = await response.json();
                    } catch (error) {
                        // Ignore non-JSON responses
                    }

                    if (response.ok && json && json.ok) {
                        var successMessage = json.message || 'Booking submitted successfully. Pending admin approval.';
                        setAvailabilityMessage(successMessage, 'success');
                        alert(successMessage);
                        window.location.href = json.redirect || 'my-bookings.php';
                        return;
                    }

                    var errorMessage = (json && json.message) ? json.message : 'Failed to submit booking. Please try again.';
                    setAvailabilityMessage(errorMessage, 'error');
                    if (button) {
                        resetBookingButton(button);
                    }
                } catch (error) {
                    console.error('Booking submission failed', error);
                    var connectionError = 'Unable to submit booking. Please check your connection and try again.';
                    setAvailabilityMessage(connectionError, 'error');
                    if (button) {
                        resetBookingButton(button);
                    }
                }
            }

            function handleBookingButtonClick(event) {
                if (!bookingForm || isBookingSubmitting) {
                    return;
                }

                event.preventDefault();
                syncSpecialInstructions();
                if (!bookingForm.reportValidity()) {
                    return;
                }

                if (!hallSelect.value) {
                    setAvailabilityMessage('Please select a hall before booking.', 'error');
                    return;
                }
                if (!eventDateInput.value) {
                    setAvailabilityMessage('Please select an event date before booking.', 'error');
                    return;
                }
                if (!eventTimeInput.value) {
                    setAvailabilityMessage('Please select an event time before booking.', 'error');
                    return;
                }

                var button = event.currentTarget;
                isBookingSubmitting = true;
                setBookingButtonLoading(button);
                submitBookingViaAjax(button).finally(function () {
                    isBookingSubmitting = false;
                });
            }

            function getCurrentTotalPrice() {
                var option = hallSelect.options[hallSelect.selectedIndex];
                if (!option) {
                    return 0;
                }
                var optionText = option.text || '';
                var match = optionText.match(/Nu\s+([\d,]+\.?\d*)/);
                var optionPrice = option.dataset && option.dataset.price ? parseFloat(option.dataset.price) : 0;
                var pricePerDay = optionPrice > 0 ? optionPrice : (match ? parseFloat(match[1].replace(/,/g, '')) : 0);
                var gstRate = getOptionGstRate(option) / 100;
                var days = numberOfDaysInput && numberOfDaysInput.value ? parseInt(numberOfDaysInput.value, 10) : 1;
                if (Number.isNaN(days) || days < 1) {
                    days = 1;
                }
                var subtotal = pricePerDay * days;
                return subtotal + (subtotal * gstRate);
            }

            function getCurrentPriceParts() {
                var requestedFinalAmount = <?php echo json_encode(($isEditMode && in_array(strtolower((string) ($editableBooking['status'] ?? '')), ['payment_requested', 'payment_pending'], true)) ? (float) ($editableBooking['final_amount'] ?? 0) : 0); ?>;
                if (requestedFinalAmount > 0) {
                    var requestedOriginal = <?php echo json_encode(($isEditMode && in_array(strtolower((string) ($editableBooking['status'] ?? '')), ['payment_requested', 'payment_pending'], true)) ? (float) ($editableBooking['original_amount'] ?? 0) : 0); ?>;
                    var requestedGst = <?php echo json_encode(($isEditMode && in_array(strtolower((string) ($editableBooking['status'] ?? '')), ['payment_requested', 'payment_pending'], true)) ? (float) ($editableBooking['gst_amount'] ?? 0) : 0); ?>;
                    var requestedGstRate = <?php echo json_encode(($isEditMode && in_array(strtolower((string) ($editableBooking['status'] ?? '')), ['payment_requested', 'payment_pending'], true)) ? (float) ($editableBooking['gst_percentage'] ?? 0) : 0); ?>;
                    return { days: 1, subtotal: requestedOriginal, gst: requestedGst, total: requestedFinalAmount, gstRate: requestedGstRate };
                }
                var option = hallSelect.options[hallSelect.selectedIndex];
                var optionText = option ? (option.text || '') : '';
                var match = optionText.match(/Nu\s+([\d,]+\.?\d*)/);
                var optionPrice = option && option.dataset && option.dataset.price ? parseFloat(option.dataset.price) : 0;
                var pricePerDay = optionPrice > 0 ? optionPrice : (match ? parseFloat(match[1].replace(/,/g, '')) : 0);
                var gstRatePercent = getOptionGstRate(option);
                var days = numberOfDaysInput && numberOfDaysInput.value ? parseInt(numberOfDaysInput.value, 10) : 1;
                if (Number.isNaN(days) || days < 1) {
                    days = 1;
                }

                var subtotal = pricePerDay * days;
                var gst = subtotal * (gstRatePercent / 100);
                var total = subtotal + gst;

                return { days: days, subtotal: subtotal, gst: gst, total: total, gstRate: gstRatePercent };
            }

            function setGatewayHiddenFields() {
                if (!gatewayBookingForm) {
                    return;
                }

                gatewayHallId.value = hallSelect.value;
                gatewayEventDate.value = eventDateInput.value;
                gatewayEndDate.value = endDateInput.value || eventDateInput.value;
                if (gatewayNumberOfDays) {
                    gatewayNumberOfDays.value = numberOfDaysInput && numberOfDaysInput.value ? numberOfDaysInput.value : '1';
                }
                gatewayEventTime.value = eventTimeInput.value;
                gatewayBookingFor.value = getSelectedBookingFor();
                if (gatewayBookingId) {
                    gatewayBookingId.value = <?php echo $isEditMode ? (int) $bookingId : 0; ?>;
                }
                gatewayEventName.value = getBookingFieldValue('event_name', 'event_name');
                gatewayAgencyName.value = getBookingFieldValue('agency_name', 'agency_name');
                gatewayGuestCount.value = getBookingFieldValue('guest_count', 'guest_count') || '0';
                syncSpecialInstructions();
                gatewaySpecialInstructions.value = getBookingFieldValue('special_instructions', 'special_instructions');
                gatewayContactName.value = getBookingFieldValue('contact_name', 'display_name');
                gatewayContactEmail.value = getBookingFieldValue('contact_email', 'display_email');
                gatewayContactPhone.value = getBookingFieldValue('contact_phone', 'contact_phone');
            }

            function setAvailabilityMessage(message, kind) {
                if (!availabilityMessage) {
                    return;
                }

                availabilityMessage.textContent = message || '';
                availabilityMessage.className = 'availability-message';
                if (kind) {
                    availabilityMessage.classList.add('is-' + kind);
                }
            }

            function closePaymentModal() {
                paymentOverlay.style.display = 'none';
                paymentOverlay.classList.remove('is-open');
                paymentOverlay.setAttribute('aria-hidden', 'true');
            }

            function openGatewayModal(amountText) {
                if (!gatewayOverlay) {
                    return;
                }

                if (gatewayAmount) {
                    gatewayAmount.textContent = amountText || 'Nu 0.00';
                }

                if (gatewayPhone) {
                    var phone = getBookingFieldValue('contact_phone', 'contact_phone');
                    gatewayPhone.textContent = phone !== '' ? phone : '+975 XXXXXX';
                }

                gatewayOverlay.style.display = 'block';
                gatewayOverlay.classList.add('is-open');
                gatewayOverlay.setAttribute('aria-hidden', 'false');
            }

            function setCheckingState(isChecking) {
                [confirmBookingBtn, requestVenueBtn].forEach(function (button) {
                    if (!button || button.style.display === 'none') {
                        return;
                    }

                    if (isChecking) {
                        button.dataset.originalText = button.textContent.trim();
                        button.disabled = true;
                        button.textContent = 'Checking availability...';
                    } else {
                        button.disabled = false;
                        if (button.dataset.originalText) {
                            button.textContent = button.dataset.originalText;
                        }
                    }
                });
            }

            function openPaymentOverlay() {
                var hallOption = hallSelect.options[hallSelect.selectedIndex];
                var eventLabel = document.getElementById('event_name') ? document.getElementById('event_name').value.trim() : '';
                var hallLabel = hallOption ? hallOption.text : 'Selected hall';
                var startDate = eventDateInput.value;
                var endDate = endDateInput.value || eventDateInput.value;
                var priceParts = getCurrentPriceParts();
                var totalPrice = priceParts.total;
                var bookingForOthers = getSelectedBookingFor() === 'others';
                var payableAmount = totalPrice;

                if (paymentVenueName) {
                    paymentVenueName.textContent = eventLabel || hallLabel;
                }
                if (paymentDateRange) {
                    paymentDateRange.textContent = startDate + ' to ' + endDate;
                }
                if (paymentVenueLocation) {
                    paymentVenueLocation.textContent = hallLabel;
                }
                if (paymentDays) {
                    paymentDays.textContent = priceParts.days;
                }
                if (paymentSubtotal) {
                    paymentSubtotal.textContent = formatCurrency(priceParts.subtotal);
                }
                if (paymentGst) {
                    paymentGst.textContent = formatCurrency(priceParts.gst);
                }
                var paymentGstRate = document.getElementById('paymentGstRate');
                if (paymentGstRate) {
                    paymentGstRate.textContent = priceParts.gstRate.toFixed(2);
                }
                if (paymentTotal) {
                    paymentTotal.textContent = formatCurrency(totalPrice);
                }
                if (paymentPayable) {
                    paymentPayable.textContent = formatCurrency(payableAmount);
                }
                if (paymentTotalCta) {
                    paymentTotalCta.textContent = formatCurrency(payableAmount);
                }
                if (paymentProceedBtn) {
                    paymentProceedBtn.innerHTML = bookingForOthers
                        ? '<i class="bi bi-lock-fill"></i> Pay <span id="paymentTotalCta">' + formatCurrency(payableAmount) + '</span> Securely'
                        : '<i class="bi bi-check2-circle"></i> Confirm Booking';
                    paymentTotalCta = document.getElementById('paymentTotalCta');
                }

                setGatewayHiddenFields();

                paymentOverlay.style.display = 'block';
                paymentOverlay.classList.add('is-open');
                paymentOverlay.setAttribute('aria-hidden', 'false');
            }

            function checkAvailability() {
                if (!hallSelect.value || !eventDateInput.value || !eventTimeInput.value) {
                    setAvailabilityMessage('Please select a hall, date, and time first.', 'error');
                    return Promise.resolve(false);
                }

                setCheckingState(true);
                setAvailabilityMessage('Checking availability...', 'loading');

                var params = new URLSearchParams();
                params.set('hall_id', String(hallSelect.value));
                params.set('event_date', String(eventDateInput.value));
                params.set('end_date', String(endDateInput.value || eventDateInput.value));
                params.set('event_time', String(eventTimeInput.value));
                params.set('booking_id', '<?php echo $isEditMode ? (int) $bookingId : 0; ?>');

                return fetch('api-check-availability.php?' + params.toString(), {
                    method: 'GET',
                    credentials: 'same-origin',
                })
                    .then(function (response) {
                        return response.json();
                    })
                    .then(function (data) {
                        if (!data || !data.ok) {
                            setAvailabilityMessage(data && data.message ? data.message : 'This venue is already booked for one or more selected days.', 'error');
                            return false;
                        }

                        setAvailabilityMessage(data.message || 'Venue available. Proceeding for booking.', 'success');
                        return true;
                    })
                    .catch(function () {
                        setAvailabilityMessage('Could not verify availability. Please try again.', 'error');
                        return false;
                    })
                    .finally(function () {
                        setCheckingState(false);
                    });
            }

            bookingForm.addEventListener('submit', function (event) {
                syncSpecialInstructions();
                if (!bookingForm.reportValidity()) {
                    return;
                }

                if (!hallSelect.value) {
                    alert('Please select a hall before booking.');
                    event.preventDefault();
                    return;
                }
                if (!eventDateInput.value) {
                    alert('Please select an event date before booking.');
                    event.preventDefault();
                    return;
                }
                if (!eventTimeInput.value) {
                    alert('Please select an event time before booking.');
                    event.preventDefault();
                    return;
                }

                var bookingForOthers = getSelectedBookingFor() === 'others';
                var isPaymentRequestMode = <?php echo ($isEditMode && in_array(strtolower((string) ($editableBooking['status'] ?? '')), ['payment_requested', 'payment_pending'], true)) ? 'true' : 'false'; ?>;
                if ((bookingForOthers || isOthersDashboardUser) && isPaymentRequestMode) {
                    event.preventDefault();
                    checkAvailability().then(function (isAvailable) {
                        if (isAvailable) {
                            openPaymentOverlay();
                        }
                    });
                    return;
                }

                // External users submit normally first; payment is unlocked only after admin review.
            });

            if (paymentProceedBtn) {
                paymentProceedBtn.addEventListener('click', function (ev) {
                    ev.preventDefault();
                    checkAvailability().then(function (isAvailable) {
                        if (!isAvailable) {
                            return;
                        }

                        setGatewayHiddenFields();
                        closePaymentModal();
                        var amountText = paymentTotalCta ? paymentTotalCta.textContent : 'Nu 0.00';
                        openGatewayModal(amountText);
                    });
                });
                window.RimAvailabilityOwnsPaymentProceed = true;
            }

            if (confirmBookingBtn) {
                confirmBookingBtn.addEventListener('click', handleBookingButtonClick);
            }
            if (requestVenueBtn) {
                requestVenueBtn.addEventListener('click', handleBookingButtonClick);
            }

            var availabilityTimer = null;
            [hallSelect, eventDateInput, endDateInput, eventTimeInput].forEach(function (input) {
                if (!input) {
                    return;
                }

                input.addEventListener('change', function () {
                    if (eventTimeInput) {
                        eventTimeInput.setCustomValidity('');
                    }
                    window.clearTimeout(availabilityTimer);
                    availabilityTimer = window.setTimeout(function () {
                        if (!hallSelect.value || !eventDateInput.value || !eventTimeInput.value) {
                            setAvailabilityMessage('', '');
                            return;
                        }

                        checkAvailability().then(function (isAvailable) {
                            if (!isAvailable && eventTimeInput) {
                                eventTimeInput.setCustomValidity('This venue is already booked for one or more selected days.');
                            }
                        });
                    }, 250);
                });
            });

            })();
        });

        // Calculate end date from event date and number of days
        (function () {
            var eventDateInput = document.getElementById('event_date');
            var numberOfDaysInput = document.getElementById('number_of_days');
            var endDateInput = document.getElementById('end_date');

            if (!eventDateInput || !numberOfDaysInput || !endDateInput) {
                return;
            }

            function calculateEndDate() {
                if (!eventDateInput.value || !numberOfDaysInput.value) {
                    endDateInput.value = '';
                    return;
                }

                var startDate = new Date(eventDateInput.value);
                var numDays = parseInt(numberOfDaysInput.value, 10);

                if (isNaN(numDays) || numDays < 1) {
                    endDateInput.value = '';
                    return;
                }

                // Calculate end date: start date + (number of days - 1)
                var endDate = new Date(startDate);
                endDate.setDate(endDate.getDate() + numDays - 1);

                // Format as YYYY-MM-DD for the input field
                var year = endDate.getFullYear();
                var month = String(endDate.getMonth() + 1).padStart(2, '0');
                var day = String(endDate.getDate()).padStart(2, '0');
                endDateInput.value = year + '-' + month + '-' + day;
            }

            eventDateInput.addEventListener('change', calculateEndDate);
            numberOfDaysInput.addEventListener('change', calculateEndDate);
            numberOfDaysInput.addEventListener('input', calculateEndDate);

            // Calculate on initial load
            calculateEndDate();
        })();

        // Handle booking for switch
        (function () {
            var isOthersDashboardUser = <?php echo $isOthersUser ? 'true' : 'false'; ?>;
            var bookingForRadios = document.querySelectorAll('input[name="booking_for"]');
            var bookingForm = document.getElementById('bookingForm');
            var agencyField = document.getElementById('agencyField');
            var agencyInput = document.getElementById('agency_name');
            var contactPhoneField = document.getElementById('contactPhoneField');
            var contactPhoneInput = document.getElementById('contact_phone');
            var displayNameLabel = document.getElementById('displayNameLabel');
            var displayNameInput = document.getElementById('display_name');
            var displayEmailInput = document.getElementById('display_email');
            var requestVenueBtn = document.getElementById('requestVenueBtn');
            var confirmBookingBtn = document.getElementById('confirmBookingBtn');
            
            if (!bookingForRadios || !bookingForm) {
                return;
            }

            function selectedBookingFor() {
                if (isOthersDashboardUser) {
                    return 'others';
                }

                var checked = document.querySelector('input[name="booking_for"]:checked');
                var hidden = bookingForm.querySelector('input[name="booking_for"][type="hidden"]');
                return checked ? checked.value : (hidden ? hidden.value : 'yourself');
            }

            function setFieldVisible(field, visible) {
                if (field) {
                    field.style.display = visible ? '' : 'none';
                }
            }

            function updateBookingForState() {
                var isForOthers = selectedBookingFor() === 'others';

                setFieldVisible(agencyField, isForOthers);
                setFieldVisible(contactPhoneField, isForOthers);

                if (agencyInput) {
                    agencyInput.required = isForOthers;
                }
                if (contactPhoneInput) {
                    contactPhoneInput.required = isForOthers;
                }
                if (displayNameLabel) {
                    displayNameLabel.textContent = isForOthers ? 'Representative Name' : 'Name';
                }
                if (displayNameInput) {
                    displayNameInput.required = isForOthers;
                    displayNameInput.readOnly = !isForOthers;
                    if (!isForOthers && displayNameInput.dataset.selfValue) {
                        displayNameInput.value = displayNameInput.dataset.selfValue;
                    }
                }
                if (displayEmailInput) {
                    displayEmailInput.required = isForOthers;
                    displayEmailInput.readOnly = !isForOthers;
                    if (!isForOthers && displayEmailInput.dataset.selfValue) {
                        displayEmailInput.value = displayEmailInput.dataset.selfValue;
                    }
                }

                if (requestVenueBtn) {
                    requestVenueBtn.style.display = isForOthers ? 'none' : 'block';
                }
                if (confirmBookingBtn) {
                    confirmBookingBtn.style.display = isForOthers ? 'block' : 'none';
                    confirmBookingBtn.textContent = 'CONFIRM BOOKING';
                }
            }

            bookingForRadios.forEach(function (radio) {
                radio.addEventListener('change', updateBookingForState);
            });

            updateBookingForState();
        })();

        // Calculate and display payment summary
        (function () {
            var isOthersDashboardUser = <?php echo $isOthersUser ? 'true' : 'false'; ?>;
            var isInternalNoPayUser = <?php echo in_array($currentUserRoleKey, $internalUsersRoles, true) ? 'true' : 'false'; ?>;
            var hallSelect = document.getElementById('hall_id');
            var numberOfDaysInput = document.getElementById('number_of_days');
            var bookingForRadios = document.querySelectorAll('input[name="booking_for"]');
            var paymentSummary = document.getElementById('paymentSummary');
            var paymentAmountSection = document.getElementById('paymentAmountSection');

            if (!hallSelect || !numberOfDaysInput || !paymentSummary) {
                return;
            }

            function getOptionGstRate(option) {
                var rate = option && option.dataset && option.dataset.gstRate ? parseFloat(option.dataset.gstRate) : <?php echo json_encode($defaultGstRatePercent); ?>;
                if (!Number.isFinite(rate) || rate < 0) {
                    rate = <?php echo json_encode($defaultGstRatePercent); ?>;
                }
                return Math.min(rate, 100);
            }

            function updatePaymentSummary() {
                var requestedFinalAmount = <?php echo json_encode(($isEditMode && in_array(strtolower((string) ($editableBooking['status'] ?? '')), ['payment_requested', 'payment_pending'], true)) ? (float) ($editableBooking['final_amount'] ?? 0) : 0); ?>;
                if (requestedFinalAmount > 0) {
                    var requestedOriginal = <?php echo json_encode(($isEditMode && in_array(strtolower((string) ($editableBooking['status'] ?? '')), ['payment_requested', 'payment_pending'], true)) ? (float) ($editableBooking['original_amount'] ?? 0) : 0); ?>;
                    var requestedGst = <?php echo json_encode(($isEditMode && in_array(strtolower((string) ($editableBooking['status'] ?? '')), ['payment_requested', 'payment_pending'], true)) ? (float) ($editableBooking['gst_amount'] ?? 0) : 0); ?>;
                    var requestedGstRate = <?php echo json_encode(($isEditMode && in_array(strtolower((string) ($editableBooking['status'] ?? '')), ['payment_requested', 'payment_pending'], true)) ? (float) ($editableBooking['gst_percentage'] ?? 0) : 0); ?>;
                    document.getElementById('pricePerDay').textContent = 'Nu ' + requestedOriginal.toFixed(2);
                    document.getElementById('daysDisplay').textContent = '1';
                    var requestedRateDisplay = document.getElementById('gstRateDisplay');
                    if (requestedRateDisplay) {
                        requestedRateDisplay.textContent = requestedGstRate.toFixed(2);
                    }
                    document.getElementById('gstAmountDisplay').textContent = 'Nu ' + requestedGst.toFixed(2);
                    document.getElementById('totalPriceDisplay').textContent = 'Nu ' + requestedFinalAmount.toFixed(2);
                    document.getElementById('paymentAmountDisplay').textContent = 'Nu ' + requestedFinalAmount.toFixed(2);
                    paymentAmountSection.style.display = 'block';
                    paymentSummary.style.display = 'block';
                    var requestedPill = document.getElementById('totalAmountPill');
                    var requestedPillVal = document.getElementById('totalAmountPillValue');
                    if (requestedPill && requestedPillVal) { requestedPillVal.textContent = 'Nu ' + requestedFinalAmount.toFixed(2); requestedPill.style.display = 'block'; }
                    return;
                }
                var hallOption = hallSelect.options[hallSelect.selectedIndex];
                var hallText = hallOption ? (hallOption.text || '') : '';
                var numberOfDays = parseInt(numberOfDaysInput.value, 10) || 1;

                // Extract price from hall option text (format: "Type - Name - Location (Nu X.XX)")
                var priceMatch = hallText.match(/Nu\s+([\d,]+\.?\d*)/);
                var optionPrice = hallOption && hallOption.dataset && hallOption.dataset.price ? parseFloat(hallOption.dataset.price) : 0;
                var pricePerDay = optionPrice > 0 ? optionPrice : (priceMatch ? parseFloat(priceMatch[1].replace(/,/g, '')) : 0);
                var gstRatePercent = getOptionGstRate(hallOption);

                var subtotal = pricePerDay * numberOfDays;
                var gstAmount = subtotal * (gstRatePercent / 100);
                var totalPrice = subtotal + gstAmount;

                // Check if payment is required (booking for others)
                var bookingForOthers = isOthersDashboardUser;
                bookingForRadios.forEach(function (radio) {
                    if ((radio.checked || radio.type === 'hidden') && radio.value === 'others') {
                        bookingForOthers = true;
                    }
                });

                // Update display
                document.getElementById('pricePerDay').textContent = 'Nu ' + pricePerDay.toFixed(2);
                document.getElementById('daysDisplay').textContent = numberOfDays;
                var gstRateDisplay = document.getElementById('gstRateDisplay');
                if (gstRateDisplay) {
                    gstRateDisplay.textContent = gstRatePercent.toFixed(2);
                }
                document.getElementById('gstAmountDisplay').textContent = 'Nu ' + gstAmount.toFixed(2);
                document.getElementById('totalPriceDisplay').textContent = 'Nu ' + totalPrice.toFixed(2);

                var paymentRequired = bookingForOthers;
                var paymentAmount = paymentRequired ? totalPrice : 0;

                if (paymentRequired) {
                    document.getElementById('paymentAmountDisplay').textContent = 'Nu ' + paymentAmount.toFixed(2);
                    paymentAmountSection.style.display = 'block';
                    paymentSummary.style.display = 'block';
                    var pill = document.getElementById('totalAmountPill');
                    var pillVal = document.getElementById('totalAmountPillValue');
                    if (pill && pillVal) { pillVal.textContent = 'Nu ' + totalPrice.toFixed(2); pill.style.display = 'block'; }
                } else if (hallSelect.value && !isInternalNoPayUser) {
                    paymentAmountSection.style.display = 'none';
                    paymentSummary.style.display = 'block';
                    // hide total pill when not booking for others
                    var pill = document.getElementById('totalAmountPill'); if (pill) pill.style.display = 'none';
                } else {
                    paymentSummary.style.display = 'none';
                    var pill = document.getElementById('totalAmountPill'); if (pill) pill.style.display = 'none';
                }
            }

            hallSelect.addEventListener('change', updatePaymentSummary);
            numberOfDaysInput.addEventListener('change', updatePaymentSummary);
            numberOfDaysInput.addEventListener('input', updatePaymentSummary);
            bookingForRadios.forEach(function (radio) {
                radio.addEventListener('change', updatePaymentSummary);
            });

            updatePaymentSummary();
        })();
    </script>
    <!-- Payment overlays and gateway (in-page) -->
    <div class="payment-overlay" id="paymentOverlay" aria-hidden="true" style="display:none;">
        <div class="payment-modal" role="dialog" aria-modal="true" aria-labelledby="paymentTitle">
            <button type="button" class="payment-close" id="paymentCloseBtn" aria-label="Close payment preview">
                <i class="bi bi-x-lg"></i>
            </button>
            <div class="payment-icon"><img src="images/logo.png" alt="RIM Event Booking"></div>
            <h2 class="payment-title" id="paymentTitle">Complete Your Payment</h2>
            <p class="payment-subtitle">You are requesting this hall booking</p>
            <h3 class="payment-event-name" id="paymentVenueName">-</h3>

            <div class="payment-info">
                <p class="payment-info-item"><i class="bi bi-calendar-event-fill"></i><span id="paymentDateRange">-</span></p>
                <p class="payment-info-item"><i class="bi bi-geo-alt-fill"></i><span id="paymentVenueLocation">-</span></p>
            </div>

            <div class="payment-divider"></div>
            <div class="payment-summary">
                <p>Days: <span id="paymentDays">1</span></p>
                <p>Subtotal: <span id="paymentSubtotal">Nu 0.00</span></p>
                <p>GST (<span id="paymentGstRate"><?php echo number_format((float) ($hallGstRateById[$hallId] ?? $defaultGstRatePercent), 2); ?></span>%): <span id="paymentGst">Nu 0.00</span></p>
                <p>Total: <span id="paymentTotal">Nu 0.00</span></p>
                <p>Payable now: <span id="paymentPayable">Nu 0.00</span></p>
            </div>

            <a class="payment-cta" id="paymentProceedBtn" href="#"><i class="bi bi-lock-fill"></i> Pay <span id="paymentTotalCta">Nu 0.00</span> Securely</a>
            <p class="payment-secure"><i class="bi bi-shield-lock-fill me-1"></i>Secured hall request confirmation</p>
        </div>
    </div>

    <div class="gateway-overlay" id="gatewayOverlay" aria-hidden="true" style="display:none;">
        <div class="gateway-shell" role="dialog" aria-modal="true" aria-labelledby="gatewayTitle">
            <aside class="gateway-left">
                <div class="gateway-brand">
                    <span class="gateway-brand-mark"><img src="images/logo.png" alt="RIM Event Booking"></span>
                    <span>RIM Event Booking</span>
                </div>
                <div class="gateway-summary-card">
                    <p class="gateway-summary-title">Price Summary</p>
                    <p class="gateway-summary-amount" id="gatewayAmount">Nu 0.00</p>
                </div>
                <div class="gateway-user-chip">
                    <p>Contact <span id="gatewayPhone">+975 XXXXXX</span></p>
                    <i class="bi bi-chevron-right"></i>
                </div>
                <p class="gateway-left-footer">Secured by <strong>mBoB/UPI</strong></p>
            </aside>
            <section class="gateway-main">
                <div class="gateway-topbar">
                    <button type="button" class="gateway-close" id="gatewayBackBtn" aria-label="Back"><i class="bi bi-arrow-left"></i></button>
                    <p class="gateway-topbar-title" id="gatewayTitle">Payment Options</p>
                    <button type="button" class="gateway-close" id="gatewayCloseBtn" aria-label="Close payment options"><i class="bi bi-x-lg"></i></button>
                </div>

                <p class="gateway-section-title">Choose payment method</p>
                <div class="gateway-methods mb-3">
                    <label><input type="radio" name="gatewayMethod" id="gatewayMethodOnline" checked> Online / UPI</label>
                    <label><input type="radio" name="gatewayMethod" id="gatewayMethodCash"> Cash</label>
                </div>

                <p class="gateway-section-title">mbob QR</p>
                <div class="gateway-qr-card">
                    <img class="gateway-qr-image" src="images/qrcode.jpeg" alt="Payment QR code">
                    <div class="gateway-qr-text">
                        <strong>Scan the QR using any banking app</strong>
                        <div class="gateway-apps">
                            <span class="gateway-app-badge">mPay</span>
                            <span class="gateway-app-badge">BDB</span>
                            <span class="gateway-app-badge">BOB</span>
                            <span class="gateway-app-badge">PNB</span>
                            <span class="gateway-app-badge">iPAY</span>
                        </div>
                    </div>
                </div>

                <div class="gateway-upi-panel">
                    <label class="gateway-upi-label" for="gatewayScreenshotInput">Upload Payment Screenshot</label>
                    <input class="gateway-upi-input" id="gatewayScreenshotInput" name="payment_screenshot" form="gatewayBookingForm" type="file" accept="image/jpeg,image/png,image/webp">
                    <button class="gateway-pay-btn" id="gatewayVerifyPayBtn" type="button">Submit Payment</button>
                </div>
                <div id="gatewayCashPanel" style="display:none; margin-top:12px;">
                    <label class="gateway-upi-label" for="gatewayCashRef">Cash reference</label>
                    <input class="gateway-upi-input" id="gatewayCashRef" type="text" placeholder="Receipt / Reference (optional)">
                    <button class="gateway-pay-btn" id="gatewayCashBtn" type="button" style="background:#b91c1c;">Confirm Cash Payment</button>
                </div>
            </section>
        </div>
    </div>

    <div class="processing-overlay" id="processingOverlay" aria-hidden="true" style="display:none;">
        <div class="processing-card" role="status" aria-live="polite">
            <h3>Confirming Payment</h3>
            <p>This will only take a few seconds.</p>
            <div class="processing-spinner"></div>
            <p class="payment-secure mb-0"><i class="bi bi-shield-lock-fill me-1"></i>Secured by mBoB/UPI</p>
        </div>
    </div>

    <div class="success-overlay" id="successOverlay" aria-hidden="true" style="display:none;">
        <div class="success-panel" role="status" aria-live="polite">
            <div class="success-headline">
                <small>You will be redirected in <span id="successCountdown">4</span> seconds</small>
                <h3>Payment Successful</h3>
            </div>
            <div class="success-check"><i class="bi bi-check-lg"></i></div>
            <div class="success-loading" aria-hidden="true"><span class="success-loading-dot"></span><span>Finalizing booking...</span></div>

            <div class="success-receipt">
                <div class="success-receipt-row">
                    <p><strong>RIM Event Booking</strong></p>
                    <p><strong id="successAmount">Nu 0.00</strong></p>
                </div>
                <p class="success-receipt-small mb-1" id="successDateTime">-</p>
                <p class="success-receipt-small mb-1">Hall: <span id="successHallName">-</span></p>
                <p class="success-receipt-small mb-0">Transaction ID: <span id="successTxnId">pay_RIM000000</span></p>
            </div>

            <p class="success-secure"><i class="bi bi-shield-check me-1"></i>Secured by mBoB/UPI</p>
        </div>
    </div>

    <form id="gatewayBookingForm" method="POST" action="book.php" enctype="multipart/form-data" style="display:none;">
        <input type="hidden" name="hall_id" id="gatewayHallId" value="">
        <input type="hidden" name="event_date" id="gatewayEventDate" value="">
        <input type="hidden" name="end_date" id="gatewayEndDate" value="">
        <input type="hidden" name="number_of_days" id="gatewayNumberOfDays" value="1">
        <input type="hidden" name="event_time" id="gatewayEventTime" value="">
        <input type="hidden" name="booking_for" id="gatewayBookingFor" value="others">
        <input type="hidden" name="booking_id" id="gatewayBookingId" value="<?php echo $isEditMode ? (int) $bookingId : 0; ?>">
        <input type="hidden" name="event_name" id="gatewayEventName" value="">
        <input type="hidden" name="agency_name" id="gatewayAgencyName" value="">
        <input type="hidden" name="guest_count" id="gatewayGuestCount" value="">
        <input type="hidden" name="special_instructions" id="gatewaySpecialInstructions" value="">
        <input type="hidden" name="contact_name" id="gatewayContactName" value="">
        <input type="hidden" name="contact_email" id="gatewayContactEmail" value="">
        <input type="hidden" name="contact_phone" id="gatewayContactPhone" value="">
        <input type="hidden" name="payment_option" id="gatewayPaymentOption" value="full">
        <input type="hidden" name="payment_confirmed" id="gatewayPaymentConfirmed" value="1">
        <input type="hidden" name="payment_method" id="gatewayPaymentMethod" value="online">
        <input type="hidden" name="journal_number" id="gatewayJournalNumber" value="">
    </form>

    <script>
        (function () {
            var paymentOverlay = document.getElementById('paymentOverlay');
            var paymentCloseBtn = document.getElementById('paymentCloseBtn');
            var paymentProceedBtn = document.getElementById('paymentProceedBtn');
            var gatewayOverlay = document.getElementById('gatewayOverlay');
            var gatewayBackBtn = document.getElementById('gatewayBackBtn');
            var gatewayCloseBtn = document.getElementById('gatewayCloseBtn');
            var gatewayVerifyPayBtn = document.getElementById('gatewayVerifyPayBtn');
            var gatewayCashBtn = document.getElementById('gatewayCashBtn');
            var gatewayAmount = document.getElementById('gatewayAmount');
            var gatewayScreenshotInput = document.getElementById('gatewayScreenshotInput');
            var gatewayCashRef = document.getElementById('gatewayCashRef');
            var gatewayBookingForm = document.getElementById('gatewayBookingForm');
            var gatewayHallId = document.getElementById('gatewayHallId');
            var gatewayEventDate = document.getElementById('gatewayEventDate');
            var gatewayEndDate = document.getElementById('gatewayEndDate');
            var gatewayNumberOfDays = document.getElementById('gatewayNumberOfDays');
            var gatewayEventTime = document.getElementById('gatewayEventTime');
            var gatewayContactName = document.getElementById('gatewayContactName');
            var gatewayContactEmail = document.getElementById('gatewayContactEmail');
            var gatewayContactPhone = document.getElementById('gatewayContactPhone');
            var gatewayPaymentMethodHidden = document.getElementById('gatewayPaymentMethod');
            var processingOverlay = document.getElementById('processingOverlay');
            var successOverlay = document.getElementById('successOverlay');
            var successCountdown = document.getElementById('successCountdown');
            var successAmount = document.getElementById('successAmount');
            var successDateTime = document.getElementById('successDateTime');
            var successHallName = document.getElementById('successHallName');
            var successTxnId = document.getElementById('successTxnId');

            function formatCurrency(amount) { return 'Nu ' + Number(amount).toFixed(2); }
            function getMainFormValue(fieldName, fallbackId) {
                var bookingForm = document.getElementById('bookingForm');
                var field = bookingForm ? bookingForm.querySelector('[name="' + fieldName + '"]') : null;
                if (!field && fallbackId) {
                    field = document.getElementById(fallbackId);
                }

                return field && typeof field.value === 'string' ? field.value.trim() : '';
            }

            function syncGatewayBookingFields() {
                var hallSelect = document.getElementById('hall_id');
                var checkedBookingFor = document.querySelector('input[name="booking_for"]:checked');

                if (gatewayHallId && hallSelect) gatewayHallId.value = hallSelect.value;
                if (gatewayEventDate) gatewayEventDate.value = getMainFormValue('event_date', 'event_date');
                if (gatewayEndDate) gatewayEndDate.value = getMainFormValue('end_date', 'end_date') || getMainFormValue('event_date', 'event_date');
                if (gatewayNumberOfDays) gatewayNumberOfDays.value = getMainFormValue('number_of_days', 'number_of_days') || '1';
                if (gatewayEventTime) gatewayEventTime.value = getMainFormValue('event_time', 'event_time');
                if (document.getElementById('gatewayBookingFor')) document.getElementById('gatewayBookingFor').value = checkedBookingFor ? checkedBookingFor.value : 'others';
                if (document.getElementById('gatewayEventName')) document.getElementById('gatewayEventName').value = getMainFormValue('event_name', 'event_name');
                if (document.getElementById('gatewayAgencyName')) document.getElementById('gatewayAgencyName').value = getMainFormValue('agency_name', 'agency_name');
                if (document.getElementById('gatewayGuestCount')) document.getElementById('gatewayGuestCount').value = getMainFormValue('guest_count', 'guest_count') || '0';
                var eventTypeInput = document.getElementById('event_type');
                var specialInstructionsInput = document.getElementById('special_instructions');
                if (specialInstructionsInput && eventTypeInput) specialInstructionsInput.value = eventTypeInput.value ? 'Event Type: ' + eventTypeInput.value : '';
                if (document.getElementById('gatewaySpecialInstructions')) document.getElementById('gatewaySpecialInstructions').value = getMainFormValue('special_instructions', 'special_instructions');
                if (gatewayContactName) gatewayContactName.value = getMainFormValue('contact_name', 'display_name');
                if (gatewayContactEmail) gatewayContactEmail.value = getMainFormValue('contact_email', 'display_email');
                if (gatewayContactPhone) gatewayContactPhone.value = getMainFormValue('contact_phone', 'contact_phone');
            }

            function closePaymentModal() { if (paymentOverlay) { paymentOverlay.style.display = 'none'; paymentOverlay.classList.remove('is-open'); paymentOverlay.setAttribute('aria-hidden','true'); } }
            function openGatewayModal(amountText) { if (!gatewayOverlay) return; gatewayAmount.textContent = amountText; gatewayOverlay.style.display = 'block'; gatewayOverlay.classList.add('is-open'); gatewayOverlay.setAttribute('aria-hidden','false'); }
            function closeGatewayModal() { if (gatewayOverlay) { gatewayOverlay.style.display = 'none'; gatewayOverlay.classList.remove('is-open'); gatewayOverlay.setAttribute('aria-hidden','true'); } }
            function openProcessing() { if (processingOverlay) { processingOverlay.style.display = 'block'; processingOverlay.classList.add('is-open'); processingOverlay.setAttribute('aria-hidden','false'); } }
            function closeProcessing() { if (processingOverlay) { processingOverlay.style.display = 'none'; processingOverlay.classList.remove('is-open'); processingOverlay.setAttribute('aria-hidden','true'); } }
            function friendlyDate(value) {
                var date = value ? new Date(value + 'T00:00:00') : null;
                if (!date || Number.isNaN(date.getTime())) {
                    return value || '-';
                }

                return date.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
            }
            function openSuccess(amountText, transactionRef) {
                if (!successOverlay) return;
                if (successAmount) successAmount.textContent = amountText;
                if (successDateTime) successDateTime.textContent = friendlyDate(gatewayEventDate ? gatewayEventDate.value : '') + ' at ' + (gatewayEventTime && gatewayEventTime.value ? gatewayEventTime.value : '09:00');
                if (successHallName) {
                    var hallSelect = document.getElementById('hall_id');
                    successHallName.textContent = hallSelect && hallSelect.options[hallSelect.selectedIndex] ? hallSelect.options[hallSelect.selectedIndex].text : '-';
                }
                if (successTxnId) successTxnId.textContent = transactionRef || ('pay_RIM' + Math.random().toString(36).slice(2, 10).toUpperCase());
                successOverlay.style.display = 'block';
                successOverlay.classList.add('is-open');
                successOverlay.setAttribute('aria-hidden','false');
            }
            function closeSuccess() { if (successOverlay) { successOverlay.style.display = 'none'; successOverlay.classList.remove('is-open'); successOverlay.setAttribute('aria-hidden','true'); } }
            function runPostPaymentSequence(amountText, transactionRef, method) {
                closeGatewayModal();
                openProcessing();
                window.setTimeout(function () {
                    closeProcessing();
                    syncGatewayBookingFields();
                    openSuccess(amountText, transactionRef);
                    var remaining = 4;
                    if (successCountdown) successCountdown.textContent = remaining;
                    var successInterval = window.setInterval(function () {
                        remaining--;
                        if (successCountdown) successCountdown.textContent = remaining;
                        if (remaining <= 0) {
                            window.clearInterval(successInterval);
                            if (gatewayBookingForm) {
                                syncGatewayBookingFields();
                                if (gatewayPaymentMethodHidden) gatewayPaymentMethodHidden.value = method;
                                if (document.getElementById('gatewayJournalNumber')) document.getElementById('gatewayJournalNumber').value = transactionRef || 'CASH';
                                gatewayBookingForm.submit();
                            }
                        }
                    }, 1000);
                }, 1400);
            }

            if (paymentCloseBtn) paymentCloseBtn.addEventListener('click', closePaymentModal);

            if (paymentProceedBtn && !window.RimAvailabilityOwnsPaymentProceed) {
                paymentProceedBtn.addEventListener('click', function (ev) {
                    if (window.RimAvailabilityOwnsPaymentProceed) {
                        return;
                    }

                    ev.preventDefault();
                    closePaymentModal();
                    var amountText = document.getElementById('paymentTotal').textContent || 'Nu 0.00';
                    openGatewayModal(amountText);
                });
            }

            if (gatewayBackBtn) gatewayBackBtn.addEventListener('click', function () { closeGatewayModal(); if (paymentOverlay) { paymentOverlay.style.display = 'block'; paymentOverlay.classList.add('is-open'); paymentOverlay.setAttribute('aria-hidden','false'); } });
            if (gatewayCloseBtn) gatewayCloseBtn.addEventListener('click', closeGatewayModal);

            if (gatewayVerifyPayBtn) {
                gatewayVerifyPayBtn.addEventListener('click', function () {
                    if (!gatewayScreenshotInput || !gatewayScreenshotInput.files || gatewayScreenshotInput.files.length === 0) {
                        if (gatewayScreenshotInput) gatewayScreenshotInput.focus();
                        return;
                    }
                    runPostPaymentSequence(gatewayAmount ? gatewayAmount.textContent : 'Nu 0.00', 'SCREENSHOT-' + Date.now(), 'online');
                });
            }

            if (gatewayCashBtn) {
                gatewayCashBtn.addEventListener('click', function () {
                    runPostPaymentSequence(gatewayAmount ? gatewayAmount.textContent : 'Nu 0.00', gatewayCashRef && gatewayCashRef.value.trim() ? gatewayCashRef.value.trim() : 'CASH', 'cash');
                });
            }

            // toggle UPI/Cash panels
            var gatewayMethodOnline = document.getElementById('gatewayMethodOnline');
            var gatewayMethodCash = document.getElementById('gatewayMethodCash');
            var gatewayCashPanel = document.getElementById('gatewayCashPanel');
            var gatewayUpiPanel = document.querySelector('.gateway-upi-panel');
            function updateGatewayMethodDisplay() { var method = (gatewayMethodCash && gatewayMethodCash.checked) ? 'cash' : 'online'; if (document.getElementById('gatewayPaymentMethod')) document.getElementById('gatewayPaymentMethod').value = method; if (gatewayCashPanel) gatewayCashPanel.style.display = method === 'cash' ? 'block' : 'none'; if (gatewayUpiPanel) gatewayUpiPanel.style.display = method === 'online' ? 'block' : 'none'; }
            if (gatewayMethodOnline) gatewayMethodOnline.addEventListener('change', updateGatewayMethodDisplay);
            if (gatewayMethodCash) gatewayMethodCash.addEventListener('change', updateGatewayMethodDisplay);

        })();
    </script>
</body>
</html>
