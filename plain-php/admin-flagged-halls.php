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

$activePage = 'flagged-halls';
$activeAdminTab = 'flagged-halls';
$statusMessage = null;
$statusKind = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $hallId = filter_input(INPUT_POST, 'hall_id', FILTER_VALIDATE_INT);

    if ($action === 'mark_available' && $hallId) {
        $restoreStmt = $pdo->prepare("UPDATE halls SET status = 'available' WHERE id = :id");
        $restoreStmt->execute([':id' => $hallId]);
        $statusMessage = 'Hall marked as available.';
    }
}

$flaggedHallsStmt = $pdo->query(
    "SELECT h.id, h.name, h.type_key, h.location, h.capacity, h.price, h.status, h.created_at,
            COUNT(b.id) AS total_bookings,
            SUM(CASE WHEN b.status NOT IN ('cancelled', 'canceled', 'rejected') THEN 1 ELSE 0 END) AS active_bookings
     FROM halls h
     LEFT JOIN bookings b ON b.hall_id = h.id
     WHERE h.status = 'unavailable'
     GROUP BY h.id, h.name, h.type_key, h.location, h.capacity, h.price, h.status, h.created_at
     ORDER BY h.created_at DESC, h.id DESC"
);
$flaggedHalls = $flaggedHallsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Flagged Halls | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="admin-ui.css">
    <link rel="stylesheet" href="navbar.css">
    <style>
        body { margin: 0; font-family: "Times New Roman", Times, serif; background: #f3f4f6; color: #111827; }
        .rim-navbar { background: rgba(0, 0, 0, 0.55); border-bottom: 1px solid rgba(255,255,255,0.12); backdrop-filter: blur(3px); }
        .rim-logo-mark { width: 44px; height: 28px; display: inline-block; background-image: url('images/logo.png'); background-size: contain; background-position: center; background-repeat: no-repeat; }
        .rim-brand-text { font-size: 0.8rem; letter-spacing: 0.09em; text-transform: uppercase; line-height: 1; }
        .rim-navbar .navbar-brand, .rim-navbar .nav-link { color: #fff; }
        .page-wrap { padding: 7rem 1.5rem 2.2rem; min-height: 100vh; }
        .panel { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 1rem; box-shadow: 0 6px 16px rgba(15,23,42,0.06); }
        .status-chip { display: inline-flex; align-items: center; gap: 0.35rem; border-radius: 999px; padding: 0.22rem 0.65rem; font-size: 0.78rem; font-weight: 700; background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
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
            <section class="panel">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <div>
                        <h1 class="h4 mb-1">Flagged Halls</h1>
                        <p class="text-muted mb-0">Halls currently marked as not available.</p>
                    </div>
                    <a class="btn btn-outline-secondary btn-sm" href="admin-halls.php">Manage All Halls</a>
                </div>

                <?php if ($statusMessage): ?>
                    <div class="alert <?php echo $statusKind === 'ok' ? 'alert-success' : 'alert-danger'; ?>" role="alert">
                        <?php echo htmlspecialchars($statusMessage, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Hall</th>
                                <th>Location</th>
                                <th>Capacity</th>
                                <th>Rate</th>
                                <th>Status</th>
                                <th>Bookings</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($flaggedHalls)): ?>
                            <tr><td colspan="8" class="text-center text-muted py-3">No flagged halls right now.</td></tr>
                        <?php else: ?>
                            <?php foreach ($flaggedHalls as $index => $hall): ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><?php echo htmlspecialchars((string) $hall['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($hall['location'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo number_format((int) ($hall['capacity'] ?? 0)); ?></td>
                                    <td>Nu <?php echo number_format((float) ($hall['price'] ?? 0), 2); ?></td>
                                    <td><span class="status-chip"><i class="bi bi-exclamation-triangle"></i>Not Available</span></td>
                                    <td><?php echo number_format((int) ($hall['total_bookings'] ?? 0)); ?></td>
                                    <td>
                                        <div class="d-flex gap-2 flex-wrap">
                                            <a class="btn btn-sm btn-outline-secondary" href="admin-halls.php?edit_id=<?php echo (int) $hall['id']; ?>">Edit</a>
                                            <form method="post" class="mb-0">
                                                <input type="hidden" name="action" value="mark_available">
                                                <input type="hidden" name="hall_id" value="<?php echo (int) $hall['id']; ?>">
                                                <button class="btn btn-sm btn-success" type="submit">Mark Available</button>
                                            </form>
                                        </div>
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
</body>
</html>
