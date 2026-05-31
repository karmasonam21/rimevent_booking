<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

require_login();

if (!in_array((string) current_user_role(), ['admin', 'admin_state_manager', 'accountant'], true)) {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$activeAdminTab = 'reports';
$activePage = 'reports';
$isAccountant = (string) current_user_role() === 'accountant';

$stats = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM users) AS users_count,
        (SELECT COUNT(*) FROM halls) AS halls_count,
        (SELECT COUNT(*) FROM bookings) AS bookings_count,
        (SELECT COUNT(*) FROM bookings WHERE status = 'pending') AS pending_count,
        (SELECT COUNT(*) FROM bookings WHERE status IN ('approved', 'confirmed', 'completed', 'finished', 'paid', 'payment_confirmed')) AS approved_count,
        (SELECT COUNT(*) FROM bookings WHERE status IN ('cancelled', 'canceled', 'booking_cancelled', 'rejected')) AS issue_count"
)->fetch();

$recent = $pdo->query(
    "SELECT b.id, b.event_date, b.event_time, b.status, b.total_price, u.name AS user_name, h.name AS hall_name
     FROM bookings b
     JOIN users u ON u.id = b.user_id
     JOIN halls h ON h.id = b.hall_id
     ORDER BY b.created_at DESC, b.id DESC
     LIMIT 10"
)->fetchAll();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="admin-ui.css">
    <?php if ($isAccountant): ?>
        <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <?php endif; ?>
    <style>
        body { margin: 0; font-family: "Times New Roman", Times, serif; background: #f3f4f6; color: #111827; }
        .rim-navbar { background: rgba(0, 0, 0, 0.55); border-bottom: 1px solid rgba(255,255,255,0.12); backdrop-filter: blur(3px); }
        .rim-logo-mark { width: 44px; height: 28px; display: inline-block; background-image: url('images/logo.png'); background-size: contain; background-position: center; background-repeat: no-repeat; }
        .rim-brand-text { font-size: 0.8rem; letter-spacing: 0.09em; text-transform: uppercase; line-height: 1; }
        .rim-navbar .navbar-brand, .rim-navbar .nav-link { color: #fff; }
        .page-wrap { padding: 6.2rem 0 2.2rem; }
        .panel { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 1rem; box-shadow: 0 6px 16px rgba(15,23,42,0.06); }
        .stat-card { background:#fff; border:1px solid #e5e7eb; border-left:4px solid #58b947; border-radius:12px; padding:0.9rem; height:100%; }
        .stat-label { color:#6b7280; text-transform:uppercase; letter-spacing:0.06em; font-size:0.72rem; margin-bottom:0.25rem; }
        .stat-value { margin:0; font-size:1.55rem; }
        .page-head { margin-bottom: 1.2rem; }
        .page-title { margin: 0; font-size: 1.9rem; font-weight: 400; color: #0f172a; }
        .page-subtitle { margin: .4rem 0 0; color: #64748b; line-height: 1.6; max-width: 50rem; }
    </style>
    <link rel="stylesheet" href="navbar.css">
</head>
<body<?php echo $isAccountant ? ' class="accountant"' : ''; ?>>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php if ($isAccountant): ?>
        <?php require __DIR__ . '/accountant-navbar.php'; ?>
    <?php else: ?>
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
                    <?php require __DIR__ . '/admin-navbar-links.php'; ?>
                </div>
            </div>
        </nav>
    <?php endif; ?>

    <main class="page-wrap">
        <div class="container">
            <section class="page-head">
                <h1 class="page-title">Reports</h1>
                <p class="page-subtitle">Open financial, booking, transaction, refund, and expense report workspaces from the admin dashboard.</p>
            </section>

            <section class="mb-4">
                <div class="row g-3">
                    <div class="col-6 col-lg-2"><article class="stat-card"><p class="stat-label">Users</p><p class="stat-value"><?php echo number_format((int) ($stats['users_count'] ?? 0)); ?></p></article></div>
                    <div class="col-6 col-lg-2"><article class="stat-card"><p class="stat-label">Halls</p><p class="stat-value"><?php echo number_format((int) ($stats['halls_count'] ?? 0)); ?></p></article></div>
                    <div class="col-6 col-lg-2"><article class="stat-card"><p class="stat-label">Bookings</p><p class="stat-value"><?php echo number_format((int) ($stats['bookings_count'] ?? 0)); ?></p></article></div>
                    <div class="col-6 col-lg-2"><article class="stat-card"><p class="stat-label">Pending</p><p class="stat-value"><?php echo number_format((int) ($stats['pending_count'] ?? 0)); ?></p></article></div>
                    <div class="col-6 col-lg-2"><article class="stat-card"><p class="stat-label">Approved</p><p class="stat-value"><?php echo number_format((int) ($stats['approved_count'] ?? 0)); ?></p></article></div>
                    <div class="col-6 col-lg-2"><article class="stat-card"><p class="stat-label">Issues</p><p class="stat-value"><?php echo number_format((int) ($stats['issue_count'] ?? 0)); ?></p></article></div>
                </div>
            </section>
            <section class="panel mb-4">
                <div class="panel-heading">
                    <div><h2>Hall Reports</h2><p class="text-muted mb-0">Open the new hall analytics dashboard for utilization, revenue, MPH performance, and export-ready reporting.</p></div>
                    <a href="admin-hall-reports.php" class="btn btn-rim">Open Hall Reports</a>
                </div>
            </section>

            <section class="panel">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h4 mb-0">Recent Bookings</h2>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>User</th>
                                <th>Hall</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Status</th>
                                <th>Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($recent)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-3">No booking data yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recent as $i => $r): ?>
                                <tr>
                                    <td><?php echo $i + 1; ?></td>
                                    <td><?php echo htmlspecialchars((string) $r['user_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string) $r['hall_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((new DateTime($r['event_date']))->format('d/m/Y'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($r['event_time'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string) $r['status'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>Nu <?php echo number_format((float) $r['total_price'], 2); ?></td>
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

