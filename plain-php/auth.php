<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    $configuredSessionPath = (string) ini_get('session.save_path');
    $sessionPath = $configuredSessionPath;
    if (strpos($sessionPath, ';') !== false) {
        $sessionPathParts = explode(';', $sessionPath);
        $sessionPath = (string) end($sessionPathParts);
    }

    if ($sessionPath === '' || !is_dir($sessionPath) || !is_writable($sessionPath)) {
        $fallbackSessionPath = __DIR__ . '/storage/sessions';
        if (!is_dir($fallbackSessionPath)) {
            @mkdir($fallbackSessionPath, 0775, true);
        }

        if (is_dir($fallbackSessionPath) && is_writable($fallbackSessionPath)) {
            session_save_path($fallbackSessionPath);
        }
    }

    session_start();
}

const REMEMBER_ME_COOKIE = 'rim_event_booking_remember';
const REMEMBER_ME_DURATION = 2592000; // 30 days
const ACCOUNT_STATUS_PENDING = 'pending';
const ACCOUNT_STATUS_APPROVED = 'approved';
const ACCOUNT_STATUS_REJECTED = 'rejected';

function normalize_account_status(?string $status): string
{
    $status = strtolower(trim((string) $status));

    if (in_array($status, [ACCOUNT_STATUS_PENDING, ACCOUNT_STATUS_APPROVED, ACCOUNT_STATUS_REJECTED], true)) {
        return $status;
    }

    return ACCOUNT_STATUS_APPROVED;
}

function account_status_label(?string $status): string
{
    $status = normalize_account_status($status);

    return [
        ACCOUNT_STATUS_PENDING => 'Pending Approval',
        ACCOUNT_STATUS_APPROVED => 'Approved',
        ACCOUNT_STATUS_REJECTED => 'Rejected',
    ][$status];
}

function normalize_user_role(?string $role): string
{
    $role = strtolower(trim((string) $role));
    $roleAliases = [
        'admin_state_manager' => 'admin',
        'gured' => 'guard',
        'other' => 'others',
        'user' => 'student',
    ];

    return $roleAliases[$role] ?? $role;
}

function role_requires_admin_approval(?string $role): bool
{
    return in_array(normalize_user_role($role), [
        'student',
        'staff',
        'faculty',
        'student_staff_faculty',
        'director',
        'accountant',
        'guard',
        'admin',
    ], true);
}

function is_logged_in(): bool
{
    return isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0;
}

function current_user_id(): ?int
{
    if (!is_logged_in()) {
        return null;
    }

    $userId = (int) $_SESSION['user_id'];
    if ($userId > 0) {
        return $userId;
    }

    $sessionName = trim((string) ($_SESSION['user_name'] ?? ''));
    $sessionRole = strtolower(trim((string) ($_SESSION['user_role'] ?? '')));
    if ($sessionName === '' || $sessionRole === '') {
        return $userId;
    }

    require_once __DIR__ . '/db.php';

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        return $userId;
    }

    $stmt = $pdo->prepare(
        'SELECT id FROM users
         WHERE id > 0
           AND LOWER(TRIM(name)) = LOWER(TRIM(:name))
           AND LOWER(TRIM(role)) = LOWER(TRIM(:role))
         ORDER BY created_at DESC, id DESC
         LIMIT 1'
    );
    $stmt->execute([
        ':name' => $sessionName,
        ':role' => $sessionRole,
    ]);
    $resolvedId = (int) ($stmt->fetchColumn() ?: 0);
    if ($resolvedId > 0) {
        $_SESSION['user_id'] = $resolvedId;
        return $resolvedId;
    }

    return $userId;
}

function hydrate_current_user_session(): void
{
    if (!is_logged_in()) {
        return;
    }

    $hasName = isset($_SESSION['user_name']) && is_string($_SESSION['user_name']) && trim($_SESSION['user_name']) !== '';
    $hasRole = isset($_SESSION['user_role']) && is_string($_SESSION['user_role']) && trim($_SESSION['user_role']) !== '';

    if ($hasName && $hasRole) {
        return;
    }

    require_once __DIR__ . '/db.php';

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        return;
    }

    $stmt = $pdo->prepare('SELECT name, role FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => current_user_id()]);
    $user = $stmt->fetch();

    if ($user) {
        $_SESSION['user_name'] = trim((string) ($user['name'] ?? ''));
        // Normalize role to lowercase to ensure consistent checks across the app
        $_SESSION['user_role'] = strtolower(trim((string) ($user['role'] ?? '')));
    }
}

function current_user_name(): ?string
{
    hydrate_current_user_session();

    $name = $_SESSION['user_name'] ?? null;
    if (!is_string($name)) {
        return null;
    }

    $name = trim($name);

    return $name !== '' ? $name : null;
}

function current_user_role(): ?string
{
    hydrate_current_user_session();

    $role = $_SESSION['user_role'] ?? null;
    if (!is_string($role)) {
        return null;
    }

    $role = normalize_user_role($role);

    return $role !== '' ? $role : null;
}

function current_user_is_director(): bool
{
    return current_user_role() === 'director';
}

function current_user_can_admin_view(): bool
{
    return in_array((string) current_user_role(), ['admin', 'admin_state_manager', 'director'], true);
}

function current_user_can_admin_write(): bool
{
    return in_array((string) current_user_role(), ['admin', 'admin_state_manager'], true);
}

function deny_director_write_request(bool $json = false): void
{
    if (!current_user_is_director()) {
        return;
    }

    http_response_code(403);
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Director access is read-only.']);
    } else {
        echo 'Director access is read-only.';
    }
    exit;
}

function current_user_display_name(): string
{
    return current_user_name() ?? 'Account';
}

function current_user_display_role(): string
{
    $role = current_user_role();

    if ($role === null) {
        return 'Account';
    }

    return current_user_display_role_for_value($role);
}

function current_user_display_role_for_value(?string $role): string
{
    $role = normalize_user_role($role);

    if ($role === '') {
        return 'Account';
    }

    $map = [
        'admin' => 'Admin',
        'admin_state_manager' => 'Admin',
        'dashboard' => 'Dashboard',
        'guard' => 'Guard',
        'gured' => 'Guard',
        'director' => 'Director',
        'accountant' => 'Accountant',
        'student_staff_faculty' => 'Student/Staff/Faculty',
        'student' => 'Student',
        'staff' => 'Staff',
        'faculty' => 'Faculty',
        'others' => 'Others',
        'other' => 'Others',
    ];

    return $map[$role] ?? 'Account';
}

function login_user(int $userId, ?string $userName = null, ?string $userRole = null): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    $_SESSION['user_id'] = $userId;

    if ($userName !== null && trim($userName) !== '') {
        $_SESSION['user_name'] = trim($userName);
    } else {
        unset($_SESSION['user_name']);
    }

    if ($userRole !== null && trim($userRole) !== '') {
        // Store normalized lowercase role in session
        $_SESSION['user_role'] = normalize_user_role($userRole);
    } else {
        unset($_SESSION['user_role']);
    }
}

function remember_cookie_options(int $expires): array
{
    $params = session_get_cookie_params();

    return [
        'expires' => $expires,
        'path' => $params['path'] ?: '/',
        'domain' => $params['domain'] ?: '',
        'secure' => (bool) $params['secure'],
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function set_remember_cookie(string $selector, string $validator, int $expires): void
{
    setcookie(REMEMBER_ME_COOKIE, $selector . ':' . $validator, remember_cookie_options($expires));
}

function delete_remember_cookie(): void
{
    setcookie(REMEMBER_ME_COOKIE, '', remember_cookie_options(time() - 3600));
}

function parse_remember_cookie(): ?array
{
    $cookieValue = (string) ($_COOKIE[REMEMBER_ME_COOKIE] ?? '');
    if ($cookieValue === '' || !str_contains($cookieValue, ':')) {
        return null;
    }

    [$selector, $validator] = explode(':', $cookieValue, 2);
    if (!preg_match('/^[a-f0-9]{18}$/', $selector) || !preg_match('/^[a-f0-9]{64}$/', $validator)) {
        return null;
    }

    return [$selector, $validator];
}

function create_remember_login(PDO $pdo, int $userId): void
{
    $selector = bin2hex(random_bytes(9));
    $validator = bin2hex(random_bytes(32));
    $expires = time() + REMEMBER_ME_DURATION;
    $tokenHash = hash('sha256', $validator);

    $stmt = $pdo->prepare(
        'UPDATE users
         SET remember_selector = :selector,
             remember_token_hash = :token_hash,
             remember_token_expires_at = :expires_at
         WHERE id = :id'
    );
    $stmt->execute([
        ':selector' => $selector,
        ':token_hash' => $tokenHash,
        ':expires_at' => date('Y-m-d H:i:s', $expires),
        ':id' => $userId,
    ]);

    set_remember_cookie($selector, $validator, $expires);
}

function clear_remember_login(?PDO $pdo = null): void
{
    $rememberParts = parse_remember_cookie();

    if ($pdo instanceof PDO && $rememberParts !== null) {
        [$selector] = $rememberParts;
        $stmt = $pdo->prepare(
            'UPDATE users
             SET remember_selector = NULL,
                 remember_token_hash = NULL,
                 remember_token_expires_at = NULL
             WHERE remember_selector = :selector'
        );
        $stmt->execute([':selector' => $selector]);
    }

    unset($_COOKIE[REMEMBER_ME_COOKIE]);
    delete_remember_cookie();
}

function attempt_remember_login(): void
{
    if (is_logged_in()) {
        return;
    }

    $rememberParts = parse_remember_cookie();
    if ($rememberParts === null) {
        return;
    }

    [$selector, $validator] = $rememberParts;

    require_once __DIR__ . '/db.php';
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        clear_remember_login();
        return;
    }

    $stmt = $pdo->prepare(
        'SELECT id, name, role, remember_token_hash, remember_token_expires_at, is_deleted, account_status
         FROM users
         WHERE remember_selector = :selector
         LIMIT 1'
    );
    $stmt->execute([':selector' => $selector]);
    $user = $stmt->fetch();

    $expiresAt = $user ? strtotime((string) ($user['remember_token_expires_at'] ?? '')) : false;
    $tokenHash = $user ? (string) ($user['remember_token_hash'] ?? '') : '';
    $isValid = $user
        && (int) ($user['is_deleted'] ?? 0) !== 1
        && normalize_account_status((string) ($user['account_status'] ?? 'approved')) === ACCOUNT_STATUS_APPROVED
        && $expiresAt !== false
        && $expiresAt > time()
        && hash_equals($tokenHash, hash('sha256', $validator));

    if (!$isValid) {
        clear_remember_login($pdo);
        return;
    }

    login_user((int) $user['id'], (string) ($user['name'] ?? ''), (string) ($user['role'] ?? ''));
    create_remember_login($pdo, (int) $user['id']);
}

function logout_user(): void
{
    require_once __DIR__ . '/db.php';
    clear_remember_login(isset($pdo) && $pdo instanceof PDO ? $pdo : null);

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

function require_login(): void
{
    if (!is_logged_in()) {
        $next = urlencode($_SERVER['REQUEST_URI'] ?? 'my-bookings.php');
        header('Location: login.php?next=' . $next);
        exit;
    }

    require_once __DIR__ . '/db.php';
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        return;
    }

    $stmt = $pdo->prepare('SELECT is_deleted, account_status FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => current_user_id()]);
    $user = $stmt->fetch();

    if (!$user || (int) ($user['is_deleted'] ?? 0) === 1) {
        logout_user();
        header('Location: login.php');
        exit;
    }

    $accountStatus = normalize_account_status((string) ($user['account_status'] ?? 'approved'));
    if ($accountStatus !== ACCOUNT_STATUS_APPROVED) {
        logout_user();
        header('Location: login.php?account_status=' . urlencode($accountStatus));
        exit;
    }
}

attempt_remember_login();
