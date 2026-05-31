<?php
/**
 * Public Navbar Component
 *
 * Reusable public navbar for all public pages.
 * Pass $activePage to highlight the current page link.
 *
 * Usage:
 *   <?php $activePage = 'halls'; ?>
 *   <?php require __DIR__ . '/public-navbar.php'; ?>
 */

$activePage = $activePage ?? '';
$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');
$isGuardUser = is_logged_in() && in_array((string) current_user_role(), ['guard', 'gured'], true);

if ($isGuardUser) {
    require __DIR__ . '/guard-navbar.php';
    return;
}

$navbarClass = 'navbar navbar-expand-lg fixed-top rim-navbar public-rim-navbar';
?>
<nav class="<?php echo htmlspecialchars($navbarClass, ENT_QUOTES, 'UTF-8'); ?>">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="home.php">
            <img src="images/logo.png" alt="RIM logo" class="rim-logo-mark">
            <span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#publicNavbar" aria-controls="publicNavbar" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="publicNavbar">
            <?php require __DIR__ . '/public-navbar-links.php'; ?>
        </div>
    </div>
</nav>

<?php require_once __DIR__ . '/chatbot-widget.php'; ?>
