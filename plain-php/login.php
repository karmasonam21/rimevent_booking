<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

function login_dashboard_url(?string $role): string
{
    $role = strtolower(trim((string) $role));
    $roleAliases = [
        'admin_state_manager' => 'admin',
        'other' => 'others',
        'gured' => 'guard',
    ];
    $role = $roleAliases[$role] ?? $role;

    if (in_array($role, ['admin', 'director'], true)) {
        return 'dashboard-index.php';
    }

    if ($role === 'accountant') {
        return 'dashboard.php';
    }

    if ($role === 'guard') {
        return 'guard-home.php';
    }

    return 'user-dashboard.php';
}

function login_redirect_target(string $target, string $fallback): string
{
    $target = trim($target);
    $target = str_starts_with($target, '/') ? ltrim($target, '/') : $target;

    if ($target === '' || preg_match('/^[a-z][a-z0-9+.-]*:/i', $target) || str_starts_with($target, '//')) {
        return $fallback;
    }

    if ($target === 'accountant-dashboard.php' || $target === 'home.php') {
        return $fallback;
    }

    return $target;
}

if (is_logged_in()) {
    header('Location: ' . login_dashboard_url(current_user_role()));
    exit;
}

$email = '';
$selectedRole = 'others';
$rememberMe = false;
$errors = [];
$hasExplicitNext = isset($_GET['next']) && trim((string) $_GET['next']) !== '';
$next = $hasExplicitNext ? (string) $_GET['next'] : '';
$allowedLoginRoles = ['accountant', 'admin', 'director', 'guard', 'others', 'student', 'staff', 'faculty'];
$roleAliases = [
    'admin_state_manager' => 'admin',
    'other' => 'others',
    'gured' => 'guard',
];
$sharedUserRoles = ['student', 'staff', 'faculty', 'student_staff_faculty'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $selectedRole = strtolower(trim((string) ($_POST['role'] ?? 'others')));
    $next = (string) ($_POST['next'] ?? 'index.php');
    $hasExplicitNext = trim($next) !== '';
    $rememberMe = isset($_POST['remember_me']);

    if ($email === '') {
        $errors[] = 'Email is required.';
    }

    if ($password === '') {
        $errors[] = 'Password is required.';
    }

    if (!in_array($selectedRole, $allowedLoginRoles, true)) {
        $errors[] = 'Please select a valid role.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare('SELECT id, name, role, password, is_deleted, account_status FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if (!$user) {
            $errors[] = 'Invalid email or password.';
        } elseif ((int) ($user['is_deleted'] ?? 0) === 1) {
            $errors[] = 'This account has been deleted and cannot be accessed.';
        } elseif (!password_verify($password, (string) $user['password'])) {
            $errors[] = 'Invalid email or password.';
        } elseif (normalize_account_status((string) ($user['account_status'] ?? 'approved')) === ACCOUNT_STATUS_PENDING) {
            $errors[] = 'Your account is awaiting admin approval.';
        } elseif (normalize_account_status((string) ($user['account_status'] ?? 'approved')) === ACCOUNT_STATUS_REJECTED) {
            $errors[] = 'Your registration has been rejected. Please contact the administrator.';
        } else {
            $accountRoleRaw = strtolower(trim((string) ($user['role'] ?? '')));
            $selectedRoleNormalized = $roleAliases[$selectedRole] ?? $selectedRole;
            $accountRoleNormalized = $roleAliases[$accountRoleRaw] ?? $accountRoleRaw;
            $rolesMatch = $selectedRoleNormalized === $accountRoleNormalized
                || (in_array($selectedRoleNormalized, $sharedUserRoles, true) && in_array($accountRoleNormalized, $sharedUserRoles, true));

            if (!$rolesMatch) {
                $errors[] = 'Invalid role for this account.';
            } else {
                login_user((int) $user['id'], (string) ($user['name'] ?? ''), (string) ($user['role'] ?? ''));
                if ($rememberMe) {
                    create_remember_login($pdo, (int) $user['id']);
                } else {
                    clear_remember_login($pdo);
                }

                $accountRoleNormalized = $roleAliases[$accountRoleRaw] ?? $accountRoleRaw;
                $dashboardTarget = login_dashboard_url($accountRoleNormalized);
                $target = $hasExplicitNext ? login_redirect_target($next, $dashboardTarget) : $dashboardTarget;

                header('Location: ' . $target);
                exit;
            }
        }
    }
}

$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');
$deletedAccount = isset($_GET['deleted']) && $_GET['deleted'] === '1';
$accountStatusNotice = normalize_account_status((string) ($_GET['account_status'] ?? ''));
if (isset($_GET['account_status']) && $accountStatusNotice === ACCOUNT_STATUS_PENDING) {
    $errors[] = 'Your account is awaiting admin approval.';
} elseif (isset($_GET['account_status']) && $accountStatusNotice === ACCOUNT_STATUS_REJECTED) {
    $errors[] = 'Your registration has been rejected. Please contact the administrator.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | RIM Event Booking</title>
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

        .login-btn {
            min-height: 46px;
            background: #0b7533;
            border: 0;
            color: #fff;
            font-weight: 700;
        }

        .login-btn:hover,
        .login-btn:focus {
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
                    <?php if (is_logged_in()): ?>
                        <li class="nav-item"><a class="nav-link" href="my-bookings.php">My Bookings</a></li>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-person-circle"></i>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="profile.php">My Profile</a></li>
<li><a class="dropdown-item" href="settings.php">Settings</a></li>
<li><a class="dropdown-item" href="report.php">Report</a></li>
<li><hr class="dropdown-divider"></li>
<li><a class="dropdown-item" href="logout.php">Logout</a></li>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle active" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-person-circle"></i>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item active" href="login.php">Login</a></li>
                                <li><a class="dropdown-item" href="register.php?next=<?php echo urlencode($next); ?>">Register</a></li>
                            </ul>
                        </li>
                    <?php endif; ?>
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
                    <div class="image-text">Capturing Moments,<br>Creating Memories</div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="auth-pane">
                    <div class="brand-line d-flex align-items-center gap-2">
                        <span class="rim-logo-mark"></span>
                        <span>Royal Institute of Management</span>
                    </div>

                    <h1 class="welcome">Welcome Back</h1>
                    <p class="subtitle">Sign in to continue your hall bookings.</p>

                    <?php if ($deletedAccount): ?>
                        <div class="error" style="background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; margin-bottom: 1.5rem;">
                            <div><strong>Account Deleted</strong></div>
                            <div>Your account has been successfully deleted. You can no longer access it.</div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($errors)): ?>
                        <div class="error">
                            <?php foreach ($errors as $error): ?>
                                <div><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="login.php">
                        <input type="hidden" name="next" value="<?php echo htmlspecialchars($next, ENT_QUOTES, 'UTF-8'); ?>">

                        <div class="mb-2">
                            <input id="email" type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Email" required>
                        </div>

                        <div class="mb-2">
                            <select id="role" name="role" class="form-select">
                                <option value="accountant" <?php echo $selectedRole === 'accountant' ? 'selected' : ''; ?>>Accountant</option>
                                <option value="admin" <?php echo $selectedRole === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                <option value="director" <?php echo $selectedRole === 'director' ? 'selected' : ''; ?>>Director</option>
                                <option value="guard" <?php echo $selectedRole === 'guard' ? 'selected' : ''; ?>>Guard</option>
                                <option value="others" <?php echo $selectedRole === 'others' ? 'selected' : ''; ?>>Others</option>
                                <option value="student" <?php echo $selectedRole === 'student' ? 'selected' : ''; ?>>Student</option>
                                <option value="staff" <?php echo $selectedRole === 'staff' ? 'selected' : ''; ?>>Staff</option>
                                <option value="faculty" <?php echo $selectedRole === 'faculty' ? 'selected' : ''; ?>>Faculty</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <div class="password-field">
                                <input id="password" type="password" name="password" class="form-control" placeholder="Password" required>
                                <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" aria-pressed="false">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="remember_me" name="remember_me" <?php echo $rememberMe ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="remember_me">Remember me</label>
                            </div>
                            <a href="forgot-password.php" class="minor-link">Forgot Password?</a>
                        </div>

                        <button type="submit" class="btn login-btn w-100">Log in</button>
                    </form>

                    <p class="mt-3 mb-0">Don't have an account? <a href="register.php?next=<?php echo urlencode($next); ?>" class="minor-link">Register</a></p>
                </div>
            </div>
        </div>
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
    <script src="password-toggle.js"></script>
    <?php require_once __DIR__ . '/chatbot-widget.php'; ?>
</body>
</html>

