<?php

declare(strict_types=1);

$activePage = $activePage ?? '';
$bookNowUrl = $bookNowUrl ?? 'book.php';
?>
<ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
    <li class="nav-item"><a class="nav-link <?php echo $activePage === 'dashboard' ? 'active' : ''; ?>" href="guard-dashboard.php">Dashboard</a></li>
    <li class="nav-item"><a class="nav-link <?php echo $activePage === 'events' ? 'active' : ''; ?>" href="events.php">Events</a></li>
    <?php if (is_logged_in() && in_array((string) current_user_role(), ['guard','gured'], true)): ?>
        <li class="nav-item"><a class="nav-link <?php echo $activePage === 'schedule' ? 'active' : ''; ?>" href="guard-schedule.php">Past Events</a></li>
    <?php endif; ?>

    <?php // Shared notifications include for all roles ?>
    <?php require_once __DIR__ . '/navbar-notifications.php'; ?>

    <li class="nav-item dropdown">
        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-person-circle me-1"></i><strong style="color: white;"><?php echo htmlspecialchars(current_user_display_role(), ENT_QUOTES, 'UTF-8'); ?></strong>
        </a>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><span class="dropdown-item-text" style="color: #0066cc; font-weight: bold;"><?php echo htmlspecialchars(current_user_display_name(), ENT_QUOTES, 'UTF-8'); ?></span></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item <?php echo $activePage === 'profile' ? 'active' : ''; ?>" href="profile.php">My Profile</a></li>
            <li><a class="dropdown-item <?php echo $activePage === 'settings' ? 'active' : ''; ?>" href="settings.php">Settings</a></li>
            <li><a class="dropdown-item <?php echo $activePage === 'report' ? 'active' : ''; ?>" href="report.php">Report</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item <?php echo $activePage === 'halls' ? 'active' : ''; ?>" href="halls.php">Halls</a></li>
            <li><a class="dropdown-item <?php echo $activePage === 'location' ? 'active' : ''; ?>" href="location.php">Location</a></li>
            <li><a class="dropdown-item <?php echo $activePage === 'contact' ? 'active' : ''; ?>" href="contact.php">Contact</a></li>
            <?php if (is_logged_in() && in_array((string) current_user_role(), ['guard','gured'], true)): ?>
                <li><a class="dropdown-item <?php echo $activePage === 'my-bookings' ? 'active' : ''; ?>" href="my-bookings.php">My Bookings</a></li>
            <?php endif; ?>

            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="logout.php">Logout</a></li>
        </ul>
    </li>

    <li class="nav-item ms-lg-2 mt-2 mt-lg-0">
        <a href="<?php echo htmlspecialchars($bookNowUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn rim-btn-book">Book Now</a>
    </li>
</ul>
