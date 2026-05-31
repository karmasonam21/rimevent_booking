<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/csrf.php';

require_login();

if ((string) current_user_role() !== 'admin') {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$activeAdminTab = 'users';
$q = trim((string) ($_GET['q'] ?? ''));

$statusMessage = $_SESSION['admin_users_flash_message'] ?? null;
$statusKind = 'ok';
$updatedUserId = filter_input(INPUT_GET, 'updated_user', FILTER_VALIDATE_INT) ?: null;
unset($_SESSION['admin_users_flash_message']);

$roleOptions = [
    'student' => 'Student',
    'staff' => 'Staff',
    'faculty' => 'Faculty',
    'director' => 'Director',
    'admin' => 'admin',
    'guard' => 'guard',
    'accountant' => 'accountant',
    'others' => 'others',
];

$roleBadgeLabels = [
    'admin' => 'Admin',
    'admin_state_manager' => 'Admin (State Manager)',
    'dashboard' => 'Dashboard',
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

function role_select_value(string $role): string
{
    $role = strtolower(trim($role));

    if ($role === 'admin_state_manager') {
        return 'admin';
    }

    if ($role === 'student_staff_faculty' || $role === 'user') {
        return 'student';
    }

    return $role;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $targetUserId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    $currentUserId = current_user_id();
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');

    if (!validate_csrf_token($csrfToken)) {
        $statusMessage = 'Security check failed. Please try again.';
        $statusKind = 'error';
    } elseif (!$targetUserId || $targetUserId <= 0) {
        $statusMessage = 'Invalid user selected.';
        $statusKind = 'error';
    } elseif ($action === 'update_role') {
        $roleChoice = strtolower(trim((string) ($_POST['role_choice'] ?? '')));
        $selfDemotionConfirmed = (string) ($_POST['confirm_self_admin_change'] ?? '') === '1';

        if (!array_key_exists($roleChoice, $roleOptions)) {
            $statusMessage = 'Invalid role selected.';
            $statusKind = 'error';
        } elseif ($currentUserId !== null && $targetUserId === $currentUserId && $roleChoice !== 'admin' && !$selfDemotionConfirmed) {
            $statusMessage = 'Please confirm before removing your own Admin role.';
            $statusKind = 'error';
        } else {
            $targetStmt = $pdo->prepare('SELECT name, role FROM users WHERE id = :id AND is_deleted = 0 LIMIT 1');
            $targetStmt->execute([':id' => $targetUserId]);
            $targetUser = $targetStmt->fetch();

            if (!$targetUser) {
                $statusMessage = 'User not found.';
                $statusKind = 'error';
            } else {
                $updateStmt = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
                $updateStmt->execute([
                    ':role' => $roleChoice,
                    ':id' => $targetUserId,
                ]);

                if ($currentUserId !== null && $targetUserId === $currentUserId) {
                    login_user($currentUserId, current_user_name(), $roleChoice);
                    $statusMessage = 'Your role was updated successfully. You will not be able to access this feature again unless another Admin restores your Admin role.';
                    $updatedUserId = $targetUserId;
                } else {
                    $_SESSION['admin_users_flash_message'] = 'Role updated successfully for ' . (string) ($targetUser['name'] ?? 'the selected user') . '.';
                    header('Location: admin-users.php?updated_user=' . $targetUserId);
                    exit;
                }
            }
        }
    } elseif ($action === 'delete_user') {
        $pdo->beginTransaction();
        try {
            $deleteUserStmt = $pdo->prepare('UPDATE users SET is_deleted = 1, deleted_at = NOW() WHERE id = :id');
            $deleteUserStmt->execute([':id' => $targetUserId]);

            $pdo->commit();
            $statusMessage = 'User deactivated successfully.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $statusMessage = 'Could not deactivate user.';
            $statusKind = 'error';
        }
    }
}

$sql = "
    SELECT u.id,
           u.name,
           u.email,
           u.role,
           u.account_status,
           u.created_at,
           u.is_deleted
    FROM users u
";
$params = [];
$whereParts = ['u.is_deleted = 0'];

if ($q !== '') {
    $whereParts[] = '(u.name LIKE :q OR u.email LIKE :q OR u.role LIKE :q OR u.account_status LIKE :q)';
    $params[':q'] = '%' . $q . '%';
}

if ($whereParts) {
    $sql .= ' WHERE ' . implode(' AND ', $whereParts);
}

$sql .= " ORDER BY u.id ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();
// Dashboard counts for admin welcome/metrics
$totalUsersCountStmt = $pdo->query("SELECT COUNT(*) FROM users WHERE is_deleted = 0");
$totalUsersCount = (int) ($totalUsersCountStmt->fetchColumn() ?? 0);
$flaggedCountStmt = $pdo->query(
    "SELECT COUNT(*) FROM users WHERE is_deleted = 1"
);
$flaggedCount = (int) ($flaggedCountStmt->fetchColumn() ?? 0);
$pendingUsersCountStmt = $pdo->query("SELECT COUNT(*) FROM users WHERE is_deleted = 0 AND account_status = 'pending'");
$pendingUsersCount = (int) ($pendingUsersCountStmt->fetchColumn() ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Users | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="navbar.css">
    <style>
        :root { --rim-green: #58b947; }
        :root { --dash-panel: #0f1724; --dash-panel-2: #0b1220; --dash-muted: #94a3b8; --dash-accent: #f59e0b; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: "Times New Roman", Times, serif; background: #ffffff; color: #111827; }
        .page-wrap { padding: 7rem 1.5rem 2rem; min-height: 100vh; }
        .container { max-width: 1200px; }
        /* Admin dashboard themed panels (dark cards on white page background) */
        .admin-dashboard-theme .welcome-heading { color: #0b1220; }
        .admin-dashboard-theme .welcome-subtext { color: #475569; }
        .admin-dashboard-theme .stats-grid { gap:1rem; }
        .admin-dashboard-theme .stat-card { background: #ffffff; color: #111827; border: 1px solid #e5e7eb; box-shadow: 0 6px 18px rgba(15,23,42,0.08); }
        .admin-dashboard-theme .stat-icon { background: #f0fdf4; color: #0f172a; }
        .admin-dashboard-theme .stat-value { color: #111827; }
        .admin-dashboard-theme .stat-label { color: #6b7280; }
        .admin-dashboard-theme .panel { background: #ffffff; color: #111827; border: 1px solid #e5e7eb; box-shadow: 0 6px 18px rgba(15,23,42,0.08); }
        .admin-dashboard-theme .users-head h2 { color: #0f172a; }
        .admin-dashboard-theme .users-total { color: #6b7280; }
        .admin-dashboard-theme .status-msg.status-ok { background:#ecfdf5; border:1px solid #bbf7d0; color:#065f46; }
        .admin-dashboard-theme .status-msg.status-error { background:#fff1f2; border:1px solid #fecaca; color:#7f1d1d; }
        .admin-dashboard-theme .user-table thead th { background: transparent; color:#64748b; border-bottom:1px solid #e5e7eb; }
        .admin-dashboard-theme .user-table td { color:#111827; border-bottom:1px solid #eef2f6; }
        .admin-dashboard-theme .user-table tbody tr:hover td { background: #f9fafb; }
        .admin-dashboard-theme .role-chip.user { background: #eefdf4; color:#065f46; border:1px solid #d1f7df; }
        .admin-dashboard-theme .role-chip.admin { background: #fff1f2; color:#9f1239; border:1px solid #ffd6e0; }
        .admin-dashboard-theme .btn-update { background: var(--rim-green); }
        .admin-dashboard-theme .btn-delete { color:#ef4444; }
        .welcome-section { margin-bottom: 1.75rem; }
        .welcome-heading { font-size: 1.8rem; font-weight: 400; color: #111827; margin-bottom: 0.35rem; }
        .welcome-subtext { font-size: 0.95rem; color: #6b7280; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.75rem; }
        .stat-card { background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 1.1rem; text-align: center; box-shadow: 0 1px 3px rgba(0,0,0,0.06); }
        .stat-icon { width: 46px; height: 46px; border-radius: 10px; display: inline-grid; place-items: center; margin: 0 auto 0.6rem; color: var(--rim-green); background: #f0fdf4; }
        .stat-value { font-size: 1.6rem; font-weight: 600; color: #111827; }
        .stat-label { font-size: 0.75rem; color: #6b7280; text-transform: uppercase; letter-spacing: 0.06em; }
        .panel { background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 1rem; box-shadow: 0 1px 3px rgba(0,0,0,0.06); }
        .users-head { display:flex; justify-content:space-between; align-items:center; gap:1rem; margin-bottom:0.75rem; flex-wrap:wrap; }
        .users-head h2 { font-size:1.25rem; margin:0; }
        .users-total { color:#6b7280; }
        .status-msg { border-radius:8px; padding:0.75rem; margin-bottom:0.9rem; }
        .status-ok { background:#ecfdf5; border:1px solid #bbf7d0; color:#065f46; }
        .status-error { background:#fff1f2; border:1px solid #fecaca; color:#7f1d1d; }
        .user-table { width:100%; border-collapse: collapse; }
        .user-table thead th { background:#f9fafb; color:#374151; font-weight:700; padding:0.8rem; text-transform:uppercase; font-size:0.75rem; border-bottom:1px solid #e6e9ef; }
        .user-table td { padding:0.75rem; border-bottom:1px solid #eef2f6; color:#374151; vertical-align:middle; }
        .user-table tbody tr:hover td { background:#fbfbfb; }
        .role-chip { display:inline-block; border-radius:999px; padding:0.18rem 0.6rem; font-size:0.78rem; font-weight:700; }
        .role-chip.user { background:#eefdf4; color:#065f46; border:1px solid #d1f7df; }
        .role-chip.admin { background:#fff1f2; color:#9f1239; border:1px solid #ffd6e0; }
        .action-wrap { display:flex; gap:0.5rem; align-items:center; }
        .role-select { min-width:120px; }
        .btn-update { background:var(--rim-green); color:#fff; border:0; padding:0.4rem 0.75rem; border-radius:8px; font-weight:700; }
        .btn-update:hover { background:#3f9633; }
        .btn-delete { background:transparent; color:#ef4444; border:1px solid transparent; padding:0.35rem 0.7rem; border-radius:8px; }
        .btn-delete:hover { background:#fff0f2; }
        .account-note { color:#6b7280; }
        .user-flag { font-size: 0.72rem; font-weight: 700; padding: 0.12rem 0.5rem; border-radius: 999px; display: inline-flex; }
        .user-flag.ok { background: rgba(34,197,94,0.12); color: #86efac; border: 1px solid rgba(34,197,94,0.3); }
        .user-flag.flagged { background: rgba(239,68,68,0.16); color: #fecaca; border: 1px solid rgba(239,68,68,0.4); }
        .user-table-shell { width: 100%; overflow-x: auto; }
        .user-table-lite { width: 100%; border-collapse: collapse; min-width: 720px; }
        .user-table-lite th { text-transform: uppercase; font-size: 0.72rem; letter-spacing: 0.08em; color: #64748b; padding: 0.75rem; text-align: left; border-bottom: 1px solid #e5e7eb; }
        .user-table-lite td { padding: 0.75rem; color: #111827; border-bottom: 1px solid #eef2f6; vertical-align: middle; }
        .user-table-lite tbody tr:hover td { background: #f9fafb; }
        .role-management-table { min-width: 840px; }
        .role-management-table .user-id { font-weight: 700; color: #475569; }
        .role-form { display: flex; align-items: center; gap: 0.55rem; flex-wrap: wrap; white-space: nowrap; }
        .role-form .form-select { min-width: 150px; max-width: 220px; border-radius: 8px; border-color: #dbe3ee; box-shadow: none; }
        .role-form .form-select:focus { border-color: var(--rim-green); box-shadow: 0 0 0 0.18rem rgba(88, 185, 71, 0.18); }
        .role-chip { background: #eef2ff; color: #3730a3; border: 1px solid #c7d2fe; }
        .role-chip.admin { background: #fff1f2; color:#9f1239; border:1px solid #ffd6e0; }
        .role-chip.guard { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
        .role-chip.accountant { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
        .role-chip.director { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
        .role-chip.others { background: #f8fafc; color: #475569; border: 1px solid #e2e8f0; }
        .status-chip { display:inline-flex; align-items:center; border-radius:999px; padding:0.18rem 0.62rem; font-size:0.78rem; font-weight:700; white-space:nowrap; }
        .status-chip.pending { background:#fffbeb; color:#92400e; border:1px solid #fde68a; }
        .status-chip.approved { background:#ecfdf5; color:#065f46; border:1px solid #bbf7d0; }
        .status-chip.rejected { background:#fff1f2; color:#9f1239; border:1px solid #fecdd3; }
        .role-update-btn { min-height: 38px; border: 0; border-radius: 8px; padding: 0.45rem 0.8rem; background: var(--rim-green); color: #fff; font-weight: 700; display: inline-flex; align-items: center; gap: 0.35rem; }
        .role-update-btn:hover { background: #3f9633; color: #fff; }
        .self-note { display: block; flex-basis: 100%; margin-top: 0.1rem; color: #b45309; font-size: 0.78rem; white-space: normal; }
        .user-table-lite tbody tr.updated-row td { background: #d1fae5 !important; transition: background-color 0.3s ease; }
        .toast-note { position: fixed; right: 1rem; bottom: 1rem; z-index: 1055; max-width: min(420px, calc(100vw - 2rem)); border: 1px solid #bbf7d0; background: #ecfdf5; color: #065f46; border-radius: 10px; padding: 0.9rem 1rem; box-shadow: 0 16px 40px rgba(15, 23, 42, 0.18); }
        .toast-note.error { border-color: #fecaca; background: #fff1f2; color: #7f1d1d; }
        @media (max-width:768px) { .stats-grid { grid-template-columns: repeat(2,1fr); } }
    </style>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php"><span class="rim-logo-mark"></span><span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span></a>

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
                <?php $activePage = 'users'; require __DIR__ . '/admin-navbar-links.php'; ?>
            </div>
        </div>
    </nav>

    <main class="page-wrap admin-dashboard-theme">
        <div class="container">
            <!-- Welcome and stats -->
            <div class="welcome-section">
                <h1 class="welcome-heading">Welcome, <?php echo htmlspecialchars(current_user_display_name(), ENT_QUOTES, 'UTF-8'); ?> 👋</h1>
                <p class="welcome-subtext">Manage users, halls and system reports from this admin console.</p>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon"><i class="bi bi-people-fill"></i></div>
                    <div class="stat-value"><?php echo number_format($totalUsersCount); ?></div>
                    <div class="stat-label">Total Users</div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="bi bi-exclamation-triangle"></i></div>
                    <div class="stat-value"><?php echo number_format($flaggedCount); ?></div>
                    <div class="stat-label">Flagged Users</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="bi bi-hourglass-split"></i></div>
                    <div class="stat-value"><?php echo number_format($pendingUsersCount); ?></div>
                    <div class="stat-label">Pending Approval</div>
                </div>
            </div>
            <section class="panel">
                <div class="users-head">
                    <h2>User Role Management</h2>
                    <div class="users-total">Showing <?php echo number_format(count($users)); ?> user(s)</div>
                </div>
                <div class="mb-3">
                    <a class="role-update-btn text-decoration-none" href="admin-user-approvals.php">
                        <i class="bi bi-person-check"></i>
                        User Approval Management
                    </a>
                </div>
                <?php if ($statusMessage !== null): ?>
                    <div class="status-msg <?php echo $statusKind === 'ok' ? 'status-ok' : 'status-error'; ?>" role="alert">
                        <?php echo htmlspecialchars($statusMessage, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>
                <div class="user-table-shell">
                    <table class="user-table-lite role-management-table">
                        <thead>
                            <tr>
                                <th>User ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Current Role</th>
                                <th>Account Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr>
                                    <td colspan="6" class="text-center" style="color:#9fb0c7; padding: 1.25rem;">No users found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($users as $user): ?>
                                    <?php
                                    $rowUserId = (int) ($user['id'] ?? 0);
                                    $roleKey = (string) ($user['role'] ?? '');
                                    $selectRole = role_select_value($roleKey);
                                    $roleLabel = $roleBadgeLabels[$roleKey] ?? ucfirst($roleKey);
                                    $roleChipClass = preg_replace('/[^a-z0-9_-]/', '', strtolower($selectRole));
                                    $accountStatus = normalize_account_status((string) ($user['account_status'] ?? 'approved'));
                                    $isCurrentAdmin = current_user_id() !== null && $rowUserId === current_user_id();
                                    $isUpdatedRow = $updatedUserId !== null && $rowUserId === (int) $updatedUserId;
                                    ?>
                                    <tr id="user-<?php echo $rowUserId; ?>" class="<?php echo $isUpdatedRow ? 'updated-row' : ''; ?>">
                                        <td class="user-id">#<?php echo $rowUserId; ?></td>
                                        <td><?php echo htmlspecialchars((string) $user['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) $user['email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td>
                                            <span class="role-chip <?php echo htmlspecialchars($roleChipClass, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-chip <?php echo htmlspecialchars($accountStatus, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo htmlspecialchars(account_status_label($accountStatus), ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <form method="post" class="role-form" data-current-role="<?php echo htmlspecialchars($selectRole, ENT_QUOTES, 'UTF-8'); ?>" data-user-name="<?php echo htmlspecialchars((string) $user['name'], ENT_QUOTES, 'UTF-8'); ?>" data-is-self="<?php echo $isCurrentAdmin ? '1' : '0'; ?>">
                                                <?php echo csrf_input_field(); ?>
                                                <input type="hidden" name="action" value="update_role">
                                                <input type="hidden" name="user_id" value="<?php echo $rowUserId; ?>">
                                                <input type="hidden" name="confirm_self_admin_change" value="0">
                                                <select name="role_choice" class="form-select role-select" aria-label="Change role for <?php echo htmlspecialchars((string) $user['name'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <?php foreach ($roleOptions as $roleValue => $roleName): ?>
                                                        <option value="<?php echo htmlspecialchars($roleValue, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $selectRole === $roleValue ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($roleName, ENT_QUOTES, 'UTF-8'); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="submit" class="role-update-btn">
                                                    <i class="bi bi-check2-circle"></i>
                                                    Update
                                                </button>
                                                <?php if ($isCurrentAdmin): ?>
                                                    <span class="self-note">This is your account. Changing away from Admin requires extra confirmation.</span>
                                                <?php endif; ?>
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
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.role-form').forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    var select = form.querySelector('select[name="role_choice"]');
                    var selfInput = form.querySelector('input[name="confirm_self_admin_change"]');
                    var userName = form.getAttribute('data-user-name') || 'this user';
                    var currentRole = form.getAttribute('data-current-role') || '';
                    var newRole = select ? select.value : '';
                    var isSelf = form.getAttribute('data-is-self') === '1';

                    if (!select || newRole === currentRole) {
                        event.preventDefault();
                        window.alert('Please choose a different role before updating.');
                        return;
                    }

                    var roleLabel = select.options[select.selectedIndex].text;
                    var message = 'Change ' + userName + "'s role to " + roleLabel + '?';

                    if (!window.confirm(message)) {
                        event.preventDefault();
                        return;
                    }

                    if (isSelf && newRole !== 'admin') {
                        var selfMessage = 'You are removing your own Admin role. You may lose access to this page after this change. Type REMOVE ADMIN to confirm.';
                        var typed = window.prompt(selfMessage);
                        if (typed !== 'REMOVE ADMIN') {
                            event.preventDefault();
                            window.alert('Your Admin role was not changed.');
                            return;
                        }
                        if (selfInput) {
                            selfInput.value = '1';
                        }
                    }
                });
            });

            var updatedRow = document.querySelector('.updated-row');
            if (updatedRow) {
                updatedRow.scrollIntoView({behavior: 'smooth', block: 'center'});
            }
        });
    </script>
</body>
</html>
