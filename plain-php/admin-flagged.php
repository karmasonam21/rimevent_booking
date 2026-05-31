<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

require_login();

if (!in_array((string) current_user_role(), ['admin', 'admin_state_manager'], true)) {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$activeAdminTab = 'flagged';

$flagStmt = $pdo->query(
    "SELECT u.id, u.name, u.email, u.role, u.is_deleted, u.deleted_at,
            SUM(CASE WHEN b.status IN ('cancelled', 'rejected') THEN 1 ELSE 0 END) AS issue_count,
            COUNT(b.id) AS total_bookings
     FROM users u
     LEFT JOIN bookings b ON b.user_id = u.id
     WHERE u.is_deleted = 1
     GROUP BY u.id, u.name, u.email, u.role, u.is_deleted, u.deleted_at
     ORDER BY u.deleted_at DESC, total_bookings DESC"
);
$flaggedUsers = $flagStmt->fetchAll();

$selectedUserId = filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT);
$statusMessage = null;
$statusKind = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $targetUserId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

    if ($action === 'restore_user' && $targetUserId) {
        $restoreStmt = $pdo->prepare('UPDATE users SET is_deleted = 0, deleted_at = NULL WHERE id = :id');
        $restoreStmt->execute([':id' => $targetUserId]);
        $statusMessage = 'Account restored successfully.';
        $selectedUserId = $targetUserId;
    }
}
$selectedUser = null;
$selectedBookings = [];

if ($selectedUserId) {
    $detailStmt = $pdo->prepare(
        "SELECT u.id, u.name, u.email, u.role, u.created_at, u.deleted_at,
                COUNT(b.id) AS total_bookings,
                SUM(CASE WHEN b.status IN ('cancelled', 'rejected') THEN 1 ELSE 0 END) AS issue_count
         FROM users u
         LEFT JOIN bookings b ON b.user_id = u.id
         WHERE u.id = :id AND u.is_deleted = 1
         GROUP BY u.id, u.name, u.email, u.role, u.created_at, u.deleted_at"
    );
    $detailStmt->execute([':id' => $selectedUserId]);
    $selectedUser = $detailStmt->fetch();

    if ($selectedUser) {
        $bookingsStmt = $pdo->prepare(
            "SELECT b.id, b.event_date, b.event_time, b.status, b.total_price, b.created_at,
                    COALESCE(h.name, 'Unknown Hall') AS hall_name
             FROM bookings b
             LEFT JOIN halls h ON h.id = b.hall_id
             WHERE b.user_id = :id
             ORDER BY b.created_at DESC, b.id DESC"
        );
        $bookingsStmt->execute([':id' => $selectedUserId]);
        $selectedBookings = $bookingsStmt->fetchAll();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Flagged Accounts | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="admin-ui.css">
    <style>
        body { margin: 0; font-family: "Times New Roman", Times, serif; background: #f3f4f6; color: #111827; }
        .rim-navbar { background: rgba(0, 0, 0, 0.55); border-bottom: 1px solid rgba(255,255,255,0.12); backdrop-filter: blur(3px); }
        .rim-logo-mark { width: 44px; height: 28px; display: inline-block; background-image: url('images/logo.png'); background-size: contain; background-position: center; background-repeat: no-repeat; }
        .rim-brand-text { font-size: 0.8rem; letter-spacing: 0.09em; text-transform: uppercase; line-height: 1; }
        .rim-navbar .navbar-brand, .rim-navbar .nav-link { color: #fff; }
        .page-wrap { padding: 6.2rem 0 2.2rem; }
        .panel { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 1rem; box-shadow: 0 6px 16px rgba(15,23,42,0.06); }
        .warn-chip { display:inline-block; background:#fee2e2; color:#b91c1c; border-radius:999px; padding:0.14rem 0.58rem; font-size:0.76rem; }
    </style>
    <link rel="stylesheet" href="navbar.css">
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
                <?php $activePage = 'flagged'; require __DIR__ . '/admin-navbar-links.php'; ?>
            </div>
        </div>
    </nav>

    <main class="page-wrap">
        <div class="container">
            <section class="panel">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <h2 class="h4 mb-0">Deactive Accounts</h2>
                    <span class="text-muted small">Deleted user accounts</span>
                </div>
                <?php if ($statusMessage): ?>
                    <div class="alert <?php echo $statusKind === 'ok' ? 'alert-success' : 'alert-danger'; ?>" role="alert">
                        <?php echo htmlspecialchars($statusMessage, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Deleted At</th>
                                <th>Total Bookings</th>
                                <th>Details</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($flaggedUsers)): ?>
                            <tr><td colspan="8" class="text-center text-muted py-3">No deactive accounts right now.</td></tr>
                        <?php else: ?>
                            <?php foreach ($flaggedUsers as $i => $u): ?>
                                <tr>
                                    <td><?php echo $i + 1; ?></td>
                                    <td><?php echo htmlspecialchars((string) $u['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string) $u['email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string) $u['role'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <span class="warn-chip" style="background:#fecaca; color:#dc2626;">Deactive Account</span>
                                    </td>
                                    <td><?php echo $u['deleted_at'] ? htmlspecialchars(date('M d, Y', strtotime((string) $u['deleted_at'])), ENT_QUOTES, 'UTF-8') : 'Unknown'; ?></td>
                                    <td><?php echo number_format((int) $u['total_bookings']); ?></td>
                                    <td>
                                        <a class="btn btn-sm btn-outline-secondary" href="admin-flagged.php?user_id=<?php echo (int) $u['id']; ?>#details">View</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <?php if ($selectedUser): ?>
                <section class="panel mt-4" id="details">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <h2 class="h5 mb-0">Flagged Account Details</h2>
                        <div class="d-flex gap-2">
                            <form method="post" action="admin-flagged.php#details" class="mb-0">
                                <input type="hidden" name="action" value="restore_user">
                                <input type="hidden" name="user_id" value="<?php echo (int) $selectedUser['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-success">Restore Account</button>
                            </form>
                            <a class="btn btn-sm btn-outline-secondary" href="admin-flagged.php">Back to list</a>
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <div class="text-muted small">Name</div>
                            <div><?php echo htmlspecialchars((string) $selectedUser['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-muted small">Email</div>
                            <div><?php echo htmlspecialchars((string) $selectedUser['email'], ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-muted small">Role</div>
                            <div><?php echo htmlspecialchars((string) $selectedUser['role'], ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-muted small">Created</div>
                            <div><?php echo htmlspecialchars(date('M d, Y', strtotime((string) $selectedUser['created_at'])), ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-muted small">Deleted</div>
                            <div><?php echo htmlspecialchars(date('M d, Y', strtotime((string) $selectedUser['deleted_at'])), ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-muted small">Total Bookings</div>
                            <div><?php echo number_format((int) $selectedUser['total_bookings']); ?></div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Hall</th>
                                    <th>Event Date</th>
                                    <th>Time</th>
                                    <th>Status</th>
                                    <th>Total Price</th>
                                    <th>Booked At</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($selectedBookings)): ?>
                                    <tr><td colspan="7" class="text-center text-muted py-3">No bookings found for this account.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($selectedBookings as $index => $booking): ?>
                                        <tr>
                                            <td><?php echo $index + 1; ?></td>
                                            <td><?php echo htmlspecialchars((string) $booking['hall_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($booking['event_date'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($booking['event_time'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($booking['status'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td>Nu <?php echo number_format((float) ($booking['total_price'] ?? 0), 2); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($booking['created_at'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>

