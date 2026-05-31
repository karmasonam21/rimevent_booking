<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/status.php';

require_login();

// Get current user ID and verify it's valid
$userId = (int) current_user_id();
if ($userId <= 0) {
    header('Location: login.php');
    exit;
}

$userName = current_user_display_name();
$userRole = current_user_role();

// Redirect non-regular users to their appropriate dashboards
if ($userRole && in_array((string) $userRole, ['admin', 'admin_state_manager', 'director'], true)) {
    header('Location: dashboard-index.php');
    exit;
}
if ((string) $userRole === 'guard') {
    header('Location: guard-home.php');
    exit;
}
if ((string) $userRole === 'accountant') {
    header('Location: dashboard.php');
    exit;
}

// Fetch user's booking statistics
$statsStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_bookings,
        SUM(CASE WHEN LOWER(status) IN ('approved', 'confirmed', 'paid', 'payment_confirmed') THEN 1 ELSE 0 END) AS approved_bookings,
        SUM(CASE WHEN LOWER(status) = 'pending' THEN 1 ELSE 0 END) AS pending_bookings
     FROM bookings
     WHERE user_id = ?"
);
$statsStmt->execute([$userId]);
$stats = $statsStmt->fetch();

$totalBookings = (int) ($stats['total_bookings'] ?? 0);
$approvedBookings = (int) ($stats['approved_bookings'] ?? 0);
$pendingBookings = (int) ($stats['pending_bookings'] ?? 0);

// Fetch recent bookings
$bookingsStmt = $pdo->prepare(
    "SELECT b.id, b.event_date, COALESCE(b.end_date, b.event_date) AS end_date, b.event_time, b.total_price, b.status, b.created_at, h.name AS hall_name, h.location, p.payment_status
     FROM bookings b
     INNER JOIN halls h ON h.id = b.hall_id
     LEFT JOIN (
         SELECT p1.*
         FROM payments p1
         INNER JOIN (
             SELECT booking_id, MAX(id) AS max_id
             FROM payments
             GROUP BY booking_id
         ) latest_payment ON latest_payment.booking_id = p1.booking_id AND latest_payment.max_id = p1.id
     ) p ON p.booking_id = b.id
     WHERE b.user_id = :user_id AND b.event_date >= CURDATE() AND b.event_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
     ORDER BY b.created_at DESC, b.id DESC
     LIMIT 10"
);
$bookingsStmt->execute([':user_id' => $userId]);
$bookings = $bookingsStmt->fetchAll();

$bookNowUrl = 'book.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="navbar.css">
    <style>
        :root {
            --rim-green: #58b947;
            --rim-dark: #0f1727;
            --rim-light-dark: #1a1d2e;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: "Times New Roman", Times, serif;
            background: #ffffff;
            color: #111827;
            min-height: 100vh;
        }

        .page-wrap {
            padding: 7rem 1.5rem 2rem;
            min-height: 100vh;
        }

        .container {
            max-width: 1200px;
        }

        .welcome-section {
            margin-bottom: 3rem;
        }

        .welcome-heading {
            font-size: 1.8rem;
            font-weight: 400;
            letter-spacing: 0.03em;
            color: #111827;
            margin-bottom: 0.5rem;
        }

        .welcome-subtext {
            font-size: 0.95rem;
            color: #6b7280;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
        }

        .stat-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            transition: all 0.3s ease;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }

        .stat-card:hover {
            background: #f9fafb;
            border-color: #d1d5db;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            transform: translateY(-2px);
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            background: #f0fdf4;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 0.75rem;
            color: var(--rim-green);
        }

        .stat-value {
            font-size: 1.8rem;
            font-weight: 600;
            color: #111827;
            margin-bottom: 0.25rem;
        }

        .stat-label {
            font-size: 0.75rem;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }

        .bookings-section {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .section-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #111827;
            margin-bottom: 1rem;
            padding-bottom: 0.75rem;
            border-bottom: 2px solid #e5e7eb;
        }

        .bookings-table {
            width: 100%;
            border-collapse: collapse;
        }

        .bookings-table thead {
            background: rgba(0, 0, 0, 0.2);
        }

        .bookings-table th {
            padding: 0.75rem;
            color: #6b7280;
            font-weight: 600;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            border-bottom: 1px solid #e5e7eb;
            background: #f9fafb;
        }

        .bookings-table td {
            padding: 0.75rem;
            border-bottom: 1px solid #e5e7eb;
            color: #374151;
            font-size: 0.9rem;
        }

        .bookings-table tbody tr:hover {
            background: #f9fafb;
        }

        .event-name {
            font-weight: 600;
            color: #111827;
        }

        .hall-name {
            color: #6b7280;
            font-size: 0.85rem;
        }

        .date-time {
            color: #374151;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .status-approved {
            background: rgba(34, 197, 94, 0.2);
            color: #22c55e;
            border: 1px solid rgba(34, 197, 94, 0.3);
        }

        .status-pending {
            background: rgba(251, 191, 36, 0.2);
            color: #fbbf24;
            border: 1px solid rgba(251, 191, 36, 0.3);
        }

        .status-cancelled {
            background: rgba(239, 68, 68, 0.2);
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.3);
        }

        .status-paid {
            background: rgba(59, 130, 246, 0.2);
            color: #3b82f6;
            border: 1px solid rgba(59, 130, 246, 0.3);
        }

        .status-confirmed {
            background: rgba(88, 185, 71, 0.2);
            color: #58b947;
            border: 1px solid rgba(88, 185, 71, 0.3);
        }

        .no-bookings {
            text-align: center;
            padding: 2rem;
            color: #9ca3af;
        }

        .no-bookings i {
            font-size: 2.5rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        .book-now-btn {
            background: var(--rim-green);
            color: #fff;
            padding: 0.7rem 1.5rem;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            display: inline-block;
            transition: all 0.3s ease;
            border: 2px solid var(--rim-green);
        }

        .book-now-btn:hover {
            background: transparent;
            color: var(--rim-green);
        }

        .table-responsive-wrapper {
            overflow-x: auto;
        }

        @media (max-width: 768px) {
            .welcome-heading {
                font-size: 1.8rem;
            }

            .page-wrap {
                padding: 7rem 1rem 2rem;
            }

            .bookings-table {
                font-size: 0.85rem;
            }

            .bookings-table th,
            .bookings-table td {
                padding: 0.7rem;
            }

            .stat-card {
                padding: 1.5rem;
            }

            .stat-value {
                font-size: 1.8rem;
            }
        }
    </style>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    
    <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="home.php">
                <span class="rim-logo-mark"></span>
                <span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span>
            </a>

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
                <?php $activePage = 'dashboard'; ?>
                <?php require __DIR__ . '/student-navbar-links.php'; ?>
            </div>
        </div>
    </nav>

    <div class="page-wrap">
        <div class="container">
            <!-- Welcome Section -->
            <div class="welcome-section">
                <h1 class="welcome-heading">Welcome, <?php echo htmlspecialchars(explode(' ', $userName)[0], ENT_QUOTES, 'UTF-8'); ?> 👋</h1>
                <p class="welcome-subtext">Manage your hall bookings and events</p>
            </div>

            <!-- Stats Grid -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-calendar-check"></i>
                    </div>
                    <div class="stat-value"><?php echo $totalBookings; ?></div>
                    <div class="stat-label">Total Bookings</div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-check-circle"></i>
                    </div>
                    <div class="stat-value"><?php echo $approvedBookings; ?></div>
                    <div class="stat-label">Approved</div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                    <div class="stat-value"><?php echo $pendingBookings; ?></div>
                    <div class="stat-label">Pending</div>
                </div>
            </div>

            <!-- Recent Bookings Section -->
            <div class="bookings-section">
                <h2 class="section-title">My Recent Bookings</h2>
                
                <?php if (empty($bookings)): ?>
                    <div class="no-bookings">
                        <i class="bi bi-inbox"></i>
                        <p>No bookings yet</p>
                        <a href="<?php echo htmlspecialchars($bookNowUrl, ENT_QUOTES, 'UTF-8'); ?>" class="book-now-btn">Book a Hall</a>
                    </div>
                <?php else: ?>
                    <div class="table-responsive-wrapper">
                        <table class="bookings-table">
                            <thead>
                                <tr>
                                    <th>Event</th>
                                    <th>Hall</th>
                                    <th>Booking Date</th>
                                    <th>Event Date</th>
                                    <th>Day</th>
                                    <th>Time</th>
                                    <th>Payment</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $booking): ?>
                                    <tr>
                                        <td>
                                            <a href="my-bookings.php" style="text-decoration: none; color: inherit;">
                                                <div class="event-name"><?php echo htmlspecialchars($booking['hall_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                            </a>
                                        </td>
                                        <td>
                                            <div class="hall-name"><?php echo htmlspecialchars($booking['location'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                                        </td>
                                        <td>
                                            <div class="date-time"><?php echo !empty($booking['created_at']) ? date('d M Y', strtotime($booking['created_at'])) : '-'; ?></div>
                                        </td>
                                        <td>
                                            <div class="date-time"><?php echo date('d M Y', strtotime($booking['event_date'])); ?></div>
                                        </td>
                                        <td>
                                            <div class="date-time"><?php echo !empty($booking['event_date']) ? date('l', strtotime($booking['event_date'])) : '-'; ?></div>
                                        </td>
                                        <td>
                                            <div class="date-time"><?php echo htmlspecialchars($booking['event_time'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        </td>
                                        <td>
                                            <?php
                                                $dashboardBookingStatus = strtolower(trim((string) ($booking['status'] ?? '')));
                                                $dashboardPaymentStatus = strtolower(trim((string) ($booking['payment_status'] ?? '')));
                                                $dashboardRequiresPayment = (float) ($booking['total_price'] ?? 0) > 0;
                                            ?>
                                            <?php if (!$dashboardRequiresPayment || (in_array($dashboardBookingStatus, ['pending', 'pending_admin_approval', 'pending_admin_review'], true) && $dashboardPaymentStatus === '')): ?>
                                                <span class="date-time">-</span>
                                            <?php elseif ($dashboardBookingStatus === 'payment_submitted' || $dashboardPaymentStatus === 'payment submitted'): ?>
                                                <span class="status-badge status-pending">PAYMENT UNDER VERIFICATION</span>
                                            <?php elseif (in_array($dashboardBookingStatus, ['payment_requested', 'payment_pending', 'pending_payment'], true)): ?>
                                                <span class="status-badge status-pending">PENDING PAYMENT</span>
                                            <?php else: ?>
                                                <span class="status-badge <?php echo status_in((string) ($booking['payment_status'] ?? ''), PAYMENT_STATUS_APPROVED) ? 'status-confirmed' : 'status-pending'; ?>">
                                                    <?php echo htmlspecialchars(payment_status_label((string) ($booking['payment_status'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php
                                                $dashboardStatus = strtolower(trim((string) ($booking['status'] ?? '')));
                                                $dashboardStatusLabel = in_array($dashboardStatus, ['approved', 'confirmed'], true) ? 'Booking Confirmed' : ucwords(str_replace('_', ' ', $dashboardStatus));
                                                $dashboardStatusClass = in_array($dashboardStatus, ['approved', 'confirmed'], true) ? 'confirmed' : $dashboardStatus;
                                            ?>
                                            <span class="status-badge status-<?php echo htmlspecialchars($dashboardStatusClass, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo htmlspecialchars($dashboardStatusLabel, ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>
