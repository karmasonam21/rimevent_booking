<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/csrf.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/notifications.php';

require_login();

if ((string) current_user_role() !== 'admin') {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$activePage = 'user-approvals';
$statusMessage = $_SESSION['admin_user_approvals_flash_message'] ?? null;
$statusKind = 'ok';
unset($_SESSION['admin_user_approvals_flash_message']);

$roleBadgeLabels = [
    'admin' => 'Admin',
    'admin_state_manager' => 'Admin',
    'student_staff_faculty' => 'Students/Faculty/Staff',
    'student' => 'Student',
    'staff' => 'Staff',
    'faculty' => 'Faculty',
    'guard' => 'Guard',
    'director' => 'Director',
    'accountant' => 'Accountant',
    'others' => 'Others',
    'user' => 'User',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $targetUserId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    $newStatus = $action === 'approve_user' ? ACCOUNT_STATUS_APPROVED : ($action === 'reject_user' ? ACCOUNT_STATUS_REJECTED : '');

    if (!validate_csrf_token($csrfToken)) {
        $statusMessage = 'Security check failed. Please try again.';
        $statusKind = 'error';
    } elseif (!$targetUserId || $targetUserId <= 0) {
        $statusMessage = 'Invalid user selected.';
        $statusKind = 'error';
    } elseif ($newStatus === '') {
        $statusMessage = 'Invalid approval action.';
        $statusKind = 'error';
    } else {
        $targetStmt = $pdo->prepare(
            "SELECT id, name, email, account_status
             FROM users
             WHERE id = :id
               AND is_deleted = 0
             LIMIT 1"
        );
        $targetStmt->execute([':id' => $targetUserId]);
        $targetUser = $targetStmt->fetch();

        if (!$targetUser) {
            $statusMessage = 'User not found.';
            $statusKind = 'error';
        } elseif (normalize_account_status((string) ($targetUser['account_status'] ?? 'approved')) !== ACCOUNT_STATUS_PENDING) {
            $statusMessage = 'Only pending accounts can be approved or rejected from this page.';
            $statusKind = 'error';
        } else {
            $updateStmt = $pdo->prepare(
                'UPDATE users
                 SET account_status = :account_status,
                     account_status_updated_at = NOW(),
                     account_status_updated_by = :updated_by,
                     remember_selector = NULL,
                     remember_token_hash = NULL,
                     remember_token_expires_at = NULL
                 WHERE id = :id'
            );
            $updateStmt->execute([
                ':account_status' => $newStatus,
                ':updated_by' => current_user_id(),
                ':id' => $targetUserId,
            ]);

            $targetName = (string) ($targetUser['name'] ?? 'the selected user');
            $targetEmail = (string) ($targetUser['email'] ?? '');

            if ($newStatus === ACCOUNT_STATUS_APPROVED) {
                create_notification(
                    $pdo,
                    $targetUserId,
                    null,
                    'Account approved',
                    'Your account has been approved by the administrator. You can now log in and access the system.',
                    'login.php',
                    'approved'
                );

                if (!send_account_approved_email($targetEmail, $targetName)) {
                    error_log('Account approval email failed to send for user ID: ' . $targetUserId);
                }
            } else {
                create_notification(
                    $pdo,
                    $targetUserId,
                    null,
                    'Registration rejected',
                    'Your registration has been rejected. Please contact the administrator.',
                    'login.php',
                    'rejected'
                );

                if (!send_account_rejected_email($targetEmail, $targetName)) {
                    error_log('Account rejection email failed to send for user ID: ' . $targetUserId);
                }
            }

            $_SESSION['admin_user_approvals_flash_message'] = ($newStatus === ACCOUNT_STATUS_APPROVED ? 'Approved ' : 'Rejected ')
                . $targetName . '.';
            header('Location: admin-user-approvals.php');
            exit;
        }
    }
}

$pendingStmt = $pdo->query(
    "SELECT id, name, email, role, account_status, created_at
     FROM users
     WHERE is_deleted = 0
       AND account_status = 'pending'
     ORDER BY created_at ASC, id ASC"
);
$pendingUsers = $pendingStmt->fetchAll();

$allStatusCountsStmt = $pdo->query(
    "SELECT account_status, COUNT(*) AS total
     FROM users
     WHERE is_deleted = 0
     GROUP BY account_status"
);
$statusCounts = [
    ACCOUNT_STATUS_PENDING => 0,
    ACCOUNT_STATUS_APPROVED => 0,
    ACCOUNT_STATUS_REJECTED => 0,
];
foreach ($allStatusCountsStmt->fetchAll() as $row) {
    $statusCounts[normalize_account_status((string) ($row['account_status'] ?? 'approved'))] = (int) ($row['total'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Approval Management | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="navbar.css">
    <style>
        :root { --rim-green: #58b947; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: "Times New Roman", Times, serif; background: #ffffff; color: #111827; }
        .page-wrap { padding: 7rem 1.5rem 2rem; min-height: 100vh; }
        .container { max-width: 1200px; }
        .welcome-section { margin-bottom: 1.75rem; }
        .welcome-heading { font-size: 1.8rem; font-weight: 400; color: #111827; margin-bottom: 0.35rem; }
        .welcome-subtext { font-size: 0.95rem; color: #475569; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.75rem; }
        .stat-card { background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 1.1rem; text-align: center; box-shadow: 0 6px 18px rgba(15,23,42,0.08); }
        .stat-icon { width: 46px; height: 46px; border-radius: 10px; display: inline-grid; place-items: center; margin: 0 auto 0.6rem; color: #0f172a; background: #f0fdf4; }
        .stat-value { font-size: 1.6rem; font-weight: 600; color: #111827; }
        .stat-label { font-size: 0.75rem; color: #6b7280; text-transform: uppercase; letter-spacing: 0.06em; }
        .panel { background: #ffffff; color: #111827; border: 1px solid #e5e7eb; border-radius: 12px; padding: 1rem; box-shadow: 0 6px 18px rgba(15,23,42,0.08); }
        .users-head { display:flex; justify-content:space-between; align-items:center; gap:1rem; margin-bottom:0.75rem; flex-wrap:wrap; }
        .users-head h2 { font-size:1.25rem; margin:0; color:#0f172a; }
        .users-total { color:#6b7280; }
        .status-msg { border-radius:8px; padding:0.75rem; margin-bottom:0.9rem; }
        .status-ok { background:#ecfdf5; border:1px solid #bbf7d0; color:#065f46; }
        .status-error { background:#fff1f2; border:1px solid #fecaca; color:#7f1d1d; }
        .user-table-shell { width: 100%; overflow-x: auto; }
        .user-table-lite { width: 100%; border-collapse: collapse; min-width: 840px; }
        .user-table-lite th { text-transform: uppercase; font-size: 0.72rem; letter-spacing: 0.08em; color: #64748b; padding: 0.75rem; text-align: left; border-bottom: 1px solid #e5e7eb; }
        .user-table-lite td { padding: 0.75rem; color: #111827; border-bottom: 1px solid #eef2f6; vertical-align: middle; }
        .user-table-lite tbody tr:hover td { background: #f9fafb; }
        .role-chip, .status-chip { display:inline-flex; align-items:center; border-radius:999px; padding:0.18rem 0.62rem; font-size:0.78rem; font-weight:700; white-space:nowrap; }
        .role-chip { background:#eef2ff; color:#3730a3; border:1px solid #c7d2fe; }
        .status-chip.pending { background:#fffbeb; color:#92400e; border:1px solid #fde68a; }
        .approval-form { display:inline-flex; gap:0.45rem; margin-right:0.35rem; }
        .approval-btn { min-height: 36px; border: 0; border-radius: 8px; padding: 0.42rem 0.78rem; color: #fff; font-weight: 700; display: inline-flex; align-items: center; gap: 0.35rem; }
        .approval-btn.approve { background: var(--rim-green); }
        .approval-btn.approve:hover { background: #3f9633; }
        .approval-btn.reject { background: #dc2626; }
        .approval-btn.reject:hover { background: #b91c1c; }
        .back-link { color:#0f766e; font-weight:700; text-decoration:none; }
        .back-link:hover { text-decoration:underline; }
        @media (max-width:768px) { .stats-grid { grid-template-columns: repeat(2,1fr); } }
    </style>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php"><span class="rim-logo-mark"></span><span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span></a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNavbar">
                <?php require __DIR__ . '/admin-navbar-links.php'; ?>
            </div>
        </div>
    </nav>

    <main class="page-wrap">
        <div class="container">
            <div class="welcome-section">
                <h1 class="welcome-heading">User Approval Management</h1>
                <p class="welcome-subtext">Review newly registered accounts before they can access the system.</p>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon"><i class="bi bi-hourglass-split"></i></div>
                    <div class="stat-value"><?php echo number_format($statusCounts[ACCOUNT_STATUS_PENDING]); ?></div>
                    <div class="stat-label">Pending</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="bi bi-person-check"></i></div>
                    <div class="stat-value"><?php echo number_format($statusCounts[ACCOUNT_STATUS_APPROVED]); ?></div>
                    <div class="stat-label">Approved</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="bi bi-person-x"></i></div>
                    <div class="stat-value"><?php echo number_format($statusCounts[ACCOUNT_STATUS_REJECTED]); ?></div>
                    <div class="stat-label">Rejected</div>
                </div>
            </div>

            <section class="panel">
                <div class="users-head">
                    <h2>Pending Accounts</h2>
                    <div class="users-total">
                        <a class="back-link" href="admin-users.php">Back to User Management</a>
                    </div>
                </div>
                <?php if ($statusMessage !== null): ?>
                    <div class="status-msg <?php echo $statusKind === 'ok' ? 'status-ok' : 'status-error'; ?>" role="alert">
                        <?php echo htmlspecialchars($statusMessage, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>
                <div class="user-table-shell">
                    <table class="user-table-lite">
                        <thead>
                            <tr>
                                <th>User ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Registered</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($pendingUsers)): ?>
                                <tr>
                                    <td colspan="7" class="text-center" style="color:#64748b; padding: 1.25rem;">No pending accounts.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($pendingUsers as $user): ?>
                                    <?php
                                    $rowUserId = (int) ($user['id'] ?? 0);
                                    $roleKey = (string) ($user['role'] ?? '');
                                    $roleLabel = $roleBadgeLabels[$roleKey] ?? ucfirst($roleKey);
                                    ?>
                                    <tr>
                                        <td><strong>#<?php echo $rowUserId; ?></strong></td>
                                        <td><?php echo htmlspecialchars((string) $user['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) $user['email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><span class="role-chip"><?php echo htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8'); ?></span></td>
                                        <td><span class="status-chip pending">Pending Approval</span></td>
                                        <td><?php echo htmlspecialchars((string) ($user['created_at'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td>
                                            <form method="post" class="approval-form" data-action-label="approve" data-user-name="<?php echo htmlspecialchars((string) $user['name'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo csrf_input_field(); ?>
                                                <input type="hidden" name="action" value="approve_user">
                                                <input type="hidden" name="user_id" value="<?php echo $rowUserId; ?>">
                                                <button type="submit" class="approval-btn approve"><i class="bi bi-check2-circle"></i>Approve</button>
                                            </form>
                                            <form method="post" class="approval-form" data-action-label="reject" data-user-name="<?php echo htmlspecialchars((string) $user['name'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo csrf_input_field(); ?>
                                                <input type="hidden" name="action" value="reject_user">
                                                <input type="hidden" name="user_id" value="<?php echo $rowUserId; ?>">
                                                <button type="submit" class="approval-btn reject"><i class="bi bi-x-circle"></i>Reject</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
    <script>
        document.querySelectorAll('.approval-form').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (form.dataset.confirmed === '1') {
                    return;
                }

                var action = form.getAttribute('data-action-label') || 'update';
                var userName = form.getAttribute('data-user-name') || 'this user';
                var message = 'Are you sure you want to ' + action + ' ' + userName + '?';

                event.preventDefault();

                var confirmPromise = window.rimConfirm
                    ? window.rimConfirm(message)
                    : Promise.resolve(window.confirm(message));

                confirmPromise.then(function (confirmed) {
                    if (!confirmed) {
                        return;
                    }

                    form.dataset.confirmed = '1';
                    form.submit();
                });
            });
        });
    </script>
</body>
</html>
