<?php

require_once __DIR__ . '/notifications.php';

$activePage = $activePage ?? '';
$notifUserId = function_exists('current_user_id') ? current_user_id() : null;
$notifRole = function_exists('current_user_role') ? (string) current_user_role() : '';
$notifList = [];
$notifUnread = 0;

if (!isset($pdo)) {
    try {
        require_once __DIR__ . '/db.php';
    } catch (Throwable $e) {
        $pdo = null;
    }
}

if (isset($pdo) && $pdo instanceof PDO) {
    $notifList = fetch_user_notifications($pdo, $notifUserId, $notifRole, 8, true);
    $notifUnread = count_unread_notifications($pdo, $notifUserId, $notifRole);
}

if (isset($_SESSION['force_unread_count'])) {
    $notifUnread = (int) $_SESSION['force_unread_count'];
    unset($_SESSION['force_unread_count']);
}
?>
<li class="nav-item dropdown rim-notification-root">
    <a class="nav-link position-relative<?php echo $activePage === 'notifications' ? ' active' : ''; ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" title="Notifications">
        <i class="bi bi-bell"></i>
        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger rim-notification-badge" <?php echo $notifUnread > 0 ? '' : 'hidden'; ?>>
            <?php echo $notifUnread > 99 ? '99+' : (int) $notifUnread; ?>
        </span>
    </a>
    <ul class="dropdown-menu dropdown-menu-end rim-notifications-menu" data-notification-menu>
        <li><h6 class="dropdown-header">New Notifications</h6></li>
        <li data-empty-state <?php echo empty($notifList) ? '' : 'hidden'; ?>><span class="dropdown-item-text text-center notif-empty">No new notifications</span></li>
        <?php foreach ($notifList as $n): ?>
            <?php [$iconClass, $toneClass] = notification_icon_class($n['type'] ?? null); ?>
            <li data-notification-row="<?php echo (int) $n['id']; ?>">
                <a class="dropdown-item notification notification-link unread" href="notifications-redirect.php?notification_id=<?php echo (int) $n['id']; ?>" data-notification-id="<?php echo (int) $n['id']; ?>">
                    <span class="notif-icon <?php echo htmlspecialchars($toneClass, ENT_QUOTES, 'UTF-8'); ?>"><i class="bi <?php echo htmlspecialchars($iconClass, ENT_QUOTES, 'UTF-8'); ?>"></i></span>
                    <span class="notif-copy">
                        <span class="notif-title"><?php echo htmlspecialchars(substr((string) ($n['title'] ?? 'Notification'), 0, 70), ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="notif-message"><?php echo htmlspecialchars(substr((string) ($n['message'] ?? ''), 0, 95), ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="notif-time"><?php echo htmlspecialchars(format_notification_age((string) ($n['created_at'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></span>
                    </span>
                </a>
            </li>
        <?php endforeach; ?>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item text-center notif-view-all" href="notifications-page.php">View All Notifications</a></li>
    </ul>
</li>
<script>
(function () {
    if (window.RimNotificationsLoaded) return;
    window.RimNotificationsLoaded = true;

    function badge() {
        return document.querySelector('.rim-notification-badge');
    }

    function setBadge(count) {
        var b = badge();
        if (!b) return;
        count = Number(count) || 0;
        if (count > 0) {
            b.hidden = false;
            b.textContent = count > 99 ? '99+' : String(count);
        } else {
            b.hidden = true;
            b.textContent = '0';
        }
    }

    function currentCount() {
        var b = badge();
        if (!b || b.hidden) return 0;
        var value = parseInt(b.textContent, 10);
        return isNaN(value) ? 0 : value;
    }

    function iconFor(type) {
        type = String(type || '').toLowerCase();
        if (type === 'approved') return ['bi-check-circle-fill', 'notif-icon-approved'];
        if (type === 'rejected') return ['bi-x-circle-fill', 'notif-icon-rejected'];
        if (type === 'payment_confirmed') return ['bi-credit-card-2-front-fill', 'notif-icon-payment'];
        if (type === 'new_booking') return ['bi-calendar-plus-fill', 'notif-icon-booking'];
        return ['bi-bell-fill', 'notif-icon-general'];
    }

    function escapeHtml(value) {
        return String(value || '').replace(/[&<>"']/g, function (ch) {
            return ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'})[ch];
        });
    }

    function emptyState() {
        return document.querySelector('[data-empty-state]');
    }

    function renderUnread(notifications, unreadCount) {
        var menu = document.querySelector('[data-notification-menu]');
        if (!menu) return;
        setBadge(unreadCount);

        menu.querySelectorAll('[data-notification-row]').forEach(function (node) { node.remove(); });
        var divider = menu.querySelector('.dropdown-divider');
        var empty = emptyState();

        if (!notifications.length) {
            if (empty) empty.hidden = false;
            return;
        }

        if (empty) empty.hidden = true;
        notifications.forEach(function (n) {
            var icon = iconFor(n.type);
            var li = document.createElement('li');
            li.setAttribute('data-notification-row', n.id);
            li.innerHTML =
                '<a class="dropdown-item notification notification-link unread" href="notifications-redirect.php?notification_id=' + encodeURIComponent(n.id) + '" data-notification-id="' + encodeURIComponent(n.id) + '">' +
                    '<span class="notif-icon ' + icon[1] + '"><i class="bi ' + icon[0] + '"></i></span>' +
                    '<span class="notif-copy">' +
                        '<span class="notif-title">' + escapeHtml(n.title).slice(0, 70) + '</span>' +
                        '<span class="notif-message">' + escapeHtml(n.message).slice(0, 95) + '</span>' +
                        '<span class="notif-time">' + escapeHtml(n.age) + '</span>' +
                    '</span>' +
                '</a>';
            menu.insertBefore(li, divider ? divider.parentElement : null);
        });
    }

    function refreshNotifications() {
        fetch('api-notifications.php?action=list_unread', {headers: {'Accept': 'application/json'}})
            .then(function (response) { return response.ok ? response.json() : null; })
            .then(function (data) {
                if (!data || !data.success) return;
                renderUnread(data.notifications || [], data.unread_count || 0);
            })
            .catch(function () {});
    }

    function markRead(notificationId, row) {
        if (row) {
            row.style.transition = 'opacity 160ms ease, transform 160ms ease';
            row.style.opacity = '0';
            row.style.transform = 'translateX(8px)';
            window.setTimeout(function () {
                row.remove();
                var menu = document.querySelector('[data-notification-menu]');
                if (menu && !menu.querySelector('[data-notification-row]') && emptyState()) {
                    emptyState().hidden = false;
                }
            }, 170);
        }
        setBadge(Math.max(0, currentCount() - 1));

        var body = new URLSearchParams();
        body.set('action', 'mark_notification_read');
        body.set('notification_id', notificationId);
        fetch('api-mark-notification-read.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json'},
            body: body.toString()
        }).then(function (response) { return response.json(); })
          .then(function (data) {
              if (data && data.success) {
                  setBadge(data.unread_count || 0);
                  try { localStorage.setItem('rim_notifications_changed', String(Date.now())); } catch (e) {}
              }
          }).catch(function () {});
    }

    document.addEventListener('click', function (event) {
        var link = event.target.closest('.notification-link[data-notification-id]');
        if (!link) return;
        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();
        var row = link.closest('[data-notification-row]');
        var href = link.getAttribute('href');
        var notificationId = link.getAttribute('data-notification-id');
        document.querySelectorAll('.notification.active').forEach(function (activeNotification) {
            activeNotification.classList.remove('active');
        });
        link.classList.add('active');
        markRead(notificationId, row);
        window.setTimeout(function () {
            window.location.href = href;
        }, 120);
    });

    function highlightBookingFromUrl() {
        var params = new URLSearchParams(window.location.search);
        var id = params.get('highlight_booking');
        if (!id) return;
        var escapedId = window.CSS && CSS.escape ? CSS.escape(id) : String(id).replace(/"/g, '\\"');
        var target = document.getElementById('booking-' + id) || document.querySelector('[data-booking-id="' + escapedId + '"]');
        if (!target) return;
        target.scrollIntoView({behavior: 'smooth', block: 'center'});
        target.classList.add('rim-booking-highlight');
        window.setTimeout(function () {
            target.classList.add('rim-booking-highlight-fade');
        }, 3600);
        window.setTimeout(function () {
            target.classList.remove('rim-booking-highlight', 'rim-booking-highlight-fade', 'highlight-row');
        }, 6200);
    }

    document.addEventListener('DOMContentLoaded', function () {
        highlightBookingFromUrl();
        window.setInterval(refreshNotifications, 3000);
    });

    window.addEventListener('storage', function (event) {
        if (event.key === 'rim_notifications_changed') {
            refreshNotifications();
        }
    });
})();
</script>
