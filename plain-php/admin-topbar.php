<?php

declare(strict_types=1);

require_once __DIR__ . '/notifications.php';

$currentNotificationUserId = current_user_id();
$currentNotificationRole = (string) (current_user_role() ?? '');

if (isset($_GET['mark_notifications_read']) && (string) $_GET['mark_notifications_read'] === '1') {
    mark_all_notifications_as_read($pdo, $currentNotificationUserId, $currentNotificationRole);
}

$adminNotifications = fetch_user_notifications($pdo, $currentNotificationUserId, $currentNotificationRole, 8);
$adminUnreadCount = count_unread_notifications($pdo, $currentNotificationUserId, $currentNotificationRole);

$activeAdminTab = $activeAdminTab ?? 'dashboard';
?>
<section class="admin-ribbon-wrap">
    <div class="container">
        <div class="admin-ribbon" role="navigation" aria-label="Admin quick navigation">
            <div class="admin-ribbon-left">
                <span class="admin-ribbon-brand">Admin Control</span>
                <a class="admin-tab <?php echo $activeAdminTab === 'users' ? 'active' : ''; ?>" href="admin-users.php"><i class="bi bi-people-fill"></i>Users</a>
                <a class="admin-tab <?php echo $activeAdminTab === 'add-halls' ? 'active' : ''; ?>" href="admin-halls.php"><i class="bi bi-plus-lg"></i>Add Halls</a>
                <a class="admin-tab <?php echo $activeAdminTab === 'events' ? 'active' : ''; ?>" href="admin-events.php"><i class="bi bi-calendar-event"></i>Events</a>
                <a class="admin-tab <?php echo $activeAdminTab === 'flagged-halls' ? 'active' : ''; ?>" href="admin-flagged-halls.php"><i class="bi bi-building-exclamation"></i>Flagged Halls</a>
                <a class="admin-tab <?php echo $activeAdminTab === 'flagged' ? 'active' : ''; ?>" href="admin-flagged.php"><i class="bi bi-flag-fill"></i>Flagged Accounts</a>
                <a class="admin-tab <?php echo $activeAdminTab === 'reports' ? 'active' : ''; ?>" href="admin-reports.php"><i class="bi bi-bar-chart-line-fill"></i>Reports</a>
                <a class="admin-tab <?php echo $activeAdminTab === 'dashboard' ? 'active' : ''; ?>" href="dashboard-index.php"><i class="bi bi-speedometer2"></i>Dashboard</a>
            </div>
            <div class="admin-ribbon-right">
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-light dropdown-toggle d-inline-flex align-items-center" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-bell"></i>
                        <span class="ms-1">Notifications</span>
                        <?php if ($adminUnreadCount > 0): ?>
                            <span class="badge rounded-pill text-bg-danger ms-1"><?php echo (int) $adminUnreadCount; ?></span>
                        <?php endif; ?>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end p-0" style="min-width: 360px; max-width: 92vw;">
                        <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                            <strong style="font-size: 0.9rem;">Latest Updates</strong>
                            <a href="?mark_notifications_read=1" style="font-size: 0.78rem; text-decoration: none;">Mark all read</a>
                        </div>
                        <?php if (empty($adminNotifications)): ?>
                            <div class="px-3 py-3 text-muted" style="font-size: 0.86rem;">No notifications yet.</div>
                        <?php else: ?>
                            <?php foreach ($adminNotifications as $notification): ?>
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
                <span class="admin-user-chip"><strong><?php echo htmlspecialchars(current_user_display_role(), ENT_QUOTES, 'UTF-8'); ?></strong> (logged in)</span>
                <a class="admin-logout" href="logout.php">Logout</a>
            </div>
        </div>
    </div>
</section>
