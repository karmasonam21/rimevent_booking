<?php

declare(strict_types=1);

require __DIR__ . '/db.php';

$email = '';
$code = '';
$newPassword = '';
$confirmPassword = '';
$errors = [];
$successMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $code = trim((string) ($_POST['code'] ?? ''));
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if ($code === '' || !preg_match('/^[0-9]{6}$/', $code)) {
        $errors[] = 'Enter the 6-digit reset code from your email.';
    }

    if ($newPassword === '') {
        $errors[] = 'Please enter a new password.';
    } elseif (mb_strlen($newPassword) < 8) {
        $errors[] = 'The new password must be at least 8 characters.';
    }

    if ($newPassword !== $confirmPassword) {
        $errors[] = 'The passwords do not match.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare('SELECT id, name, password_reset_code, password_reset_expires_at FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !isset($user['password_reset_code']) || (string) $user['password_reset_code'] !== $code) {
            $errors[] = 'Invalid email or reset code.';
        } elseif (!isset($user['password_reset_expires_at']) || strtotime((string) $user['password_reset_expires_at']) < time()) {
            $errors[] = 'Reset code has expired. Please request a new code.';
        } else {
            $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT);
            $updateStmt = $pdo->prepare(
                'UPDATE users SET password = :password, password_reset_code = NULL, password_reset_expires_at = NULL, updated_at = NOW() WHERE id = :id'
            );
            $updateStmt->execute([
                ':password' => $hashedPassword,
                ':id' => (int) $user['id'],
            ]);

            $successMessage = 'Your password has been reset successfully. You may now sign in.';
            $email = '';
            $code = '';
            $newPassword = '';
            $confirmPassword = '';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password | RIM Event Booking</title>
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
        :root { --rim-green: #58b947; --rim-green-dark: #3f9633; }
        body { margin: 0; font-family: "Times New Roman", Times, serif; background: #dfe3e9; color: #111827; }
        .rim-navbar { background: rgba(0, 0, 0, 0.55); border-bottom: 1px solid rgba(255, 255, 255, 0.12); backdrop-filter: blur(3px); }
        .rim-navbar .navbar-brand, .rim-navbar .nav-link { color: #fff; font-weight: normal; }
        .rim-navbar .nav-link.active, .rim-navbar .nav-link:hover, .rim-navbar .nav-link:focus { color: var(--rim-green); }
        .rim-logo-mark { width: 34px; height: 22px; display: inline-block; background-image: url('images/logo.png'); background-size: contain; background-position: center; background-repeat: no-repeat; }
        .rim-navbar .rim-logo-mark { width: 44px; height: 28px; }
        .rim-brand-text { font-size: 0.8rem; letter-spacing: 0.09em; text-transform: uppercase; line-height: 1; }
        .rim-btn-book { background: var(--rim-green); border: 0; color: #fff; border-radius: 6px; padding: 0.55rem 1.3rem; }
        .rim-btn-book:hover, .rim-btn-book:focus { background: var(--rim-green-dark); color: #fff; }
        .auth-shell { padding: 7.5rem 1rem 2rem; }
        .auth-card { max-width: 680px; margin: 0 auto; background: #f7f8fb; border-radius: 14px; overflow: hidden; box-shadow: 0 14px 30px rgba(15, 23, 42, 0.12); border: 1px solid #dbe2ea; }
        .auth-pane { padding: 2.2rem 2rem; }
        .brand-line { color: #0f2a52; margin-bottom: 1.2rem; font-weight: 700; }
        .welcome { font-family: "Times New Roman", Times, serif; color: #1f3553; font-size: clamp(2rem, 3vw, 3rem); line-height: 0.95; margin-bottom: 0.45rem; }
        .subtitle { color: #64748b; margin-bottom: 1rem; }
        .form-control, .form-select { min-height: 48px; border-color: #cfd7e2; }
        .form-control:focus, .form-select:focus { box-shadow: 0 0 0 0.2rem rgba(88, 185, 71, 0.18); border-color: #8dcf83; }
        .login-btn { min-height: 46px; background: #0b7533; border: 0; color: #fff; font-weight: 700; }
        .login-btn:hover, .login-btn:focus { background: #075926; color: #fff; }
        .minor-link { color: #d97706; }
        .notice { background: #ecfccb; border: 1px solid #d9f99d; color: #365314; border-radius: 8px; padding: 12px 14px; margin-bottom: 1rem; }
        .error { background: #fee2e2; border: 1px solid #fca5a5; color: #7f1d1d; border-radius: 8px; padding: 10px 12px; margin-bottom: 0.9rem; }
    </style>
    <link rel="stylesheet" href="navbar.css">
    <link rel="stylesheet" href="password-toggle.css">
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php"><span class="rim-logo-mark"></span><span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span></a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
            <div class="collapse navbar-collapse" id="mainNavbar">
                <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
                    <li class="nav-item"><a class="nav-link" href="halls.php">Halls</a></li>
                    <li class="nav-item"><a class="nav-link" href="events.php">Events</a></li>
                    <li class="nav-item"><a class="nav-link" href="location.php">Location</a></li>
                    <li class="nav-item"><a class="nav-link" href="contact.php">Contact</a></li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle active" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-person-circle"></i>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="login.php">Login</a></li>
                            <li><a class="dropdown-item" href="register.php">Register</a></li>
                        </ul>
                    </li>
                    <li class="nav-item ms-lg-2 mt-2 mt-lg-0"><a href="login.php?next=book.php" class="btn rim-btn-book">Book Now</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <main class="auth-shell">
        <div class="auth-card">
            <div class="auth-pane">
                <div class="brand-line d-flex align-items-center gap-2"><span class="rim-logo-mark"></span><span>Royal Institute of Management</span></div>
                <h1 class="welcome">Reset Password</h1>
                <p class="subtitle">Enter your email, code, and a new password to complete the reset.</p>

                <?php if (!empty($errors)): ?>
                    <div class="error">
                        <?php foreach ($errors as $error): ?>
                            <div><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php elseif ($successMessage !== ''): ?>
                    <div class="notice"><?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>

                <form method="POST" action="reset-password.php">
                    <div class="mb-3">
                        <label class="form-label" for="email">Email address</label>
                        <input id="email" type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Enter your email" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="code">6-digit reset code</label>
                        <input id="code" type="text" name="code" class="form-control" value="<?php echo htmlspecialchars($code, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Reset code" maxlength="6" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="new_password">New password</label>
                        <div class="password-field">
                            <input id="new_password" type="password" name="new_password" class="form-control" placeholder="New password" required>
                            <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" aria-pressed="false">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="confirm_password">Confirm new password</label>
                        <div class="password-field">
                            <input id="confirm_password" type="password" name="confirm_password" class="form-control" placeholder="Confirm password" required>
                            <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" aria-pressed="false">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <button type="submit" class="btn login-btn w-100">Reset Password</button>
                </form>

                <p class="mt-3 mb-0">Need a new code? <a href="forgot-password.php" class="minor-link">Request another</a></p>
                <p class="mt-2"><a href="login.php" class="minor-link">Back to login</a></p>
            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
    <script src="password-toggle.js"></script>
    <?php require_once __DIR__ . '/chatbot-widget.php'; ?>
</body>
</html>
