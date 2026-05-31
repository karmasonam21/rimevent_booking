<?php
// Dark public navbar (used for pages before login)
$activePage = $activePage ?? '';
$bookNowUrl = $bookNowUrl ?? (is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php'));
?>
<nav class="navbar navbar-expand-lg fixed-top rim-navbar public-rim-navbar">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
            <span class="rim-logo-mark"></span>
            <span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span>
        </a>

        <button
            class="navbar-toggler"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#publicNavbarDark"
            aria-controls="publicNavbarDark"
            aria-expanded="false"
            aria-label="Toggle navigation"
        >
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="publicNavbarDark">
            <?php require __DIR__ . '/public-navbar-links.php'; ?>
        </div>
    </div>
</nav>

<?php require_once __DIR__ . '/chatbot-widget.php'; ?>
