<?php

declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/mailer.php';

$uid = isset($_GET['uid']) ? (int) $_GET['uid'] : 0;
$token = trim((string) ($_GET['token'] ?? ''));

if ($uid <= 0 || $token === '') {
    http_response_code(400);
    echo 'Invalid confirmation link.';
    exit;
}

$stmt = $pdo->prepare('SELECT id, pending_email, pending_email_token FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $uid]);
$user = $stmt->fetch();

if (!$user || empty($user['pending_email']) || empty($user['pending_email_token'])) {
    echo 'No pending email change found.';
    exit;
}

if (!hash_equals((string)$user['pending_email_token'], $token)) {
    echo 'Invalid or expired token.';
    exit;
}

// perform the email swap
$pdo->beginTransaction();
try {
    $update = $pdo->prepare('UPDATE users SET email = :email, pending_email = NULL, pending_email_token = NULL, pending_email_requested_at = NULL, updated_at = NOW() WHERE id = :id');
    $update->execute([':email' => $user['pending_email'], ':id' => $uid]);
    $pdo->commit();
    echo 'Your email has been confirmed and updated. You can now log in using your new email.';
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('Email confirm failed: ' . $e->getMessage());
    echo 'Failed to confirm email. Please contact support.';
}
