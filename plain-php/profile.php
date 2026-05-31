<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';


require_login();

$isAdminHome = is_logged_in() && in_array((string) current_user_role(), ['admin', 'admin_state_manager'], true);
$isGuardHome = is_logged_in() && (string) current_user_role() === 'guard';
$isAccountant = is_logged_in() && (string) current_user_role() === 'accountant';
$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');

 $userId = current_user_id();

// fetch current user early so POST handling can use existing values
$userStmt = $pdo->prepare('SELECT id, name, email, role, phone, created_at, avatar_path, pending_email FROM users WHERE id = :id LIMIT 1');
$userStmt->execute([':id' => $userId]);
$user = $userStmt->fetch();

if (!$user) {
    http_response_code(404);
    echo 'User not found.';
    exit;
}

// handle profile update
$successMsg = '';
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nameInput = trim((string) ($_POST['name'] ?? ''));
    $emailInput = trim((string) ($_POST['email'] ?? ''));
    $phoneInput = trim((string) ($_POST['phone'] ?? ''));

    // re-fetch current email to be safe
    $curStmt = $pdo->prepare('SELECT email FROM users WHERE id = :id LIMIT 1');
    $curStmt->execute([':id' => $userId]);
    $curRow = $curStmt->fetch();
    $currentEmail = (string) ($curRow['email'] ?? '');

    if ($nameInput === '') {
        $errors[] = 'Full name is required.';
    }

    if ($emailInput === '' || !filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email is required.';
    }

    // phone required and must be 8 digits starting with 17 or 77
    if ($phoneInput === '') {
        $errors[] = 'Phone number is required.';
    } elseif (!preg_match('/^(?:17|77)\d{6}$/', $phoneInput)) {
        $errors[] = 'Phone must be 8 digits and start with 17 or 77.';
    }

    // check email uniqueness (exclude current user) across email and pending_email
    if (empty($errors)) {
        $emailCheck = $pdo->prepare('SELECT id FROM users WHERE (email = :email OR pending_email = :email) AND id != :id LIMIT 1');
        $emailCheck->execute([':email' => $emailInput, ':id' => $userId]);
        if ($emailCheck->fetch()) {
            $errors[] = 'Email is already used by another account.';
        }
    }

    // handle avatar upload if provided
    $avatarPath = (string) ($user['avatar_path'] ?? '');
    if (isset($_FILES['avatar']) && is_array($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $f = $_FILES['avatar'];
        $maxBytes = 2 * 1024 * 1024; // 2MB
        if ($f['size'] > $maxBytes) {
            $errors[] = 'Avatar must be 2MB or smaller.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($f['tmp_name']);
            $ext = '';
            if ($mime === 'image/jpeg') { $ext = 'jpg'; }
            elseif ($mime === 'image/png') { $ext = 'png'; }
            elseif ($mime === 'image/webp') { $ext = 'webp'; }
            else { $errors[] = 'Avatar must be a JPG, PNG, or WEBP image.'; }

            if (empty($errors)) {
                $uploadsDir = __DIR__ . '/uploads/avatars';
                if (!is_dir($uploadsDir)) { @mkdir($uploadsDir, 0755, true); }
                $filename = $userId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                $destPath = $uploadsDir . '/' . $filename;
                if (!move_uploaded_file($f['tmp_name'], $destPath)) {
                    $errors[] = 'Failed to save uploaded avatar.';
                } else {
                    $avatarPath = 'uploads/avatars/' . $filename;
                }
            }
        }
    }

    if (empty($errors)) {
        if ($emailInput !== $currentEmail) {
            // create pending email token and send confirmation
            $token = bin2hex(random_bytes(16));
            $update = $pdo->prepare('UPDATE users SET name = :name, phone = :phone, avatar_path = :avatar, pending_email = :pending_email, pending_email_token = :token, pending_email_requested_at = NOW(), updated_at = NOW() WHERE id = :id');
            $update->execute([':name' => $nameInput, ':phone' => $phoneInput, ':avatar' => $avatarPath, ':pending_email' => $emailInput, ':token' => $token, ':id' => $userId]);

            // send confirmation email
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $base = rtrim(dirname($_SERVER['REQUEST_URI']), '/\\');
            $confirmUrl = $scheme . '://' . $host . $base . '/confirm-email.php?uid=' . urlencode((string)$userId) . '&token=' . urlencode($token);
            $subject = 'Confirm your new email for RIM Event Booking';
            $body = "Hello " . ($nameInput !== '' ? $nameInput : 'User') . ",\n\n";
            $body .= "We received a request to change the email address for your account. Please confirm this change by visiting the link below:\n\n";
            $body .= $confirmUrl . "\n\n";
            $body .= "If you did not request this change, please ignore this message.\n\nRegards,\nRIM Event Booking Team";
            @send_app_email($emailInput, $nameInput !== '' ? $nameInput : 'User', $subject, $body);

            // update session name
            if (function_exists('login_user')) {
                login_user($userId, $nameInput, current_user_role());
            } else {
                $_SESSION['user_name'] = $nameInput;
            }

            $successMsg = 'Profile updated. A confirmation email was sent to the new address.';

            // refresh $user values
            $user['name'] = $nameInput;
            $user['phone'] = $phoneInput;
            $user['avatar_path'] = $avatarPath;
            $user['pending_email'] = $emailInput;
        } else {
            // email unchanged — update directly
            $update = $pdo->prepare('UPDATE users SET name = :name, email = :email, phone = :phone, avatar_path = :avatar, updated_at = NOW() WHERE id = :id');
            $update->execute([':name' => $nameInput, ':email' => $emailInput, ':phone' => $phoneInput, ':avatar' => $avatarPath, ':id' => $userId]);

            if (function_exists('login_user')) {
                login_user($userId, $nameInput, current_user_role());
            } else {
                $_SESSION['user_name'] = $nameInput;
            }

            $successMsg = 'Profile updated.';
            $user['name'] = $nameInput;
            $user['email'] = $emailInput;
            $user['phone'] = $phoneInput;
            $user['avatar_path'] = $avatarPath;
        }
    }
}


// compute member since safely (avoid passing false to date())
$createdAtRaw = (string) ($user['created_at'] ?? '');
$createdAtTs = $createdAtRaw !== '' ? strtotime($createdAtRaw) : false;
$memberSince = $createdAtTs !== false ? date('M Y', $createdAtTs) : '-';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | RIM Event Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <?php if ($isAccountant): ?>
        <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <?php else: ?>
        <link rel="stylesheet" href="navbar.css">
    <?php endif; ?>
    <style>
        body { background: #f3f4f6; font-family: "Times New Roman", Times, serif; }
        .profile-shell { padding: 6rem 0 3rem; }
        .profile-card { width: 100%; max-width: 100%; background: #fff; border-radius: 12px; box-shadow: 0 10px 30px rgba(15,23,42,0.08); overflow: hidden; border: 1px solid #e5e7eb; }
        .profile-card-top { background: linear-gradient(180deg,#f7f9fb,#fff); padding: 2.25rem 1.5rem 1rem; }
        .avatar-wrap { width: 120px; height: 120px; margin-top: -70px; }
        .avatar { width: 120px; height: 120px; object-fit: cover; border-radius: 999px; border: 6px solid #fff; box-shadow: 0 6px 18px rgba(15,23,42,0.12); }
        .avatar-initials { width: 120px; height: 120px; display:flex; align-items:center; justify-content:center; border-radius: 999px; background:#e9eef6; color:#244; font-size:42px; font-weight:700; border:6px solid #fff; box-shadow: 0 6px 18px rgba(15,23,42,0.08); }
        .profile-name { font-size: 1.25rem; font-weight:700; }
        .profile-username { font-size: 0.9rem; }
        .profile-card-body { padding: 1.25rem 1.5rem 1.5rem; }
        .info-label { color: #6b7280; font-size: 0.78rem; margin-bottom: 0.25rem; }
        .info-value { font-size: 0.95rem; margin-bottom: 0.5rem; }
        @media (max-width:576px) { .avatar-wrap { width:100px; height:100px; margin-top:-56px } .avatar, .avatar-initials { width:100px;height:100px } }
    </style>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php $activePage = 'profile'; ?>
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
    <main class="profile-shell">
        <div class="container">
            <div class="profile-card">
                <div class="profile-card-top text-center position-relative">
                    <div class="avatar-wrap mx-auto">
                            <?php
                            // try to use a user-uploaded avatar path if available, otherwise show initials
                            $avatarUrl = '';
                            if (!empty($user['avatar_path'])) {
                                $avatarUrl = $user['avatar_path'];
                                if (strpos($avatarUrl, '/') !== 0) {
                                    $avatarUrl = $avatarUrl;
                                }
                            }
                        ?>
                        <?php if ($avatarUrl !== ''): ?>
                            <img src="<?php echo htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Avatar" class="avatar" id="avatarPreview">
                        <?php else: ?>
                            <div class="avatar avatar-initials" id="avatarPreviewInitials"><?php echo htmlspecialchars(strtoupper(substr((string) $user['name'],0,1)), ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="mt-3">
                        <h2 class="profile-name mb-0"><?php echo htmlspecialchars((string) $user['name'], ENT_QUOTES, 'UTF-8'); ?></h2>
                        <div class="mt-2">
                            <span class="badge bg-success">Online</span>
                        </div>
                    </div>
                </div>

                <div class="profile-card-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <div class="info-label">Email</div>
                            <div class="info-value"><?php echo htmlspecialchars((string) $user['email'], ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="info-label">Role</div>
                            <div class="info-value"><?php echo htmlspecialchars(current_user_display_role(), ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                            <div class="col-12 col-md-6">
                                <div class="info-label">Phone</div>
                                <div class="info-value"><?php echo htmlspecialchars((string) ($user['phone'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                            <div class="col-12 col-md-6">
                                <div class="info-label">Email</div>
                                <div class="info-value"><?php echo htmlspecialchars((string) ($user['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                        <div class="col-12 col-md-6">
                            <div class="info-label">Member Since</div>
                            <div class="info-value"><?php echo htmlspecialchars($memberSince, ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                    </div>

                    <hr>

                    <?php if (!empty($successMsg)): ?>
                        <div class="alert alert-success"><?php echo htmlspecialchars($successMsg, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <?php foreach ($errors as $e): ?>
                                <div><?php echo htmlspecialchars($e, ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="profile.php" class="row g-2" enctype="multipart/form-data" id="profileForm">
                        <div class="col-12">
                            <label class="form-label">Full name</label>
                            <input type="text" name="name" id="name" class="form-control" value="<?php echo htmlspecialchars((string) ($user['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" id="email" class="form-control" value="<?php echo htmlspecialchars((string) ($user['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" required>
                            <?php if (!empty($user['pending_email'])): ?>
                                <div class="form-text">Pending confirmation: <?php echo htmlspecialchars((string)$user['pending_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" id="phone" class="form-control" value="<?php echo htmlspecialchars((string) ($user['phone'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="17xxxxxx" required pattern="^(?:17|77)\d{6}$" maxlength="8">
                        </div>

                        <div class="col-12 col-md-8">
                            <label class="form-label">Avatar (JPG/PNG/WEBP, ≤2MB)</label>
                            <input type="file" name="avatar" id="avatar" accept="image/jpeg,image/png,image/webp" class="form-control">
                        </div>

                        <div class="col-12 col-md-4 d-grid">
                            <button class="btn btn-success btn-sm" type="submit">Save</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </main>
</body>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<script>
// inline client-side validation and avatar preview
(function(){
    const form = document.getElementById('profileForm');
    if (!form) return;
    const email = document.getElementById('email');
    const phone = document.getElementById('phone');
    const name = document.getElementById('name');
    const avatar = document.getElementById('avatar');
    const avatarPreview = document.getElementById('avatarPreview');
    const avatarInitials = document.getElementById('avatarPreviewInitials');

    function setValidity(el, ok) {
        if (!el) return;
        el.classList.remove('is-valid','is-invalid');
        el.classList.add(ok ? 'is-valid' : 'is-invalid');
    }

    if (email) {
        email.addEventListener('input', function(){
            setValidity(email, email.checkValidity());
        });
    }
    if (phone) {
        phone.addEventListener('input', function(){
            setValidity(phone, phone.checkValidity());
        });
    }
    if (name) {
        name.addEventListener('input', function(){
            setValidity(name, name.value.trim().length > 1);
        });
    }

    if (avatar) {
        avatar.addEventListener('change', function(e){
            const f = avatar.files && avatar.files[0];
            if (!f) return;
            const reader = new FileReader();
            reader.onload = function(ev){
                if (avatarPreview) {
                    avatarPreview.src = ev.target.result;
                    avatarPreview.style.display = '';
                    if (avatarInitials) avatarInitials.style.display = 'none';
                }
            };
            reader.readAsDataURL(f);
        });
    }
})();
</script>
</html>
