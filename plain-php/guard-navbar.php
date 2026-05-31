<?php
/**
 * Guard Navbar Component
 *
 * Reusable guard navbar for all guard pages.
 * All guard pages use the same navbar for visual consistency.
 *
 * Usage:
 *   <?php require __DIR__ . '/guard-navbar.php'; ?>
 */

$activePage = $activePage ?? '';
?>
<nav class="navbar navbar-expand-lg fixed-top rim-navbar guard-rim-navbar">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="home.php">
            <img src="images/logo.png" alt="RIM logo" class="rim-logo-mark">
            <span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#guardNavbar" aria-controls="guardNavbar" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="guardNavbar">
            <?php require __DIR__ . '/guard-navbar-links.php'; ?>
        </div>
    </div>
</nav>

<?php require_once __DIR__ . '/chatbot-widget.php'; ?>
