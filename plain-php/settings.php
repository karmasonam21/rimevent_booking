<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';

require_login();

if ((string) current_user_role() === 'director') {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$isAdminHome = is_logged_in() && in_array((string) current_user_role(), ['admin', 'admin_state_manager'], true);
$isGuardHome = is_logged_in() && (string) current_user_role() === 'guard';
$isAccountant = is_logged_in() && (string) current_user_role() === 'accountant';
$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');

// handle delete account
$deleteMsg = '';
$deleteErrors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_account') {
    $confirmPassword = (string) ($_POST['confirm_delete_password'] ?? '');

    if ($confirmPassword === '') {
        $deleteErrors[] = 'Password is required to delete your account.';
    } else {
        $userId = current_user_id();
        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($confirmPassword, (string) ($user['password'] ?? ''))) {
            $deleteErrors[] = 'Password is incorrect. Account deletion cancelled.';
        } else {
            // Mark account as deleted
            $deleteStmt = $pdo->prepare('UPDATE users SET is_deleted = 1, deleted_at = NOW() WHERE id = :id');
            $deleteStmt->execute([':id' => $userId]);

            // Logout the user
            logout_user();
            
            // Redirect to login with deletion message
            header('Location: login.php?deleted=1');
            exit;
        }
    }
}

// handle password change
$passwordMsg = '';
$passwordErrors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    $currentPwd = (string) ($_POST['current_password'] ?? '');
    $newPwd = (string) ($_POST['password'] ?? '');
    $confirmPwd = (string) ($_POST['confirm_password'] ?? '');

    if ($currentPwd === '') {
        $passwordErrors[] = 'Current password is required.';
    }
    if ($newPwd === '') {
        $passwordErrors[] = 'New password is required.';
    }
    if ($confirmPwd === '') {
        $passwordErrors[] = 'Password confirmation is required.';
    }

    if (empty($passwordErrors)) {
        // fetch user's current password hash
        $userId = current_user_id();
        $stmt = $pdo->prepare('SELECT password, email, name FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($currentPwd, (string) ($user['password'] ?? ''))) {
            $passwordErrors[] = 'Current password is incorrect.';
        } elseif ($newPwd !== $confirmPwd) {
            $passwordErrors[] = 'New password and confirmation do not match.';
        } elseif (strlen($newPwd) < 6) {
            $passwordErrors[] = 'New password must be at least 6 characters.';
        } else {
            // hash and update password
            $hashedPwd = password_hash($newPwd, PASSWORD_BCRYPT);
            $updateStmt = $pdo->prepare('UPDATE users SET password = :hash, updated_at = NOW() WHERE id = :id');
            $updateStmt->execute([':hash' => $hashedPwd, ':id' => $userId]);

            $recipientEmail = trim((string) ($user['email'] ?? ''));
            $recipientName = trim((string) ($user['name'] ?? 'User'));

            if ($recipientEmail !== '' && filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
                $subject = 'Your RIM Event Booking password was changed';
                $body = "Hello {$recipientName},\n\n"
                    . "Your account password has been changed successfully.\n\n"
                    . "If you did not make this change, please contact support immediately.\n\n"
                    . "Regards,\nRIM Event Booking Team";
                $emailSent = send_app_email($recipientEmail, $recipientName, $subject, $body);
                $passwordMsg = $emailSent
                    ? 'Password has been updated. A confirmation email has been sent.'
                    : 'Password has been updated, but the notification email could not be sent.';
            } else {
                $passwordMsg = 'Password has been updated.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings | RIM Event Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <?php if ($isAccountant): ?>
        <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <?php else: ?>
        <link rel="stylesheet" href="navbar.css">
    <?php endif; ?>
    <link rel="stylesheet" href="password-toggle.css">
    <style>
        body { background: #f8fafc; font-family: "Times New Roman", Times, serif; }
        .wrap { max-width: 760px; margin: 6rem auto 3rem; }
        .card-box { border: 1px solid #e5e7eb; border-radius: 14px; background: #fff; padding: 1.25rem; }
        .hint { color: #6b7280; }
    </style>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php $activePage = 'settings'; ?>
    <?php if ($isAccountant): ?>
        <?php require __DIR__ . '/accountant-navbar.php'; ?>
    <?php else: ?>
        <?php if (is_logged_in() && (string) current_user_role() === 'guard'): ?>
            <?php require __DIR__ . '/guard-navbar.php'; ?>
        <?php else: ?>
            <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
                <div class="container">
                    <a class="navbar-brand d-flex align-items-center gap-2" href="home.php">
                        <span class="rim-logo-mark"></span>
                        <span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span>
                    </a>

                    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
                        <span class="navbar-toggler-icon"></span>
                    </button>

                    <div class="collapse navbar-collapse" id="mainNavbar">
                        <?php if ($isAdminHome): ?>
                            <?php require __DIR__ . '/admin-navbar-links.php'; ?>
                        <?php elseif (is_logged_in() && in_array((string) current_user_role(), ['student_staff_faculty', 'student', 'staff', 'faculty'], true)): ?>
                            <?php require __DIR__ . '/student-navbar-links.php'; ?>
                        <?php else: ?>
                            <?php require __DIR__ . '/public-navbar-links.php'; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </nav>
        <?php endif; ?>
    <?php endif; ?>

    <div class="container wrap">
        <div class="mb-3">
            <h1 class="h4 mb-0">Settings</h1>
        </div>
        <div class="card-box">
            <h2 class="h5 mb-4" style="font-weight: 600;">Change Password</h2>

            <?php if (!empty($passwordMsg)): ?>
                <div class="alert alert-success" role="alert" style="background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0;">
                    <?php echo htmlspecialchars($passwordMsg, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($passwordErrors)): ?>
                <div class="alert alert-danger" role="alert" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;">
                    <?php foreach ($passwordErrors as $err): ?>
                        <div><?php echo htmlspecialchars($err, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="settings.php">
                <div class="mb-3">
                    <label class="form-label" style="font-weight: 500;"><span style="color: #dc2626;">*</span> Current Password</label>
                    <div class="password-field">
                        <input type="password" name="current_password" class="form-control" required style="background: #f3f4f6;">
                        <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" aria-pressed="false">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label" style="font-weight: 500;"><span style="color: #dc2626;">*</span> Password</label>
                    <div class="password-field">
                        <input type="password" name="password" class="form-control" required style="background: #f3f4f6;">
                        <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" aria-pressed="false">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label" style="font-weight: 500;"><span style="color: #dc2626;">*</span> Confirm Password</label>
                    <div class="password-field">
                        <input type="password" name="confirm_password" class="form-control" required style="background: #f3f4f6;">
                        <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" aria-pressed="false">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn w-100" style="background: #58b947; color: white; font-weight: 600;">Update Password</button>
            </form>
        </div>

        <!-- Delete Account Section -->
        <div class="card-box mt-5" style="border-color: #fecaca; background: #fef2f2;">
            <h2 class="h5 mb-4" style="font-weight: 600; color: #dc2626;"><i class="bi bi-exclamation-triangle me-2"></i>Delete Account</h2>

            <?php if (!empty($deleteMsg)): ?>
                <div class="alert alert-success" role="alert" style="background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0;">
                    <?php echo htmlspecialchars($deleteMsg, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($deleteErrors)): ?>
                <div class="alert alert-danger" role="alert" style="background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;">
                    <?php foreach ($deleteErrors as $err): ?>
                        <div><?php echo htmlspecialchars($err, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <p class="text-muted mb-4" style="font-size: 0.95rem;">
                Once you delete your account, there is no going back. Please be certain you want to delete your account.
                <strong>Your account will be marked as deleted and you won't be able to login anymore.</strong>
            </p>

            <form method="POST" action="settings.php" onsubmit="return confirm('Are you absolutely sure you want to delete your account? This action cannot be undone.');">
                <input type="hidden" name="action" value="delete_account">
                
                <div class="mb-4">
                    <label class="form-label" style="font-weight: 500; color: #dc2626;"><span style="color: #dc2626;">*</span> Enter your password to confirm deletion</label>
                    <div class="password-field">
                        <input type="password" name="confirm_delete_password" class="form-control" required style="background: #f3f4f6; border-color: #fecaca;">
                        <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" aria-pressed="false">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                    <small class="text-muted d-block mt-2">We need your password to confirm this action.</small>
                </div>

                <button type="submit" class="btn w-100" style="background: #dc2626; color: white; font-weight: 600; border: none;">Delete My Account Permanently</button>
            </form>
        </div>
    </div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<script src="password-toggle.js"></script>
</body>
</html>
