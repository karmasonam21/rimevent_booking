<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/notifications.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$firstName = '';
$lastName = '';
$email = '';
$phone = '';
$role = 'others';
$errors = [];
$successMessage = null;
$next = $_GET['next'] ?? 'index.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = trim((string) ($_POST['first_name'] ?? ''));
    $lastName = trim((string) ($_POST['last_name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $role = (string) ($_POST['role'] ?? 'others');
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $acceptTerms = isset($_POST['accept_terms']);
    $next = (string) ($_POST['next'] ?? 'index.php');

    $allowedRoles = ['director', 'admin_state_manager', 'accountant', 'student', 'staff', 'faculty', 'student_staff_faculty', 'guard', 'others'];
    if (!in_array($role, $allowedRoles, true)) {
        $role = 'others';
    }

    if ($firstName === '') {
        $errors[] = 'First name is required.';
    }

    if ($lastName === '') {
        $errors[] = 'Last name is required.';
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email is required.';
    }

    // phone required and must be 8 digits starting with 17 or 77
    if ($phone === '') {
        $errors[] = 'Phone number is required.';
    } elseif (!preg_match('/^(?:17|77)\d{6}$/', $phone)) {
        $errors[] = 'Phone must be 8 digits and start with 17 or 77.';
    }

    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Password confirmation does not match.';
    }

    if (!$acceptTerms) {
        $errors[] = 'Please agree to the Terms & Conditions.';
    }

    if (empty($errors)) {
        $existsStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $existsStmt->execute([':email' => $email]);

        if ($existsStmt->fetch()) {
            $errors[] = 'Email is already registered.';
        } else {
            $name = trim($firstName . ' ' . $lastName);

            $accountStatus = role_requires_admin_approval($role) ? ACCOUNT_STATUS_PENDING : ACCOUNT_STATUS_APPROVED;

            $insertStmt = $pdo->prepare('INSERT INTO users (name, role, account_status, email, phone, password, created_at, updated_at) VALUES (:name, :role, :account_status, :email, :phone, :password, NOW(), NOW())');
            $insertStmt->execute([
                ':name' => $name,
                ':role' => $role,
                ':account_status' => $accountStatus,
                ':email' => $email,
                ':phone' => $phone,
                ':password' => password_hash($password, PASSWORD_BCRYPT),
            ]);

            $newUserId = (int) $pdo->lastInsertId();

            if ($accountStatus === ACCOUNT_STATUS_PENDING) {
                if (!send_registration_pending_email($email, $name)) {
                    error_log('Pending registration email failed to send for: ' . $email);
                }

                $roleLabel = current_user_display_role_for_value($role);
                send_new_account_approval_alert_to_admins($pdo, $name, $email, $roleLabel);
                create_role_notifications(
                    $pdo,
                    ['admin', 'admin_state_manager'],
                    'New account awaiting approval',
                    $name . ' registered as ' . $roleLabel . ' and is waiting for admin approval.',
                    'admin-user-approvals.php',
                    'new_account'
                );

                $successMessage = 'Your account has been created and is awaiting admin approval.';
                $firstName = '';
                $lastName = '';
                $email = '';
                $phone = '';
                $role = 'others';
                $_POST = [];
            } else {
                if (!send_registration_success_email($email, $name)) {
                    error_log('Registration email failed to send for: ' . $email);
                }

                create_notification(
                    $pdo,
                    $newUserId,
                    null,
                    'Account approved',
                    'Your account has been approved automatically. You can now use RIM Event Booking.',
                    'user-dashboard.php',
                    'approved'
                );

                login_user($newUserId, $name, $role);
                $target = str_starts_with($next, '/') ? ltrim($next, '/') : $next;
                if ($target === '') {
                    $target = 'index.php';
                }

                header('Location: ' . $target);
                exit;
            }
        }
    }
}

$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | RIM Event Booking</title>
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
        }

        body {
            margin: 0;
            font-family: "Times New Roman", Times, serif;
            background: #dfe3e9;
            color: #111827;
        }

        .rim-navbar {
            background: rgba(0, 0, 0, 0.55);
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
            backdrop-filter: blur(3px);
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

        .rim-btn-book {
            background: var(--rim-green);
            border: 0;
            color: #fff;
            border-radius: 6px;
            padding: 0.55rem 1.3rem;
        }

        .rim-btn-book:hover,
        .rim-btn-book:focus {
            background: var(--rim-green-dark);
            color: #fff;
        }

        .auth-shell {
            padding: 7.5rem 1rem 2rem;
        }

        .auth-card {
            max-width: 980px;
            margin: 0 auto;
            background: #f7f8fb;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 14px 30px rgba(15, 23, 42, 0.12);
            border: 1px solid #dbe2ea;
        }

        .auth-image {
            min-height: 640px;
            background-image: url('images/login.png');
            background-size: cover;
            background-position: center;
            position: relative;
        }

        .auth-image::before {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(to top, rgba(8, 12, 20, 0.6), rgba(8, 12, 20, 0.18));
        }

        .image-text {
            position: absolute;
            left: 1.6rem;
            bottom: 1.6rem;
            color: #fff;
            font-size: clamp(1.8rem, 2.4vw, 2.8rem);
            line-height: 1;
        }

        .auth-pane {
            padding: 2rem 1.8rem;
        }

        .brand-line {
            color: #0f2a52;
            margin-bottom: 1.2rem;
            font-weight: 700;
        }

        .welcome {
            font-family: "Times New Roman", Times, serif;
            color: #1f3553;
            font-size: clamp(1.8rem, 3vw, 3rem);
            line-height: 0.95;
            margin-bottom: 0.45rem;
        }

        .subtitle {
            color: #64748b;
            margin-bottom: 1rem;
        }

        .form-control,
        .form-select {
            min-height: 48px;
            border-color: #cfd7e2;
        }

        .form-control:focus,
        .form-select:focus {
            box-shadow: 0 0 0 0.2rem rgba(88, 185, 71, 0.18);
            border-color: #8dcf83;
        }

        .register-btn {
            min-height: 46px;
            background: #0b7533;
            border: 0;
            color: #fff;
            font-weight: 700;
        }

        .register-btn:hover,
        .register-btn:focus {
            background: #075926;
            color: #fff;
        }

        .minor-link {
            color: #d97706;
        }

        .error {
            background: #fee2e2;
            border: 1px solid #fca5a5;
            color: #7f1d1d;
            border-radius: 8px;
            padding: 10px 12px;
            margin-bottom: 0.9rem;
        }

        .success {
            background: #ecfdf5;
            border: 1px solid #bbf7d0;
            color: #065f46;
            border-radius: 8px;
            padding: 10px 12px;
            margin-bottom: 0.9rem;
        }

        @media (max-width: 991px) {
            .auth-image {
                min-height: 260px;
            }

            .welcome {
                font-size: clamp(1.6rem, 5.8vw, 2.4rem);
            }
        }
    </style>
    <link rel="stylesheet" href="navbar.css">
    <link rel="stylesheet" href="password-toggle.css">
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
                <span class="rim-logo-mark"></span>
                <span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNavbar">
                <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
                    <li class="nav-item"><a class="nav-link" href="halls.php">Halls</a></li>
                    <li class="nav-item"><a class="nav-link" href="events.php">Events</a></li>
                    <?php if (!is_logged_in() || !in_array((string) current_user_role(), ['admin', 'admin_state_manager', 'director', 'guard'], true)): ?>
                    <li class="nav-item"><a class="nav-link" href="location.php">Location</a></li>
                    <li class="nav-item"><a class="nav-link" href="contact.php">Contact</a></li>
                    <?php endif; ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle active" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-person-circle"></i>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="login.php">Login</a></li>
                            <li><a class="dropdown-item active" href="register.php">Register</a></li>
                        </ul>
                    </li>
                    <?php if (!is_logged_in() || (string) current_user_role() !== 'guard'): ?>
                    <li class="nav-item ms-lg-2 mt-2 mt-lg-0">
                        <a href="<?php echo htmlspecialchars($bookNowUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn rim-btn-book">Book Now</a>
                    </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <main class="auth-shell">
        <div class="auth-card row g-0">
            <div class="col-lg-6">
                <div class="auth-image">
                    <div class="image-text">Plan Better Events,<br>Book With Confidence</div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="auth-pane">
                    <div class="brand-line d-flex align-items-center gap-2">
                        <span class="rim-logo-mark"></span>
                        <span>Royal Institute of Management</span>
                    </div>

                    <h1 class="welcome">Create an account</h1>
                    <p class="subtitle">Already have an account? <a class="minor-link" href="login.php?next=<?php echo urlencode($next); ?>">Log in</a></p>

                    <?php if (!empty($errors)): ?>
                        <div class="error">
                            <?php foreach ($errors as $error): ?>
                                <div><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($successMessage !== null): ?>
                        <div class="success" role="alert">
                            <?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="register.php">
                        <input type="hidden" name="next" value="<?php echo htmlspecialchars($next, ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <input id="first_name" type="text" name="first_name" class="form-control" value="<?php echo htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8'); ?>" placeholder="First name" required>
                            </div>
                            <div class="col-6">
                                <input id="last_name" type="text" name="last_name" class="form-control" value="<?php echo htmlspecialchars($lastName, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Last name" required>
                            </div>
                        </div>

                        <div class="mb-2">
                                <input id="email" type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Email" required>
                        </div>

                            <div class="mb-2">
                                <input id="phone" type="text" name="phone" class="form-control" value="<?php echo htmlspecialchars($phone, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Phone (e.g. 17xxxxxx or 77xxxxxx)" required pattern="^(?:17|77)\d{6}$" maxlength="8">
                            </div>

                        <div class="mb-2">
                            <select id="role" name="role" class="form-select">
                                <option value="accountant" <?php echo $role === 'accountant' ? 'selected' : ''; ?>>Accountant</option>
                                <option value="admin_state_manager" <?php echo $role === 'admin_state_manager' ? 'selected' : ''; ?>>Admin</option>
                                <option value="director" <?php echo $role === 'director' ? 'selected' : ''; ?>>Director</option>
                                <option value="guard" <?php echo $role === 'guard' ? 'selected' : ''; ?>>Guard</option>
                                <option value="others" <?php echo $role === 'others' ? 'selected' : ''; ?>>Others</option>
                                <option value="student" <?php echo $role === 'student' ? 'selected' : ''; ?>>Student</option>
                                <option value="staff" <?php echo $role === 'staff' ? 'selected' : ''; ?>>Staff</option>
                                <option value="faculty" <?php echo $role === 'faculty' ? 'selected' : ''; ?>>Faculty</option>
                            </select>
                        </div>

                        <div class="mb-2">
                            <div class="password-field">
                                <input id="password" type="password" name="password" class="form-control" placeholder="Enter your password" required>
                                <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" aria-pressed="false">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="mb-2">
                            <div class="password-field">
                                <input id="confirm_password" type="password" name="confirm_password" class="form-control" placeholder="Confirm password" required>
                                <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" aria-pressed="false">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="accept_terms" name="accept_terms" value="1">
                            <label class="form-check-label" for="accept_terms">I agree to the Terms &amp; Conditions</label>
                        </div>

                        <button type="submit" class="btn register-btn w-100">Create account</button>
                    </form>
                </div>
            </div>
        </div>
    </main>

    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
        crossorigin="anonymous"
    ></script>
    <script src="password-toggle.js"></script>
    <?php require_once __DIR__ . '/chatbot-widget.php'; ?>
</body>
</html>
