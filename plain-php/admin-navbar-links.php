<?php

declare(strict_types=1);

$activePage = $activePage ?? '';
$bookNowUrl = $bookNowUrl ?? 'book.php';
$hallPages = ['halls', 'add-halls', 'manage-halls', 'flagged-halls'];
$reportPages = ['financial', 'report', 'reports', 'hall-reports', 'payment-report', 'transactions', 'refunds'];
$eventPages = ['events', 'admin-events'];
$isHallActive = in_array($activePage, $hallPages, true);
$isReportActive = in_array($activePage, $reportPages, true);
$subnavMode = $isReportActive ? 'reports' : 'halls';
$currentRole = (string) (function_exists('current_user_role') ? current_user_role() : '');
$isDirectorRole = $currentRole === 'director';
?>
<style>
    .admin-nav-stack { width: 100%; display: flex; flex-direction: column; align-items: flex-end; gap: 0; }
    .admin-main-nav { width: auto; margin-left: auto; justify-content: flex-end; }
    .admin-section-link { cursor: pointer; }
    .admin-subnav-row {
        position: fixed;
        left: 0;
        right: 0;
        top: 64px;
        z-index: 1029;
        min-height: 54px;
        background: rgba(17, 24, 39, 0.96);
        border-top: 1px solid rgba(255,255,255,0.08);
        border-bottom: 1px solid rgba(255,255,255,0.08);
        display: flex;
        align-items: center;
    }
    .admin-subnav-row[hidden] { display: none !important; }
    .admin-subnav-inner { width: 100%; max-width: 1320px; margin: 0 auto; padding: 0 1rem; display: flex; align-items: center; justify-content: flex-end; gap: 2rem; }
    .admin-subnav-links { display: flex; align-items: center; gap: 2rem; flex-wrap: wrap; }
    .admin-subnav-link { color: #f8fafc; text-decoration: none; font-weight: 700; }
    .admin-subnav-link:hover, .admin-subnav-link.active { color: #58b947; }
    body { padding-top: 54px; }
    @media (max-width: 991px) {
        .admin-subnav-row { position: static; min-height: auto; }
        .admin-nav-stack { align-items: stretch; }
        .admin-main-nav { width: 100%; margin-left: 0; align-items: flex-end; }
        .admin-subnav-inner { align-items: flex-end; flex-direction: column; gap: .6rem; padding: .8rem 1rem; }
        .admin-subnav-links { gap: .8rem 1.2rem; }
        body { padding-top: 0; }
    }
</style>
<div class="admin-nav-stack">
<?php if ($isDirectorRole): ?>
<ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1 admin-main-nav">
    <li class="nav-item"><a class="nav-link <?php echo $activePage === 'dashboard' ? 'active' : ''; ?>" href="dashboard-index.php">Dashboard</a></li>
    <li class="nav-item"><a class="nav-link <?php echo $activePage === 'directors' ? 'active' : ''; ?>" href="directors.php">Directors</a></li>
    <li class="nav-item"><a class="nav-link <?php echo in_array($activePage, $eventPages, true) ? 'active' : ''; ?>" href="events.php">Events</a></li>
    <li class="nav-item"><a class="nav-link <?php echo $isReportActive ? 'active' : ''; ?>" href="financial-report.php">Reports</a></li>

    <?php require_once __DIR__ . '/navbar-notifications.php'; ?>

    <li class="nav-item dropdown">
        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-person-circle me-1"></i><strong><?php echo htmlspecialchars(current_user_display_role(), ENT_QUOTES, 'UTF-8'); ?></strong>
        </a>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><span class="dropdown-item-text" style="color: #5bb863; font-weight: bold;"><?php echo htmlspecialchars(current_user_display_name(), ENT_QUOTES, 'UTF-8'); ?></span></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item <?php echo $activePage === 'profile' ? 'active' : ''; ?>" href="profile.php">My Profile</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="logout.php">Logout</a></li>
        </ul>
    </li>
</ul>
<div class="admin-subnav-row" data-admin-subnav-row <?php echo $isReportActive ? '' : 'hidden'; ?>>
    <div class="admin-subnav-inner">
        <div class="admin-subnav-links" data-admin-subnav="reports">
            <a class="admin-subnav-link <?php echo $activePage === 'financial' ? 'active' : ''; ?>" href="financial-report.php">Financial Reports</a>
            <a class="admin-subnav-link <?php echo $activePage === 'payment-report' ? 'active' : ''; ?>" href="payment-report.php">Payment Report</a>
            <a class="admin-subnav-link <?php echo $activePage === 'transactions' ? 'active' : ''; ?>" href="transaction-report.php">Transaction Reports</a>
            <a class="admin-subnav-link <?php echo $activePage === 'refunds' ? 'active' : ''; ?>" href="payment-refunds.php">Refund / Expense Reports</a>
        </div>
    </div>
</div>
</div>
<?php return; ?>
<?php endif; ?>
<ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1 admin-main-nav">
    <li class="nav-item"><a class="nav-link <?php echo $activePage === 'dashboard' ? 'active' : ''; ?>" href="dashboard-index.php">Dashboard</a></li>
    <li class="nav-item"><a class="nav-link admin-section-link <?php echo $isHallActive ? 'active' : ''; ?>" href="halls.php" data-admin-section="halls">Halls</a></li>
    <li class="nav-item"><a class="nav-link <?php echo in_array($activePage, $eventPages, true) ? 'active' : ''; ?>" href="admin-events.php">Events</a></li>
    <li class="nav-item"><a class="nav-link admin-section-link <?php echo $isReportActive ? 'active' : ''; ?>" href="financial-report.php" data-admin-section="reports">Reports</a></li>

    <!-- Notifications icon -->
    <?php require_once __DIR__ . '/navbar-notifications.php'; ?>

    <!-- Profile dropdown -->
    <li class="nav-item dropdown">
        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-person-circle me-1"></i><strong><?php echo htmlspecialchars(current_user_display_role(), ENT_QUOTES, 'UTF-8'); ?></strong>
        </a>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><span class="dropdown-item-text" style="color: #5bb863; font-weight: bold;"><?php echo htmlspecialchars(current_user_display_name(), ENT_QUOTES, 'UTF-8'); ?></span></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item <?php echo $activePage === 'profile' ? 'active' : ''; ?>" href="profile.php">My Profile</a></li>
            <li><a class="dropdown-item <?php echo $activePage === 'my-posts' ? 'active' : ''; ?>" href="my-posts.php">My Posts</a></li>
            <li><a class="dropdown-item <?php echo $activePage === 'settings' ? 'active' : ''; ?>" href="settings.php">Settings</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item <?php echo $activePage === 'contact' ? 'active' : ''; ?>" href="contact.php">Contact</a></li>
            <li><a class="dropdown-item <?php echo $activePage === 'location' ? 'active' : ''; ?>" href="location.php">Location</a></li>
            <li><a class="dropdown-item <?php echo $activePage === 'flagged' ? 'active' : ''; ?>" href="admin-flagged.php">Flagged Accounts</a></li>
            <li><a class="dropdown-item <?php echo $activePage === 'my-bookings' ? 'active' : ''; ?>" href="my-bookings.php">My Bookings</a></li>
            <li><a class="dropdown-item <?php echo $activePage === 'users' ? 'active' : ''; ?>" href="admin-users.php">Users</a></li>
            <li><a class="dropdown-item <?php echo $activePage === 'user-approvals' ? 'active' : ''; ?>" href="admin-user-approvals.php">User Approvals</a></li>
            <li><a class="dropdown-item <?php echo $activePage === 'directors' ? 'active' : ''; ?>" href="directors.php">Directors</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="logout.php">Logout</a></li>
        </ul>
    </li>

    <?php
    $isAdminLike = is_logged_in() && in_array($currentRole, ['admin', 'admin_state_manager', 'director'], true);
    ?>
    <?php if (!$isAdminLike): ?>
        <li class="nav-item ms-lg-2 mt-2 mt-lg-0">
            <a href="<?php echo htmlspecialchars($bookNowUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn rim-btn-book">Book Now</a>
        </li>
    <?php endif; ?>
</ul>
<div class="admin-subnav-row" data-admin-subnav-row <?php echo ($isHallActive || $isReportActive) ? '' : 'hidden'; ?>>
    <div class="admin-subnav-inner">
        <div class="admin-subnav-links" data-admin-subnav="halls" <?php echo $subnavMode === 'halls' ? '' : 'hidden'; ?>>
            <a class="admin-subnav-link <?php echo $activePage === 'halls' ? 'active' : ''; ?>" href="halls.php">Halls</a>
            <a class="admin-subnav-link <?php echo $activePage === 'add-halls' ? 'active' : ''; ?>" href="admin-halls.php">Add Halls</a>
            <a class="admin-subnav-link <?php echo $activePage === 'manage-halls' ? 'active' : ''; ?>" href="admin-manage-halls.php">Manage Halls</a>
            <a class="admin-subnav-link <?php echo $activePage === 'flagged-halls' ? 'active' : ''; ?>" href="admin-flagged-halls.php">Flagged Halls</a>
        </div>
        <div class="admin-subnav-links" data-admin-subnav="reports" <?php echo $subnavMode === 'reports' ? '' : 'hidden'; ?>>
            <a class="admin-subnav-link <?php echo $activePage === 'financial' ? 'active' : ''; ?>" href="financial-report.php">Financial Reports</a>
            <a class="admin-subnav-link <?php echo in_array($activePage, ['report', 'reports'], true) ? 'active' : ''; ?>" href="admin-reports.php">Booking Reports</a>
            <a class="admin-subnav-link <?php echo $activePage === 'hall-reports' ? 'active' : ''; ?>" href="admin-hall-reports.php">Hall Reports</a>
            <a class="admin-subnav-link <?php echo $activePage === 'payment-report' ? 'active' : ''; ?>" href="payment-report.php">Payment Report</a>
            <a class="admin-subnav-link <?php echo $activePage === 'transactions' ? 'active' : ''; ?>" href="transaction-report.php">Transaction Reports</a>
            <a class="admin-subnav-link <?php echo $activePage === 'refunds' ? 'active' : ''; ?>" href="payment-refunds.php">Refund / Expense Reports</a>
        </div>
    </div>
</div>
</div>
<script>
(function () {
    var row = document.querySelector('[data-admin-subnav-row]');
    function showSection(section) {
        if (row) row.hidden = false;
        document.querySelectorAll('[data-admin-subnav]').forEach(function (nav) {
            nav.hidden = nav.getAttribute('data-admin-subnav') !== section;
        });
    }

    document.querySelectorAll('[data-admin-section]').forEach(function (link) {
        link.addEventListener('click', function (event) {
            event.preventDefault();
            var section = link.getAttribute('data-admin-section');
            showSection(section);
        });
    });
})();
</script>

<?php require_once __DIR__ . '/chatbot-widget.php'; ?>
