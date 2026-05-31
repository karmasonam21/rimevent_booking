<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/notifications.php';

// Always show the landing home page when home.php is visited.
// This preserves the original browser-open home page state even after navigating to other pages.
$isAccountantHomeUser = is_logged_in() && (string) current_user_role() === 'accountant';
// If an admin is signed in, redirect to the admin home (index.php)
// so admins always see the unified admin layout when returning to the site root.
if (is_logged_in() && in_array((string) current_user_role(), ['admin', 'admin_state_manager', 'director'], true)) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RIM Event Booking System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <?php if ($isAccountantHomeUser): ?>
        <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <?php else: ?>
        <link rel="stylesheet" href="navbar.css">
    <?php endif; ?>
    <style>
        :root {
            --rim-green: #58b947;
            --rim-green-dark: #3f9633;
        }

        body {
            font-family: "Times New Roman", Times, serif;
            margin: 0;
            padding: 0;
        }

        /* ── Home hero ─────────────────────────────────────── */
        .index-hero {
            height: 100vh;
            min-height: 560px;
            background-image: url('images/hero.jpg');
            background-size: cover;
            background-position: center top;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
        }

        .index-hero::before {
            content: "";
            position: absolute;
            inset: 0;
            background: rgba(0, 0, 0, 0.55);
        }

        .index-hero-inner {
            position: relative;
            z-index: 2;
            text-align: center;
            padding: 0 1rem;
        }

        .index-kicker {
            text-transform: uppercase;
            letter-spacing: 0.3rem;
            font-size: 0.85rem;
            margin-bottom: 1rem;
            opacity: 0.9;
            animation: heroTextFadeUp 0.65s ease both;
        }

        .index-title {
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(2rem, 6vw, 4.8rem);
            line-height: 1.05;
            text-transform: uppercase;
            margin-bottom: 2rem;
            font-weight: 700;
            animation: heroTextFadeUp 0.75s ease 0.12s both;
        }

        .index-hero-btn {
            display: inline-block;
            border: 2px solid #fff;
            color: #fff;
            background: transparent;
            padding: 0.7rem 2.2rem;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            font-size: 0.88rem;
            border-radius: 2px;
            text-decoration: none;
            animation: heroTextFadeUp 0.75s ease 0.24s both;
            transition: background-color 0.25s ease, color 0.25s ease, transform 0.25s ease;
        }

        .index-hero-btn:hover,
        .index-hero-btn:focus {
            background: #fff;
            color: #111;
            text-decoration: none;
            transform: translateY(-2px);
        }

        @keyframes heroTextFadeUp {
            from {
                opacity: 0;
                transform: translateY(22px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .index-kicker,
            .index-title,
            .index-hero-btn {
                animation: none;
            }
        }

        /* ── Availability search bar ─────────────────────── */
        .avail-wrap {
            display: flex;
            justify-content: center;
            margin-top: -3rem;
            position: relative;
            z-index: 10;
            padding: 0 1rem;
        }

        .avail-bar {
            background: #1a1f2e;
            padding: 1.8rem 2rem;
            border-radius: 4px;
            width: 100%;
            max-width: 780px;
        }

        .avail-label {
            display: block;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            font-size: 0.68rem;
            color: #9ca3af;
            margin-bottom: 0.5rem;
        }

        .avail-input {
            background: #1a1f2e;
            border: 1px solid #374151;
            border-radius: 3px;
            color: #fff;
            padding: 0.8rem 1rem;
            width: 100%;
            font-size: 1.1rem;
            outline: none;
            height: 3.5rem;
        }

        .avail-input:focus {
            border-color: var(--rim-green);
            box-shadow: none;
            background: #1a1f2e;
            color: #fff;
        }

        .avail-input::-webkit-calendar-picker-indicator {
            filter: invert(1);
            opacity: 0.7;
            cursor: pointer;
        }

        .avail-input::placeholder { color: #6b7280; }

        .avail-btn {
            background: #c8922a;
            border: 0;
            color: #fff;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            font-size: 0.85rem;
            padding: 0.8rem 1.2rem;
            border-radius: 3px;
            height: 3.5rem;
            width: 100%;
            white-space: normal;
            line-height: 1.3;
            cursor: pointer;
        }

        .avail-btn:hover,
        .avail-btn:focus { background: #a97620; color: #fff; }

        /* ── Why Choose section ──────────────────────────── */
        .why-section {
            padding: 4.5rem 0 3rem;
            background: #f8f9fa;
        }

        .why-section h2 {
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(1.4rem, 2.5vw, 2rem);
            margin-bottom: 2.5rem;
            color: #1a1a2e;
        }

        .why-card {
            background: #fff;
            border-radius: 10px;
            padding: 2rem 1.5rem;
            text-align: center;
            box-shadow: 0 2px 12px rgba(0,0,0,.07);
            opacity: 0;
            transform: translateY(18px);
            animation: whyCardFadeUp 0.55s ease forwards;
            transition: transform 0.22s ease, box-shadow 0.22s ease;
            height: 100%;
        }

        .why-section .col-sm-6:nth-child(2) .why-card { animation-delay: 0.08s; }
        .why-section .col-sm-6:nth-child(3) .why-card { animation-delay: 0.16s; }
        .why-section .col-sm-6:nth-child(4) .why-card { animation-delay: 0.24s; }

        .why-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 14px 30px rgba(0,0,0,.12);
        }

        .why-icon {
            font-size: 2.2rem;
            color: var(--rim-green);
            margin-bottom: 1rem;
            transition: transform 0.22s ease, color 0.22s ease;
        }

        .why-card:hover .why-icon {
            transform: translateY(-3px) scale(1.08);
            color: var(--rim-green-dark);
        }

        .why-card h5 { font-size: 1rem; font-weight: 700; margin-bottom: 0.5rem; color: #111; }

        .why-card p { font-size: 0.88rem; color: #6b7280; margin: 0; }

        @keyframes whyCardFadeUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .why-card {
                opacity: 1;
                transform: none;
                animation: none;
                transition: none;
            }
        }

        /* ── Our Halls section ──────────────────────────── */
        .our-halls-section {
            background: #0a0a0a;
            padding: 2.35rem 1.5rem;
        }

        .our-halls-wrap {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0;
            align-items: stretch;
            background: #1a1a1a;
            border-radius: 4px;
            overflow: hidden;
            max-width: 1100px;
            margin: 0 auto;
        }

        .our-halls-content {
            background: #2b2d32;
            color: #fff;
            padding: 2.5rem 2.25rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
            opacity: 0;
            transform: translateX(-34px);
            animation: hallsContentFromLeft 0.7s ease forwards;
        }

        .our-halls-title {
            font-size: clamp(1.25rem, 2.2vw, 1.95rem);
            margin-bottom: 0.2rem;
            font-weight: 700;
        }

        .our-halls-subtitle {
            font-size: 0.74rem;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: #ffffff;
            margin-bottom: 1.3rem;
        }

        .our-halls-icons {
            display: flex;
            gap: 0.75rem;
            margin-bottom: 1.4rem;
            flex-wrap: wrap;
        }

        .our-halls-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            font-size: 1.1rem;
            color: #ffffff;
        }

        .our-halls-text {
            font-size: 0.88rem;
            line-height: 1.6;
            color: #e5e7eb;
            margin-bottom: 1.3rem;
        }

        .our-halls-link {
            display: inline-block;
            background: #c8922a;
            color: #fff;
            padding: 0.6rem 1.5rem;
            border-radius: 3px;
            text-decoration: none;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            transition: background 0.25s ease, transform 0.25s ease;
        }

        .our-halls-link:hover {
            background: #a97620;
            text-decoration: none;
            transform: translateY(-2px);
        }

        .our-halls-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: 0;
            transform: translateX(34px);
            animation: hallsImageFromRight 0.7s ease 0.1s forwards;
        }

        @keyframes hallsContentFromLeft {
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @keyframes hallsImageFromRight {
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .our-halls-content,
            .our-halls-image {
                opacity: 1;
                transform: none;
                animation: none;
            }
        }

        /* ── How It Works section ──────────────────────── */
        .how-section {
            padding: 4rem 0;
            background: #f8f9fa;
        }

        .how-section h2 {
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(1.4rem, 2.5vw, 2rem);
            margin-bottom: 2.5rem;
            color: #1a1a2e;
        }

        .step-num {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 48px;
            height: 48px;
            background: var(--rim-green);
            color: #fff;
            border-radius: 50%;
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 1rem;
            transition: transform 0.22s ease, box-shadow 0.22s ease;
        }

        .step-title {
            font-size: 0.95rem;
            font-weight: 700;
            color: #111827;
            margin-bottom: 0.5rem;
        }

        .step-desc {
            font-size: 0.82rem;
            color: #6b7280;
        }

        .how-section .col-6 {
            opacity: 0;
            transform: translateY(18px);
            animation: howStepFadeUp 0.55s ease forwards;
            transition: transform 0.22s ease;
        }

        .how-section .col-6:nth-child(2) { animation-delay: 0.06s; }
        .how-section .col-6:nth-child(3) { animation-delay: 0.12s; }
        .how-section .col-6:nth-child(4) { animation-delay: 0.18s; }
        .how-section .col-6:nth-child(5) { animation-delay: 0.24s; }
        .how-section .col-6:nth-child(6) { animation-delay: 0.30s; }

        .how-section .col-6:hover {
            transform: translateY(-5px);
        }

        .how-section .col-6:hover .step-num {
            transform: scale(1.08);
            box-shadow: 0 10px 22px rgba(88, 185, 71, 0.28);
        }

        @keyframes howStepFadeUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .how-section .col-6 {
                opacity: 1;
                transform: none;
                animation: none;
                transition: none;
            }
        }

        /* ── CTA Section ──────────────────────────────────── */
        .cta-section {
            background: linear-gradient(135deg, #0f1727 0%, #1a2332 100%);
            color: white;
            padding: 4rem 20px;
            text-align: center;
        }

        .cta-section-accountant {
            background: #58b947;
            color: #fff;
            padding: 4rem 20px;
            text-align: center;
        }

        .cta-section h2 {
            font-size: clamp(1.5rem, 3vw, 2.5rem);
            margin-bottom: 1rem;
            font-family: "Times New Roman", Times, serif;
        }

        .cta-section p {
            font-size: 1.05rem;
            margin-bottom: 2rem;
            color: #d1d5db;
        }

        .cta-btn {
            display: inline-block;
            background: #58b947;
            color: white;
            padding: 12px 40px;
            border-radius: 4px;
            text-decoration: none;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            font-size: 0.9rem;
            border: 2px solid #58b947;
            transition: all 0.3s;
        }

        .cta-btn:hover {
            background: transparent;
            color: #58b947;
            text-decoration: none;
        }

        .cta-btn-accountant {
            display: inline-block;
            background: #f3f4f6;
            color: #111827;
            padding: 12px 48px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: 500;
            font-size: 0.9rem;
            border: 0;
            transition: background 0.2s;
        }

        .cta-btn-accountant:hover,
        .cta-btn-accountant:focus {
            background: #e5e7eb;
            color: #111827;
            text-decoration: none;
        }

        .footer-simple {
            background: #1a1a1a;
            color: #d1d5db;
            padding: 3rem 1rem;
            text-align: center;
            font-size: 0.88rem;
        }

        .footer-simple p {
            margin: 0.5rem 0;
        }

        .footer-rich {
            background: #2b2d32;
            color: #fff;
            padding: 2.2rem 0;
            font-size: 0.93rem;
        }

        .footer-rich h4 {
            color: #ff7a1a;
            margin-bottom: 0.75rem;
        }

        .footer-rich a {
            color: #fff;
            text-decoration: underline;
        }

        .footer-rich p {
            margin-bottom: 0.45rem;
        }

        .footer-rich .follow-label {
            margin-top: 0.8rem;
            margin-bottom: 0.45rem;
        }

        .footer-rich a.social {
            width: 38px;
            height: 38px;
            background: #ffffff;
            color: #000000;
            border: 1px solid #000000;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-right: 6px;
            font-size: 1.25rem;
            text-decoration: none;
        }

        .footer-rich a.social:hover,
        .footer-rich a.social:focus {
            color: #ffffff;
            background: #000000;
            border-color: #000000;
        }

        .footer-rich a.social.social-facebook:hover,
        .footer-rich a.social.social-facebook:focus,
        .footer-rich a.social.social-facebook:active {
            background: #1877f2;
            border-color: #1877f2;
            color: #ffffff;
        }

        .footer-rich a.social.social-pinterest:hover,
        .footer-rich a.social.social-pinterest:focus,
        .footer-rich a.social.social-pinterest:active {
            background: #e60023;
            border-color: #e60023;
            color: #ffffff;
        }

        .footer-rich a.social.social-twitter:hover,
        .footer-rich a.social.social-twitter:focus,
        .footer-rich a.social.social-twitter:active {
            background: #1da1f2;
            border-color: #1da1f2;
            color: #ffffff;
        }

        .footer-rich a.social.social-google:hover,
        .footer-rich a.social.social-google:focus,
        .footer-rich a.social.social-google:active {
            background: #4285f4;
            border-color: #4285f4;
            color: #ffffff;
        }

        @media (max-width: 768px) {
            .our-halls-wrap {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body<?php echo $isAccountantHomeUser ? ' class="accountant"' : ''; ?>>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    
    <!-- DEBUG: is_logged_in()=<?php echo is_logged_in() ? 'true' : 'false'; ?>, role=<?php echo htmlspecialchars((string) current_user_role(), ENT_QUOTES, 'UTF-8'); ?>, isAccountantHomeUser=<?php echo $isAccountantHomeUser ? 'true' : 'false'; ?> -->
    
    <?php $activePage = 'home'; ?>
    <?php if ($isAccountantHomeUser): ?>
        <?php require __DIR__ . '/accountant-navbar.php'; ?>
    <?php else: ?>
        <?php require __DIR__ . '/public-navbar.php'; ?>
    <?php endif; ?>

    <!-- Hero Section -->
    <header class="index-hero" id="home">
        <div class="index-hero-inner">
            <p class="index-kicker">RIM Event Booking</p>
            <h1 class="index-title">RIM Hall Events &amp;<br>Reservations</h1>
            <a href="halls.php" class="index-hero-btn">Halls &amp; Booking</a>
        </div>
    </header>

    <div class="avail-wrap">
        <div class="avail-bar">
            <form action="halls.php" method="GET" class="row g-3 align-items-end">
                <div class="col-12 col-sm-10">
                    <label class="avail-label" for="event_date">Event Date</label>
                    <input class="avail-input" type="date" id="event_date" name="event_date" placeholder="dd/mm/yyyy" lang="en-GB" required oninput="this.setAttribute('data-date', this.value ? this.value.split('-').reverse().join('/') : '');">
                </div>
                <div class="col-12 col-sm-2">
                    <button class="btn avail-btn" type="submit">Check Availability</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Why Choose section -->
    <section class="why-section">
        <div class="container text-center">
            <h2>Why Choose RIM Event Booking?</h2>
            <div class="row g-4">
                <div class="col-sm-6 col-lg-3">
                    <div class="why-card">
                        <div class="why-icon"><i class="bi bi-search"></i></div>
                        <h5>Easy Search &amp; Filter</h5>
                        <p>Find the perfect hall by size, date, price, and location in seconds.</p>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="why-card">
                        <div class="why-icon"><i class="bi bi-lightning-fill"></i></div>
                        <h5>Quick Booking</h5>
                        <p>Book your ideal venue in just a few clicks with a simple workflow.</p>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="why-card">
                        <div class="why-icon"><i class="bi bi-shield-check"></i></div>
                        <h5>Secure Payment</h5>
                        <p>Make payments safely with trusted methods and secure checkout.</p>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="why-card">
                        <div class="why-icon"><i class="bi bi-clipboard2-check"></i></div>
                        <h5>Manage Bookings</h5>
                        <p>Track upcoming events, booking status, and updates in one place.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Our Halls section -->
    <section class="our-halls-section">
        <div class="our-halls-wrap">
            <div class="our-halls-content">
                <h2 class="our-halls-title">OUR HALLS</h2>
                <p class="our-halls-subtitle">Professional spaces for learning, events, and conferences</p>
                <div class="our-halls-icons">
                    <span class="our-halls-icon"><i class="bi bi-display"></i></span>
                    <span class="our-halls-icon"><i class="bi bi-camera"></i></span>
                    <span class="our-halls-icon"><i class="bi bi-person-video3"></i></span>
                    <span class="our-halls-icon"><i class="bi bi-cup-hot"></i></span>
                    <span class="our-halls-icon"><i class="bi bi-camera-reels"></i></span>
                    <span class="our-halls-icon"><i class="bi bi-clock-history"></i></span>
                    <span class="our-halls-icon"><i class="bi bi-wifi"></i></span>
                </div>
                <p class="our-halls-text">
                    RIM event halls are designed to support seminars, academic programs, workshops, official meetings, and large institutional events. Each space is managed to provide a professional setting, reliable facilities, and a smooth booking experience for students, staff, and external organizers.
                </p>
                <a href="halls.php" class="our-halls-link">Explore Our Halls</a>
            </div>
            <img src="images/hero.jpg" alt="RIM Event Halls" class="our-halls-image">
        </div>
    </section>

    <!-- How It Works section -->
    <section class="how-section">
        <div class="container text-center">
            <h2>How It Works</h2>
            <div class="row g-4">
                <div class="col-6 col-md-4 col-lg-2">
                    <div class="step-num">1</div>
                    <p class="step-title">Browse Halls</p>
                    <p class="step-desc">View available halls with details and photos.</p>
                </div>
                <div class="col-6 col-md-4 col-lg-2">
                    <div class="step-num">2</div>
                    <p class="step-title">Check Availability</p>
                    <p class="step-desc">Select your event date and confirm hall availability.</p>
                </div>
                <div class="col-6 col-md-4 col-lg-2">
                    <div class="step-num">3</div>
                    <p class="step-title">Make Booking</p>
                    <p class="step-desc">Fill in your event information and submit your booking.</p>
                </div>
                <div class="col-6 col-md-4 col-lg-2">
                    <div class="step-num">4</div>
                    <p class="step-title">Make Payment</p>
                    <p class="step-desc">Pay securely online to complete your reservation.</p>
                </div>
                <div class="col-6 col-md-4 col-lg-2">
                    <div class="step-num">5</div>
                    <p class="step-title">Get Approval</p>
                    <p class="step-desc">Receive confirmation once your request is approved.</p>
                </div>
                <div class="col-6 col-md-4 col-lg-2">
                    <div class="step-num">6</div>
                    <p class="step-title">Enjoy Event</p>
                    <p class="step-desc">Host your event at your booked venue with confidence.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- CTA Banner -->
    <section class="<?php echo $isAccountantHomeUser ? 'cta-section-accountant' : 'cta-section'; ?>">
        <div class="container">
            <h2>Ready to Book Your Event Hall?</h2>
            <p>Start browsing available halls and book your perfect venue today.</p>
            <a href="halls.php" class="<?php echo $isAccountantHomeUser ? 'cta-btn-accountant' : 'cta-btn'; ?>">Browse Halls</a>
        </div>
    </section>

    <!-- Footer -->
    <footer class="footer-rich">
        <div class="container">
            <div class="row g-4">
                <div class="col-lg-5 col-md-6">
                    <p class="mb-0">
                        RIM Learning Management System for Civil Service Onboarding Program and
                        Competency-Based Professional Development Program
                    </p>
                </div>

                <div class="col-lg-3 col-md-6">
                    <h4>Info</h4>
                    <p class="mb-2"><a href="https://www.rim.edu.bt/?page_id=68" target="_blank" rel="noopener">About Us</a></p>
                    <p class="mb-0"><a href="https://www.rim.edu.bt/" target="_blank" rel="noopener">Support</a></p>
                </div>

                <div class="col-lg-4">
                    <h4>Contact us</h4>
                    <p class="mb-1">Semtokha, Thimphu, Bhutan</p>
                    <p class="mb-1"><i class="bi bi-telephone-fill me-2"></i>Phone : 975 351014</p>
                    <p class="mb-0"><i class="bi bi-envelope-fill me-2"></i>E-mail : <a href="mailto:riminfo@rim.edu.bt">riminfo@rim.edu.bt</a></p>
                    <p class="follow-label">Follow us</p>
                    <a href="https://www.facebook.com/RoyalInstituteofManagement/" class="social social-facebook" target="_blank" rel="noopener"><i class="bi bi-facebook"></i></a>
                    <a href="http://rimlms.rim.edu.bt/www.pinterest.com/riminfo0159" class="social social-pinterest" target="_blank" rel="noopener"><i class="bi bi-pinterest"></i></a>
                    <a href="https://x.com/" class="social social-twitter" target="_blank" rel="noopener"><i class="bi bi-twitter"></i></a>
                    <a href="https://www.google.com/?zx=1772787672430&no_sw_cr=1" class="social social-google" target="_blank" rel="noopener"><i class="bi bi-google"></i></a>
                </div>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>
