<?php

declare(strict_types=1);

require_once __DIR__ . '/notifications.php';

$currentNotificationUserId = current_user_id();
$currentNotificationRole = (string) (current_user_role() ?? '');

if (isset($_GET['mark_notifications_read']) && (string) $_GET['mark_notifications_read'] === '1') {
    mark_all_notifications_as_read($pdo, $currentNotificationUserId, $currentNotificationRole);
}

$dashboardNotifications = fetch_user_notifications($pdo, $currentNotificationUserId, $currentNotificationRole, 8);
$dashboardUnreadCount = count_unread_notifications($pdo, $currentNotificationUserId, $currentNotificationRole);

$activeDashboardTab = $activeDashboardTab ?? 'overview';
?>
<section class="dashboard-ribbon-wrap">
    <div class="container">
        <div class="dashboard-ribbon" role="navigation" aria-label="Dashboard quick navigation">
            <div class="dashboard-ribbon-left">
                <span class="dashboard-ribbon-brand">Dashboard</span>
                <a class="dashboard-tab <?php echo $activeDashboardTab === 'overview' ? 'active' : ''; ?>" href="dashboard-index.php"><i class="bi bi-speedometer2"></i>Overview</a>
                <a class="dashboard-tab <?php echo $activeDashboardTab === 'reports' ? 'active' : ''; ?>" href="dashboard-reports.php"><i class="bi bi-bar-chart-line-fill"></i>Reports</a>
            </div>
            <div class="dashboard-ribbon-right">
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle d-inline-flex align-items-center" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-bell"></i>
                        <span class="ms-1">Notifications</span>
                        <?php if ($dashboardUnreadCount > 0): ?>
                            <span class="badge rounded-pill text-bg-danger ms-1"><?php echo (int) $dashboardUnreadCount; ?></span>
                        <?php endif; ?>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end p-0" style="min-width: 360px; max-width: 92vw;">
                        <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                            <strong style="font-size: 0.9rem;">Latest Updates</strong>
                            <a href="?mark_notifications_read=1" style="font-size: 0.78rem; text-decoration: none;">Mark all read</a>
                        </div>
                        <?php if (empty($dashboardNotifications)): ?>
                            <div class="px-3 py-3 text-muted" style="font-size: 0.86rem;">No notifications yet.</div>
                        <?php else: ?>
                            <?php foreach ($dashboardNotifications as $notification): ?>
                                <?php
                                $notificationLink = trim((string) ($notification['link_url'] ?? ''));
                                $isUnread = (int) ($notification['is_read'] ?? 0) === 0;
                                ?>
                                <a class="dropdown-item px-3 py-2" href="<?php echo htmlspecialchars($notificationLink !== '' ? $notificationLink : '#', ENT_QUOTES, 'UTF-8'); ?>">
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <span style="font-weight: 600; font-size: 0.84rem; color: #111827;">
                                            <?php echo htmlspecialchars((string) ($notification['title'] ?? 'Notification'), ENT_QUOTES, 'UTF-8'); ?>
                                            <?php if ($isUnread): ?><span class="badge text-bg-success ms-1" style="font-size: 0.66rem;">New</span><?php endif; ?>
                                        </span>
                                        <small style="color: #6b7280; white-space: nowrap;"><?php echo htmlspecialchars(format_notification_age((string) ($notification['created_at'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></small>
                                    </div>
                                    <div style="font-size: 0.79rem; color: #4b5563; line-height: 1.4; margin-top: 0.2rem;">
                                        <?php echo htmlspecialchars((string) ($notification['message'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <span class="dashboard-user-chip"><strong><?php echo htmlspecialchars(current_user_display_role(), ENT_QUOTES, 'UTF-8'); ?></strong> (logged in)</span>
                <a class="dashboard-logout" href="logout.php">Logout</a>
            </div>
        </div>
    </div>
</section>
