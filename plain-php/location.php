<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';

$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Location | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
        integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
        crossorigin="anonymous"
    >
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >
    <style>
        html {
            font-size: 90%;
        }

        :root {
            --rim-green: #58b947;
            --rim-green-dark: #3f9633;
            --rim-orange: #ff7a1a;
            --rim-dark: #2b2d32;
        }

        body {
            margin: 0;
            font-family: "Times New Roman", Times, serif;
            background: #f3f4f6;
            color: #111827;
        }

        a {
            text-decoration: none;
        }


        .location-hero {
            min-height: 56vh;
            background-image: url('https://images.unsplash.com/photo-1517048676732-d65bc937f952?auto=format&fit=crop&w=1920&q=80');
            background-size: cover;
            background-position: center;
            position: relative;
            padding: 0;
        }

        .location-hero::before {
            content: "";
            position: absolute;
            inset: 0;
            background: rgba(10, 14, 20, 0.45);
        }

        .location-content {
            background: #f3f4f6;
            text-align: center;
            padding: 2.8rem 1rem 4rem;
        }

        .location-title {
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(2.2rem, 4vw, 3.5rem);
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #0f2a52;
            margin-bottom: 1.5rem;
        }

        .location-text {
            max-width: 920px;
            margin: 0 auto;
            color: #64748b;
            font-size: 1.05rem;
            line-height: 1.6;
        }

        .location-actions {
            margin-top: 1.5rem;
            display: flex;
            gap: 0.8rem;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn-map {
            background: var(--rim-green);
            color: #fff;
            border: 0;
            padding: 0.55rem 1.3rem;
            border-radius: 6px;
        }

        .btn-map:hover,
        .btn-map:focus {
            background: var(--rim-green-dark);
            color: #fff;
        }

        .btn-outline-rim {
            border: 1px solid #9ca3af;
            color: #64748b;
            padding: 0.55rem 1.3rem;
            border-radius: 6px;
            background: #f8fafc;
        }

        .footer {
            background: var(--rim-dark);
            color: #fff;
            padding: 2.2rem 0;
            font-size: 0.93rem;
        }

        .footer h4 {
            color: #ff7a1a;
            margin-bottom: 0.75rem;
        }

        .footer a {
            color: #fff;
            text-decoration: underline;
        }

        .footer p {
            margin-bottom: 0.45rem;
        }

        .follow-label {
            margin-top: 0.8rem;
            margin-bottom: 0.45rem;
        }

        .footer a.social {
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
        }

        .footer a.social:hover,
        .footer a.social:focus {
            color: #ffffff;
            background: #000000;
            border-color: #000000;
        }

        .footer a.social.social-facebook:hover,
        .footer a.social.social-facebook:focus,
        .footer a.social.social-facebook:active {
            background: #1877f2;
            border-color: #1877f2;
            color: #ffffff;
        }

        .footer a.social.social-pinterest:hover,
        .footer a.social.social-pinterest:focus,
        .footer a.social.social-pinterest:active {
            background: #e60023;
            border-color: #e60023;
            color: #ffffff;
        }

        .footer a.social.social-twitter:hover,
        .footer a.social.social-twitter:focus,
        .footer a.social.social-twitter:active {
            background: #1da1f2;
            border-color: #1da1f2;
            color: #ffffff;
        }

        .footer a.social.social-google:hover,
        .footer a.social.social-google:focus,
        .footer a.social.social-google:active {
            background: #4285f4;
            border-color: #4285f4;
            color: #ffffff;
        }
    </style>
    <?php if (is_logged_in() && (string) current_user_role() === 'accountant'): ?>
        <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <?php else: ?>
        <link rel="stylesheet" href="navbar.css">
    <?php endif; ?>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php $activePage = 'location'; ?>
    <?php if (is_logged_in() && (string) current_user_role() === 'accountant'): ?>
        <?php require __DIR__ . '/accountant-navbar.php'; ?>
    <?php else: ?>
        <?php require __DIR__ . '/public-navbar.php'; ?>
    <?php endif; ?>

    <header class="location-hero"></header>

    <section class="location-content">
        <div class="container">
            <h1 class="location-title">Location</h1>
            <p class="location-text mb-4">
                The Royal Institute of Management is located in Simtokha, Thimphu, Bhutan.
                The campus is surrounded by a calm hillside environment while remaining accessible from the city center.
            </p>
            <p class="location-text mb-0">
                RIM Event Booking supports hall reservations for seminars, academic programs, conferences,
                and institutional gatherings hosted within the RIM campus.
            </p>

            <div class="location-actions">
                <a class="btn btn-map" href="https://maps.google.com/?q=Royal+Institute+of+Management+Thimphu" target="_blank" rel="noopener">Open in Google Maps</a>
                <a class="btn btn-outline-rim" href="contact.php">Contact for Directions</a>
            </div>
        </div>
    </section>

    <footer id="contact" class="footer">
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

    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
        crossorigin="anonymous"
    ></script>
</body>
</html>

