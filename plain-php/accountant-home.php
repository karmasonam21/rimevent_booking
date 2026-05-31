<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/notifications.php';

$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');

$featuredMetrics = [
    [
        'value' => 'Nu 1.8M',
        'label' => 'Annual collections tracked',
        'icon' => 'bi-cash-coin',
    ],
    [
        'value' => '98%',
        'label' => 'Payment reconciliation rate',
        'icon' => 'bi-patch-check',
    ],
    [
        'value' => '24 hrs',
        'label' => 'Average approval turnaround',
        'icon' => 'bi-stopwatch',
    ],
];

$workflows = [
    [
        'title' => 'Revenue tracking',
        'text' => 'Monitor hall income, deposits, outstanding balances, and daily settlements from one clean workspace.',
        'icon' => 'bi-graph-up-arrow',
    ],
    [
        'title' => 'Payment verification',
        'text' => 'Review journals, payment proofs, and booking status before marking requests as approved or paid.',
        'icon' => 'bi-receipt-cutoff',
    ],
    [
        'title' => 'Reports & audit trail',
        'text' => 'Generate finance-ready summaries that help with month-end reconciliation and internal review.',
        'icon' => 'bi-file-earmark-bar-graph',
    ],
];

$highlights = [
    'Live booking revenue snapshot',
    'Pending payment approvals',
    'Daily, weekly, and yearly reporting',
    'Clear audit-friendly transaction history',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accountant Home | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRUQFFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <style>
        :root {
            --ink: #e7edf7;
            --muted: #a6b2c7;
            --panel: rgba(13, 20, 36, 0.8);
            --panel-border: rgba(255, 255, 255, 0.08);
            --accent: #f0b429;
            --accent-strong: #ffcc4d;
            --accent-soft: rgba(240, 180, 41, 0.18);
            --green: #58b947;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: "Times New Roman", Times, serif;
            color: var(--ink);
            background:
                radial-gradient(circle at top left, rgba(88, 185, 71, 0.12), transparent 35%),
                radial-gradient(circle at top right, rgba(240, 180, 41, 0.1), transparent 30%),
                linear-gradient(180deg, #070b17 0%, #0a1222 100%);
        }

        .page-wrap {
            padding: 6.2rem 0 3rem;
        }

        .hero-shell {
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.07);
            border-radius: 32px;
            background:
                linear-gradient(135deg, rgba(10, 16, 31, 0.92), rgba(16, 24, 42, 0.88)),
                url('images/hero.jpg') center/cover no-repeat;
            box-shadow: 0 28px 80px rgba(0, 0, 0, 0.42);
            min-height: 520px;
        }

        .hero-shell::before {
            content: "";
            position: absolute;
            inset: 0;
            background:
                linear-gradient(120deg, rgba(5, 8, 17, 0.82), rgba(9, 14, 26, 0.28)),
                radial-gradient(circle at bottom right, rgba(240, 180, 41, 0.18), transparent 30%);
        }

        .hero-inner {
            position: relative;
            z-index: 1;
            padding: clamp(2rem, 5vw, 4rem);
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            gap: 2rem;
            align-items: center;
        }

        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.55rem 0.95rem;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.08);
            color: #fff;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            font-size: 0.78rem;
            margin-bottom: 1.25rem;
        }

        .hero-title {
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(2.4rem, 5vw, 5rem);
            line-height: 0.98;
            margin: 0 0 1rem;
            max-width: 10ch;
        }

        .hero-text {
            color: rgba(231, 237, 247, 0.9);
            font-size: 1.05rem;
            line-height: 1.8;
            max-width: 650px;
            margin-bottom: 1.8rem;
        }

        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.85rem;
            margin-bottom: 1.8rem;
        }

        .action-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.55rem;
            padding: 0.9rem 1.3rem;
            border-radius: 999px;
            text-decoration: none;
            font-weight: 700;
            transition: transform 0.2s ease, background 0.2s ease, color 0.2s ease;
        }

        .action-btn:hover { transform: translateY(-1px); }

        .action-primary {
            background: linear-gradient(90deg, var(--accent), var(--accent-strong));
            color: #172033;
        }

        .action-secondary {
            background: rgba(255, 255, 255, 0.08);
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.12);
        }

        .metric-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
        }

        .metric-card {
            background: rgba(7, 11, 23, 0.6);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 22px;
            padding: 1.2rem;
            backdrop-filter: blur(10px);
            min-height: 120px;
        }

        .metric-icon {
            width: 46px;
            height: 46px;
            border-radius: 14px;
            display: grid;
            place-items: center;
            background: var(--accent-soft);
            color: var(--accent-strong);
            font-size: 1.15rem;
            margin-bottom: 0.9rem;
        }

        .metric-value {
            font-size: 1.6rem;
            font-weight: 700;
            margin-bottom: 0.2rem;
        }

        .metric-label {
            color: var(--muted);
            font-size: 0.88rem;
            line-height: 1.35;
        }

        .section-block {
            padding: 4.5rem 0 0;
        }

        .section-heading {
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(1.6rem, 3vw, 2.4rem);
            margin-bottom: 0.75rem;
        }

        .section-subtext {
            color: var(--muted);
            max-width: 720px;
            line-height: 1.8;
            margin-bottom: 2rem;
        }

        .finance-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
        }

        .finance-card {
            background: var(--panel);
            border: 1px solid var(--panel-border);
            border-radius: 24px;
            padding: 1.4rem;
            box-shadow: 0 16px 40px rgba(0, 0, 0, 0.18);
            min-height: 240px;
        }

        .finance-card h3 {
            font-size: 1.15rem;
            margin-bottom: 0.8rem;
        }

        .finance-card p,
        .finance-card li {
            color: var(--muted);
            line-height: 1.7;
        }

        .check-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .check-list li {
            display: flex;
            gap: 0.7rem;
            align-items: flex-start;
            margin-bottom: 0.9rem;
        }

        .check-list i {
            color: var(--green);
            margin-top: 0.2rem;
        }

        .workflow-icon {
            width: 52px;
            height: 52px;
            border-radius: 16px;
            display: grid;
            place-items: center;
            background: rgba(240, 180, 41, 0.14);
            color: var(--accent-strong);
            font-size: 1.35rem;
            margin-bottom: 1rem;
        }

        .workflow-card {
            background: linear-gradient(180deg, rgba(17, 25, 43, 0.92), rgba(10, 16, 31, 0.92));
            border: 1px solid rgba(255, 255, 255, 0.07);
            border-radius: 24px;
            padding: 1.4rem;
            height: 100%;
            box-shadow: 0 14px 40px rgba(0, 0, 0, 0.18);
        }

        .workflow-card h4 {
            font-size: 1.1rem;
            margin-bottom: 0.6rem;
        }

        .workflow-card p {
            color: var(--muted);
            margin-bottom: 0;
            line-height: 1.7;
        }

        .insight-strip {
            margin-top: 1.2rem;
            padding: 1.2rem 1.3rem;
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.08);
        }

        .insight-strip strong {
            display: block;
            margin-bottom: 0.35rem;
            color: #fff;
        }

        .footer-cta {
            margin-top: 4.5rem;
            padding: 2rem;
            border-radius: 28px;
            background: linear-gradient(135deg, rgba(88, 185, 71, 0.16), rgba(240, 180, 41, 0.16));
            border: 1px solid rgba(255, 255, 255, 0.08);
        }

        .footer-cta h3 {
            font-family: "Times New Roman", Times, serif;
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }

        .footer-cta p { color: var(--muted); margin-bottom: 1.2rem; }

        .footer {
            background: #121212;
            color: #fff;
            text-align: center;
            padding: 2.2rem 1rem;
            margin-top: 3rem;
        }

        .footer p {
            margin: 0.45rem 0;
            font-size: 0.93rem;
        }

        @media (max-width: 991px) {
            .hero-inner,
            .metric-grid,
            .finance-grid {
                grid-template-columns: 1fr;
            }

            .hero-shell {
                min-height: auto;
            }
        }
    </style>
</head>
<body class="accountant">
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php $activePage = 'home'; ?>
    <?php require __DIR__ . '/accountant-navbar.php'; ?>

    <main class="page-wrap">
        <div class="container">
            <section class="hero-shell">
                <div class="hero-inner">
                    <div>
                        <div class="eyebrow"><i class="bi bi-calculator-fill"></i> Accountant Management System</div>
                        <h1 class="hero-title">Finance clarity for every booking</h1>
                        <p class="hero-text">A clean public landing page for the accounting workflow, designed to present booking revenue, verification steps, and reporting access with the same polished structure as the main student home page.</p>
                        <div class="hero-actions">
                            <a class="action-btn action-primary" href="login.php?next=<?php echo urlencode('home.php'); ?>"><i class="bi bi-box-arrow-in-right"></i> Accountant Login</a>
                            <a class="action-btn action-secondary" href="financial-report.php"><i class="bi bi-file-earmark-text"></i> View Reports</a>
                        </div>
                        <div class="insight-strip">
                            <strong>What the accountant space covers</strong>
                            <div class="row g-2">
                                <?php foreach ($highlights as $highlight): ?>
                                    <div class="col-md-6"><i class="bi bi-check2-circle me-2 text-success"></i><?php echo htmlspecialchars($highlight, ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <div>
                        <div class="metric-grid">
                            <?php foreach ($featuredMetrics as $metric): ?>
                                <div class="metric-card">
                                    <div class="metric-icon"><i class="bi <?php echo htmlspecialchars($metric['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i></div>
                                    <div class="metric-value"><?php echo htmlspecialchars($metric['value'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div class="metric-label"><?php echo htmlspecialchars($metric['label'], ENT_QUOTES, 'UTF-8'); ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </section>

            <section class="section-block">
                <h2 class="section-heading">Built for the accounting workflow</h2>
                <p class="section-subtext">The layout keeps the same approachable structure as the student landing page, but the content focuses on finance, payment review, and month-end control.</p>
                <div class="finance-grid">
                    <?php foreach ($workflows as $workflow): ?>
                        <div class="workflow-card">
                            <div class="workflow-icon"><i class="bi <?php echo htmlspecialchars($workflow['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i></div>
                            <h4><?php echo htmlspecialchars($workflow['title'], ENT_QUOTES, 'UTF-8'); ?></h4>
                            <p><?php echo htmlspecialchars($workflow['text'], ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="footer-cta">
                <h3>Open the finance workspace when you sign in</h3>
                <p>Use the workspace to review approvals, reconcile payments, and monitor hall booking revenue in one place.</p>
                <a class="action-btn action-primary" href="login.php?next=<?php echo urlencode('home.php'); ?>"><i class="bi bi-shield-lock-fill"></i> Go to Login</a>
            </section>
        </div>
    </main>

    <footer class="footer">
        <p>&copy; 2026 RIM Event Booking System. All rights reserved.</p>
        <p>Semtokha, Thimphu, Bhutan | Phone: 975 351014</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>
