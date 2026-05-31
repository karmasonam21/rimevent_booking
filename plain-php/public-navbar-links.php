<?php

$activePage = $activePage ?? '';
$showPublicBookNow = $showPublicBookNow ?? true;
$bookNowUrl = $bookNowUrl ?? (is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php'));

// If the current user is an admin-like role, use the unified admin navbar
if (is_logged_in() && in_array((string) current_user_role(), ['admin', 'admin_state_manager', 'director'], true)) {
    // allow pages to override the booking URL
    $bookNowUrl = $bookNowUrl;
    require __DIR__ . '/admin-navbar-links.php';
    return;
}


// Determine the appropriate dashboard URL for the logged-in user's role.
$dashboardUrl = 'user-dashboard.php';
if (is_logged_in()) {
    $role = (string) current_user_role();

    $dashboardRoutes = [
        'student_staff_faculty' => 'user-dashboard.php',
        'student' => 'user-dashboard.php',
        'staff' => 'user-dashboard.php',
        'faculty' => 'user-dashboard.php',
        'accountant' => 'dashboard.php',
        'guard' => 'guard-dashboard.php',
        'gured' => 'guard-dashboard.php',
        'other' => 'user-dashboard.php',
        'others' => 'user-dashboard.php',
        'admin' => 'dashboard-index.php',
        'admin_state_manager' => 'dashboard-index.php',
        'director' => 'dashboard-index.php',
    ];

    $dashboardUrl = $dashboardRoutes[$role] ?? 'user-dashboard.php';
}
?>
<ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
    <?php if (is_logged_in()): ?>
        <li class="nav-item"><a class="nav-link <?php echo $activePage === 'dashboard' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8'); ?>">Dashboard</a></li>
    <?php endif; ?>
    <li class="nav-item"><a class="nav-link <?php echo $activePage === 'halls' ? 'active' : ''; ?>" href="halls.php">Halls</a></li>
    <li class="nav-item"><a class="nav-link <?php echo $activePage === 'events' ? 'active' : ''; ?>" href="events.php">Events</a></li>
    <li class="nav-item"><a class="nav-link <?php echo $activePage === 'location' ? 'active' : ''; ?>" href="location.php">Location</a></li>
    <li class="nav-item"><a class="nav-link <?php echo $activePage === 'contact' ? 'active' : ''; ?>" href="contact.php">Contact</a></li>

    <?php if (is_logged_in() && (string) current_user_role() !== 'accountant'): ?>
        <li class="nav-item"><a class="nav-link <?php echo $activePage === 'my-bookings' ? 'active' : ''; ?>" href="my-bookings.php">My Bookings</a></li>
    <?php endif; ?>
    <?php // Shared notifications include (shows unread count and dropdown) ?>
    <?php if (is_logged_in() && (string) current_user_role() !== 'accountant'): ?>
        <?php require_once __DIR__ . '/navbar-notifications.php'; ?>
    <?php endif; ?>
    
    <?php if (!is_logged_in()): ?>
        <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle active" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-person-circle"></i>
            </a>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item <?php echo $activePage === 'login' ? 'active' : ''; ?>" href="login.php">Login</a></li>
                <li><a class="dropdown-item <?php echo $activePage === 'register' ? 'active' : ''; ?>" href="register.php">Register</a></li>
            </ul>
        </li>
    <?php elseif ((string) current_user_role() !== 'accountant'): ?>
        <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-person-circle<?php echo is_logged_in() ? ' me-1' : ''; ?>"></i><?php if (is_logged_in()): ?><strong style="color: white;"><?php echo htmlspecialchars(current_user_display_role(), ENT_QUOTES, 'UTF-8'); ?></strong><?php endif; ?>
            </a>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><span class="dropdown-item-text" style="color: #0066cc; font-weight: bold;"><?php echo htmlspecialchars(current_user_display_name(), ENT_QUOTES, 'UTF-8'); ?></span></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item <?php echo $activePage === 'profile' ? 'active' : ''; ?>" href="profile.php">My Profile</a></li>
                <li><a class="dropdown-item <?php echo $activePage === 'my-posts' ? 'active' : ''; ?>" href="my-posts.php">My Posts</a></li>
                <li><a class="dropdown-item <?php echo $activePage === 'settings' ? 'active' : ''; ?>" href="settings.php">Settings</a></li>
                <li><a class="dropdown-item <?php echo $activePage === 'report' ? 'active' : ''; ?>" href="report.php">Report</a></li>
                <?php if (in_array((string) current_user_role(), ['guard','gured'], true)): ?>
                    <li><a class="dropdown-item <?php echo $activePage === 'schedule' ? 'active' : ''; ?>" href="guard-schedule.php">Past Events</a></li>
                <?php endif; ?>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="logout.php">Logout</a></li>
            </ul>
        </li>
    <?php else: ?>
        <li class="nav-item"><a class="nav-link" href="logout.php">Logout</a></li>
    <?php endif; ?>
    <?php if ($showPublicBookNow && (!is_logged_in() || (string) current_user_role() !== 'accountant')): ?>
        <li class="nav-item ms-lg-2 mt-2 mt-lg-0">
            <a href="<?php echo htmlspecialchars($bookNowUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn rim-btn-book">Book Now</a>
        </li>
    <?php endif; ?>
</ul>

<?php require_once __DIR__ . '/chatbot-widget.php'; ?>
