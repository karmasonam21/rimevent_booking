<?php

$activePage = $activePage ?? '';
$accountantHomeUrl = $accountantHomeUrl ?? 'home.php';
?>
<nav class="navbar navbar-expand-lg fixed-top rim-navbar navbar-dark accountant-navbar">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="<?php echo htmlspecialchars($accountantHomeUrl, ENT_QUOTES, 'UTF-8'); ?>">
            <span class="rim-logo-mark"></span>
            <span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#accountantNavbar" aria-controls="accountantNavbar" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="accountantNavbar">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item"><a class="nav-link <?php echo $activePage === 'dashboard' ? 'active' : ''; ?>" href="dashboard.php">Dashboard</a></li>
                <li class="nav-item"><a class="nav-link <?php echo $activePage === 'payments' ? 'active' : ''; ?>" href="payments.php">Payments</a></li>
                <li class="nav-item"><a class="nav-link <?php echo in_array($activePage, ['reports', 'report', 'financial'], true) ? 'active' : ''; ?>" href="accountant-reports.php">Reports</a></li>
                <li class="nav-item"><a class="nav-link <?php echo $activePage === 'events' ? 'active' : ''; ?>" href="events.php">Events</a></li>

                <?php require_once __DIR__ . '/navbar-notifications.php'; ?>

                <?php if (is_logged_in()): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-person-circle me-1"></i><span class="accountant-role"><?php echo htmlspecialchars(current_user_display_role(), ENT_QUOTES, 'UTF-8'); ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><span class="dropdown-item-text accountant-user-name"><?php echo htmlspecialchars(current_user_display_name(), ENT_QUOTES, 'UTF-8'); ?></span></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item <?php echo $activePage === 'profile' ? 'active' : ''; ?>" href="profile.php">My Profile</a></li>
                            <li><a class="dropdown-item <?php echo $activePage === 'my-posts' ? 'active' : ''; ?>" href="my-posts.php">My Posts</a></li>
                            <li><a class="dropdown-item <?php echo $activePage === 'settings' ? 'active' : ''; ?>" href="settings.php">Settings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item <?php echo $activePage === 'halls' ? 'active' : ''; ?>" href="halls.php">Halls</a></li>
                            <li><a class="dropdown-item <?php echo $activePage === 'contact' ? 'active' : ''; ?>" href="contact.php">Contact</a></li>
                            <li><a class="dropdown-item <?php echo $activePage === 'location' ? 'active' : ''; ?>" href="location.php">Location</a></li>
                            <li><a class="dropdown-item <?php echo $activePage === 'my-bookings' ? 'active' : ''; ?>" href="my-bookings.php">My Bookings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="logout.php">Logout</a></li>
                        </ul>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<?php require_once __DIR__ . '/chatbot-widget.php'; ?>
