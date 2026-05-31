<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/notifications.php';

require_login();

$userId = current_user_id();
$userRole = current_user_role();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_all_read'])) {
    mark_all_notifications_as_read($pdo, $userId, $userRole);
    header('Location: notifications-page.php');
    exit;
}

$allNotifications = fetch_user_notifications($pdo, $userId, $userRole, 200, false);
$unreadCount = count_unread_notifications($pdo, $userId, $userRole);
$activePage = 'notifications';
$isAccountant = (string) current_user_role() === 'accountant';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications | RIM Event Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <?php if ($isAccountant): ?>
        <link rel="stylesheet" href="accountant-navbar.css?v=20260522">
    <?php else: ?>
        <link rel="stylesheet" href="navbar.css?v=20260522">
    <?php endif; ?>
    <style>
        body { font-family: "Times New Roman", Times, serif; background: #f3f4f6; color: #111827; min-height: 100vh; }
        .page-wrap { padding: 7rem 1.5rem 2rem; }
        .notifications-shell { max-width: 880px; margin: 0 auto; }
        .notifications-header { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: 1.2rem; padding-bottom: 1rem; border-bottom: 1px solid #e5e7eb; }
        .notifications-header h1 { font-size: 1.8rem; font-weight: 600; margin: 0; }
        .notification-card { display: grid; grid-template-columns: 42px minmax(0, 1fr); gap: 0.9rem; background: #fff; border: 1px solid #dbe3ee; border-left: 4px solid #58b947; border-radius: 8px; padding: 1rem; margin-bottom: 0.75rem; color: inherit; text-decoration: none; transition: background-color 0.22s ease, border-color 0.22s ease, color 0.22s ease, transform 0.18s ease, box-shadow 0.18s ease, opacity 0.18s ease; }
        .notification-card:hover { transform: translateX(4px); box-shadow: 0 12px 24px rgba(15, 23, 42, 0.1); }
        .notification-card.is-read { opacity: 0.62; border-left-color: #cbd5e1; background: #fff; }
        .notification.active { background: #28a745; border-color: #28a745; color: #fff; opacity: 1; }
        .notification.active:hover { box-shadow: 0 14px 28px rgba(40, 167, 69, 0.28); }
        .notification-icon { width: 36px; height: 36px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 1.05rem; }
        .notif-icon-approved { color: #15803d; background: #dcfce7; }
        .notif-icon-rejected { color: #b91c1c; background: #fee2e2; }
        .notif-icon-payment { color: #1d4ed8; background: #dbeafe; }
        .notif-icon-booking { color: #b45309; background: #fef3c7; }
        .notif-icon-general { color: #475569; background: #e2e8f0; }
        .notification-title { font-weight: 700; margin-bottom: 0.25rem; color: #0f172a; }
        .notification-message { color: #475569; line-height: 1.45; margin-bottom: 0.45rem; }
        .notification-meta { display: flex; justify-content: space-between; flex-wrap: wrap; gap: 0.6rem; color: #64748b; font-size: 0.85rem; }
        .notification.active .notification-title,
        .notification.active .notification-message,
        .notification.active .notification-meta { color: #fff; }
        .notification.active .unread-dot { background: #fff; }
        .unread-dot { width: 8px; height: 8px; border-radius: 50%; background: #58b947; display: inline-block; margin-left: 0.35rem; }
        .btn-mark-all { background: #58b947; color: #fff; border: 0; border-radius: 6px; padding: 0.5rem 1rem; }
        .btn-mark-all:hover { background: #3f9633; color: #fff; }
        .no-notifications { text-align: center; padding: 3rem 1rem; color: #64748b; background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; }
        .no-notifications i { font-size: 2.6rem; color: #cbd5e1; margin-bottom: 0.6rem; }
    </style>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>

    <?php if ($isAccountant): ?>
        <?php require __DIR__ . '/accountant-navbar.php'; ?>
    <?php elseif (in_array((string) current_user_role(), ['guard', 'gured'], true)): ?>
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
                    <?php require __DIR__ . '/public-navbar-links.php'; ?>
                </div>
            </div>
        </nav>
    <?php endif; ?>

    <main class="page-wrap">
        <div class="notifications-shell">
            <div class="notifications-header">
                <div>
                    <h1>Notifications</h1>
                    <div class="text-muted">Newest notifications are shown first.</div>
                </div>
                <div class="text-end">
                    <span class="badge <?php echo $unreadCount > 0 ? 'bg-danger' : 'bg-secondary'; ?> me-2"><?php echo (int) $unreadCount; ?> unread</span>
                    <?php if ($unreadCount > 0): ?>
                        <form method="post" class="d-inline">
                            <input type="hidden" name="mark_all_read" value="1">
                            <button type="submit" class="btn-mark-all">Mark All Read</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (empty($allNotifications)): ?>
                <div class="no-notifications">
                    <i class="bi bi-inbox"></i>
                    <p class="mb-1">No notifications yet</p>
                    <small>You will see booking and payment updates here.</small>
                </div>
            <?php else: ?>
                <?php foreach ($allNotifications as $notif): ?>
                    <?php
                        [$iconClass, $toneClass] = notification_icon_class($notif['type'] ?? null);
                        $isRead = (int) ($notif['is_read'] ?? 0) === 1;
                    ?>
                    <a class="notification notification-card <?php echo $isRead ? 'is-read' : 'is-unread'; ?>" href="notifications-redirect.php?notification_id=<?php echo (int) $notif['id']; ?>" data-notification-id="<?php echo (int) $notif['id']; ?>">
                        <span class="notification-icon <?php echo htmlspecialchars($toneClass, ENT_QUOTES, 'UTF-8'); ?>"><i class="bi <?php echo htmlspecialchars($iconClass, ENT_QUOTES, 'UTF-8'); ?>"></i></span>
                        <span>
                            <span class="notification-title">
                                <?php echo htmlspecialchars((string) ($notif['title'] ?? 'Notification'), ENT_QUOTES, 'UTF-8'); ?>
                                <?php if (!$isRead): ?><span class="unread-dot"></span><?php endif; ?>
                            </span>
                            <span class="notification-message d-block"><?php echo htmlspecialchars((string) ($notif['message'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="notification-meta">
                                <span><?php echo htmlspecialchars(format_notification_age((string) ($notif['created_at'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if (!empty($notif['related_booking_id'])): ?><span>Booking #<?php echo (int) $notif['related_booking_id']; ?></span><?php endif; ?>
                            </span>
                        </span>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var notificationRedirectTimer = null;

            document.querySelectorAll('.notification').forEach(function (notification) {
                notification.addEventListener('click', function (event) {
                    event.preventDefault();
                    var href = notification.getAttribute('href');

                    if (notificationRedirectTimer) {
                        window.clearTimeout(notificationRedirectTimer);
                    }

                    document.querySelectorAll('.notification.active').forEach(function (activeNotification) {
                        activeNotification.classList.remove('active');
                    });
                    notification.classList.add('active');

                    notificationRedirectTimer = window.setTimeout(function () {
                        if (href) {
                            window.location.href = href;
                        }
                    }, 15000);
                });
            });
        });
    </script>
</body>
</html>
