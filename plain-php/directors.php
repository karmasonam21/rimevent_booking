<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/csrf.php';

require_login();

$currentRole = (string) current_user_role();
$canManageDirectors = $currentRole === 'admin';
$canViewDirectors = in_array($currentRole, ['admin', 'director'], true);

if (!$canViewDirectors) {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$activePage = 'directors';
$statusOptions = ['active' => 'Active', 'inactive' => 'Inactive'];
$statusMessage = $_SESSION['directors_flash_message'] ?? null;
$statusKind = $_SESSION['directors_flash_kind'] ?? 'ok';
unset($_SESSION['directors_flash_message'], $_SESSION['directors_flash_kind']);

function directors_h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function directors_flash(string $message, string $kind = 'ok'): void
{
    $_SESSION['directors_flash_message'] = $message;
    $_SESSION['directors_flash_kind'] = $kind;
}

function directors_upload_avatar(?int $directorId, array &$errors): ?string
{
    if (!isset($_FILES['avatar']) || !is_array($_FILES['avatar']) || ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $file = $_FILES['avatar'];
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $errors[] = 'Profile image upload failed.';
        return null;
    }

    if ((int) ($file['size'] ?? 0) > 2 * 1024 * 1024) {
        $errors[] = 'Profile image must be 2MB or smaller.';
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file((string) $file['tmp_name']);
    $extension = match ($mime) {
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        default => '',
    };

    if ($extension === '') {
        $errors[] = 'Profile image must be a JPG, PNG, or WEBP file.';
        return null;
    }

    $uploadsDir = __DIR__ . '/uploads/avatars';
    if (!is_dir($uploadsDir)) {
        @mkdir($uploadsDir, 0755, true);
    }

    $prefix = $directorId !== null && $directorId > 0 ? (string) $directorId : 'director';
    $filename = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
    $destination = $uploadsDir . '/' . $filename;

    if (!move_uploaded_file((string) $file['tmp_name'], $destination)) {
        $errors[] = 'Could not save the uploaded profile image.';
        return null;
    }

    return 'uploads/avatars/' . $filename;
}

function directors_validate_input(array $input, array $statusOptions, ?int $currentId = null, ?PDO $pdo = null): array
{
    $data = [
        'name' => trim((string) ($input['name'] ?? '')),
        'position' => trim((string) ($input['position'] ?? '')),
        'email' => trim((string) ($input['email'] ?? '')),
        'phone' => trim((string) ($input['phone'] ?? '')),
        'bio' => trim((string) ($input['bio'] ?? '')),
        'status' => strtolower(trim((string) ($input['status'] ?? 'active'))),
    ];
    $errors = [];

    if ($data['name'] === '') {
        $errors[] = 'Full name is required.';
    }

    if ($data['position'] === '') {
        $errors[] = 'Position or role is required.';
    }

    if ($data['email'] === '' || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email is required.';
    }

    if ($data['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{6,32}$/', $data['phone'])) {
        $errors[] = 'Phone number can only contain digits, spaces, +, -, and parentheses.';
    }

    if (!array_key_exists($data['status'], $statusOptions)) {
        $errors[] = 'Invalid status selected.';
    }

    if ($pdo instanceof PDO && $data['email'] !== '') {
        $emailSql = 'SELECT id FROM users WHERE email = :email AND is_deleted = 0';
        $params = [':email' => $data['email']];
        if ($currentId !== null) {
            $emailSql .= ' AND id <> :id';
            $params[':id'] = $currentId;
        }
        $emailSql .= ' LIMIT 1';
        $stmt = $pdo->prepare($emailSql);
        $stmt->execute($params);
        if ($stmt->fetch()) {
            $errors[] = 'Email is already used by another account.';
        }
    }

    return [$data, $errors];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canManageDirectors) {
        http_response_code(403);
        echo 'Access denied.';
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');

    if (!validate_csrf_token($csrfToken)) {
        directors_flash('Security check failed. Please try again.', 'error');
        header('Location: directors.php');
        exit;
    }

    if ($action === 'create_director') {
        [$data, $errors] = directors_validate_input($_POST, $statusOptions, null, $pdo);
        $avatarPath = directors_upload_avatar(null, $errors);

        if (empty($errors)) {
            $temporaryPassword = bin2hex(random_bytes(8));
            $stmt = $pdo->prepare(
                "INSERT INTO users (name, role, director_position, director_bio, director_status, email, phone, avatar_path, password, created_at, updated_at)
                 VALUES (:name, 'director', :position, :bio, :status, :email, :phone, :avatar, :password, NOW(), NOW())"
            );
            $stmt->execute([
                ':name' => $data['name'],
                ':position' => $data['position'],
                ':bio' => $data['bio'],
                ':status' => $data['status'],
                ':email' => $data['email'],
                ':phone' => $data['phone'],
                ':avatar' => $avatarPath,
                ':password' => password_hash($temporaryPassword, PASSWORD_BCRYPT),
            ]);

            directors_flash('Director added successfully. They can use Forgot Password to set their login password.');
        } else {
            directors_flash(implode(' ', $errors), 'error');
        }

        header('Location: directors.php');
        exit;
    }

    if ($action === 'update_director') {
        $directorId = filter_input(INPUT_POST, 'director_id', FILTER_VALIDATE_INT);
        if (!$directorId) {
            directors_flash('Invalid director selected.', 'error');
            header('Location: directors.php');
            exit;
        }

        [$data, $errors] = directors_validate_input($_POST, $statusOptions, $directorId, $pdo);
        $avatarPath = directors_upload_avatar($directorId, $errors);

        if (empty($errors)) {
            $params = [
                ':id' => $directorId,
                ':name' => $data['name'],
                ':position' => $data['position'],
                ':bio' => $data['bio'],
                ':status' => $data['status'],
                ':email' => $data['email'],
                ':phone' => $data['phone'],
            ];
            $avatarSql = '';
            if ($avatarPath !== null) {
                $avatarSql = ', avatar_path = :avatar';
                $params[':avatar'] = $avatarPath;
            }

            $stmt = $pdo->prepare(
                "UPDATE users
                 SET name = :name,
                     director_position = :position,
                     director_bio = :bio,
                     director_status = :status,
                     email = :email,
                     phone = :phone,
                     role = 'director',
                     updated_at = NOW()
                     {$avatarSql}
                 WHERE id = :id AND role = 'director' AND is_deleted = 0"
            );
            $stmt->execute($params);
            directors_flash('Director updated successfully.');
        } else {
            directors_flash(implode(' ', $errors), 'error');
        }

        header('Location: directors.php');
        exit;
    }

    if ($action === 'delete_director') {
        $directorId = filter_input(INPUT_POST, 'director_id', FILTER_VALIDATE_INT);
        if (!$directorId) {
            directors_flash('Invalid director selected.', 'error');
        } else {
            $stmt = $pdo->prepare("UPDATE users SET is_deleted = 1, deleted_at = NOW(), updated_at = NOW() WHERE id = :id AND role = 'director'");
            $stmt->execute([':id' => $directorId]);
            directors_flash('Director deleted successfully.');
        }

        header('Location: directors.php');
        exit;
    }
}

$q = trim((string) ($_GET['q'] ?? ''));
$statusFilter = strtolower(trim((string) ($_GET['status'] ?? 'all')));
if ($statusFilter !== 'all' && !array_key_exists($statusFilter, $statusOptions)) {
    $statusFilter = 'all';
}

$where = ["role = 'director'", 'is_deleted = 0'];
$params = [];
if ($q !== '') {
    $where[] = '(name LIKE :q OR email LIKE :q OR phone LIKE :q OR director_position LIKE :q)';
    $params[':q'] = '%' . $q . '%';
}
if ($statusFilter !== 'all') {
    $where[] = 'director_status = :status';
    $params[':status'] = $statusFilter;
}

$sql = 'SELECT id, name, email, phone, avatar_path, director_position, director_bio, director_status, created_at
        FROM users
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY created_at DESC, id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$directors = $stmt->fetchAll();

if ((string) ($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=directors.csv');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Full Name', 'Position/Role', 'Email', 'Phone', 'Status', 'Join Date']);
    foreach ($directors as $director) {
        fputcsv($out, [
            (string) ($director['name'] ?? ''),
            (string) ($director['director_position'] ?? ''),
            (string) ($director['email'] ?? ''),
            (string) ($director['phone'] ?? ''),
            ucfirst((string) ($director['director_status'] ?? 'active')),
            !empty($director['created_at']) ? date('d M Y', strtotime((string) $director['created_at'])) : '',
        ]);
    }
    fclose($out);
    exit;
}

$stats = [
    'total' => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'director' AND is_deleted = 0")->fetchColumn(),
    'active' => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'director' AND director_status = 'active' AND is_deleted = 0")->fetchColumn(),
    'recent' => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'director' AND is_deleted = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn(),
];

$queryForExport = $_GET;
$queryForExport['export'] = 'csv';
$exportUrl = 'directors.php?' . http_build_query($queryForExport);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Directors | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="navbar.css">
    <style>
        :root { --rim-green: #58b947; --rim-green-dark: #3f9633; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Times New Roman", Times, serif; background: #f3f4f6; color: #111827; }
        .page-wrap { min-height: 100vh; padding: 7rem 1.5rem 2.5rem; }
        .container { max-width: 1220px; }
        .page-header { display: flex; align-items: flex-end; justify-content: space-between; gap: 1rem; flex-wrap: wrap; margin-bottom: 1.2rem; }
        .breadcrumb { margin-bottom: 0.65rem; --bs-breadcrumb-divider-color: #94a3b8; }
        .breadcrumb a { color: #166534; text-decoration: none; }
        .page-title { margin: 0; font-size: 1.9rem; font-weight: 400; color: #0f172a; }
        .page-subtitle { margin: 0.35rem 0 0; color: #64748b; max-width: 46rem; line-height: 1.6; }
        .stats-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1rem; margin-bottom: 1.2rem; }
        .stat-card { min-height: 118px; border: 1px solid #e5e7eb; border-radius: 12px; background: #ffffff; box-shadow: 0 6px 18px rgba(15,23,42,0.08); padding: 1rem; display: flex; align-items: center; gap: 0.9rem; }
        .stat-icon { width: 46px; height: 46px; border-radius: 10px; display: grid; place-items: center; background: #f0fdf4; color: #166534; font-size: 1.25rem; }
        .stat-value { font-size: 1.65rem; font-weight: 700; color: #111827; line-height: 1; }
        .stat-label { margin-top: 0.4rem; color: #6b7280; text-transform: uppercase; letter-spacing: 0.06em; font-size: 0.75rem; }
        .panel { background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; box-shadow: 0 6px 18px rgba(15,23,42,0.08); overflow: hidden; }
        .panel-toolbar { padding: 1rem; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; gap: 0.8rem; flex-wrap: wrap; }
        .search-group { display: flex; gap: 0.6rem; flex: 1 1 520px; flex-wrap: wrap; }
        .search-group .form-control { min-width: 240px; flex: 1 1 260px; }
        .form-control, .form-select { border-color: #dbe3ee; border-radius: 8px; box-shadow: none; min-height: 40px; }
        .form-control:focus, .form-select:focus { border-color: var(--rim-green); box-shadow: 0 0 0 0.18rem rgba(88,185,71,0.18); }
        .toolbar-actions { display: flex; gap: 0.6rem; flex-wrap: wrap; }
        .btn-rim { background: var(--rim-green); border-color: var(--rim-green); color: #fff; border-radius: 8px; font-weight: 700; }
        .btn-rim:hover, .btn-rim:focus { background: var(--rim-green-dark); border-color: var(--rim-green-dark); color: #fff; }
        .btn-soft { border: 1px solid #dbe3ee; background: #ffffff; color: #334155; border-radius: 8px; font-weight: 700; }
        .btn-soft:hover { background: #f8fafc; color: #111827; }
        .status-msg { border-radius: 10px; padding: 0.85rem 1rem; margin-bottom: 1rem; }
        .status-ok { background:#ecfdf5; border:1px solid #bbf7d0; color:#065f46; }
        .status-error { background:#fff1f2; border:1px solid #fecaca; color:#7f1d1d; }
        .table-shell { width: 100%; overflow-x: auto; }
        .directors-table { width: 100%; min-width: 980px; border-collapse: collapse; }
        .directors-table th { padding: 0.85rem 1rem; text-align: left; color: #64748b; background: #f9fafb; border-bottom: 1px solid #e5e7eb; text-transform: uppercase; font-size: 0.72rem; letter-spacing: 0.08em; }
        .directors-table td { padding: 0.85rem 1rem; border-bottom: 1px solid #eef2f6; color: #1f2937; vertical-align: middle; }
        .directors-table tbody tr:hover td { background: #f9fafb; }
        .avatar { width: 44px; height: 44px; border-radius: 50%; object-fit: cover; border: 2px solid #e5e7eb; background: #f8fafc; }
        .avatar-fallback { width: 44px; height: 44px; border-radius: 50%; display: grid; place-items: center; background: #f0fdf4; color: #166534; font-weight: 800; border: 2px solid #bbf7d0; }
        .director-name { font-weight: 700; color: #0f172a; }
        .director-meta { color: #64748b; font-size: 0.86rem; margin-top: 0.15rem; }
        .status-chip { display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.24rem 0.65rem; border-radius: 999px; font-size: 0.78rem; font-weight: 800; }
        .status-chip.active { color: #166534; background: #dcfce7; border: 1px solid #bbf7d0; }
        .status-chip.inactive { color: #7f1d1d; background: #fee2e2; border: 1px solid #fecaca; }
        .empty-state { padding: 2.4rem 1rem; text-align: center; color: #64748b; }
        .dropdown-menu .btn-link { width: 100%; color: inherit; text-align: left; text-decoration: none; padding: var(--bs-dropdown-item-padding-y) var(--bs-dropdown-item-padding-x); }
        .modal-backdrop {
            backdrop-filter: blur(6px);
        }
        .modal-backdrop.show { opacity: 0.5; }
        .modal-content,
        .director-form {
            background: #ffffff;
            color: #111827;
            border: 1px solid #e5e7eb;
            border-radius: 18px;
            box-shadow: 0 30px 90px rgba(15, 23, 42, 0.32);
            overflow: hidden;
            width: 100%;
            max-height: calc(100vh - 2.5rem);
        }
        .modal-dialog.modal-lg {
            width: min(860px, calc(100vw - 2rem));
            max-width: none;
            margin: 1.25rem auto;
        }
        .director-form {
            display: flex;
            flex-direction: column;
        }
        .modal-header {
            background: #ffffff;
            border-bottom: 1px solid #e5e7eb;
            padding: 1.5rem 1.75rem;
            align-items: flex-start;
            gap: 1rem;
        }
        .modal-title {
            font-size: clamp(1.35rem, 2vw, 1.75rem);
            font-weight: 800;
            color: #020617;
            line-height: 1.15;
            margin: 0;
        }
        .modal-subtitle {
            margin: 0.4rem 0 0;
            color: #64748b;
            font-size: 0.93rem;
            line-height: 1.45;
        }
        .modal-header .btn-close {
            width: 1.15rem;
            height: 1.15rem;
            opacity: 0.62;
            margin: 0;
            padding: 0.8rem;
        }
        .modal-header .btn-close:hover { opacity: 0.9; }
        .modal-body {
            background: #f8fafc;
            padding: 1.75rem;
            width: 100%;
            overflow-y: auto;
        }
        .modal-footer {
            background: #ffffff;
            border-top: 1px solid #e5e7eb;
            padding: 1.25rem 1.75rem;
            gap: 0.75rem;
            justify-content: flex-end;
            flex-shrink: 0;
        }
        .director-form .form-label {
            color: #334155;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            margin-bottom: 0.45rem;
        }
        .director-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1rem;
            margin: 0;
        }
        .director-field {
            min-width: 0;
            display: grid;
            gap: 0.15rem;
        }
        .director-field.full {
            grid-column: 1 / -1;
        }
        .director-upload-card {
            grid-column: 1 / -1;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            background: #ffffff;
            padding: 1rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.05);
        }
        .director-upload-avatar {
            width: 74px;
            height: 74px;
            border-radius: 50%;
            object-fit: cover;
            display: grid;
            place-items: center;
            flex: 0 0 auto;
            background: #f0fdf4;
            color: #166534;
            border: 2px solid #bbf7d0;
            font-size: 1.35rem;
            font-weight: 800;
        }
        .director-upload-copy {
            flex: 1 1 auto;
            min-width: 0;
        }
        .director-upload-title {
            margin: 0;
            color: #0f172a;
            font-weight: 800;
        }
        .director-upload-help {
            margin: 0.25rem 0 0.75rem;
            color: #64748b;
            font-size: 0.88rem;
            line-height: 1.45;
        }
        .director-form .form-control,
        .director-form .form-select {
            width: 100%;
            min-height: 48px;
            border-radius: 10px;
            border: 1px solid #cbd5e1;
            background-color: #ffffff;
            color: #111827;
            font-size: 0.96rem;
            padding: 0.62rem 0.8rem;
        }
        .director-form input[type="file"].form-control {
            padding: 0.55rem 0.8rem;
        }
        .director-form textarea.form-control {
            min-height: 132px;
            resize: vertical;
        }
        .director-form .form-control:focus,
        .director-form .form-select:focus {
            border-color: var(--rim-green);
            box-shadow: 0 0 0 0.18rem rgba(88,185,71,0.18);
        }
        .director-form .btn-soft,
        .director-form .btn-rim {
            min-height: 44px;
            border-radius: 10px;
            padding: 0.6rem 1.15rem;
            font-weight: 800;
        }
        .director-form .btn-rim {
            box-shadow: 0 10px 22px rgba(88, 185, 71, 0.22);
        }
        .bio-preview { color: #64748b; line-height: 1.6; max-width: 36rem; }
        @media (max-width: 768px) {
            .page-wrap { padding: 6.5rem 0.75rem 1.5rem; }
            .stats-grid { grid-template-columns: 1fr; }
            .panel-toolbar, .search-group, .toolbar-actions { flex-direction: column; align-items: stretch; }
            .toolbar-actions .btn, .search-group .btn { width: 100%; }
            .search-group .form-control { min-width: 0; }
        }
        @media (max-width: 640px) {
            .modal-dialog.modal-lg {
                width: calc(100vw - 1rem);
                margin: 0.5rem auto;
            }
            .modal-header,
            .modal-body,
            .modal-footer {
                padding-left: 1rem;
                padding-right: 1rem;
            }
            .director-grid { grid-template-columns: 1fr; }
            .director-upload-card {
                align-items: flex-start;
                flex-direction: column;
            }
            .modal-footer {
                align-items: stretch;
                justify-content: stretch;
            }
            .modal-footer .btn {
                flex: 1 1 auto;
            }
        }
    </style>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php"><span class="rim-logo-mark"></span><span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span></a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
            <div class="collapse navbar-collapse" id="mainNavbar">
                <?php require __DIR__ . '/admin-navbar-links.php'; ?>
            </div>
        </div>
    </nav>

    <main class="page-wrap">
        <div class="container">
            <div class="page-header">
                <div>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                            <li class="breadcrumb-item"><a href="dashboard-index.php">Admin Dashboard</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Directors</li>
                        </ol>
                    </nav>
                    <h1 class="page-title">Directors</h1>
                    <p class="page-subtitle">
                        <?php echo $canManageDirectors ? 'Manage director profiles, contact details, status, and role information from the same admin workspace.' : 'View director profiles, contact details, status, and role information in a read-only workspace.'; ?>
                    </p>
                </div>
                <div class="toolbar-actions">
                    <?php if ($canManageDirectors): ?>
                        <button class="btn btn-rim" type="button" data-bs-toggle="modal" data-bs-target="#addDirectorModal"><i class="bi bi-plus-lg me-1"></i>Add Director</button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($statusMessage !== null): ?>
                <div class="status-msg <?php echo $statusKind === 'ok' ? 'status-ok' : 'status-error'; ?>" role="alert">
                    <?php echo directors_h((string) $statusMessage); ?>
                </div>
            <?php endif; ?>

            <section class="stats-grid" aria-label="Director summary">
                <article class="stat-card"><div class="stat-icon"><i class="bi bi-person-badge"></i></div><div><div class="stat-value"><?php echo number_format($stats['total']); ?></div><div class="stat-label">Total Directors</div></div></article>
                <article class="stat-card"><div class="stat-icon"><i class="bi bi-check2-circle"></i></div><div><div class="stat-value"><?php echo number_format($stats['active']); ?></div><div class="stat-label">Active Directors</div></div></article>
                <article class="stat-card"><div class="stat-icon"><i class="bi bi-clock-history"></i></div><div><div class="stat-value"><?php echo number_format($stats['recent']); ?></div><div class="stat-label">Recently Added</div></div></article>
            </section>

            <section class="panel">
                <form class="panel-toolbar" method="get" action="directors.php">
                    <div class="search-group">
                        <input class="form-control" type="search" name="q" value="<?php echo directors_h($q); ?>" placeholder="Search directors by name, role, email, or phone" aria-label="Search directors">
                        <select class="form-select" name="status" aria-label="Filter by status">
                            <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>All Statuses</option>
                            <?php foreach ($statusOptions as $value => $label): ?>
                                <option value="<?php echo directors_h($value); ?>" <?php echo $statusFilter === $value ? 'selected' : ''; ?>><?php echo directors_h($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-soft" type="submit"><i class="bi bi-search me-1"></i>Search</button>
                    </div>
                    <div class="toolbar-actions">
                        <a class="btn btn-soft" href="directors.php"><i class="bi bi-x-circle me-1"></i>Clear</a>
                    </div>
                </form>

                <div class="table-shell">
                    <table class="directors-table">
                        <thead>
                            <tr>
                                <th>Profile Image</th>
                                <th>Full Name</th>
                                <th>Position/Role</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Status</th>
                                <th>Join Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($directors)): ?>
                                <tr><td colspan="8"><div class="empty-state">No directors found.</div></td></tr>
                            <?php else: ?>
                                <?php foreach ($directors as $director): ?>
                                    <?php
                                    $directorId = (int) ($director['id'] ?? 0);
                                    $directorStatus = strtolower((string) ($director['director_status'] ?? 'active'));
                                    $directorStatus = array_key_exists($directorStatus, $statusOptions) ? $directorStatus : 'active';
                                    $directorName = (string) ($director['name'] ?? '');
                                    $initial = strtoupper(substr(trim($directorName) !== '' ? trim($directorName) : 'D', 0, 1));
                                    $joinDate = !empty($director['created_at']) ? date('d M Y', strtotime((string) $director['created_at'])) : '-';
                                    ?>
                                    <tr>
                                        <td>
                                            <?php if (!empty($director['avatar_path'])): ?>
                                                <img class="avatar" src="<?php echo directors_h((string) $director['avatar_path']); ?>" alt="<?php echo directors_h($directorName); ?>">
                                            <?php else: ?>
                                                <span class="avatar-fallback"><?php echo directors_h($initial); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><div class="director-name"><?php echo directors_h($directorName); ?></div><div class="director-meta">#<?php echo $directorId; ?></div></td>
                                        <td><?php echo directors_h((string) ($director['director_position'] ?? 'Director')); ?></td>
                                        <td><a href="mailto:<?php echo directors_h((string) ($director['email'] ?? '')); ?>"><?php echo directors_h((string) ($director['email'] ?? '')); ?></a></td>
                                        <td><?php echo directors_h((string) ($director['phone'] ?? '-')); ?></td>
                                        <td><span class="status-chip <?php echo directors_h($directorStatus); ?>"><i class="bi <?php echo $directorStatus === 'active' ? 'bi-check-circle' : 'bi-slash-circle'; ?>"></i><?php echo directors_h($statusOptions[$directorStatus]); ?></span></td>
                                        <td><?php echo directors_h($joinDate); ?></td>
                                        <td>
                                            <div class="dropdown">
                                                <button class="btn btn-soft btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Actions</button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#viewDirector<?php echo $directorId; ?>"><i class="bi bi-eye me-2"></i>View</button></li>
                                                    <?php if ($canManageDirectors): ?>
                                                        <li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#editDirector<?php echo $directorId; ?>"><i class="bi bi-pencil-square me-2"></i>Edit</button></li>
                                                        <li><hr class="dropdown-divider"></li>
                                                        <li>
                                                            <form method="post" onsubmit="return window.confirm('Delete this director?');">
                                                                <?php echo csrf_input_field(); ?>
                                                                <input type="hidden" name="action" value="delete_director">
                                                                <input type="hidden" name="director_id" value="<?php echo $directorId; ?>">
                                                                <button class="btn btn-link dropdown-item text-danger" type="submit"><i class="bi bi-trash me-2"></i>Delete</button>
                                                            </form>
                                                        </li>
                                                    <?php endif; ?>
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if (!empty($directors)): ?>
                    <?php foreach ($directors as $director): ?>
                        <?php
                        $directorId = (int) ($director['id'] ?? 0);
                        $directorStatus = strtolower((string) ($director['director_status'] ?? 'active'));
                        $directorStatus = array_key_exists($directorStatus, $statusOptions) ? $directorStatus : 'active';
                        $directorName = (string) ($director['name'] ?? '');
                        $initial = strtoupper(substr(trim($directorName) !== '' ? trim($directorName) : 'D', 0, 1));
                        ?>
                        <div class="modal fade" id="viewDirector<?php echo $directorId; ?>" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h2 class="modal-title fs-5">Director Profile</h2>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <div class="d-flex align-items-center gap-3 mb-3">
                                            <?php if (!empty($director['avatar_path'])): ?>
                                                <img class="avatar" src="<?php echo directors_h((string) $director['avatar_path']); ?>" alt="<?php echo directors_h($directorName); ?>">
                                            <?php else: ?>
                                                <span class="avatar-fallback"><?php echo directors_h($initial); ?></span>
                                            <?php endif; ?>
                                            <div>
                                                <div class="director-name"><?php echo directors_h($directorName); ?></div>
                                                <div class="director-meta"><?php echo directors_h((string) ($director['director_position'] ?? 'Director')); ?></div>
                                            </div>
                                        </div>
                                        <p class="mb-1"><strong>Email:</strong> <?php echo directors_h((string) ($director['email'] ?? '-')); ?></p>
                                        <p class="mb-1"><strong>Phone:</strong> <?php echo directors_h((string) ($director['phone'] ?? '-')); ?></p>
                                        <p class="mb-3"><strong>Status:</strong> <?php echo directors_h($statusOptions[$directorStatus]); ?></p>
                                        <p class="bio-preview mb-0"><?php echo nl2br(directors_h((string) ($director['director_bio'] ?? 'No bio added yet.'))); ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <?php if ($canManageDirectors): ?>
                            <div class="modal fade" id="editDirector<?php echo $directorId; ?>" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-lg modal-dialog-centered">
                                    <form class="modal-content director-form" method="post" enctype="multipart/form-data">
                                        <?php echo csrf_input_field(); ?>
                                        <input type="hidden" name="action" value="update_director">
                                        <input type="hidden" name="director_id" value="<?php echo $directorId; ?>">
                                        <div class="modal-header">
                                            <div>
                                                <h2 class="modal-title">Edit Director</h2>
                                                <p class="modal-subtitle">Update profile details, contact information, and account status.</p>
                                            </div>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="director-grid">
                                                <div class="director-upload-card">
                                                    <?php if (!empty($director['avatar_path'])): ?>
                                                        <img class="director-upload-avatar" src="<?php echo directors_h((string) $director['avatar_path']); ?>" alt="<?php echo directors_h($directorName); ?>">
                                                    <?php else: ?>
                                                        <span class="director-upload-avatar"><?php echo directors_h($initial); ?></span>
                                                    <?php endif; ?>
                                                    <div class="director-upload-copy">
                                                        <p class="director-upload-title">Profile image</p>
                                                        <p class="director-upload-help">Upload a JPG, PNG, or WEBP image. Maximum size is 2MB.</p>
                                                        <input class="form-control" type="file" name="avatar" accept="image/jpeg,image/png,image/webp">
                                                    </div>
                                                </div>
                                                <div class="director-field"><label class="form-label">Full Name</label><input class="form-control" type="text" name="name" value="<?php echo directors_h($directorName); ?>" required></div>
                                                <div class="director-field"><label class="form-label">Role / Position</label><input class="form-control" type="text" name="position" value="<?php echo directors_h((string) ($director['director_position'] ?? '')); ?>" required></div>
                                                <div class="director-field"><label class="form-label">Email</label><input class="form-control" type="email" name="email" value="<?php echo directors_h((string) ($director['email'] ?? '')); ?>" required></div>
                                                <div class="director-field"><label class="form-label">Phone</label><input class="form-control" type="text" name="phone" value="<?php echo directors_h((string) ($director['phone'] ?? '')); ?>"></div>
                                                <div class="director-field"><label class="form-label">Status</label><select class="form-select" name="status"><?php foreach ($statusOptions as $value => $label): ?><option value="<?php echo directors_h($value); ?>" <?php echo $directorStatus === $value ? 'selected' : ''; ?>><?php echo directors_h($label); ?></option><?php endforeach; ?></select></div>
                                                <div class="director-field full"><label class="form-label">Bio / Description</label><textarea class="form-control" name="bio" rows="4"><?php echo directors_h((string) ($director['director_bio'] ?? '')); ?></textarea></div>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button class="btn btn-soft" type="button" data-bs-dismiss="modal">Cancel</button>
                                            <button class="btn btn-rim" type="submit"><i class="bi bi-check2-circle me-1"></i>Save Changes</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <?php if ($canManageDirectors): ?>
    <div class="modal fade" id="addDirectorModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <form class="modal-content director-form" method="post" enctype="multipart/form-data">
                <?php echo csrf_input_field(); ?>
                <input type="hidden" name="action" value="create_director">
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title">Add Director</h2>
                        <p class="modal-subtitle">Create a director profile with contact details and account status.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="director-grid">
                        <div class="director-upload-card">
                            <span class="director-upload-avatar"><i class="bi bi-person"></i></span>
                            <div class="director-upload-copy">
                                <p class="director-upload-title">Profile image</p>
                                <p class="director-upload-help">Upload a JPG, PNG, or WEBP image. Maximum size is 2MB.</p>
                                <input class="form-control" type="file" name="avatar" accept="image/jpeg,image/png,image/webp">
                            </div>
                        </div>
                        <div class="director-field"><label class="form-label">Full Name</label><input class="form-control" type="text" name="name" required></div>
                        <div class="director-field"><label class="form-label">Role / Position</label><input class="form-control" type="text" name="position" placeholder="Director" required></div>
                        <div class="director-field"><label class="form-label">Email</label><input class="form-control" type="email" name="email" required></div>
                        <div class="director-field"><label class="form-label">Phone</label><input class="form-control" type="text" name="phone"></div>
                        <div class="director-field"><label class="form-label">Status</label><select class="form-select" name="status"><?php foreach ($statusOptions as $value => $label): ?><option value="<?php echo directors_h($value); ?>"><?php echo directors_h($label); ?></option><?php endforeach; ?></select></div>
                        <div class="director-field full"><label class="form-label">Bio / Description</label><textarea class="form-control" name="bio" rows="4"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-soft" type="button" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-rim" type="submit"><i class="bi bi-plus-lg me-1"></i>Add Director</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
    <script>
        document.querySelectorAll('.director-form').forEach(function (form) {
            form.addEventListener('submit', function () {
                var button = form.querySelector('button[type="submit"]');
                if (!button) return;
                button.disabled = true;
                button.dataset.originalText = button.innerHTML;
                button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Saving';
            });
        });
    </script>
</body>
</html>
