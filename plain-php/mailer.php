<?php

declare(strict_types=1);

/**
 * Send a plain text email using SMTP (preferred) or PHP mail() as fallback.
 */
function send_app_email(string $toEmail, string $toName, string $subject, string $body): bool
{
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $config = require __DIR__ . '/config.php';
    $driver = strtolower((string) ($config['mail_driver'] ?? 'smtp'));

    if ($driver === 'smtp') {
        return send_smtp_email($config, $toEmail, $toName, $subject, $body);
    }

    return send_php_mail($config, $toEmail, $toName, $subject, $body);
}

function send_registration_success_email(string $recipientEmail, string $recipientName): bool
{
    $safeName = trim($recipientName) !== '' ? trim($recipientName) : 'User';
    $subject = 'Welcome to RIM Event Booking';
    $message = "Hello {$safeName},\n\n"
        . "Your account has been created successfully on RIM Event Booking.\n"
        . "You can now log in and start booking halls.\n\n"
        . "Regards,\nRIM Event Booking Team";

    return send_app_email($recipientEmail, $safeName, $subject, $message);
}

function send_registration_pending_email(string $recipientEmail, string $recipientName): bool
{
    $safeName = trim($recipientName) !== '' ? trim($recipientName) : 'User';
    $subject = 'Registration Pending Approval - RIM Event Booking';
    $message = "Hello {$safeName},\n\n"
        . "Your account has been created successfully and is awaiting admin approval.\n"
        . "You will receive another email after an administrator reviews your registration.\n\n"
        . "Regards,\nRIM Event Booking Team";

    return send_app_email($recipientEmail, $safeName, $subject, $message);
}

function send_account_approved_email(string $recipientEmail, string $recipientName): bool
{
    $safeName = trim($recipientName) !== '' ? trim($recipientName) : 'User';
    $subject = 'Account Approved - RIM Event Booking';
    $message = "Hello {$safeName},\n\n"
        . "Your RIM Event Booking account has been approved by the administrator.\n"
        . "You can now log in and access the system.\n\n"
        . "Regards,\nRIM Event Booking Team";

    return send_app_email($recipientEmail, $safeName, $subject, $message);
}

function send_account_rejected_email(string $recipientEmail, string $recipientName): bool
{
    $safeName = trim($recipientName) !== '' ? trim($recipientName) : 'User';
    $subject = 'Registration Rejected - RIM Event Booking';
    $message = "Hello {$safeName},\n\n"
        . "Your RIM Event Booking registration has been rejected.\n"
        . "Please contact the administrator if you need more information.\n\n"
        . "Regards,\nRIM Event Booking Team";

    return send_app_email($recipientEmail, $safeName, $subject, $message);
}

function send_new_account_approval_alert_to_admins(PDO $pdo, string $registrantName, string $registrantEmail, string $registrantRole): int
{
    $adminStmt = $pdo->prepare(
        "SELECT DISTINCT email, name
         FROM users
         WHERE role IN ('admin', 'admin_state_manager')
           AND account_status = 'approved'
           AND is_deleted = 0
           AND email IS NOT NULL
           AND TRIM(email) <> ''"
    );
    $adminStmt->execute();
    $admins = $adminStmt->fetchAll() ?: [];

    $sentCount = 0;
    foreach ($admins as $admin) {
        $adminEmail = trim((string) ($admin['email'] ?? ''));
        if ($adminEmail === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            continue;
        }

        $adminName = trim((string) ($admin['name'] ?? 'Admin'));
        $subject = 'New Account Awaiting Approval';
        $message = "Hello {$adminName},\n\n"
            . "A new user account is awaiting admin approval.\n\n"
            . "User Details:\n"
            . "Name: {$registrantName}\n"
            . "Email: {$registrantEmail}\n"
            . "Role: {$registrantRole}\n\n"
            . "Please review this account in User Approval Management.\n\n"
            . "Regards,\nRIM Event Booking System";

        if (send_app_email($adminEmail, $adminName !== '' ? $adminName : 'Admin', $subject, $message)) {
            $sentCount++;
        }
    }

    return $sentCount;
}

function send_booking_confirmation_email(string $recipientEmail, string $recipientName, string $hallName, string $eventDate, string $eventTime): bool
{
    $safeName = trim($recipientName) !== '' ? trim($recipientName) : 'User';
    $subject = 'Booking Confirmation - RIM Event Booking';
    $message = "Hello {$safeName},\n\n"
        . "Your booking request has been submitted successfully.\n\n"
        . "Booking Details:\n"
        . "Hall: {$hallName}\n"
        . "Event Date: {$eventDate}\n"
        . "Event Time: {$eventTime}\n\n"
        . "Your booking is pending approval. You will receive an email once the admin reviews your request.\n"
        . "You can check the status of your bookings at any time by logging into your account.\n\n"
        . "If you have any questions, please contact us.\n\n"
        . "Regards,\nRIM Event Booking Team";

    return send_app_email($recipientEmail, $safeName, $subject, $message);
}

function send_booking_approved_email(string $recipientEmail, string $recipientName, string $hallName, string $eventDate, string $eventTime): bool
{
    $safeName = trim($recipientName) !== '' ? trim($recipientName) : 'User';
    $subject = 'Booking Approved - RIM Event Booking';
    $message = "Hello {$safeName},\n\n"
        . "Your hall booking has been approved by our admin team.\n\n"
        . "Approved Booking Details:\n"
        . "Hall: {$hallName}\n"
        . "Event Date: {$eventDate}\n"
        . "Event Time: {$eventTime}\n\n"
        . "Your booking is now confirmed in the system.\n"
        . "Thank you for choosing RIM Event Booking.\n\n"
        . "Regards,\nRIM Event Booking Team";

    return send_app_email($recipientEmail, $safeName, $subject, $message);
}

function send_hall_booking_confirmed_email(string $recipientEmail, string $recipientName, string $hallName, string $eventDate, string $endDate, string $eventTime, float $totalAmount): bool
{
    $safeName = trim($recipientName) !== '' ? trim($recipientName) : 'User';
    $subject = 'Hall Booking Confirmed - RIM Event Booking';
    $message = "Hello {$safeName},\n\n"
        . "Your hall booking payment has been confirmed successfully.\n\n"
        . "Confirmed Booking Details:\n"
        . "Hall: {$hallName}\n"
        . "Check In: {$eventDate}\n"
        . "Check Out: {$endDate}\n"
        . "Event Time: {$eventTime}\n"
        . "Paid Amount: Nu " . number_format($totalAmount, 2) . "\n\n"
        . "Your booking is now confirmed in the system.\n"
        . "Thank you for using RIM Event Booking.\n\n"
        . "Regards,\nRIM Event Booking Team";

    return send_app_email($recipientEmail, $safeName, $subject, $message);
}

function send_hall_payment_received_email(string $recipientEmail, string $recipientName, string $hallName, string $eventDate, string $endDate, string $eventTime, float $paidAmount, string $journalNumber): bool
{
    $safeName = trim($recipientName) !== '' ? trim($recipientName) : 'User';
    $subject = 'Payment Received - Waiting for Admin Confirmation';
    $message = "Hello {$safeName},\n\n"
        . "Your payment has been received successfully for hall booking.\n\n"
        . "Payment Details:\n"
        . "Hall: {$hallName}\n"
        . "Check In: {$eventDate}\n"
        . "Check Out: {$endDate}\n"
        . "Event Time: {$eventTime}\n"
        . "Paid Amount: Nu " . number_format($paidAmount, 2) . "\n"
        . "Journal Number: {$journalNumber}\n\n"
        . "Current Status: Paid\n"
        . "Admin will verify your journal number and confirm the booking.\n\n"
        . "Regards,\nRIM Event Booking Team";

    return send_app_email($recipientEmail, $safeName, $subject, $message);
}

function send_hall_payment_confirmed_email(string $recipientEmail, string $recipientName, string $hallName, string $eventDate, string $endDate, string $eventTime, float $totalAmount, string $journalNumber): bool
{
    $safeName = trim($recipientName) !== '' ? trim($recipientName) : 'User';
    $subject = 'Booking Confirmed - Payment Verified - RIM Event Booking';
    $message = "Hello {$safeName},\n\n"
        . "Congratulations! Your booking has been confirmed after successful journal number verification.\n\n"
        . "Confirmed Booking Details:\n"
        . "Hall: {$hallName}\n"
        . "Check In: {$eventDate}\n"
        . "Check Out: {$endDate}\n"
        . "Event Time: {$eventTime}\n"
        . "Paid Amount: Nu " . number_format($totalAmount, 2) . "\n"
        . "Journal Number: {$journalNumber}\n\n"
        . "Current Status: Confirmed\n"
        . "Your booking is now confirmed in the system. You can proceed with your event planning.\n\n"
        . "Thank you for using RIM Event Booking.\n\n"
        . "Regards,\nRIM Event Booking Team";

    return send_app_email($recipientEmail, $safeName, $subject, $message);
}

function send_new_booking_alert_to_admins(PDO $pdo, string $bookerName, string $bookerEmail, string $hallName, string $eventDate, string $endDate, string $eventTime): int
{
    $adminStmt = $pdo->prepare(
        "SELECT DISTINCT email, name
         FROM users
         WHERE role IN ('admin', 'admin_state_manager')
           AND email IS NOT NULL
           AND TRIM(email) <> ''"
    );
    $adminStmt->execute();
    $admins = $adminStmt->fetchAll() ?: [];

    $sentCount = 0;
    foreach ($admins as $admin) {
        $adminEmail = trim((string) ($admin['email'] ?? ''));
        if ($adminEmail === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            continue;
        }

        $adminName = trim((string) ($admin['name'] ?? 'Admin'));
        $subject = 'New Hall Booking Request Submitted';
        $message = "Hello {$adminName},\n\n"
            . "A new hall booking request has been submitted.\n\n"
            . "Booking Details:\n"
            . "Requested By: {$bookerName} ({$bookerEmail})\n"
            . "Hall: {$hallName}\n"
            . "Check In: {$eventDate}\n"
            . "Check Out: {$endDate}\n"
            . "Event Time: {$eventTime}\n\n"
            . "Please review this request in the admin dashboard.\n\n"
            . "Regards,\nRIM Event Booking System";

        if (send_app_email($adminEmail, $adminName !== '' ? $adminName : 'Admin', $subject, $message)) {
            $sentCount++;
        }
    }

    return $sentCount;
}

function send_payment_review_alert_to_accountants(
    PDO $pdo,
    string $bookerName,
    string $bookerEmail,
    string $bookerPhone,
    string $hallName,
    string $eventDate,
    string $endDate,
    string $eventTime,
    float $paidAmount,
    string $journalNumber
): int {
    $accountantStmt = $pdo->prepare(
        "SELECT DISTINCT email, name
         FROM users
         WHERE role = 'accountant'
           AND email IS NOT NULL
           AND TRIM(email) <> ''"
    );
    $accountantStmt->execute();
    $accountants = $accountantStmt->fetchAll() ?: [];

    $sentCount = 0;
    foreach ($accountants as $accountant) {
        $accountantEmail = trim((string) ($accountant['email'] ?? ''));
        if ($accountantEmail === '' || !filter_var($accountantEmail, FILTER_VALIDATE_EMAIL)) {
            continue;
        }

        $accountantName = trim((string) ($accountant['name'] ?? 'Accountant'));
        $subject = 'Agency Payment Awaiting Confirmation';
        $message = "Hello {$accountantName},\n\n"
            . "An agency / external booking payment has been submitted and needs your confirmation.\n\n"
            . "Payment Details:\n"
            . "Booked By: {$bookerName} ({$bookerEmail})\n"
            . "Phone: {$bookerPhone}\n"
            . "Hall: {$hallName}\n"
            . "Check In: {$eventDate}\n"
            . "Check Out: {$endDate}\n"
            . "Event Time: {$eventTime}\n"
            . "Paid Amount: Nu " . number_format($paidAmount, 2) . "\n"
            . "Journal Number: {$journalNumber}\n\n"
            . "Please review and confirm this payment in the accountant dashboard.\n\n"
            . "Regards,\nRIM Event Booking System";

        if (send_app_email($accountantEmail, $accountantName !== '' ? $accountantName : 'Accountant', $subject, $message)) {
            $sentCount++;
        }
    }

    return $sentCount;
}

function send_payment_confirmed_alert_to_admins(
    PDO $pdo,
    string $bookerName,
    string $bookerEmail,
    string $hallName,
    string $eventDate,
    string $endDate,
    string $eventTime,
    float $paidAmount,
    string $journalNumber
): int {
    $adminStmt = $pdo->prepare(
        "SELECT DISTINCT email, name
         FROM users
         WHERE role IN ('admin', 'admin_state_manager')
           AND email IS NOT NULL
           AND TRIM(email) <> ''"
    );
    $adminStmt->execute();
    $admins = $adminStmt->fetchAll() ?: [];

    $sentCount = 0;
    foreach ($admins as $admin) {
        $adminEmail = trim((string) ($admin['email'] ?? ''));
        if ($adminEmail === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            continue;
        }

        $adminName = trim((string) ($admin['name'] ?? 'Admin'));
        $subject = 'Payment Confirmed by Accountant';
        $message = "Hello {$adminName},\n\n"
            . "Payment has been confirmed by the accountant and is ready for final approval.\n\n"
            . "Booking Details:\n"
            . "Booked By: {$bookerName} ({$bookerEmail})\n"
            . "Hall: {$hallName}\n"
            . "Check In: {$eventDate}\n"
            . "Check Out: {$endDate}\n"
            . "Event Time: {$eventTime}\n"
            . "Paid Amount: Nu " . number_format($paidAmount, 2) . "\n"
            . "Journal Number: {$journalNumber}\n\n"
            . "Please approve the booking in the admin dashboard.\n\n"
            . "Regards,\nRIM Event Booking System";

        if (send_app_email($adminEmail, $adminName !== '' ? $adminName : 'Admin', $subject, $message)) {
            $sentCount++;
        }
    }

    return $sentCount;
}

function send_program_completed_alert_to_admins(
    PDO $pdo,
    int $bookingId,
    string $hallName,
    string $eventName,
    string $organizerName,
    string $eventDate,
    string $completionDateTime
): int {
    $adminStmt = $pdo->prepare(
        "SELECT DISTINCT email, name
         FROM users
         WHERE role IN ('admin', 'admin_state_manager')
           AND email IS NOT NULL
           AND TRIM(email) <> ''"
    );
    $adminStmt->execute();
    $admins = $adminStmt->fetchAll() ?: [];

    $sentCount = 0;
    foreach ($admins as $admin) {
        $adminEmail = trim((string) ($admin['email'] ?? ''));
        if ($adminEmail === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            continue;
        }

        $adminName = trim((string) ($admin['name'] ?? 'Admin')) ?: 'Admin';
        $subject = 'Program Completed by Guard';
        $message = "Hello {$adminName},\n\n"
            . "The event has been successfully completed and verified by the Guard.\n\n"
            . "Booking Details:\n"
            . "Booking ID: #{$bookingId}\n"
            . "Hall Name: {$hallName}\n"
            . "Event Name: {$eventName}\n"
            . "Organizer Name: {$organizerName}\n"
            . "Event Date: {$eventDate}\n"
            . "Completion Date & Time: {$completionDateTime}\n\n"
            . "Message: The event has been successfully completed and verified by the Guard.\n\n"
            . "Regards,\nRIM Event Booking System";

        if (send_app_email($adminEmail, $adminName, $subject, $message)) {
            $sentCount++;
        }
    }

    return $sentCount;
}

function send_contact_form_email_to_admin(string $senderEmail, string $senderName, string $subject, string $message): bool
{
    $config = require __DIR__ . '/config.php';
    $adminEmail = (string) ($config['mail_from_address'] ?? 'no-reply@rim-event-booking.local');
    $body = "New Contact Form Submission\n\n"
        . "From: {$senderName} <{$senderEmail}>\n"
        . "Subject: {$subject}\n\n"
        . "Message:\n{$message}\n\n"
        . "---\n"
        . "Please reply to {$senderEmail} to respond to this message.";

    return send_app_email($adminEmail, 'RIM Event Booking Admin', $subject, $body);
}

function send_contact_form_confirmation_email(string $recipientEmail, string $recipientName): bool
{
    $safeName = trim($recipientName) !== '' ? trim($recipientName) : 'User';
    $subject = 'We Received Your Message - RIM Event Booking';
    $message = "Hello {$safeName},\n\n"
        . "Thank you for contacting RIM Event Booking. We have received your message and will get back to you shortly.\n\n"
        . "Regards,\nRIM Event Booking Team";

    return send_app_email($recipientEmail, $safeName, $subject, $message);
}

function send_password_reset_code_email(string $recipientEmail, string $recipientName, string $resetCode): bool
{
    $safeName = trim($recipientName) !== '' ? trim($recipientName) : 'User';
    $subject = 'Password Reset Code - RIM Event Booking';
    $message = "Hello {$safeName},\n\n"
        . "We received a request to reset your password. Use the 6-digit verification code below to continue:\n\n"
        . "{$resetCode}\n\n"
        . "If you did not request a password reset, you can safely ignore this email.\n\n"
        . "This code expires in 30 minutes.\n\n"
        . "Regards,\nRIM Event Booking Team";

    if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $config = require __DIR__ . '/config.php';
    $driver = strtolower((string) ($config['mail_driver'] ?? 'smtp'));

    $adminEmail = (string) ($config['mail_admin_address'] ?? 'karmaslhadon19@gmail.com');
    $adminName = (string) ($config['mail_admin_name'] ?? 'RIM Event Booking Admin');

    if ($driver === 'smtp') {
        return send_smtp_email($config, $recipientEmail, $safeName, $subject, $message, $adminEmail, $adminName);
    }

    return send_php_mail($config, $recipientEmail, $safeName, $subject, $message, $adminEmail, $adminName);
}

function send_notification_email(string $recipientEmail, string $recipientName, string $title, string $message): bool
{
    $safeName = trim($recipientName) !== '' ? trim($recipientName) : 'User';
    $subject = $title . ' - RIM Event Booking';
    $body = "Hello {$safeName},\n\n"
        . $message . "\n\n"
        . "Please log in to your account to view more details.\n\n"
        . "Regards,\nRIM Event Booking Team";

    return send_app_email($recipientEmail, $safeName, $subject, $body);
}

function send_php_mail(array $config, string $toEmail, string $toName, string $subject, string $body, string $fromAddress = '', string $fromName = ''): bool
{
    if ($fromAddress === '') {
        $fromAddress = (string) ($config['mail_from_address'] ?? 'no-reply@rim-event-booking.local');
    }
    if ($fromName === '') {
        $fromName = (string) ($config['mail_from_name'] ?? 'RIM Event Booking');
    }

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: ' . format_email_address($fromAddress, $fromName),
        'Reply-To: ' . $fromAddress,
        'X-Mailer: PHP/' . PHP_VERSION,
    ];

    try {
        return mail($toEmail, $subject, $body, implode("\r\n", $headers));
    } catch (Throwable $exception) {
        error_log('mail() delivery failed: ' . $exception->getMessage());
        return false;
    }
}

function send_smtp_email(array $config, string $toEmail, string $toName, string $subject, string $body, string $fromAddress = '', string $fromName = ''): bool
{
    $host = trim((string) ($config['mail_host'] ?? ''));
    if ($host === '') {
        error_log('SMTP host is empty. Set MAIL_HOST in your environment.');
        return false;
    }

    $port = (int) ($config['mail_port'] ?? 587);
    $encryption = strtolower((string) ($config['mail_encryption'] ?? 'tls'));
    $username = trim((string) ($config['mail_username'] ?? ''));
    $password = str_replace(' ', '', trim((string) ($config['mail_password'] ?? '')));
    $timeout = max(1, (int) ($config['mail_timeout'] ?? 15));
    $verifyPeer = (bool) ($config['mail_verify_peer'] ?? true);
    if ($fromAddress === '') {
        $fromAddress = (string) ($config['mail_from_address'] ?? 'no-reply@rim-event-booking.local');
    }
    if ($fromName === '') {
        $fromName = (string) ($config['mail_from_name'] ?? 'RIM Event Booking');
    }

    $transport = $encryption === 'ssl' ? 'ssl://' . $host : $host;
    $context = stream_context_create([
        'ssl' => [
            'verify_peer' => $verifyPeer,
            'verify_peer_name' => $verifyPeer,
            'allow_self_signed' => !$verifyPeer,
        ],
    ]);

    $socket = @stream_socket_client(
        $transport . ':' . $port,
        $errno,
        $errstr,
        $timeout,
        STREAM_CLIENT_CONNECT,
        $context
    );

    if ($socket === false) {
        error_log('SMTP connection failed: ' . $errstr . ' (' . $errno . ')');
        return false;
    }

    stream_set_timeout($socket, $timeout);

    try {
        smtp_expect($socket, [220]);
        smtp_command($socket, 'EHLO localhost', [250]);

        if ($encryption === 'tls') {
            smtp_command($socket, 'STARTTLS', [220]);
            $cryptoEnabled = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($cryptoEnabled !== true) {
                throw new RuntimeException('Could not enable TLS encryption for SMTP.');
            }
            smtp_command($socket, 'EHLO localhost', [250]);
        }

        if ($username !== '') {
            smtp_command($socket, 'AUTH LOGIN', [334]);
            smtp_command($socket, base64_encode($username), [334]);
            smtp_command($socket, base64_encode($password), [235]);
        }

        smtp_command($socket, 'MAIL FROM:<' . $fromAddress . '>', [250]);
        smtp_command($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
        smtp_command($socket, 'DATA', [354]);

        $headers = [
            'Date: ' . gmdate('D, d M Y H:i:s O'),
            'From: ' . format_email_address($fromAddress, $fromName),
            'To: ' . format_email_address($toEmail, $toName),
            'Subject: ' . encode_header($subject),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'X-Mailer: RIM Event Booking SMTP',
        ];

        $normalizedBody = str_replace(["\r\n", "\r"], "\n", $body);
        $lines = explode("\n", $normalizedBody);
        foreach ($lines as &$line) {
            if (isset($line[0]) && $line[0] === '.') {
                $line = '.' . $line;
            }
        }
        unset($line);

        $data = implode("\r\n", $headers) . "\r\n\r\n" . implode("\r\n", $lines) . "\r\n.\r\n";
        fwrite($socket, $data);
        smtp_expect($socket, [250]);

        smtp_command($socket, 'QUIT', [221]);
        fclose($socket);
        return true;
    } catch (Throwable $exception) {
        error_log('SMTP delivery failed: ' . $exception->getMessage());
        fclose($socket);
        return false;
    }
}

function smtp_command($socket, string $command, array $expectedCodes): string
{
    fwrite($socket, $command . "\r\n");
    return smtp_expect($socket, $expectedCodes);
}

function smtp_expect($socket, array $expectedCodes): string
{
    $response = '';

    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (strlen($line) < 4 || $line[3] !== '-') {
            break;
        }
    }

    if ($response === '') {
        throw new RuntimeException('SMTP server did not return a response.');
    }

    $code = (int) substr($response, 0, 3);
    if (!in_array($code, $expectedCodes, true)) {
        throw new RuntimeException('SMTP error [' . $code . ']: ' . trim($response));
    }

    return $response;
}

function format_email_address(string $email, string $name): string
{
    $cleanName = trim(preg_replace('/[\r\n]+/', ' ', $name) ?? '');
    if ($cleanName === '') {
        return $email;
    }

    return '"' . addcslashes($cleanName, '"\\') . '" <' . $email . '>';
}

function encode_header(string $value): string
{
    if (preg_match('/^[\x20-\x7E]*$/', $value)) {
        return $value;
    }

    return '=?UTF-8?B?' . base64_encode($value) . '?=';
}
