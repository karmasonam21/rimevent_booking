<?php

declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');
$canEditHalls = is_logged_in() && in_array((string) current_user_role(), ['admin', 'admin_state_manager'], true);
$isGuardUser = is_logged_in() && in_array((string) current_user_role(), ['guard', 'gured'], true);
$userBookingStatusByHall = [];

$eventDate = trim((string) ($_GET['event_date'] ?? ''));
$errors = [];
$halls = [];
$hasSearch = false;

$typeDisplayNames = [
    'mph' => 'MPH',
    'auditorium' => 'Auditorium',
    'it-labs' => 'IT Lab',
    'class-rooms' => 'Class Room',
    'others' => 'Others',
];

$typeDefaultTags = [
    'mph' => 'Flagship Venue',
    'auditorium' => 'Formal Programs',
    'it-labs' => 'Hands-On Learning',
    'class-rooms' => 'Academic Sessions',
    'others' => 'Custom Venue',
];

$typeDefaultImages = [
    'mph' => 'https://images.unsplash.com/photo-1540575467063-178a50c2df87?auto=format&fit=crop&w=900&q=80',
    'auditorium' => 'https://images.unsplash.com/photo-1511578314322-379afb476865?auto=format&fit=crop&w=900&q=80',
    'it-labs' => 'https://images.unsplash.com/photo-1517430816045-df4b7de11d1d?auto=format&fit=crop&w=900&q=80',
    'class-rooms' => 'https://images.unsplash.com/photo-1509062522246-3755977927d7?auto=format&fit=crop&w=900&q=80',
    'others' => 'https://images.unsplash.com/photo-1515169067868-5387ec356754?auto=format&fit=crop&w=900&q=80',
];

$typeKeyColumnExists = (bool) $pdo->query("SHOW COLUMNS FROM halls LIKE 'type_key'")->fetch();
$typeTagColumnExists = (bool) $pdo->query("SHOW COLUMNS FROM halls LIKE 'type_tag'")->fetch();
$typeImageColumnExists = (bool) $pdo->query("SHOW COLUMNS FROM halls LIKE 'type_image_url'")->fetch();

$venueCardsSql = "
    SELECT
        id,
        name,
        location,
        capacity,
        price,
        description,
        status,
        " . ($typeKeyColumnExists ? 'type_key' : 'NULL') . " AS type_key,
        " . ($typeTagColumnExists ? 'type_tag' : 'NULL') . " AS type_tag,
        " . ($typeImageColumnExists ? 'type_image_url' : 'NULL') . " AS type_image_url
    FROM halls
    ORDER BY created_at DESC, id DESC
";

$venueCardsStmt = $pdo->query($venueCardsSql);
$venueCards = $venueCardsStmt->fetchAll();

if (is_logged_in()) {
    $userBookingStmt = $pdo->prepare(
        "SELECT hall_id, status
         FROM bookings
         WHERE user_id = :user_id
         ORDER BY created_at DESC, id DESC"
    );
    $userBookingStmt->execute([':user_id' => current_user_id()]);
    $userBookings = $userBookingStmt->fetchAll();

    foreach ($userBookings as $userBooking) {
        $hallIdKey = (int) ($userBooking['hall_id'] ?? 0);

        if ($hallIdKey > 0 && !isset($userBookingStatusByHall[$hallIdKey])) {
            $userBookingStatusByHall[$hallIdKey] = strtolower((string) ($userBooking['status'] ?? ''));
        }
    }
}

// treat search as active when any filter is provided
$q = trim((string) ($_GET['q'] ?? ''));
$type = trim((string) ($_GET['type'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$capacity = (int) ($_GET['capacity'] ?? 0);

$hasInput = $eventDate !== '' || $q !== '' || $type !== '' || $status !== '' || $capacity > 0;

if ($hasInput) {
    $hasSearch = true;

    if ($eventDate !== '') {
        $eventDateObj = false;

        // Try multiple common formats
        $formats = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'Y/m/d'];
        foreach ($formats as $fmt) {
            $d = DateTime::createFromFormat($fmt, $eventDate);
            if ($d !== false) {
                $eventDateObj = $d;
                break;
            }
        }

        // As a last resort, try strtotime parsing
        if ($eventDateObj === false) {
            $ts = strtotime($eventDate);
            if ($ts !== false) {
                $eventDateObj = (new DateTime())->setTimestamp($ts);
            }
        }

        if ($eventDateObj === false) {
            $errors[] = 'Invalid event date.';
        } else {
            $eventDate = $eventDateObj->format('Y-m-d');
        }
    }

    // build dynamic WHERE clauses based on provided filters
    $where = [];
    $params = [];

    if ($q !== '') {
        $where[] = "(h.name LIKE :q OR h.location LIKE :q OR h.description LIKE :q)";
        $params[':q'] = '%' . $q . '%';
    }

    if ($type !== '') {
        if ($typeKeyColumnExists) {
            $where[] = 'h.type_key = :type_key';
            $params[':type_key'] = $type;
        } else {
            $where[] = 'h.name LIKE :type_name';
            $params[':type_name'] = '%' . $type . '%';
        }
    }

    if ($status !== '' && $status !== 'all') {
        $where[] = 'h.status = :status';
        $params[':status'] = $status;
    }

    if ($capacity > 0) {
        $where[] = 'h.capacity >= :capacity';
        $params[':capacity'] = $capacity;
    }

    if ($eventDate !== '' && empty($errors)) {
        $where[] = "NOT EXISTS (
            SELECT 1
            FROM bookings b
            WHERE b.hall_id = h.id
              AND b.status NOT IN ('rejected', 'cancelled', 'canceled', 'booking_cancelled', 'refund_processing')
              AND :event_date BETWEEN b.event_date AND COALESCE(b.end_date, b.event_date)
        )";
        $params[':event_date'] = $eventDate;
    }

    $sql = "SELECT h.id, h.name, h.location, h.capacity, h.price, h.description FROM halls h WHERE 1=1";

    if (!empty($where)) {
        $sql .= ' AND ' . implode(' AND ', $where);
    }

    $sql .= " ORDER BY h.name ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $halls = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Halls | RIM Event Booking</title>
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
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        a { text-decoration: none; }


        .halls-hero {
            min-height: 56vh;
            background-image: url('https://images.unsplash.com/photo-1519167758481-83f550bb49b3?auto=format&fit=crop&w=1920&q=80');
            background-size: cover;
            background-position: center;
            position: relative;
            padding-top: 7rem;
            padding-bottom: 5rem;
            color: #fff;
        }

        .halls-hero::before {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(to bottom, rgba(8, 11, 16, 0.45), rgba(8, 11, 16, 0.62));
        }

        .halls-hero-inner {
            position: relative;
            z-index: 2;
            text-align: center;
            padding-top: 3rem;
        }

        .halls-kicker {
            text-transform: uppercase;
            letter-spacing: 0.25rem;
            font-size: 0.82rem;
            margin-bottom: 0.75rem;
        }

        .halls-title {
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(1.55rem, 4.1vw, 3.8rem);
            line-height: 0.95;
            text-transform: uppercase;
            margin-bottom: 0;
        }

        .search-wrap {
            margin-top: -5.5rem;
            position: relative;
            z-index: 5;
        }

        .search-header {
            text-align: center;
            margin-bottom: 1rem;
        }

        .search-title {
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(1.35rem, 2.6vw, 2rem);
            text-transform: uppercase;
            margin-bottom: 0.35rem;
        }

        .search-subtitle {
            color: #6b7280;
            margin-bottom: 0;
        }

        .search-card {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
            padding: 2rem;
        }

        .search-label {
            text-transform: uppercase;
            font-size: 0.74rem;
            letter-spacing: 0.08rem;
            color: #6b7280;
        }

        .search-btn {
            min-height: 3rem;
            background: var(--rim-green);
            border: 0;
            color: #fff;
            font-weight: 600;
        }

        .search-btn:hover,
        .search-btn:focus {
            background: var(--rim-green-dark);
            color: #fff;
        }

        .section-space {
            padding: 5rem 0;
        }

        .rim-watermark-wrap {
            position: relative;
        }

        .rim-watermark {
            position: absolute;
            top: -58px;
            left: 50%;
            transform: translateX(-50%);
            font-size: clamp(4rem, 14vw, 9rem);
            font-weight: 700;
            color: rgba(17, 24, 39, 0.08);
            letter-spacing: 0.15em;
            pointer-events: none;
            user-select: none;
        }

        .rim-subline {
            letter-spacing: 0.16em;
            color: #6b7280;
        }

        .status-msg {
            border-radius: 10px;
            padding: 0.85rem 1rem;
            margin-top: 1rem;
        }

        .status-ok {
            background: #e7f8eb;
            border: 1px solid #b6e8c2;
            color: #155724;
        }

        .status-error {
            background: #fee2e2;
            border: 1px solid #fecaca;
            color: #7f1d1d;
        }

            /* admin styles removed (moved to admin-manage-halls.php) */

        .hall-card {
            border: 1px solid #e5e7eb;
            border-radius: 14px;
        }

        .hall-type-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            gap: 1rem;
        }

        .hall-type-track {
            display: grid;
            grid-auto-flow: column;
            grid-auto-columns: minmax(300px, 300px);
            gap: 1rem;
            overflow-x: auto;
            padding-bottom: 0.75rem;
            scroll-snap-type: x mandatory;
        }

        .hall-type-track::-webkit-scrollbar {
            height: 7px;
        }

        .hall-type-track::-webkit-scrollbar-thumb {
            background: #cdd5df;
            border-radius: 999px;
        }

        .hall-type-card {
            scroll-snap-align: start;
            border-radius: 18px;
            overflow: hidden;
            background: #fff;
            border: 1px solid #e5e7eb;
            box-shadow: 0 10px 22px rgba(15, 23, 42, 0.08);
            min-height: 100%;
            display: flex;
            flex-direction: column;
            opacity: 0;
            transform: translateY(16px);
            animation: hallCardJumpIn 0.58s ease forwards;
            transition: transform 0.22s ease, box-shadow 0.22s ease;
        }

        .hall-type-card:nth-child(2) { animation-delay: 0.07s; }
        .hall-type-card:nth-child(3) { animation-delay: 0.14s; }
        .hall-type-card:nth-child(4) { animation-delay: 0.21s; }
        .hall-type-card:nth-child(5) { animation-delay: 0.28s; }
        .hall-type-card:nth-child(6) { animation-delay: 0.35s; }

        .hall-type-card:hover {
            transform: translateY(-7px);
            box-shadow: 0 16px 34px rgba(15, 23, 42, 0.14);
        }

        @keyframes hallCardJumpIn {
            0% {
                opacity: 0;
                transform: translateY(18px) scale(0.98);
            }
            70% {
                opacity: 1;
                transform: translateY(-5px) scale(1.01);
            }
            100% {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .hall-type-card {
                opacity: 1;
                transform: none;
                animation: none;
                transition: none;
            }
        }

        .hall-type-link {
            color: inherit;
            display: block;
            text-decoration: none;
        }

        .hall-type-link:hover .hall-type-name,
        .hall-type-link:focus .hall-type-name {
            color: var(--rim-green-dark);
        }

        .hall-type-actions {
            border-top: 1px solid #edf0f3;
            padding: 0.85rem 0.95rem 1rem;
        }

        .hall-type-buttons {
            display: flex;
            gap: 0.65rem;
            flex-wrap: wrap;
        }

        .hall-type-status {
            font-size: 0.8rem;
            margin-bottom: 0.5rem;
            display: inline-block;
            padding: 0.2rem 0.55rem;
            border-radius: 999px;
        }

        .hall-type-status.available {
            background: #e7f8eb;
            color: #166534;
            border: 1px solid #b6e8c2;
        }

        .hall-type-status.unavailable {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .hall-type-status.pending {
            background: #fef9c3;
            color: #854d0e;
            border: 1px solid #fde68a;
        }

        .hall-type-status.confirmed {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
        }

        .hall-type-status.not-approved {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .hall-type-status.cancelled {
            background: #f3f4f6;
            color: #374151;
            border: 1px solid #d1d5db;
        }

        .book-direct-btn {
            display: inline-block;
            background: var(--rim-green);
            color: #fff;
            border-radius: 6px;
            padding: 0.45rem 0.8rem;
            font-size: 0.86rem;
        }

        .book-direct-btn:hover,
        .book-direct-btn:focus {
            background: var(--rim-green-dark);
            color: #fff;
        }

        .book-direct-btn.disabled,
        .book-direct-btn[aria-disabled="true"] {
            background: #9ca3af;
            color: #fff;
            cursor: not-allowed;
            pointer-events: none;
        }

        .edit-direct-btn {
            display: inline-block;
            background: #fff7ed;
            color: #9a3412;
            border: 1px solid #fdba74;
            border-radius: 6px;
            padding: 0.45rem 0.8rem;
            font-size: 0.86rem;
        }

        .edit-direct-btn:hover,
        .edit-direct-btn:focus {
            background: #ffedd5;
            color: #7c2d12;
            border-color: #fb923c;
        }

        .detail-direct-btn {
            display: inline-block;
            background: #ffffff;
            color: #1f2937;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            padding: 0.45rem 0.8rem;
            font-size: 0.86rem;
        }

        .detail-direct-btn:hover,
        .detail-direct-btn:focus {
            background: #f8fafc;
            color: #111827;
            border-color: #9ca3af;
        }

        .hall-type-image {
            width: 100%;
            height: 170px;
            object-fit: cover;
            display: block;
        }

        .hall-type-body {
            padding: 0.9rem 0.95rem 1rem;
        }

        .hall-type-tag {
            display: inline-block;
            background: #eef2f7;
            color: #1f2937;
            border-radius: 999px;
            padding: 0.28rem 0.7rem;
            font-size: 0.72rem;
            font-weight: 600;
            margin-bottom: 0.55rem;
            text-decoration: none;
        }

        .hall-type-name {
            font-size: 1.03rem;
            margin-bottom: 0.2rem;
            color: #111827;
        }

        .hall-type-meta {
            font-size: 0.9rem;
            color: #374151;
            margin-bottom: 0.2rem;
        }

        .hall-type-rate {
            font-size: 0.89rem;
            color: #4b5563;
            margin-bottom: 0;
        }

        .hall-card .card-body { padding: 1.2rem; }

        .book-link {
            background: var(--rim-green);
            color: #fff;
            border-radius: 6px;
            padding: 0.5rem 0.9rem;
            display: inline-block;
        }

        .book-link:hover,
        .book-link:focus {
            background: var(--rim-green-dark);
            color: #fff;
        }

        .footer {
            background: var(--rim-dark);
            color: #fff;
            padding: 2.2rem 0;
            font-size: 0.93rem;
            margin-top: auto;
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

        @media (max-width: 767px) {
            .search-card { padding: 1.25rem; }
            .search-wrap { margin-top: 1rem; }
            .hall-type-track { grid-auto-columns: minmax(280px, 280px); }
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
    <?php $activePage = 'halls'; ?>
    <?php if (is_logged_in() && (string) current_user_role() === 'accountant'): ?>
        <?php require __DIR__ . '/accountant-navbar.php'; ?>
    <?php else: ?>
        <?php require __DIR__ . '/public-navbar.php'; ?>
    <?php endif; ?>

    <header class="halls-hero">
        <div class="container halls-hero-inner">
            <p class="halls-kicker">Royal Institute of Management</p>
            <h1 class="halls-title">Premier Halls for Learning,<br>Leadership &amp; Events</h1>
        </div>
    </header>

    <div class="search-wrap">
        <div class="container">
            <div class="search-card">
                <div class="search-header">
                    <h2 class="search-title">Hall Availability Search</h2>
                    <p class="search-subtitle">Filter halls by date, name, type, status, and capacity.</p>
                </div>
                <form action="halls.php" method="GET" class="row g-2 align-items-end">
                    <div class="col-12 col-md-2">
                        <label class="form-label search-label" for="event_date">Event Date</label>
                        <input class="form-control" type="date" id="event_date" name="event_date" placeholder="yyyy-mm-dd" value="<?php echo htmlspecialchars($eventDate, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="col-12 col-md-2">
                        <label class="form-label search-label" for="q" style="visibility:hidden">Search</label>
                        <input class="form-control" type="search" id="q" name="q" placeholder="Search halls..." value="<?php echo htmlspecialchars($q ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label search-label" for="type">Type</label>
                        <select class="form-select" id="type" name="type">
                            <option value="">All Types</option>
                            <?php foreach ($typeDisplayNames as $typeKey => $typeLabel): ?>
                                <option value="<?php echo htmlspecialchars($typeKey, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (isset($type) && $type === $typeKey) ? 'selected' : ''; ?>><?php echo htmlspecialchars($typeLabel, ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label search-label" for="status">Status</label>
                        <select class="form-select" id="status" name="status">
                            <option value="">All Status</option>
                            <option value="available" <?php echo (isset($status) && $status === 'available') ? 'selected' : ''; ?>>Available</option>
                            <option value="unavailable" <?php echo (isset($status) && $status === 'unavailable') ? 'selected' : ''; ?>>Not Available</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label search-label" for="capacity">Capacity</label>
                        <select class="form-select" id="capacity" name="capacity">
                            <option value="0">Any Capacity</option>
                            <option value="50" <?php echo (isset($capacity) && (int)$capacity === 50) ? 'selected' : ''; ?>>50+</option>
                            <option value="100" <?php echo (isset($capacity) && (int)$capacity === 100) ? 'selected' : ''; ?>>100+</option>
                            <option value="200" <?php echo (isset($capacity) && (int)$capacity === 200) ? 'selected' : ''; ?>>200+</option>
                            <option value="500" <?php echo (isset($capacity) && (int)$capacity === 500) ? 'selected' : ''; ?>>500+</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-2 d-grid">
                        <button class="btn search-btn" type="submit">Search Halls</button>
                    </div>
                </form>

                <?php if (!empty($errors)): ?>
                    <div class="status-msg status-error">
                        <?php foreach ($errors as $error): ?>
                            <div><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php elseif ($hasSearch): ?>
                    <div class="status-msg <?php echo empty($halls) ? 'status-error' : 'status-ok'; ?>">
                        <?php if (empty($halls)): ?>
                            <i class="bi bi-x-circle me-1"></i>
                            No halls match the selected filters.
                            Please try different search options.
                        <?php else: ?>
                            <i class="bi bi-check-circle me-1"></i>
                            <strong><?php echo count($halls); ?></strong> hall(s) are available
                            for the selected filters.
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <section class="section-space" id="location">
        <div class="container">
            <div class="hall-type-head">
                <h3 class="h4 mb-0">Venue Types at RIM</h3>
                <span class="text-muted small">Swipe to explore all spaces</span>
            </div>
            <div class="hall-type-track mb-5" aria-label="Hall type highlights">
                <?php
                    $cardsToDisplay = $venueCards;
                    if ($type !== '') {
                        $cardsToDisplay = array_filter($venueCards, function($card) use ($type) {
                            $cardName = strtolower((string) ($card['name'] ?? ''));
                            $cardType = strtolower((string) ($card['type_key'] ?? ''));

                            if ($type === '' || $cardType === $type || str_contains($cardName, $type)) {
                                return true;
                            }

                            return false;
                        });
                    }

                    if (empty($cardsToDisplay)) {
                        $cardsToDisplay = $venueCards;
                    }

                    foreach ($cardsToDisplay as $venueCard):
                        $cardId = (int) ($venueCard['id'] ?? 0);
                        $cardName = (string) ($venueCard['name'] ?? 'Hall');
                        $cardLocation = (string) ($venueCard['location'] ?? '');
                        $cardPrice = (float) ($venueCard['price'] ?? 0);
                        $cardImage = (string) ($venueCard['type_image_url'] ?? '');
                        $cardType = (string) ($venueCard['type_key'] ?? '');
                        $cardTag = (string) ($venueCard['type_tag'] ?? '');

                        if ($cardImage === '') {
                            $cardImage = $typeDefaultImages[$cardType] ?? $typeDefaultImages['others'];
                        }

                        if ($cardTag === '') {
                            $cardTag = $typeDefaultTags[$cardType] ?? 'Venue';
                        }

                        $bookActionHref = is_logged_in() ? 'book.php?hall_id=' . $cardId : 'login.php?next=' . urlencode('book.php?hall_id=' . $cardId);
                        $hallStatusRaw = strtolower(trim((string) ($venueCard['status'] ?? 'available')));
                        $isHallAvailable = $hallStatusRaw === 'available';
                        $bookActionLabel = $isHallAvailable ? 'Book Now' : 'Not Available';
                        $bookActionDisabled = !$isHallAvailable;
                        $bookStateClass = $isHallAvailable ? 'available' : 'unavailable';
                        $bookStateLabel = $isHallAvailable ? 'Available' : 'Not Available';
                    ?>
                        <article class="hall-type-card">
                            <a class="hall-type-image-link" href="hall-detail.php?hall_id=<?php echo $cardId; ?>" aria-label="View details for <?php echo htmlspecialchars($cardName, ENT_QUOTES, 'UTF-8'); ?>">
                                <img
                                    class="hall-type-image"
                                    src="<?php echo htmlspecialchars($cardImage, ENT_QUOTES, 'UTF-8'); ?>"
                                    alt="<?php echo htmlspecialchars($cardName, ENT_QUOTES, 'UTF-8'); ?>"
                                    loading="lazy"
                                >
                            </a>
                            <div class="hall-type-body">
                                <a class="hall-type-tag" href="halls.php?type=<?php echo urlencode($cardType); ?>">
                                    <?php echo htmlspecialchars($cardTag, ENT_QUOTES, 'UTF-8'); ?>
                                </a>
                                <h4 class="hall-type-name">
                                    <a class="hall-type-link" href="hall-detail.php?hall_id=<?php echo $cardId; ?>">
                                        <?php echo htmlspecialchars($cardName, ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                </h4>
                                <p class="hall-type-meta"><?php echo htmlspecialchars($cardLocation, ENT_QUOTES, 'UTF-8'); ?></p>
                                <p class="hall-type-rate">Nu <?php echo number_format($cardPrice, 2); ?> per day</p>
                            </div>
                            <div class="hall-type-actions">
                                <span class="hall-type-status <?php echo htmlspecialchars($bookStateClass, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($bookStateLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                <div class="hall-type-buttons">
                                    <a class="detail-direct-btn" href="hall-detail.php?hall_id=<?php echo $cardId; ?>">View Details</a>
                                    <?php if (!$isGuardUser): ?>
                                        <?php if ($bookActionDisabled): ?>
                                            <span class="book-direct-btn disabled" aria-disabled="true"><?php echo htmlspecialchars($bookActionLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php else: ?>
                                            <a class="book-direct-btn" href="<?php echo htmlspecialchars($bookActionHref, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($bookActionLabel, ENT_QUOTES, 'UTF-8'); ?></a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
            </div>

            <div class="rim-watermark-wrap text-center mb-5 mt-4">
                <span class="rim-watermark">RIM</span>
                <h2 class="fw-semibold mb-2">RIM Halls for Academic and Professional Gatherings</h2>
                <p class="text-uppercase small mb-0 rim-subline">A trusted venue for conferences, seminars, and institutional events</p>
            </div>

            <div class="row justify-content-center mb-5 mt-4">
                <div class="col-lg-9 text-center">
                    <h3 class="mb-3">Built Around the Royal Institute of Management Community</h3>
                    <p class="lead text-muted mb-3">
                        The Royal Institute of Management halls are designed to support learning, collaboration, and formal events.
                        From academic sessions and policy workshops to graduation functions and public forums, each space is
                        managed to provide a professional and welcoming environment.
                    </p>
                    <p class="text-muted mb-0">
                        With RIM Event Booking, departments, faculty, students, and external partners can request venues,
                        track approvals, and manage reservations with clarity and confidence.
                    </p>
                </div>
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
                    <p class="mb-3"><i class="bi bi-envelope-fill me-2"></i>E-mail : <a href="mailto:riminfo@rim.edu.bt">riminfo@rim.edu.bt</a></p>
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
    <script>
        (function () {
            var refreshMs = 60000;
            setInterval(function () {
                if (!document.hidden) {
                    window.location.reload();
                }
            }, refreshMs);
        })();
    </script>
</body>
</html>

