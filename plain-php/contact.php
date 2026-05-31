<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/mailer.php';

$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');
$isGuardUser = is_logged_in() && in_array((string) current_user_role(), ['guard', 'gured'], true);

// Form submission handling
$contactName = '';
$contactEmail = '';
$contactSubject = '';
$contactMessage = '';
$errors = [];
$successMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isGuardUser) {
    $contactName = trim((string) ($_POST['name'] ?? ''));
    $contactEmail = trim((string) ($_POST['email'] ?? ''));
    $contactSubject = trim((string) ($_POST['subject'] ?? ''));
    $contactMessage = trim((string) ($_POST['message'] ?? ''));

    // Validate inputs
    if ($contactName === '') {
        $errors[] = 'Name is required.';
    }

    if ($contactEmail === '' || !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email is required.';
    }

    if ($contactSubject === '') {
        $errors[] = 'Subject is required.';
    }

    if ($contactMessage === '') {
        $errors[] = 'Message is required.';
    }

    // If no errors, send emails
    if (empty($errors)) {
        $adminEmailSent = send_contact_form_email_to_admin($contactEmail, $contactName, $contactSubject, $contactMessage);
        $confirmationEmailSent = send_contact_form_confirmation_email($contactEmail, $contactName);

        if ($adminEmailSent || $confirmationEmailSent) {
            $successMessage = 'Thank you for your message! We have received your contact form and will get back to you soon.';
            // Reset form
            $contactName = '';
            $contactEmail = '';
            $contactSubject = '';
            $contactMessage = '';
        } else {
            $errors[] = 'Failed to send message. Please try again later.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact | RIM Event Booking</title>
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
            --rim-dark: #2b2d32;
        }

        body {
            margin: 0;
            font-family: "Times New Roman", Times, serif;
            background: #f3f4f6;
            color: #111827;
        }

        a { text-decoration: none; }


        .contact-hero {
            min-height: 56vh;
            background-image: url('https://images.unsplash.com/photo-1523580846011-d3a5bc25702b?auto=format&fit=crop&w=1920&q=80');
            background-size: cover;
            background-position: center;
            position: relative;
            padding: 0;
        }

        .contact-hero::before {
            content: "";
            position: absolute;
            inset: 0;
            background: rgba(10, 14, 20, 0.45);
        }

        .contact-section {
            background: #f3f4f6;
            padding: 2.8rem 0 3rem;
        }

        .contact-title {
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(2rem, 4vw, 3.5rem);
            color: #0f2a52;
            text-transform: uppercase;
            text-align: center;
            margin-bottom: 0.8rem;
        }

        .contact-sub {
            color: #64748b;
            text-align: center;
            font-size: 1.05rem;
            max-width: 760px;
            margin: 0 auto 2rem;
        }

        .contact-box {
            text-align: center;
            padding: 1rem;
        }

        .contact-icon {
            font-size: 2.2rem;
            color: #526a85;
            margin-bottom: 0.7rem;
        }

        .contact-box h3 {
            color: #0f2a52;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            margin-bottom: 0.75rem;
        }

        .contact-box p {
            color: #64748b;
            margin-bottom: 0;
        }

        .contact-box .accent {
            color: var(--rim-green);
            font-weight: 700;
        }

        .form-wrap {
            margin-top: 2.8rem;
            background: #eef2f7;
            padding: 2.5rem 0;
        }

        .form-title {
            font-family: "Times New Roman", Times, serif;
            color: #0f2a52;
            text-align: center;
            text-transform: uppercase;
            margin-bottom: 0.65rem;
        }

        .form-sub {
            text-align: center;
            color: #64748b;
            margin-bottom: 1.7rem;
        }

        .contact-form-card {
            max-width: 860px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 1.2rem;
        }

        .send-btn {
            background: var(--rim-green);
            color: #fff;
            border: 0;
        }

        .send-btn:hover,
        .send-btn:focus {
            background: var(--rim-green-dark);
            color: #fff;
        }

        .alert {
            border-radius: 8px;
            margin-bottom: 1.5rem;
        }

        .alert-danger {
            background: #fee2e2;
            border: 1px solid #fca5a5;
            color: #7f1d1d;
        }

        .alert-success {
            background: #dcfce7;
            border: 1px solid #86efac;
            color: #15803d;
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
    <?php $activePage = 'contact'; ?>
    <?php if (is_logged_in() && (string) current_user_role() === 'accountant'): ?>
        <?php require __DIR__ . '/accountant-navbar.php'; ?>
    <?php else: ?>
        <?php require __DIR__ . '/public-navbar.php'; ?>
    <?php endif; ?>

    <header class="contact-hero"></header>

    <section class="contact-section">
        <div class="container">
            <h1 class="contact-title">Contact RIM Event Booking</h1>
            <p class="contact-sub">
                For hall reservations, event support, or booking assistance at the Royal Institute of Management,
                get in touch with our team.
            </p>

            <div class="row g-4 mt-3">
                <div class="col-md-4">
                    <div class="contact-box">
                        <div class="contact-icon"><i class="bi bi-p-square"></i></div>
                        <h3>Parking</h3>
                        <p>RIM campus halls include organized parking spaces for event organizers and guests.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="contact-box">
                        <div class="contact-icon"><i class="bi bi-telephone"></i></div>
                        <h3>Telephone</h3>
                        <p>We are happy to support your hall booking queries.<br><strong>Phone: +975 17 12 2253</strong></p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="contact-box">
                        <div class="contact-icon"><i class="bi bi-envelope"></i></div>
                        <h3>E-mail</h3>
                        <p>Send your questions and event details by email.<br><span class="accent">booking@rim.edu.bt</span></p>
                    </div>
                </div>
            </div>
        </div>

        <?php if (!$isGuardUser): ?>
            <div class="form-wrap mt-4">
                <div class="container">
                    <h2 class="form-title">Contact Form</h2>
                    <p class="form-sub">Share your event requirement and our team will respond shortly.</p>

                    <div class="contact-form-card">
                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <strong>Error!</strong>
                                <ul class="mb-0 mt-2">
                                    <?php foreach ($errors as $error): ?>
                                        <li><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>

                        <?php if ($successMessage !== ''): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="contact.php">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="name">Name</label>
                                    <input type="text" id="name" name="name" class="form-control" placeholder="Your name" value="<?php echo htmlspecialchars($contactName, ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="email">Email</label>
                                    <input type="email" id="email" name="email" class="form-control" placeholder="Your email" value="<?php echo htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="subject">Subject</label>
                                    <input type="text" id="subject" name="subject" class="form-control" placeholder="Subject" value="<?php echo htmlspecialchars($contactSubject, ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="message">Message</label>
                                    <textarea id="message" name="message" class="form-control" rows="5" placeholder="Write your message" required><?php echo htmlspecialchars($contactMessage, ENT_QUOTES, 'UTF-8'); ?></textarea>
                                </div>
                                <div class="col-12 d-grid">
                                    <button type="submit" class="btn send-btn">Send Message</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <footer class="footer">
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

