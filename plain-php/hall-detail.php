<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');
$activePage = 'halls';
$hallId = filter_input(INPUT_GET, 'hall_id', FILTER_VALIDATE_INT);
$hallTypeKey = trim((string) ($_GET['type'] ?? 'mph'));

$typeKeyColumnExists = (bool) $pdo->query("SHOW COLUMNS FROM halls LIKE 'type_key'")->fetch();
$detailHeadlineColumnExists = (bool) $pdo->query("SHOW COLUMNS FROM halls LIKE 'detail_headline'")->fetch();
$detailHeadingColumnExists = (bool) $pdo->query("SHOW COLUMNS FROM halls LIKE 'detail_heading'")->fetch();
$supportPointsColumnExists = (bool) $pdo->query("SHOW COLUMNS FROM halls LIKE 'support_points'")->fetch();
$gstRateColumnExists = (bool) $pdo->query("SHOW COLUMNS FROM halls LIKE 'gst_rate'")->fetch();

$galleryColumnSelectParts = [];
for ($imageIndex = 1; $imageIndex <= 5; $imageIndex++) {
    $galleryColumnExists = (bool) $pdo->query("SHOW COLUMNS FROM halls LIKE 'image_url_" . $imageIndex . "'")->fetch();
    $galleryColumnSelectParts[] = $galleryColumnExists ? ('image_url_' . $imageIndex) : ('NULL AS image_url_' . $imageIndex);
}

$optionalHallDetailSelect = implode(",\n               ", array_filter([
    $detailHeadlineColumnExists ? 'detail_headline' : 'NULL AS detail_headline',
    $detailHeadingColumnExists ? 'detail_heading' : 'NULL AS detail_heading',
    $supportPointsColumnExists ? 'support_points' : 'NULL AS support_points',
    $gstRateColumnExists ? 'gst_rate' : '5.00 AS gst_rate',
    ...$galleryColumnSelectParts,
]));

$hallCatalog = [
    'mph' => [
        'name' => 'MPH',
        'headline' => 'Large-scale venue for major institutional events',
        'capacity' => '3000-5000 people',
        'price' => 'Nu 50,000 per day',
        'location' => 'Royal Institute of Management, Thimphu',
        'description' => 'Best suited for graduation ceremonies, national conferences, and large public forums requiring broad seating and professional event support.',
        'highlights' => [
            'Full-stage setup for keynote and panel sessions',
            'Audio system and large-screen projection support',
            'Managed access and event operations assistance',
        ],
        'images' => [
            'https://images.unsplash.com/photo-1540575467063-178a50c2df87?auto=format&fit=crop&w=1600&q=80',
            'https://images.unsplash.com/photo-1511578314322-379afb476865?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1475721027785-f74eccf877e2?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1492684223066-81342ee5ff30?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1511795409834-ef04bbd61622?auto=format&fit=crop&w=1200&q=80',
        ],
    ],
    'auditorium' => [
        'name' => 'Auditorium',
        'headline' => 'Formal presentation space for academic and policy programs',
        'capacity' => '500-1000 people',
        'price' => 'Nu 25,000 per day',
        'location' => 'Royal Institute of Management, Thimphu',
        'description' => 'Designed for lectures, talks, performances, and recognition events with excellent sightlines and presentation-ready staging.',
        'highlights' => [
            'Tiered seating with clear stage visibility',
            'Integrated podium and presentation support',
            'Ideal for seminars, forums, and ceremonies',
        ],
        'images' => [
            'https://images.unsplash.com/photo-1511578314322-379afb476865?auto=format&fit=crop&w=1600&q=80',
            'https://images.unsplash.com/photo-1528605248644-14dd04022da1?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1561489396-888724a1543d?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1472653816316-3ad6f10a6592?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1517457373958-b7bdd4587205?auto=format&fit=crop&w=1200&q=80',
        ],
    ],
    'it-labs' => [
        'name' => 'IT Lab',
        'headline' => 'Technology-enabled environment for practical training',
        'capacity' => '30-60 people per lab',
        'price' => 'Nu 8,000 per day',
        'location' => 'Royal Institute of Management, Thimphu',
        'description' => 'Configured for digital learning, software practice sessions, and technical workshops requiring workstation-based participation.',
        'highlights' => [
            'Workstation layout for hands-on exercises',
            'Supports coding, analytics, and system training',
            'Stable setup for day-long practical sessions',
        ],
        'images' => [
            'https://images.unsplash.com/photo-1517430816045-df4b7de11d1d?auto=format&fit=crop&w=1600&q=80',
            'https://images.unsplash.com/photo-1515879218367-8466d910aaa4?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1498050108023-c5249f4df085?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1581093588401-16ec2f9f173f?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1552581234-26160f608093?auto=format&fit=crop&w=1200&q=80',
        ],
    ],
    'class-rooms' => [
        'name' => 'Class Room',
        'headline' => 'Flexible teaching spaces for instruction and group learning',
        'capacity' => '40-120 people per room',
        'price' => 'Nu 5,000 per day',
        'location' => 'Royal Institute of Management, Thimphu',
        'description' => 'Appropriate for lectures, workshops, team-based learning, and routine academic delivery in a comfortable and structured setting.',
        'highlights' => [
            'Comfortable seating and board/projector support',
            'Suitable for regular classes and short programs',
            'Convenient for faculty-led sessions and reviews',
        ],
        'images' => [
            'https://images.unsplash.com/photo-1509062522246-3755977927d7?auto=format&fit=crop&w=1600&q=80',
            'https://images.unsplash.com/photo-1523050854058-8df90110c9f1?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1517048676732-d65bc937f952?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1588072432836-e10032774350?auto=format&fit=crop&w=1200&q=80',
        ],
    ],
    'others' => [
        'name' => 'Other Hall',
        'headline' => 'Flexible venue for custom events and special requirements',
        'capacity' => 'Capacity varies by venue',
        'price' => 'Rate based on request',
        'location' => 'Royal Institute of Management, Thimphu',
        'description' => 'Suitable for custom event layouts and venue configurations based on event requirements.',
        'highlights' => [
            'Flexible layout and event setup options',
            'Suitable for mixed-format institutional events',
            'Support for custom requirements and planning',
        ],
        'images' => [
            'https://images.unsplash.com/photo-1515169067868-5387ec356754?auto=format&fit=crop&w=1600&q=80',
            'https://images.unsplash.com/photo-1492684223066-81342ee5ff30?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1511795409834-ef04bbd61622?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1505236858219-8359eb29e329?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1464366400600-7168b8af9bc3?auto=format&fit=crop&w=1200&q=80',
        ],
    ],
];

if (!isset($hallCatalog[$hallTypeKey])) {
    $hallTypeKey = 'others';
}

$hall = $hallCatalog[$hallTypeKey];
$detailHeading = 'Entire venue at Royal Institute of Management';

$typeNamePatterns = [
    'mph' => ['%mph%', '%multi purpose%', '%multi-purpose%'],
    'auditorium' => ['%auditorium%'],
    'it-labs' => ['%it lab%', '%computer lab%', '%ict lab%'],
    'class-rooms' => ['%class room%', '%classroom%', '%lecture room%'],
    'others' => ['%hall%', '%venue%'],
];

$selectedDbHall = null;

if ($hallId && $hallId > 0) {
    $hallByIdSql = "
         SELECT id, name, location, capacity, price, description, status,
             " . ($typeKeyColumnExists ? 'type_key' : 'NULL') . " AS type_key,
               " . $optionalHallDetailSelect . "
        FROM halls
        WHERE id = :id
        LIMIT 1
    ";

    $hallByIdStmt = $pdo->prepare($hallByIdSql);
    $hallByIdStmt->execute([':id' => (int) $hallId]);
    $selectedDbHall = $hallByIdStmt->fetch() ?: null;

    if ($selectedDbHall) {
        $dbTypeKey = strtolower(trim((string) ($selectedDbHall['type_key'] ?? '')));
        if ($dbTypeKey !== '' && isset($hallCatalog[$dbTypeKey])) {
            $hallTypeKey = $dbTypeKey;
            $hall = $hallCatalog[$hallTypeKey];
        }
    }
}

$patterns = $typeNamePatterns[$hallTypeKey] ?? [];

if ($selectedDbHall === null && !empty($patterns)) {
    $whereLike = implode(' OR ', array_fill(0, count($patterns), 'LOWER(name) LIKE ?'));

    $availableSql = "
                SELECT id, name, location, capacity, price, description, status,
                             " . $optionalHallDetailSelect . "
        FROM halls
        WHERE status = 'available'
          AND ($whereLike)
        ORDER BY capacity DESC, price DESC
        LIMIT 1
    ";

    $availableStmt = $pdo->prepare($availableSql);
    $availableStmt->execute(array_map('strtolower', $patterns));
    $selectedDbHall = $availableStmt->fetch();

    if (!$selectedDbHall) {
        $anyStatusSql = "
            SELECT id, name, location, capacity, price, description, status,
                 " . $optionalHallDetailSelect . "
            FROM halls
            WHERE $whereLike
            ORDER BY status = 'available' DESC, capacity DESC, price DESC
            LIMIT 1
        ";

        $anyStatusStmt = $pdo->prepare($anyStatusSql);
        $anyStatusStmt->execute(array_map('strtolower', $patterns));
        $selectedDbHall = $anyStatusStmt->fetch();
    }
}

if ($selectedDbHall) {
    $hall['name'] = (string) $selectedDbHall['name'];
    $hall['location'] = (string) ($selectedDbHall['location'] ?? $hall['location']);

    $capacityVal = (int) ($selectedDbHall['capacity'] ?? 0);
    if ($capacityVal > 0) {
        $hall['capacity'] = number_format($capacityVal) . ' people';
    }

    $priceVal = (float) ($selectedDbHall['price'] ?? 0);
    if ($priceVal > 0) {
        $hall['price'] = 'Nu ' . number_format($priceVal, 2) . ' per day';
    }

    if (!empty((string) $selectedDbHall['description'])) {
        $hall['description'] = (string) $selectedDbHall['description'];
    }

    if (!empty((string) ($selectedDbHall['detail_headline'] ?? ''))) {
        $hall['headline'] = (string) $selectedDbHall['detail_headline'];
    }

    if (!empty((string) ($selectedDbHall['detail_heading'] ?? ''))) {
        $detailHeading = (string) $selectedDbHall['detail_heading'];
    }

    $supportPointsRaw = trim((string) ($selectedDbHall['support_points'] ?? ''));
    if ($supportPointsRaw !== '') {
        $parsedSupportPoints = preg_split('/\r\n|\r|\n/', $supportPointsRaw) ?: [];
        $parsedSupportPoints = array_values(array_filter(array_map(static fn ($point): string => trim((string) $point), $parsedSupportPoints), static fn ($point): bool => $point !== ''));

        if (!empty($parsedSupportPoints)) {
            $hall['highlights'] = $parsedSupportPoints;
        }
    }

    $galleryImages = [];
    for ($imageIndex = 1; $imageIndex <= 5; $imageIndex++) {
        $imageValue = trim((string) ($selectedDbHall['image_url_' . $imageIndex] ?? ''));
        if ($imageValue !== '') {
            $galleryImages[] = $imageValue;
        }
    }

    if (!empty($galleryImages)) {
        $hall['images'] = $galleryImages;
    } else {
        // Use default images if no custom images exist
        $hall['images'] = $hall['images'] ?? [];
    }

    // Ensure at least one default image if no images exist
    if (empty($hall['images'])) {
        $hall['images'] = ['https://images.unsplash.com/photo-1515169067868-5387ec356754?auto=format&fit=crop&w=1200&q=80'];
    }
}

$requestVenueUrl = $bookNowUrl;
if ($selectedDbHall && is_logged_in()) {
    $requestVenueUrl = 'book.php?hall_id=' . (int) $selectedDbHall['id'];
} elseif ($selectedDbHall) {
    $requestVenueUrl = 'login.php?next=' . urlencode('book.php?hall_id=' . (int) $selectedDbHall['id']);
}

$hallStatusRaw = 'available';
if (is_array($selectedDbHall) && isset($selectedDbHall['status'])) {
    $hallStatusRaw = strtolower((string) $selectedDbHall['status']);
}
$isHallAvailable = $hallStatusRaw === 'available';
$hallStatusLabel = $isHallAvailable ? 'Available' : 'Not Available';
$hallStatusClass = $isHallAvailable ? 'available' : 'unavailable';
$requestVenueDisabled = !$isHallAvailable;

$gallerySlots = array_values($hall['images'] ?? []);
$gallerySlots = array_values(array_filter($gallerySlots, static fn ($imageUrl): bool => trim((string) $imageUrl) !== ''));
if ($selectedDbHall) {
    $gallerySlots = [];
    for ($imageIndex = 1; $imageIndex <= 5; $imageIndex++) {
        $gallerySlots[] = trim((string) ($selectedDbHall['image_url_' . $imageIndex] ?? ''));
    }
}
$requestVenueHref = $requestVenueDisabled ? '#' : $requestVenueUrl;
$requestVenueLinkAttr = $requestVenueDisabled ? 'aria-disabled="true" tabindex="-1" onclick="return false;"' : '';
$requestVenueDisabledAttr = $requestVenueDisabled ? 'disabled aria-disabled="true"' : '';
$requestVenueBaseUrl = $requestVenueDisabled ? '' : $requestVenueUrl;

$selectedHallIdForRequest = $selectedDbHall ? (int) ($selectedDbHall['id'] ?? 0) : max(0, (int) $hallId);

$dailyRate = 0.0;
if ($selectedDbHall && isset($selectedDbHall['price'])) {
    $dailyRate = max(0.0, (float) $selectedDbHall['price']);
} elseif (preg_match('/([0-9]+(?:,[0-9]{3})*(?:\.[0-9]+)?)/', (string) $hall['price'], $matches) === 1) {
    $dailyRate = (float) str_replace(',', '', $matches[1]);
}

$prefillStartDateRaw = trim((string) ($_GET['event_date'] ?? ''));
$prefillEndDateRaw = trim((string) ($_GET['end_date'] ?? ''));
$prefillEventTimeRaw = trim((string) ($_GET['event_time'] ?? ''));
$defaultStartDate = date('Y-m-d', strtotime('+7 days'));
$defaultEndDate = $defaultStartDate;
$defaultEventTime = '09:00';

// Accept incoming prefills in multiple common formats; normalize to Y-m-d for HTML date inputs
if ($prefillStartDateRaw !== '') {
    $d = false;
    $formats = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'Y/m/d'];
    foreach ($formats as $fmt) {
        $tmp = DateTime::createFromFormat($fmt, $prefillStartDateRaw);
        if ($tmp !== false && $tmp->format($fmt) === $prefillStartDateRaw) { $d = $tmp; break; }
    }
    if ($d === false) {
        $ts = strtotime($prefillStartDateRaw);
        if ($ts !== false) $d = (new DateTime())->setTimestamp($ts);
    }
    if ($d !== false) {
        $defaultStartDate = $d->format('Y-m-d');
        $defaultEndDate = $d->format('Y-m-d');
    }
}

if ($prefillEndDateRaw !== '') {
    $d = false;
    $formats = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'Y/m/d'];
    foreach ($formats as $fmt) {
        $tmp = DateTime::createFromFormat($fmt, $prefillEndDateRaw);
        if ($tmp !== false && $tmp->format($fmt) === $prefillEndDateRaw) { $d = $tmp; break; }
    }
    if ($d === false) {
        $ts = strtotime($prefillEndDateRaw);
        if ($ts !== false) $d = (new DateTime())->setTimestamp($ts);
    }
    if ($d !== false) {
        $defaultEndDate = $d->format('Y-m-d');
    }
}

if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $prefillEventTimeRaw)) {
    $prefillEventTimeRaw = '';
}
if ($prefillEventTimeRaw !== '') {
    $defaultEventTime = $prefillEventTimeRaw;
}

$openPaymentOnLoad = (string) ($_GET['open_payment'] ?? '') === '1';
$gstRatePercent = $selectedDbHall ? max(0.0, min(100.0, (float) ($selectedDbHall['gst_rate'] ?? 5))) : 5.0;
$gstRate = $gstRatePercent / 100;
$estimatedSubtotal = $dailyRate > 0 ? $dailyRate : 0.0;
$estimatedGst = round($estimatedSubtotal * $gstRate, 2);
$estimatedTotal = round($estimatedSubtotal + $estimatedGst, 2);
$estimatedPayable = $estimatedTotal;
$currentUserRoleKey = strtolower(trim((string) (current_user_role() ?? '')));
$isOthersDashboardUser = in_array($currentUserRoleKey, ['others', 'other', 'agency', 'external_agency'], true);

// Only Other Agency users use the direct paid agency flow on hall details.
$bookingFor = $isOthersDashboardUser ? 'others' : 'yourself';
$bookingForOthers = $bookingFor === 'others';

// Get current user info for booking
$currentUserDisplayName = is_logged_in() ? current_user_display_name() : '';
$currentUserEmail = '';
$currentUserPhone = '';
if (is_logged_in()) {
    $userStmt = $pdo->prepare('SELECT email, phone FROM users WHERE id = :id LIMIT 1');
    $userStmt->execute([':id' => (int) current_user_id()]);
    $userRow = $userStmt->fetch();
    $currentUserEmail = $userRow ? trim((string) $userRow['email']) : '';
    $currentUserPhone = $userRow ? trim((string) ($userRow['phone'] ?? '')) : '';
}

$hallTypeAliases = [
    'other' => 'others',
    'class-room' => 'class-rooms',
];

$resolvedHallTypeKey = strtolower(trim((string) ($selectedDbHall['type_key'] ?? $hallTypeKey)));
$resolvedHallTypeKey = $hallTypeAliases[$resolvedHallTypeKey] ?? $resolvedHallTypeKey;
$fallbackTypeFromQuery = strtolower(trim((string) $hallTypeKey));
$fallbackTypeFromQuery = $hallTypeAliases[$fallbackTypeFromQuery] ?? $fallbackTypeFromQuery;
$hallNameForTypeGuess = strtolower(trim((string) ($hall['name'] ?? '')));
$isOthersHallType = $resolvedHallTypeKey === 'others'
    || $fallbackTypeFromQuery === 'others'
    || str_contains($hallNameForTypeGuess, 'other');

$internalUsersRoles = [
    'student', 'faculty', 'staff', 'student_staff_faculty',
    'director', 'guard', 'admin', 'admin_state_manager', 'accountant',
];

$isInternalUserRole = in_array($currentUserRoleKey, $internalUsersRoles, true)
    || str_contains($currentUserRoleKey, 'student')
    || str_contains($currentUserRoleKey, 'staff')
    || str_contains($currentUserRoleKey, 'faculty');
$canUseHallDetailBookingForm = is_logged_in();
$shouldShowPrice = $canUseHallDetailBookingForm;
$useSecurePaymentFlow = $canUseHallDetailBookingForm;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($hall['name'], ENT_QUOTES, 'UTF-8'); ?> | RIM Event Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=GFS+Didot&display=swap" rel="stylesheet">
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
        integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
        crossorigin="anonymous"
    >
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        html {
            font-size: 90%;
        }

        :root {
            --rim-green: #58b947;
            --rim-green-dark: #3f9633;
            --rim-ink: #111827;
            --rim-soft: #f4f6fa;
            --rim-bg-start: #ecf3ff;
            --rim-bg-end: #f8f0ff;
            --card-border: #e4e7ec;
            --card-shadow: 0 10px 30px rgba(16, 24, 40, 0.08);
            --book-accent-start: #58b947;
            --book-accent-end: #3f9633;
            --pill-gradient-start: var(--book-accent-start);
            --pill-gradient-end: var(--book-accent-end);
            --total-bg: #effaf0;
            --confirm-gradient-start: var(--book-accent-start);
            --confirm-gradient-end: var(--book-accent-end);
        }

        body {
            margin: 0;
            font-family: "Times New Roman", Times, serif;
            color: var(--rim-ink);
            background: linear-gradient(145deg, var(--rim-bg-start) 0%, #f6f8ff 48%, var(--rim-bg-end) 100%);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        a {
            text-decoration: none;
        }

        .rim-navbar {
            background: rgba(0, 0, 0, 0.55);
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
            backdrop-filter: blur(3px);
        }

        .rim-logo-mark {
            width: 34px;
            height: 22px;
            display: inline-block;
            background-image: url('images/logo.png');
            background-size: contain;
            background-position: center;
            background-repeat: no-repeat;
        }

        .rim-navbar .rim-logo-mark {
            width: 44px;
            height: 28px;
        }

        .rim-brand-text {
            font-size: 0.8rem;
            letter-spacing: 0.09em;
            text-transform: uppercase;
            line-height: 1;
        }

        .rim-navbar .navbar-brand,
        .rim-navbar .nav-link {
            color: #fff;
            font-weight: normal;
        }

        .rim-navbar .nav-link.active,
        .rim-navbar .nav-link:hover,
        .rim-navbar .nav-link:focus {
            color: var(--rim-green);
        }

        .rim-btn-book {
            background: var(--rim-green);
            border: 0;
            color: #fff;
            min-width: 112px;
            border-radius: 8px;
            padding: 0.55rem 1.3rem;
        }

        .rim-btn-book:hover,
        .rim-btn-book:focus {
            background: var(--rim-green-dark);
            color: #fff;
        }

        /* Booking card visuals matching thumbnail */
        .book-card { background: #fff; border-radius: 12px; padding: 18px; box-shadow: var(--card-shadow); border: 1px solid var(--card-border); }
        .book-rate-pill { display:inline-block; padding:10px 18px; border-radius:999px; color:#fff; font-weight:700; background: linear-gradient(90deg, var(--pill-gradient-start), var(--pill-gradient-end)); box-shadow: 0 6px 18px rgba(88,185,71,0.18); margin-bottom:12px; }
        .book-form-field { width:100%; padding:10px 12px; border-radius:8px; border:1px solid #e6eef6; background:#fbfdff; margin-bottom:12px; }
        .book-form-label { font-weight:600; margin-bottom:6px; display:block; }

        .total-amount-box { background: linear-gradient(90deg, rgba(88,185,71,0.08), rgba(63,150,51,0.06)); border-radius:10px; padding:12px 14px; margin:10px 0 12px; font-weight:800; color:var(--book-accent-end); display:flex; justify-content:space-between; align-items:center; }
        .total-amount-box .amount { background: #ffffff; padding:6px 10px; border-radius:8px; color:var(--book-accent-end); font-weight:800; }
        .confirm-btn { display:block; width:100%; padding:12px 16px; border-radius:28px; color:#fff; text-align:center; text-decoration:none; font-weight:700; background: linear-gradient(90deg, var(--confirm-gradient-start), var(--confirm-gradient-end)); box-shadow: 0 8px 20px rgba(63,150,51,0.18); border: none; }

        .confirm-btn.disabled,
        .confirm-btn:disabled {
            background: #9ca3af;
            cursor: not-allowed;
            box-shadow: none;
        }

        .booking-availability-message {
            display: none;
            border-radius: 8px;
            padding: 0.7rem 0.85rem;
            font-weight: 700;
            line-height: 1.3;
        }

        .booking-availability-message.is-loading {
            display: block;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1d4ed8;
        }

        .booking-availability-message.is-success {
            display: block;
            background: #dcfce7;
            border: 1px solid #86efac;
            color: #166534;
        }

        .booking-availability-message.is-error {
            display: block;
            background: #fee2e2;
            border: 1px solid #fca5a5;
            color: #991b1b;
        }

        .detail-wrap {
            padding-top: 6.5rem;
            padding-bottom: 3rem;
            flex: 1;
        }

        .detail-title {
            font-family: "Times New Roman", Times, serif;
            font-size: clamp(1.7rem, 4vw, 2.9rem);
            line-height: 1.05;
            margin-bottom: 0.3rem;
        }

        .hall-status-badge {
            display: inline-block;
            padding: 0.35rem 0.75rem;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            margin-bottom: 0.75rem;
        }

        .hall-status-badge.available {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
        }

        .hall-status-badge.unavailable {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .detail-subtitle {
            color: #475467;
            margin-bottom: 1.2rem;
            max-width: 70ch;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            margin-bottom: 0.9rem;
            color: #344054;
            font-weight: 600;
        }

        .back-link:hover,
        .back-link:focus {
            color: var(--rim-green-dark);
        }

        .hall-content-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 380px;
            gap: 1.4rem;
            align-items: start;
        }

        .hall-main-column {
            min-width: 0;
        }

        .gallery {
            --gallery-card-width: 340px;
            display: block;
            border-radius: 16px;
            overflow: hidden;
            margin-bottom: 1.2rem;
            box-shadow: var(--card-shadow);
        }

        .gallery-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(min(100%, var(--gallery-card-width)), var(--gallery-card-width)));
            gap: 0.75rem;
            align-items: start;
            justify-content: start;
            padding: 0.5rem;
        }

        .gallery-card {
            margin: 0;
            overflow: hidden;
            border-radius: 14px;
            aspect-ratio: 16 / 9;
            width: 100%;
            height: auto;
            min-height: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f3f4f6;
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.12);
            color: #475467;
            font-size: 0.95rem;
            line-height: 1.2;
            text-align: center;
        }

        .gallery img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform 0.35s ease;
        }

        .gallery-card:hover img {
            transform: scale(1.03);
        }

        .gallery-card.is-image-missing::after,
        .gallery-card.is-image-empty::after {
            content: "Image unavailable";
        }

        .detail-card,
        .book-card {
            background: #fff;
            border: 1px solid var(--card-border);
            border-radius: 16px;
            box-shadow: var(--card-shadow);
        }

        .detail-card {
            padding: 1.25rem;
        }

        .meta-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 0.75rem;
            margin: 1rem 0;
        }

        .meta-pill {
            background: var(--rim-soft);
            border: 1px solid var(--card-border);
            border-radius: 12px;
            padding: 0.75rem;
        }

        .meta-pill p {
            margin: 0;
            color: #475467;
            font-size: 0.9rem;
        }

        .meta-pill strong {
            display: block;
            color: #101828;
            margin-top: 0.15rem;
            font-size: 0.96rem;
        }

        .highlights {
            margin: 0;
            padding-left: 1.15rem;
        }

        .highlights li {
            margin-bottom: 0.45rem;
            color: #344054;
        }

        .book-card {
            padding: 1.15rem;
            position: sticky;
            top: 6.5rem;
            background: linear-gradient(155deg, #f8fbff 0%, #f2f6ff 46%, #eef7ff 100%);
            border-color: #d9e7ff;
        }

        .book-card-title {
            font-family: "Times New Roman", Times, serif;
            font-size: 1.95rem;
            line-height: 1;
            margin-bottom: 0.95rem;
        }

        .book-rate-pill {
            display: block;
            width: 100%;
            text-align: center;
            border-radius: 999px;
            padding: 0.72rem 1rem;
            margin-bottom: 1rem;
            background: linear-gradient(90deg, var(--book-accent-start) 0%, var(--book-accent-end) 100%);
            color: #fff;
            font-weight: 700;
            letter-spacing: 0.01em;
        }

        .book-form-label {
            display: block;
            font-weight: 700;
            margin-bottom: 0.28rem;
            color: #1f2937;
        }

        .book-form-field {
            width: 100%;
            border: 1px solid #d6dce8;
            border-radius: 8px;
            background: #fff;
            min-height: 44px;
            padding: 0.55rem 0.7rem;
            margin-bottom: 0.72rem;
            color: #111827;
        }

        .book-form-field:focus {
            border-color: var(--book-accent-start);
            box-shadow: 0 0 0 3px rgba(88, 185, 71, 0.18);
            outline: 0;
        }

        textarea.book-form-field {
            min-height: 96px;
            resize: vertical;
        }

        .book-form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.55rem;
        }

        .book-section-label {
            margin: 0.8rem 0 0.55rem;
            color: #64748b;
            font-size: 0.76rem;
            font-weight: 800;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        .booking-mode-toggle {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }

        .booking-mode-option {
            position: relative;
            display: block;
            cursor: pointer;
        }

        .booking-mode-option input {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        .booking-mode-option span {
            display: grid;
            place-items: center;
            min-height: 46px;
            border: 1px solid #cfe0f7;
            border-radius: 999px;
            background: #fff;
            color: #334155;
            font-weight: 800;
            transition: background 180ms ease, color 180ms ease, border-color 180ms ease, box-shadow 180ms ease;
        }

        .booking-mode-option input:checked + span {
            background: linear-gradient(90deg, var(--book-accent-start) 0%, var(--book-accent-end) 100%);
            border-color: transparent;
            color: #fff;
            box-shadow: 0 8px 18px rgba(63, 150, 51, 0.2);
        }

        .booking-mode-option input:focus-visible + span {
            outline: 3px solid rgba(88, 185, 71, 0.25);
            outline-offset: 2px;
        }

        .booking-mode-panel {
            overflow: hidden;
            transition: opacity 180ms ease, max-height 220ms ease, transform 180ms ease, margin 180ms ease;
        }

        .booking-mode-panel.is-hidden {
            max-height: 0 !important;
            opacity: 0;
            transform: translateY(-6px);
            margin-top: 0;
            margin-bottom: 0;
            pointer-events: none;
        }

        .book-estimate {
            border-radius: 10px;
            background: #d8f0ff;
            color: #0f3b62;
            font-weight: 700;
            padding: 0.72rem 0.8rem;
            margin: 0.22rem 0 0.82rem;
        }

        .book-meta {
            color: #334155;
            font-size: 0.88rem;
            margin-top: -0.35rem;
            margin-bottom: 0.62rem;
        }

        .book-btn {
            width: 100%;
            border: 0;
            border-radius: 999px;
            background: linear-gradient(90deg, var(--book-accent-start) 0%, var(--book-accent-end) 100%);
            color: #fff;
            padding: 0.8rem 1rem;
            font-weight: 700;
        }

        .book-btn:hover,
        .book-btn:focus {
            background: linear-gradient(90deg, #4aa23d 0%, #357e2c 100%);
            color: #fff;
        }

        .payment-overlay {
            position: fixed;
            inset: 0;
            background: linear-gradient(120deg, rgba(57, 109, 247, 0.86), rgba(109, 60, 188, 0.86));
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1200;
            padding: 1rem;
        }

        .payment-overlay.is-open {
            display: flex;
        }

        .payment-modal {
            box-sizing: border-box;
            width: 100%;
            max-width: 520px;
            max-height: calc(100vh - 2rem);
            background: #fff;
            border-radius: 16px;
            border: 1px solid #e8ebf3;
            box-shadow: 0 20px 45px rgba(10, 14, 29, 0.35);
            padding: 1.25rem 1.3rem 1.15rem;
            position: relative;
            overflow-y: auto;
            animation: paymentPop 200ms ease-out;
        }

        .payment-close {
            position: absolute;
            right: 0.8rem;
            top: 0.7rem;
            border: 0;
            background: transparent;
            color: #4b5563;
            font-size: 1.1rem;
            width: 30px;
            height: 30px;
            border-radius: 50%;
        }

        .payment-close:hover,
        .payment-close:focus {
            background: #f3f4f6;
            color: #111827;
        }

        .payment-icon {
            width: 50px;
            height: 50px;
            margin: 0 auto 0.55rem;
            border-radius: 13px;
            display: grid;
            place-items: center;
            background: linear-gradient(140deg, #dbe8ff, #edf3ff);
            color: var(--book-accent-start);
            font-size: 1.45rem;
        }

        .payment-title {
            text-align: center;
            font-family: "Times New Roman", Times, serif;
            font-size: 1.35rem;
            font-weight: 800;
            margin: 0;
        }

        .payment-subtitle {
            text-align: center;
            color: #6b7280;
            margin: 0.35rem 0 0.55rem;
            font-size: 0.9rem;
        }

        .payment-event-name {
            text-align: center;
            font-size: 1.35rem;
            font-family: "Times New Roman", Times, serif;
            font-weight: 800;
            line-height: 1.15;
            margin: 0 0 0.65rem;
        }

        .payment-info {
            color: #4b5563;
            margin-bottom: 0.8rem;
        }

        .payment-info-item {
            display: flex;
            gap: 0.45rem;
            align-items: flex-start;
            margin-bottom: 0.35rem;
            font-size: 0.95rem;
        }

        .payment-divider {
            border-top: 1px solid #e5e7eb;
            margin: 0.85rem 0 0.6rem;
        }

        .payment-summary {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.5rem 1rem;
            margin-bottom: 1rem;
            font-weight: 700;
            font-size: 0.95rem;
        }

        .payment-summary p {
            margin: 0;
        }

        .payment-cta {
            box-sizing: border-box;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            width: 100%;
            min-height: 50px;
            border: 0;
            border-radius: 999px;
            padding: 0.84rem 1rem;
            background: linear-gradient(90deg, var(--book-accent-start), var(--book-accent-end));
            color: #fff;
            text-align: center;
            font-size: 1rem;
            font-weight: 800;
            box-shadow: 0 7px 20px rgba(63, 150, 51, 0.28);
        }

        .payment-cta.disabled {
            background: #9ca3af;
            cursor: not-allowed;
            box-shadow: none;
            pointer-events: none;
        }

        .payment-cta:hover,
        .payment-cta:focus {
            color: #fff;
            background: linear-gradient(90deg, #4aa23d, #357e2c);
        }

        .payment-secure {
            text-align: center;
            color: #6b7280;
            margin-top: 0.7rem;
            margin-bottom: 0;
            font-size: 0.92rem;
        }

        .gateway-overlay {
            position: fixed;
            inset: 0;
            background: rgba(17, 24, 39, 0.62);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1300;
            padding: 1rem;
        }

        .gateway-overlay.is-open {
            display: flex;
        }

        .gateway-shell {
            width: min(980px, 100%);
            min-height: 520px;
            border-radius: 14px;
            overflow: hidden;
            display: grid;
            grid-template-columns: 290px 1fr;
            background: #fff;
            border: 4px solid #58b947;
            box-shadow: 0 26px 60px rgba(10, 14, 29, 0.42);
        }

        .gateway-left {
            background: linear-gradient(160deg, #4aa23d 0%, #4ba63e 60%, #58b947 100%);
            color: #fff;
            padding: 1rem 0.95rem;
            display: flex;
            flex-direction: column;
            gap: 0.7rem;
        }

        .gateway-brand {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            font-size: 1.5rem;
            font-family: "Times New Roman", Times, serif;
            margin-bottom: 0.3rem;
        }

        .gateway-brand-mark {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            background: rgba(255, 255, 255, 0.92);
        }

        .gateway-summary-card,
        .gateway-user-chip {
            background: rgba(255, 255, 255, 0.93);
            color: #111827;
            border-radius: 10px;
            padding: 0.8rem 0.85rem;
        }

        .gateway-summary-card p,
        .gateway-user-chip p {
            margin: 0;
        }

        .gateway-summary-title {
            color: #374151;
            font-size: 0.92rem;
            margin-bottom: 0.28rem;
        }

        .gateway-summary-amount {
            font-size: 2rem;
            font-weight: 700;
            line-height: 1;
        }

        .gateway-user-chip {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.92rem;
        }

        .gateway-left-footer {
            margin-top: auto;
            color: rgba(255, 255, 255, 0.9);
            font-size: 0.87rem;
        }

        .gateway-left-footer strong {
            font-family: "Times New Roman", Times, serif;
            font-size: 1rem;
        }

        .gateway-main {
            padding: 0.7rem 1.25rem 1rem;
            background: #fff;
        }

        .gateway-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #eceff4;
            padding-bottom: 0.55rem;
            margin-bottom: 0.7rem;
            color: #374151;
        }

        .gateway-topbar-title {
            font-weight: 700;
            margin: 0;
        }

        .gateway-close {
            border: 0;
            background: transparent;
            color: #374151;
            font-size: 1.05rem;
        }

        .gateway-section-title {
            margin: 0 0 0.45rem;
            font-weight: 700;
            color: #374151;
            font-size: 0.95rem;
        }

        .gateway-qr-card {
            border: 1px solid #eceff4;
            border-radius: 10px;
            background: #fafbff;
            padding: 0.8rem;
            display: flex;
            align-items: center;
            gap: 0.9rem;
            margin-bottom: 1rem;
        }

        .gateway-qr-image {
            width: 128px;
            height: 128px;
            border-radius: 8px;
            object-fit: cover;
            background: #fff;
            border: 1px solid #dbe0ea;
        }

        .gateway-qr-text {
            color: #4b5563;
            font-size: 0.9rem;
        }

        .gateway-apps {
            display: flex;
            gap: 0.35rem;
            flex-wrap: wrap;
            margin-top: 0.35rem;
        }

        .gateway-app-badge {
            background: #e9efff;
            border: 1px solid #d8e4ff;
            color: #2347b6;
            padding: 0.12rem 0.45rem;
            border-radius: 999px;
            font-size: 0.77rem;
            font-weight: 700;
        }

        .gateway-upi-panel {
            border: 1px solid #eceff4;
            border-radius: 10px;
            background: #fff;
            padding: 0.8rem;
        }

        .gateway-upi-label {
            display: block;
            font-weight: 700;
            margin-bottom: 0.4rem;
        }

        .gateway-upi-input {
            width: 100%;
            min-height: 44px;
            border-radius: 8px;
            border: 1px solid #c6cedb;
            padding: 0.5rem 0.65rem;
            margin-bottom: 0.65rem;
        }

        .gateway-upi-input:focus {
            border-color: #4d63d1;
            box-shadow: 0 0 0 3px rgba(77, 99, 209, 0.15);
            outline: 0;
        }

        .gateway-pay-btn {
            width: 100%;
            border: 0;
            min-height: 44px;
            border-radius: 9px;
            background: #080d27;
            color: #fff;
            font-weight: 700;
        }

        .gateway-pay-btn:hover,
        .gateway-pay-btn:focus {
            background: #131a3f;
        }

        .processing-overlay {
            position: fixed;
            inset: 0;
            background: rgba(13, 18, 34, 0.64);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1400;
            padding: 1rem;
        }

        .processing-overlay.is-open {
            display: flex;
        }

        .processing-card {
            width: min(560px, 100%);
            background: #fff;
            border-radius: 14px;
            padding: 2rem 1.2rem 1.35rem;
            text-align: center;
            box-shadow: 0 18px 40px rgba(10, 14, 29, 0.35);
        }

        .processing-card h3 {
            font-size: 2rem;
            margin-bottom: 0.35rem;
            font-family: "Times New Roman", Times, serif;
        }

        .processing-card p {
            color: #4b5563;
            margin-bottom: 1.2rem;
        }

        .processing-spinner {
            width: 68px;
            height: 68px;
            border-radius: 50%;
            border: 6px solid #f3d66a;
            border-top-color: #ffcc00;
            margin: 0 auto 1rem;
            animation: spin 1s linear infinite;
        }

        .success-overlay {
            position: fixed;
            inset: 0;
            background: rgba(17, 24, 39, 0.6);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1500;
            padding: 1rem;
        }

        .success-overlay.is-open {
            display: flex;
        }

        .success-panel {
            width: min(930px, 100%);
            background: linear-gradient(165deg, #02a84f 0%, #06b15b 100%);
            border-radius: 12px;
            color: #fff;
            padding: 1.35rem 1rem 1.15rem;
            box-shadow: 0 20px 45px rgba(6, 120, 50, 0.45);
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }

        .success-headline {
            text-align: center;
            margin-bottom: 0.8rem;
        }

        .success-headline small {
            display: block;
            opacity: 0.85;
        }

        .success-headline h3 {
            margin: 0;
            font-size: 2rem;
            font-family: "Times New Roman", Times, serif;
        }

        .success-check {
            width: 86px;
            height: 86px;
            border-radius: 50%;
            margin: 0.7rem auto;
            background: #20d163;
            border: 5px solid #76f148;
            display: grid;
            place-items: center;
            font-size: 2.1rem;
        }

        .success-receipt {
            background: #fff;
            color: #111827;
            border-radius: 10px;
            max-width: 420px;
            margin: 0.75rem auto 0.65rem;
            padding: 0.9rem 1rem;
        }

        .success-receipt-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 0.45rem;
        }

        .success-receipt-row p {
            margin: 0;
        }

        .success-receipt-small {
            color: #6b7280;
            font-size: 0.86rem;
        }

        .success-secure {
            text-align: center;
            opacity: 0.9;
            margin: 0;
        }

        .success-loading {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.55rem;
            margin: 0.15rem auto 0.75rem;
            color: rgba(255, 255, 255, 0.94);
            font-size: 0.9rem;
            font-weight: 700;
        }

        .success-loading-dot {
            width: 18px;
            height: 18px;
            border-radius: 999px;
            border: 3px solid rgba(255, 255, 255, 0.36);
            border-top-color: #ffffff;
            animation: spin 0.8s linear infinite;
        }

        .booking-success-toast {
            display: none;
            margin: 0 auto 0.9rem;
            max-width: 1120px;
            background: #dff7e6;
            border: 1px solid #9bd5ab;
            border-radius: 10px;
            color: #185f2e;
            padding: 0.7rem 0.95rem;
            font-weight: 700;
        }

        .booking-success-toast.is-open {
            display: block;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        @keyframes paymentPop {
            from {
                transform: translateY(10px) scale(0.98);
                opacity: 0;
            }
            to {
                transform: translateY(0) scale(1);
                opacity: 1;
            }
        }

        .footer {
            background: #2b2d32;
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
            text-decoration: none;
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

        @media (max-width: 991px) {
            .gallery {
                --gallery-card-width: 300px;
            }

            .gallery .gallery-grid {
                grid-template-columns: repeat(auto-fill, minmax(min(100%, var(--gallery-card-width)), var(--gallery-card-width)));
            }

            .gallery-card {
                width: 100%;
            }

            .hall-content-grid {
                grid-template-columns: 1fr;
            }

            .book-card {
                position: static;
            }

            .meta-row,
            .book-form-grid {
                grid-template-columns: 1fr;
            }

            .gateway-shell {
                grid-template-columns: 1fr;
                max-height: 92vh;
                overflow: auto;
            }

            .gateway-left {
                min-height: 210px;
            }

            .gateway-summary-amount {
                font-size: 1.6rem;
            }

            .gateway-qr-card {
                flex-direction: column;
                align-items: flex-start;
            }
        }
    </style>
    <link rel="stylesheet" href="navbar.css">
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php require __DIR__ . '/public-navbar.php'; ?>

    <main class="detail-wrap">
        <div class="container">
            <div class="booking-success-toast" id="bookingSuccessToast">Payment successful! Booking confirmed.</div>
            <a class="back-link" href="halls.php"><i class="bi bi-arrow-left"></i> Back to halls</a>
            <h1 class="detail-title"><?php echo htmlspecialchars($hall['name'], ENT_QUOTES, 'UTF-8'); ?></h1>
            <span class="hall-status-badge <?php echo $hallStatusClass; ?>"><?php echo htmlspecialchars($hallStatusLabel, ENT_QUOTES, 'UTF-8'); ?></span>
            <p class="detail-subtitle"><?php echo htmlspecialchars($hall['headline'], ENT_QUOTES, 'UTF-8'); ?></p>

            <div class="hall-content-grid">
                <div class="hall-main-column">
                    <section class="gallery" aria-label="Hall image gallery">
                        <div class="gallery-grid">
                            <?php foreach ($gallerySlots as $index => $imageUrl): ?>
                                <?php $imageUrl = trim((string) $imageUrl); ?>
                                <figure class="gallery-card <?php echo $imageUrl === '' ? 'is-image-empty' : ''; ?>">
                                    <?php if ($imageUrl !== ''): ?>
                                        <img
                                            src="<?php echo htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                            alt="View <?php echo $index + 1; ?> of <?php echo htmlspecialchars($hall['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                            loading="lazy"
                                            onerror="this.closest('.gallery-card').classList.add('is-image-missing'); this.remove();"
                                        >
                                    <?php endif; ?>
                                </figure>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <article class="detail-card">
                        <h2 class="h4 mb-2"><?php echo htmlspecialchars($detailHeading, ENT_QUOTES, 'UTF-8'); ?></h2>
                        <p class="text-muted mb-0"><?php echo htmlspecialchars($hall['description'], ENT_QUOTES, 'UTF-8'); ?></p>

                        <div class="meta-row">
                            <div class="meta-pill">
                                <p>Capacity</p>
                                <strong><?php echo htmlspecialchars($hall['capacity'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            </div>
                            <div class="meta-pill">
                                <p>Rate</p>
                                <strong><?php echo $shouldShowPrice ? htmlspecialchars($hall['price'], ENT_QUOTES, 'UTF-8') : 'Not payable'; ?></strong>
                            </div>
                            <div class="meta-pill">
                                <p>Location</p>
                                <strong><?php echo htmlspecialchars($hall['location'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            </div>
                        </div>

                        <h3 class="h5">What this venue supports</h3>
                        <ul class="highlights">
                            <?php foreach ($hall['highlights'] as $point): ?>
                                <li><?php echo htmlspecialchars($point, ENT_QUOTES, 'UTF-8'); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </article>
                </div>

                <aside class="book-card" id="bookingCard">
                    <h2 class="book-card-title">Book This Hall</h2>
                    <?php if ($requestVenueDisabled): ?>
                        <p class="detail-subtitle" style="color:#991b1b; margin-bottom: 1rem;">This hall is currently not available for booking.</p>
                    <?php endif; ?>
                    <?php if (!$canUseHallDetailBookingForm): ?>
                        <p class="detail-subtitle" style="margin-bottom: 1rem;">Sign in to request this hall or complete a booking for another organization.</p>
                        <a class="confirm-btn<?php echo $requestVenueDisabled ? ' disabled' : ''; ?>" href="<?php echo htmlspecialchars($requestVenueHref, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $requestVenueLinkAttr; ?> style="display:block; text-align:center; text-decoration:none;">
                            SIGN IN TO BOOK
                        </a>
                    <?php else: ?>
                    <?php if (!$isOthersDashboardUser): ?>
                    <div class="booking-mode-toggle" role="radiogroup" aria-label="Booking type">
                        <label class="booking-mode-option">
                            <input type="radio" name="hall_detail_booking_for" value="yourself" checked>
                            <span>For Yourself</span>
                        </label>
                        <label class="booking-mode-option">
                            <input type="radio" name="hall_detail_booking_for" value="others">
                            <span>For Others</span>
                        </label>
                    </div>
                    <?php endif; ?>

                    <div>
                        <span class="book-rate-pill booking-mode-panel<?php echo $isOthersDashboardUser ? '' : ' is-hidden'; ?>" id="bookRatePill">
                            <?php if ($dailyRate > 0): ?>Nu <?php echo number_format($dailyRate, 2); ?> /day<?php else: ?>Rate on request<?php endif; ?>
                        </span>
                    </div>

                    <div class="booking-mode-panel<?php echo $isOthersDashboardUser ? '' : ' is-hidden'; ?>" id="agencyFields">
                        <p class="book-section-label">Organization</p>
                        <label class="book-form-label" for="agencyName">Agency Name</label>
                        <input id="agencyName" class="book-form-field" type="text" placeholder="Agency or organization name">
                    </div>

                    <div class="book-form-grid">
                        <div>
                            <label class="book-form-label" for="bookingName" id="bookingNameLabel"><?php echo $isOthersDashboardUser ? 'Representative Name' : 'Name'; ?></label>
                            <input id="bookingName" class="book-form-field" type="text" placeholder="<?php echo $isOthersDashboardUser ? 'Representative name' : 'Your name'; ?>" value="<?php echo htmlspecialchars($currentUserDisplayName, ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                        <div>
                            <label class="book-form-label" for="bookingPhone">Phone Number</label>
                            <input id="bookingPhone" class="book-form-field" type="tel" placeholder="+975 xxxxxxxx" value="<?php echo htmlspecialchars($currentUserPhone, ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                    </div>

                    <label class="book-form-label" for="bookingEmail">Email</label>
                    <input id="bookingEmail" class="book-form-field" type="email" placeholder="your.email@example.com" value="<?php echo htmlspecialchars($currentUserEmail, ENT_QUOTES, 'UTF-8'); ?>" required>

                    <p class="book-section-label">Event Details</p>
                    <label class="book-form-label" for="eventName">Purpose of Booking</label>
                    <textarea id="eventName" class="book-form-field" placeholder="Describe the purpose of this booking" required></textarea>

                    <div class="book-form-grid">
                        <div>
                            <label class="book-form-label" for="eventType">Event Type</label>
                            <select id="eventType" class="book-form-field" required>
                                <option value="">Select event type</option>
                                <option>Conference</option>
                                <option>Workshop</option>
                                <option>Seminar</option>
                                <option>Meeting</option>
                                <option>Training</option>
                                <option>Cultural Event</option>
                                <option>Other</option>
                            </select>
                        </div>
                        <div>
                            <label class="book-form-label" for="guestCount">Expected Attendees</label>
                            <input id="guestCount" class="book-form-field" type="number" min="1" placeholder="Number of people" required>
                        </div>
                    </div>

                    <div class="book-form-grid">
                        <div>
                            <label class="book-form-label" for="bookingStartDate">Event Date</label>
                            <input id="bookingStartDate" class="book-form-field" type="date" placeholder="dd/mm/yyyy" value="<?php echo htmlspecialchars($defaultStartDate, ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                        <div>
                            <label class="book-form-label" for="bookingEndDate">End Date</label>
                            <input id="bookingEndDate" class="book-form-field" type="date" placeholder="dd/mm/yyyy" value="<?php echo htmlspecialchars($defaultEndDate, ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                    </div>

                    <label class="book-form-label" for="bookingTime">Time Slot</label>
                    <input id="bookingTime" class="book-form-field" type="time" value="<?php echo htmlspecialchars($defaultEventTime, ENT_QUOTES, 'UTF-8'); ?>" required>

                    <div class="booking-mode-panel<?php echo $isOthersDashboardUser ? '' : ' is-hidden'; ?>" id="paymentSummaryFields">
                        <label class="book-form-label" for="bookingDays">Number of Days</label>
                        <input id="bookingDays" class="book-form-field" type="number" min="1" value="1" readonly>
                        <p class="book-meta">Day count updates automatically from selected dates.</p>
                        <div class="total-amount-box">Estimated Total: <span id="bookingEstimateValue">Nu <?php echo number_format($estimatedPayable, 2); ?></span></div>
                    </div>

                    <div style="margin-top: 18px; display: grid; gap: 10px;">
                        <div id="bookingAvailabilityMessage" class="booking-availability-message" role="status" aria-live="polite"></div>
                        <button id="confirmBookingBtn" type="submit" form="directBookingForm" class="confirm-btn<?php echo $requestVenueDisabled ? ' disabled' : ''; ?>" <?php echo $requestVenueDisabledAttr; ?>>
                            <span id="bookingActionText">CONFIRM BOOKING</span>
                        </button>
                    </div>
                    <?php endif; ?>
                </aside>
            </div>
        </div>
    </main>

    <?php if ($useSecurePaymentFlow): ?>
    <!-- Payment Method Selection Overlay -->
    <div class="payment-overlay" id="paymentMethodOverlay" aria-hidden="true">
        <div class="payment-modal" role="dialog" aria-modal="true" aria-labelledby="paymentMethodTitle">
            <button type="button" class="payment-close" id="paymentMethodCloseBtn" aria-label="Close payment method selection">
                <i class="bi bi-x-lg"></i>
            </button>
            <div class="payment-icon"><i class="bi bi-credit-card-fill"></i></div>
            <h2 class="payment-title" id="paymentMethodTitle">Select Payment Method</h2>
            <p class="payment-subtitle">How would you like to pay?</p>

            <div style="display: grid; gap: 12px; margin: 24px 0;">
                <!-- Cash Payment Option -->
                <button type="button" class="payment-method-btn" id="cashPaymentBtn" style="background: #fff; border: 2px solid #e5e7eb; padding: 16px; border-radius: 8px; cursor: pointer; transition: all 0.3s;">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <div style="width: 48px; height: 48px; background: #f3f4f6; border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                            <i class="bi bi-cash-coin" style="font-size: 24px; color: #58b947;"></i>
                        </div>
                        <div style="text-align: left; flex: 1;">
                            <p style="margin: 0; font-weight: 600; color: #111827;">Pay in Cash</p>
                            <p style="margin: 4px 0 0 0; font-size: 0.9rem; color: #6b7280;">Pay at office during business hours</p>
                        </div>
                        <i class="bi bi-chevron-right" style="color: #9ca3af;"></i>
                    </div>
                </button>

                <!-- Online Payment Option -->
                <button type="button" class="payment-method-btn" id="onlinePaymentBtn" style="background: #fff; border: 2px solid #58b947; padding: 16px; border-radius: 8px; cursor: pointer; transition: all 0.3s;">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <div style="width: 48px; height: 48px; background: #eef8eb; border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                            <i class="bi bi-phone-vibrate" style="font-size: 24px; color: #58b947;"></i>
                        </div>
                        <div style="text-align: left; flex: 1;">
                            <p style="margin: 0; font-weight: 600; color: #111827;">Pay Online (mBoB/UPI)</p>
                            <p style="margin: 4px 0 0 0; font-size: 0.9rem; color: #6b7280;">Quick & secure payment</p>
                        </div>
                        <i class="bi bi-chevron-right" style="color: #58b947;"></i>
                    </div>
                </button>
            </div>

            <p class="payment-secure" style="margin-top: 24px;"><i class="bi bi-shield-lock-fill me-1"></i>Your booking information is secure</p>
        </div>
    </div>

    <!-- Cash Payment Instructions Overlay -->
    <div class="payment-overlay" id="cashInstructionsOverlay" aria-hidden="true">
        <div class="payment-modal" role="dialog" aria-modal="true" aria-labelledby="cashInstructionsTitle">
            <button type="button" class="payment-close" id="cashInstructionsBackBtn" aria-label="Go back to payment method">
                <i class="bi bi-arrow-left"></i>
            </button>
            <div class="payment-icon"><i class="bi bi-building"></i></div>
            <h2 class="payment-title" id="cashInstructionsTitle">Pay in Cash</h2>
            <p class="payment-subtitle">Visit our office to complete payment</p>

            <div style="background: #f3f4f6; border-radius: 8px; padding: 16px; margin: 20px 0;">
                <div style="margin-bottom: 16px;">
                    <p style="margin: 0 0 8px 0; font-weight: 600; color: #111827;">Office Location:</p>
                    <p style="margin: 0; color: #4b5563;">Semtokha, Thimphu, Bhutan</p>
                </div>
                <div style="margin-bottom: 16px;">
                    <p style="margin: 0 0 8px 0; font-weight: 600; color: #111827;">Contact:</p>
                    <p style="margin: 0; color: #4b5563;"><i class="bi bi-telephone-fill me-1"></i>+975 351014</p>
                </div>
                <div>
                    <p style="margin: 0 0 8px 0; font-weight: 600; color: #111827;">Hours:</p>
                    <p style="margin: 0; color: #4b5563;">Monday - Friday: 9:00 AM - 5:00 PM</p>
                </div>
            </div>

            <p style="font-size: 0.9rem; color: #6b7280; margin: 16px 0;">After payment at office, your booking will be confirmed. Please mention your reference number from the booking confirmation email.</p>

            <button type="button" class="payment-cta" id="cashConfirmBtn" style="background: #58b947; color: white; border: none; width: 100%; margin-top: 12px;">
                <i class="bi bi-check-circle-fill me-1"></i>Confirm Cash Payment
            </button>
            <p class="payment-secure"><i class="bi bi-shield-lock-fill me-1"></i>Your booking is reserved</p>
        </div>
    </div>

    <div class="payment-overlay" id="paymentOverlay" aria-hidden="true">
        <div class="payment-modal" role="dialog" aria-modal="true" aria-labelledby="paymentTitle">
            <button type="button" class="payment-close" id="paymentCloseBtn" aria-label="Close payment preview">
                <i class="bi bi-x-lg"></i>
            </button>
            <div class="payment-icon"><i class="bi bi-credit-card-fill"></i></div>
            <h2 class="payment-title" id="paymentTitle">Complete Your Payment</h2>
            <p class="payment-subtitle">You are requesting this hall booking</p>
            <h3 class="payment-event-name" id="paymentVenueName"><?php echo htmlspecialchars($hall['name'], ENT_QUOTES, 'UTF-8'); ?></h3>

            <div class="payment-info">
                <p class="payment-info-item"><i class="bi bi-calendar-event-fill"></i><span id="paymentDateRange">-</span></p>
                <p class="payment-info-item"><i class="bi bi-geo-alt-fill"></i><span id="paymentVenueLocation"><?php echo htmlspecialchars($hall['location'], ENT_QUOTES, 'UTF-8'); ?></span></p>
            </div>

            <div class="payment-divider"></div>
            <div class="payment-summary">
                <p>Days: <span id="paymentDays">1</span></p>
                <p>Subtotal: <span id="paymentSubtotal">Nu <?php echo number_format($estimatedSubtotal, 2); ?></span></p>
                <p>GST (<?php echo number_format($gstRatePercent, 2); ?>%): <span id="paymentGst">Nu <?php echo number_format($estimatedGst, 2); ?></span></p>
                <p>Total: <span id="paymentTotal">Nu <?php echo number_format($estimatedTotal, 2); ?></span></p>
                <p>Payable now: <span id="paymentPayable">Nu <?php echo number_format($estimatedPayable, 2); ?></span></p>
            </div>

            <a class="payment-cta<?php echo $requestVenueDisabled ? ' disabled' : ''; ?>" id="paymentProceedBtn" href="<?php echo htmlspecialchars($requestVenueHref, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $requestVenueLinkAttr; ?>>
                <i class="bi bi-lock-fill me-1"></i>Pay <span id="paymentTotalCta">Nu <?php echo number_format($estimatedPayable, 2); ?></span> Securely
            </a>
            <p class="payment-secure"><i class="bi bi-shield-lock-fill me-1"></i>Secured hall request confirmation</p>
        </div>
    </div>

    <div class="gateway-overlay" id="gatewayOverlay" aria-hidden="true">
        <div class="gateway-shell" role="dialog" aria-modal="true" aria-labelledby="gatewayTitle">
            <aside class="gateway-left">
                <div class="gateway-brand">
                    <span class="gateway-brand-mark"></span>
                    <span>RIM Event booking</span>
                </div>

                <div class="gateway-summary-card">
                    <p class="gateway-summary-title">Price Summary</p>
                    <p class="gateway-summary-amount" id="gatewayAmount">Nu <?php echo number_format($estimatedPayable, 2); ?></p>
                </div>

                <div class="gateway-user-chip">
                    <p>Contact <span id="gatewayPhone">+975 77744701</span></p>
                    <i class="bi bi-chevron-right"></i>
                </div>

                <p class="gateway-left-footer">Secured by <strong>mBoB/UPI</strong></p>
            </aside>

            <section class="gateway-main">
                <div class="gateway-topbar">
                    <button type="button" class="gateway-close" id="gatewayBackBtn" aria-label="Back to payment preview"><i class="bi bi-arrow-left"></i></button>
                    <p class="gateway-topbar-title" id="gatewayTitle">Payment Options</p>
                    <button type="button" class="gateway-close" id="gatewayCloseBtn" aria-label="Close payment options"><i class="bi bi-x-lg"></i></button>
                </div>

                <div style="margin-bottom:0.75rem;">
                    <p class="gateway-section-title">Choose payment method</p>
                    <div style="display:flex; gap:12px; margin-top:8px; align-items:center;">
                        <label style="display:flex; align-items:center; gap:8px;">
                            <input type="radio" name="gatewayPaymentMethod" value="online" id="gatewayMethodOnline" checked>
                            <span>Online (QR / UPI)</span>
                        </label>
                        <label style="display:flex; align-items:center; gap:8px;">
                            <input type="radio" name="gatewayPaymentMethod" value="cash" id="gatewayMethodCash">
                            <span>Cash (Pay at Admin Office)</span>
                        </label>
                    </div>
                </div>

                <p class="gateway-section-title">mbob QR</p>
                <div class="gateway-qr-card">
                    <img
                        class="gateway-qr-image"
                        src="images/mbob-scan-pay.jpg"
                        alt="mBoB scan and pay QR"
                        onerror="this.onerror=null;this.src='https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=RIM-HALL-BOOKING';"
                    >
                    <div class="gateway-qr-text">
                        Scan the QR using mBoB or any UPI app.
                        <div class="gateway-apps">
                            <span class="gateway-app-badge">mPay</span>
                            <span class="gateway-app-badge">BDB</span>
                            <span class="gateway-app-badge">BOB</span>
                            <span class="gateway-app-badge">PNB</span>
                            <span class="gateway-app-badge">iPAY</span>
                        </div>
                    </div>
                </div>

                <div class="gateway-upi-panel">
                    <label class="gateway-upi-label" for="gatewayUpiInput">Upload Payment Screenshot</label>
                    <input id="gatewayUpiInput" class="gateway-upi-input" type="file" name="payment_screenshot" form="gatewayBookingForm" accept="image/jpeg,image/png,image/webp" required>
                    <button type="button" class="gateway-pay-btn" id="gatewayVerifyPayBtn">Submit Payment</button>
                </div>

                <!-- Cash panel -->
                <div id="gatewayCashPanel" style="display:none; margin-top:12px;">
                    <div style="border:1px solid #f3e7e7; border-radius:8px; padding:12px; background:#fff7f7;">
                        <p style="margin:0 0 8px; font-weight:700; color:#b91c1c;">Pay by Cash</p>
                        <p style="margin:0 0 8px; color:#374151;">Please visit the admin office to complete the cash payment. After payment, enter the receipt or reference number here or leave blank and the admin will confirm.</p>
                        <div style="display:flex; gap:8px;">
                            <input id="gatewayCashRef" class="gateway-upi-input" type="text" placeholder="Receipt / Reference (optional)">
                            <button type="button" class="gateway-pay-btn" id="gatewayCashBtn" style="background:#b91c1c;">Confirm Cash Payment</button>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <div class="processing-overlay" id="processingOverlay" aria-hidden="true">
        <div class="processing-card" role="status" aria-live="polite">
            <h3>Confirming Payment</h3>
            <p>This will only take a few seconds.</p>
            <div class="processing-spinner"></div>
            <p class="payment-secure mb-0"><i class="bi bi-shield-lock-fill me-1"></i>Secured by mBoB/UPI</p>
        </div>
    </div>

    <div class="success-overlay" id="successOverlay" aria-hidden="true">
        <div class="success-panel" role="status" aria-live="polite">
            <div class="success-headline">
                <small>You will be redirected in <span id="successCountdown">4</span> seconds</small>
                <h3>Payment Successful</h3>
            </div>
            <div class="success-check"><i class="bi bi-check-lg"></i></div>
            <div class="success-loading" aria-hidden="true"><span class="success-loading-dot"></span><span>Finalizing booking...</span></div>

            <div class="success-receipt">
                <div class="success-receipt-row">
                    <p><strong>RIM Event Booking</strong></p>
                    <p><strong id="successAmount">Nu <?php echo number_format($estimatedPayable, 2); ?></strong></p>
                </div>
                <p class="success-receipt-small mb-1" id="successDateTime">-</p>
                <p class="success-receipt-small mb-1">Hall: <span id="successHallName"><?php echo htmlspecialchars($hall['name'], ENT_QUOTES, 'UTF-8'); ?></span></p>
                <p class="success-receipt-small mb-0">Transaction ID: <span id="successTxnId">pay_RIM000000</span></p>
            </div>

            <p class="success-secure"><i class="bi bi-shield-check me-1"></i>Secured by mBoB/UPI</p>
        </div>
    </div>

    <form id="gatewayBookingForm" method="POST" action="book.php" enctype="multipart/form-data" style="display:none;">
        <input type="hidden" name="hall_id" id="gatewayHallId" value="<?php echo (int) $selectedHallIdForRequest; ?>">
        <input type="hidden" name="event_date" id="gatewayEventDate" value="<?php echo htmlspecialchars($defaultStartDate, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="end_date" id="gatewayEndDate" value="<?php echo htmlspecialchars($defaultEndDate, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="number_of_days" id="gatewayNumberOfDays" value="1">
        <input type="hidden" name="event_time" id="gatewayEventTime" value="<?php echo htmlspecialchars($defaultEventTime, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="booking_for" id="gatewayBookingFor" value="<?php echo htmlspecialchars($bookingFor, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="contact_name" id="gatewayContactName" value="">
        <input type="hidden" name="contact_email" id="gatewayContactEmail" value="">
        <input type="hidden" name="contact_phone" id="gatewayContactPhone" value="">
        <input type="hidden" name="agency_name" id="gatewayAgencyName" value="">
        <input type="hidden" name="event_name" id="gatewayEventName" value="">
        <input type="hidden" name="guest_count" id="gatewayGuestCount" value="">
        <input type="hidden" name="special_instructions" id="gatewaySpecialInstructions" value="">
        <input type="hidden" name="payment_option" id="gatewayPaymentOption" value="full">
        <input type="hidden" name="payment_confirmed" id="gatewayPaymentConfirmed" value="1">
        <input type="hidden" name="payment_method" id="gatewayPaymentMethod" value="online">
        <input type="hidden" name="journal_number" id="gatewayJournalNumber" value="">
    </form>
    <?php endif; ?>

    <form id="directBookingForm" method="POST" action="book.php" style="display:none;">
        <input type="hidden" name="hall_id" id="directHallId" value="<?php echo (int) $selectedHallIdForRequest; ?>">
        <input type="hidden" name="event_date" id="directEventDate" value="<?php echo htmlspecialchars($defaultStartDate, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="end_date" id="directEndDate" value="<?php echo htmlspecialchars($defaultEndDate, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="number_of_days" id="directNumberOfDays" value="1">
        <input type="hidden" name="event_time" id="directEventTime" value="<?php echo htmlspecialchars($defaultEventTime, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="booking_for" id="directBookingFor" value="<?php echo htmlspecialchars($bookingFor, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="contact_name" id="directContactName" value="">
        <input type="hidden" name="contact_email" id="directContactEmail" value="">
        <input type="hidden" name="contact_phone" id="directContactPhone" value="">
        <input type="hidden" name="agency_name" id="directAgencyName" value="">
        <input type="hidden" name="event_name" id="directEventName" value="">
        <input type="hidden" name="guest_count" id="directGuestCount" value="">
        <input type="hidden" name="special_instructions" id="directSpecialInstructions" value="">
    </form>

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
            const startDateInput = document.getElementById('bookingStartDate');
            const endDateInput = document.getElementById('bookingEndDate');
            const timeInput = document.getElementById('bookingTime');
            const daysInput = document.getElementById('bookingDays');
            const estimateValue = document.getElementById('bookingEstimateValue');
            const requestButton = document.getElementById('requestVenueBtn');
            const paymentOverlay = document.getElementById('paymentOverlay');
            const paymentCloseBtn = document.getElementById('paymentCloseBtn');
            const paymentDateRange = document.getElementById('paymentDateRange');
            const paymentDays = document.getElementById('paymentDays');
            const paymentSubtotal = document.getElementById('paymentSubtotal');
            const paymentGst = document.getElementById('paymentGst');
            const paymentTotal = document.getElementById('paymentTotal');
            const paymentPayable = document.getElementById('paymentPayable');
            const paymentTotalCta = document.getElementById('paymentTotalCta');
            const paymentProceedBtn = document.getElementById('paymentProceedBtn');
            const gatewayOverlay = document.getElementById('gatewayOverlay');
            const gatewayBackBtn = document.getElementById('gatewayBackBtn');
            const gatewayCloseBtn = document.getElementById('gatewayCloseBtn');
            const gatewayVerifyPayBtn = document.getElementById('gatewayVerifyPayBtn');
            const gatewayAmount = document.getElementById('gatewayAmount');
            const gatewayPhone = document.getElementById('gatewayPhone');
            const gatewayUpiInput = document.getElementById('gatewayUpiInput');
            const bookingPhoneInput = document.getElementById('bookingPhone');
            const bookingSuccessToast = document.getElementById('bookingSuccessToast');
            const processingOverlay = document.getElementById('processingOverlay');
            const successOverlay = document.getElementById('successOverlay');
            const successCountdown = document.getElementById('successCountdown');
            const successAmount = document.getElementById('successAmount');
            const successDateTime = document.getElementById('successDateTime');
            const successTxnId = document.getElementById('successTxnId');
            const gatewayContactName = document.getElementById('gatewayContactName');
            const gatewayContactEmail = document.getElementById('gatewayContactEmail');
            const gatewayContactPhone = document.getElementById('gatewayContactPhone');
            const gatewayAgencyName = document.getElementById('gatewayAgencyName');
            const gatewayEventName = document.getElementById('gatewayEventName');
            const gatewayGuestCount = document.getElementById('gatewayGuestCount');
            const gatewaySpecialInstructions = document.getElementById('gatewaySpecialInstructions');
            const gatewayBookingForm = document.getElementById('gatewayBookingForm');
            const gatewayBookingFor = document.getElementById('gatewayBookingFor');
            const confirmBookingButton = document.getElementById('confirmBookingBtn');
            const gatewayHallId = document.getElementById('gatewayHallId');
            const gatewayEventDate = document.getElementById('gatewayEventDate');
            const gatewayEndDate = document.getElementById('gatewayEndDate');
            const gatewayNumberOfDays = document.getElementById('gatewayNumberOfDays');
            const gatewayEventTime = document.getElementById('gatewayEventTime');
            const gatewayJournalNumber = document.getElementById('gatewayJournalNumber');
            const gatewayPaymentConfirmed = document.getElementById('gatewayPaymentConfirmed');
            const agencyNameInput = document.getElementById('agencyName');
            const eventNameInput = document.getElementById('eventName');
            const eventTypeInput = document.getElementById('eventType');
            const guestCountInput = document.getElementById('guestCount');
            const bookingModeRadios = document.querySelectorAll('input[name="hall_detail_booking_for"]');
            const agencyFields = document.getElementById('agencyFields');
            const paymentSummaryFields = document.getElementById('paymentSummaryFields');
            const availabilityMessage = document.getElementById('bookingAvailabilityMessage');
            const bookRatePill = document.getElementById('bookRatePill');
            const bookingActionText = document.getElementById('bookingActionText');
            const bookingNameLabel = document.getElementById('bookingNameLabel');
            const directBookingForm = document.getElementById('directBookingForm');
            const directHallId = document.getElementById('directHallId');
            const directEventDate = document.getElementById('directEventDate');
            const directEndDate = document.getElementById('directEndDate');
            const directNumberOfDays = document.getElementById('directNumberOfDays');
            const directEventTime = document.getElementById('directEventTime');
            const directBookingFor = document.getElementById('directBookingFor');
            const directContactName = document.getElementById('directContactName');
            const directContactEmail = document.getElementById('directContactEmail');
            const directContactPhone = document.getElementById('directContactPhone');
            const directAgencyName = document.getElementById('directAgencyName');
            const directEventName = document.getElementById('directEventName');
            const directGuestCount = document.getElementById('directGuestCount');
            const directSpecialInstructions = document.getElementById('directSpecialInstructions');
            const actionButton = confirmBookingButton || requestButton;
            const baseUrl = <?php echo json_encode($requestVenueBaseUrl, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
            const dailyRate = <?php echo json_encode($dailyRate, JSON_NUMERIC_CHECK); ?>;
            const gstRate = <?php echo json_encode($gstRate, JSON_NUMERIC_CHECK); ?>;
            const selectedHallId = <?php echo (int) $selectedHallIdForRequest; ?>;
            const useSecurePaymentFlow = <?php echo $useSecurePaymentFlow ? 'true' : 'false'; ?>;
            const isLoggedIn = <?php echo is_logged_in() ? 'true' : 'false'; ?>;
            const openPaymentOnLoad = <?php echo $openPaymentOnLoad ? 'true' : 'false'; ?>;
            const isOtherAgencyUser = <?php echo $isOthersDashboardUser ? 'true' : 'false'; ?>;

            if (!startDateInput || !endDateInput || !timeInput) {
                return;
            }

            const formatCurrency = function (amount) {
                return 'Nu ' + Number(amount || 0).toFixed(2);
            };

            const currentBookingMode = function () {
                if (isOtherAgencyUser) {
                    return 'others';
                }

                const checkedMode = document.querySelector('input[name="hall_detail_booking_for"]:checked');
                return checkedMode ? checkedMode.value : 'yourself';
            };

            const setPanelHidden = function (panel, hidden) {
                if (!panel) {
                    return;
                }

                if (!panel.dataset.expandedHeight) {
                    panel.dataset.expandedHeight = String(panel.scrollHeight + 24);
                }

                panel.style.maxHeight = hidden ? '0px' : panel.dataset.expandedHeight + 'px';
                panel.classList.toggle('is-hidden', hidden);
            };

            const updateBookingMode = function () {
                const isForOthers = currentBookingMode() === 'others';

                setPanelHidden(agencyFields, !isForOthers);
                setPanelHidden(paymentSummaryFields, !isForOthers);
                setPanelHidden(bookRatePill, !isForOthers);

                if (agencyNameInput) {
                    agencyNameInput.required = isForOthers;
                }

                if (bookingNameLabel) {
                    bookingNameLabel.textContent = isForOthers ? 'Representative Name' : 'Name';
                }

                const bookingNameInput = document.getElementById('bookingName');
                if (bookingNameInput) {
                    bookingNameInput.placeholder = isForOthers ? 'Representative name' : 'Your name';
                }

                if (bookingActionText) {
                    bookingActionText.textContent = 'CONFIRM BOOKING';
                }

                updateEstimate();
            };

            // Pre-fill contact fields from query params if provided
            try {
                const params = new URLSearchParams(window.location.search);
                const cName = params.get('contact_name') || '';
                const cEmail = params.get('contact_email') || '';
                const cPhone = params.get('contact_phone') || '';
                const aName = params.get('agency_name') || '';
                const eName = params.get('event_name') || '';
                const gCount = params.get('guest_count') || '';
                const sInstructions = params.get('special_instructions') || '';
                if (gatewayContactName && cName) gatewayContactName.value = decodeURIComponent(cName);
                if (gatewayContactEmail && cEmail) gatewayContactEmail.value = decodeURIComponent(cEmail);
                if (gatewayContactPhone && cPhone) gatewayContactPhone.value = decodeURIComponent(cPhone);
                if (gatewayAgencyName) gatewayAgencyName.value = decodeURIComponent(aName);
                if (gatewayEventName) gatewayEventName.value = decodeURIComponent(eName);
                if (gatewayGuestCount) gatewayGuestCount.value = decodeURIComponent(gCount);
                if (gatewaySpecialInstructions) gatewaySpecialInstructions.value = decodeURIComponent(sInstructions);
                if (agencyNameInput && aName) agencyNameInput.value = decodeURIComponent(aName);
                if (eventNameInput && eName) eventNameInput.value = decodeURIComponent(eName);
                if (guestCountInput && gCount) guestCountInput.value = decodeURIComponent(gCount);
                    if (directContactName && cName) directContactName.value = decodeURIComponent(cName);
                    if (directContactEmail && cEmail) directContactEmail.value = decodeURIComponent(cEmail);
                    if (directContactPhone && cPhone) directContactPhone.value = decodeURIComponent(cPhone);
                    if (directAgencyName) directAgencyName.value = decodeURIComponent(aName);
                    if (directEventName) directEventName.value = decodeURIComponent(eName);
                    if (directGuestCount) directGuestCount.value = decodeURIComponent(gCount);
                    if (directSpecialInstructions) directSpecialInstructions.value = decodeURIComponent(sInstructions);
            } catch (error) {
                // Ignore malformed query-string values and keep the form usable.
            }

            const toDate = function (value) {
                const parsed = new Date(value + 'T00:00:00');
                return Number.isNaN(parsed.getTime()) ? null : parsed;
            };

            const toFriendlyDate = function (value) {
                const date = toDate(value);
                if (!date) {
                    return value;
                }

                return date.toLocaleDateString('en-GB', {
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric',
                });
            };

            const calculateDays = function () {
                const startDate = toDate(startDateInput.value);
                const endDate = toDate(endDateInput.value);

                if (!startDate || !endDate || endDate < startDate) {
                    return 1;
                }

                return Math.floor((endDate.getTime() - startDate.getTime()) / (24 * 60 * 60 * 1000)) + 1;
            };

            const updatePaymentPreview = function (totalDays, subtotalAmount, gstAmount, totalAmount, payableAmount) {
                if (!paymentDateRange || !paymentDays || !paymentTotal || !paymentTotalCta || !paymentProceedBtn) {
                    return;
                }

                const dateLabel = toFriendlyDate(startDateInput.value) + ' to ' + toFriendlyDate(endDateInput.value);
                paymentDateRange.textContent = dateLabel;
                paymentDays.textContent = String(totalDays);
                if (paymentSubtotal) paymentSubtotal.textContent = formatCurrency(subtotalAmount);
                if (paymentGst) paymentGst.textContent = formatCurrency(gstAmount);
                paymentTotal.textContent = formatCurrency(totalAmount);
                if (paymentPayable) paymentPayable.textContent = formatCurrency(payableAmount);
                paymentTotalCta.textContent = formatCurrency(payableAmount);
                paymentProceedBtn.href = actionButton ? actionButton.href : baseUrl;
            };

            let availabilityTimer = null;
            let availabilityRequestId = 0;
            let availabilityBlocked = false;

            const setAvailabilityMessage = function (message, kind) {
                if (!availabilityMessage) {
                    return;
                }

                availabilityMessage.textContent = message || '';
                availabilityMessage.className = 'booking-availability-message';
                if (kind) {
                    availabilityMessage.classList.add('is-' + kind);
                }
            };

            const setConfirmAvailabilityBlocked = function (blocked) {
                availabilityBlocked = blocked;
                if (!confirmBookingButton || confirmBookingButton.dataset.submitting === '1') {
                    return;
                }

                if (blocked || <?php echo $requestVenueDisabled ? 'true' : 'false'; ?>) {
                    confirmBookingButton.disabled = true;
                    confirmBookingButton.setAttribute('aria-disabled', 'true');
                } else {
                    confirmBookingButton.disabled = false;
                    confirmBookingButton.removeAttribute('aria-disabled');
                }
            };

            const checkInlineAvailability = function () {
                window.clearTimeout(availabilityTimer);

                if (!selectedHallId || !startDateInput.value || !endDateInput.value || !timeInput.value) {
                    setAvailabilityMessage('', '');
                    setConfirmAvailabilityBlocked(false);
                    return;
                }

                availabilityTimer = window.setTimeout(function () {
                    const requestId = ++availabilityRequestId;
                    const params = new URLSearchParams();
                    params.set('hall_id', String(selectedHallId));
                    params.set('event_date', String(startDateInput.value || ''));
                    params.set('end_date', String(endDateInput.value || startDateInput.value || ''));
                    params.set('event_time', String(timeInput.value || ''));

                    setAvailabilityMessage('Checking venue availability...', 'loading');

                    fetch('api-check-availability.php?' + params.toString(), { method: 'GET', credentials: 'same-origin' })
                        .then(function (response) {
                            return response.json();
                        })
                        .then(function (data) {
                            if (requestId !== availabilityRequestId) {
                                return;
                            }

                            if (!data || !data.ok) {
                                setAvailabilityMessage(data && data.message ? data.message : 'This venue is already booked for the selected date.', 'error');
                                setConfirmAvailabilityBlocked(true);
                                return;
                            }

                            setAvailabilityMessage('Venue is available for the selected date.', 'success');
                            setConfirmAvailabilityBlocked(false);
                        })
                        .catch(function () {
                            if (requestId !== availabilityRequestId) {
                                return;
                            }
                            setAvailabilityMessage('', '');
                            setConfirmAvailabilityBlocked(false);
                        });
                }, 250);
            };

            const updateEstimate = function () {
                const startDate = toDate(startDateInput.value);
                const endDate = toDate(endDateInput.value);
                const isForOthers = currentBookingMode() === 'others';

                if (!startDate || !endDate || endDate < startDate) {
                    if (daysInput) daysInput.value = '1';
                    const subtotal = dailyRate > 0 ? dailyRate : 0;
                    const gst = subtotal * gstRate;
                    const total = subtotal + gst;
                    const payable = total;
                    if (estimateValue) estimateValue.textContent = dailyRate > 0 ? formatCurrency(payable) : 'Pending quote';
                    if (actionButton) actionButton.href = baseUrl;
                    updatePaymentPreview(1, subtotal, gst, total, payable);
                    checkInlineAvailability();
                    return;
                }

                const msInDay = 24 * 60 * 60 * 1000;
                const totalDays = Math.floor((endDate.getTime() - startDate.getTime()) / msInDay) + 1;

                if (daysInput) daysInput.value = String(totalDays);

                const subtotal = dailyRate > 0 ? dailyRate * totalDays : 0;
                const gst = subtotal * gstRate;
                const total = subtotal + gst;
                const payable = total;
                if (estimateValue) estimateValue.textContent = dailyRate > 0 ? formatCurrency(payable) : 'Pending quote';

                const separator = baseUrl.includes('?') ? '&' : '?';
                if (actionButton) {
                    actionButton.href = baseUrl
                        + separator
                        + 'event_date=' + encodeURIComponent(startDateInput.value)
                        + '&end_date=' + encodeURIComponent(endDateInput.value)
                        + '&event_time=' + encodeURIComponent(timeInput.value || '09:00')
                        + '&booking_for=' + encodeURIComponent(isForOthers ? 'others' : 'yourself');
                }
                updatePaymentPreview(totalDays, subtotal, gst, total, payable);
                checkInlineAvailability();
            };

            const openPaymentModal = function () {
                if (!paymentOverlay) {
                    window.location.href = actionButton ? actionButton.href : baseUrl;
                    return;
                }

                paymentOverlay.classList.add('is-open');
                paymentOverlay.setAttribute('aria-hidden', 'false');
            };

            const closePaymentModal = function () {
                if (!paymentOverlay) {
                    return;
                }

                paymentOverlay.classList.remove('is-open');
                paymentOverlay.setAttribute('aria-hidden', 'true');
            };

            const openGatewayModal = function () {
                if (!gatewayOverlay) {
                    window.location.href = paymentProceedBtn ? paymentProceedBtn.href : (actionButton ? actionButton.href : baseUrl);
                    return;
                }

                if (gatewayAmount && paymentTotalCta) {
                    gatewayAmount.textContent = paymentTotalCta.textContent;
                }

                if (gatewayPhone && bookingPhoneInput) {
                    const phone = bookingPhoneInput.value.trim();
                    gatewayPhone.textContent = phone !== '' ? phone : '+975 XXXXXX';
                }

                gatewayOverlay.classList.add('is-open');
                gatewayOverlay.setAttribute('aria-hidden', 'false');
            };

            const closeGatewayModal = function () {
                if (!gatewayOverlay) {
                    return;
                }

                gatewayOverlay.classList.remove('is-open');
                gatewayOverlay.setAttribute('aria-hidden', 'true');
            };

            const validateBookingCard = function () {
                const requiredFields = [
                    document.getElementById('bookingName'),
                    document.getElementById('bookingEmail'),
                    bookingPhoneInput,
                    eventNameInput,
                    eventTypeInput,
                    guestCountInput,
                    startDateInput,
                    endDateInput,
                    timeInput,
                ];

                if (currentBookingMode() === 'others') {
                    requiredFields.unshift(agencyNameInput);
                }

                for (const field of requiredFields) {
                    if (field && typeof field.reportValidity === 'function' && !field.reportValidity()) {
                        return false;
                    }
                }

                return true;
            };

            const getBookingNotes = function () {
                const eventType = eventTypeInput ? eventTypeInput.value.trim() : '';
                return 'Event Type: ' + eventType;
            };

            const openProcessing = function () {
                if (!processingOverlay) {
                    return;
                }

                processingOverlay.classList.add('is-open');
                processingOverlay.setAttribute('aria-hidden', 'false');
            };

            const closeProcessing = function () {
                if (!processingOverlay) {
                    return;
                }

                processingOverlay.classList.remove('is-open');
                processingOverlay.setAttribute('aria-hidden', 'true');
            };

            const openSuccess = function () {
                if (!successOverlay) {
                    return;
                }

                if (successAmount && paymentTotalCta) {
                    successAmount.textContent = paymentTotalCta.textContent;
                }

                if (successDateTime) {
                    successDateTime.textContent = toFriendlyDate(startDateInput.value) + ' at ' + (timeInput.value || '09:00');
                }

                if (successTxnId) {
                    const randomSuffix = Math.random().toString(36).slice(2, 10).toUpperCase();
                    successTxnId.textContent = 'pay_RIM' + randomSuffix;
                }

                successOverlay.classList.add('is-open');
                successOverlay.setAttribute('aria-hidden', 'false');
            };

            const runPaymentSuccessFlow = function () {
                closeGatewayModal();
                openProcessing();

                window.setTimeout(function () {
                    closeProcessing();
                    openSuccess();

                    if (bookingSuccessToast) {
                        bookingSuccessToast.classList.add('is-open');
                    }

                    let remaining = 4;
                    if (successCountdown) {
                        successCountdown.textContent = String(remaining);
                    }

                    const intervalId = window.setInterval(function () {
                        remaining -= 1;
                        if (successCountdown) {
                            successCountdown.textContent = String(Math.max(remaining, 0));
                        }

                        if (remaining <= 0) {
                            window.clearInterval(intervalId);
                            submitConfirmedBooking();
                        }
                    }, 1000);
                }, 1200);
            };

            const submitConfirmedBooking = function () {
                if (!gatewayBookingForm || !gatewayHallId || !gatewayEventDate || !gatewayEndDate || !gatewayEventTime || !gatewayJournalNumber) {
                    window.location.href = actionButton ? actionButton.href : baseUrl;
                    return;
                }

                const selectedBookingFor = 'others';
                const bookingName = document.getElementById('bookingName');
                const bookingEmail = document.getElementById('bookingEmail');
                const bookingPhone = document.getElementById('bookingPhone');

                gatewayHallId.value = String(selectedHallId);
                gatewayEventDate.value = startDateInput.value;
                gatewayEndDate.value = endDateInput.value;
                if (gatewayNumberOfDays) gatewayNumberOfDays.value = String(calculateDays());
                gatewayEventTime.value = timeInput.value || '09:00';
                gatewayJournalNumber.value = gatewayUpiInput && gatewayUpiInput.type !== 'file' ? gatewayUpiInput.value.trim() : '';
                if (gatewayBookingFor) gatewayBookingFor.value = selectedBookingFor;
                if (gatewayContactName && bookingName) gatewayContactName.value = bookingName.value.trim();
                if (gatewayContactEmail && bookingEmail) gatewayContactEmail.value = bookingEmail.value.trim();
                if (gatewayContactPhone && bookingPhone) gatewayContactPhone.value = bookingPhone.value.trim();
                if (gatewayAgencyName && agencyNameInput) gatewayAgencyName.value = agencyNameInput.value.trim();
                if (gatewayEventName && eventNameInput) gatewayEventName.value = eventNameInput.value.trim();
                if (gatewayGuestCount && guestCountInput) gatewayGuestCount.value = guestCountInput.value.trim();
                if (gatewaySpecialInstructions) gatewaySpecialInstructions.value = getBookingNotes();
                gatewayBookingForm.submit();
            };

            let isDirectBookingSubmitting = false;
            const storeOriginalBookingActionText = function () {
                if (!bookingActionText) {
                    return;
                }

                const currentText = bookingActionText.textContent || bookingActionText.innerText || bookingActionText.innerHTML || '';
                bookingActionText.dataset.originalText = currentText.trim();
            };

            const setSubmitting = function (submitting) {
                if (!confirmBookingButton) {
                    return;
                }

                isDirectBookingSubmitting = submitting;
                confirmBookingButton.dataset.submitting = submitting ? '1' : '0';
                confirmBookingButton.disabled = submitting;
                confirmBookingButton.setAttribute('aria-disabled', submitting ? 'true' : 'false');

                if (bookingActionText && submitting) {
                    storeOriginalBookingActionText();
                    bookingActionText.textContent = 'Submitting...';
                } else if (bookingActionText) {
                    bookingActionText.textContent = bookingActionText.dataset.originalText || 'CONFIRM BOOKING';
                }
            };

            const resetBookingButtonState = function () {
                setSubmitting(false);
                setConfirmAvailabilityBlocked(availabilityBlocked);
            };

            const fillDirectBookingForm = function () {
                if (!directBookingForm || !directHallId || !directEventDate || !directEndDate || !directEventTime) {
                    return false;
                }

                const selectedBookingFor = currentBookingMode();
                const bookingName = document.getElementById('bookingName');
                const bookingEmail = document.getElementById('bookingEmail');
                const bookingPhone = document.getElementById('bookingPhone');

                directHallId.value = String(selectedHallId);
                directEventDate.value = startDateInput.value;
                directEndDate.value = endDateInput.value;
                if (directNumberOfDays) directNumberOfDays.value = String(calculateDays());
                directEventTime.value = timeInput.value || '09:00';
                if (directBookingFor) directBookingFor.value = selectedBookingFor;
                if (directContactName && bookingName) directContactName.value = bookingName.value.trim();
                if (directContactEmail && bookingEmail) directContactEmail.value = bookingEmail.value.trim();
                if (directContactPhone && bookingPhone) directContactPhone.value = bookingPhone.value.trim();
                if (directAgencyName && agencyNameInput) directAgencyName.value = agencyNameInput.value.trim();
                if (directEventName && eventNameInput) directEventName.value = eventNameInput.value.trim();
                if (directGuestCount && guestCountInput) directGuestCount.value = guestCountInput.value.trim();
                if (directSpecialInstructions) directSpecialInstructions.value = getBookingNotes();

                return true;
            };

            const parseJsonResponse = function (text) {
                try {
                    return JSON.parse(text);
                } catch (error) {
                    console.error('[Hall booking] Invalid JSON response:', text);
                    throw new Error('The booking server returned an invalid response. Check PHP errors in book.php.');
                }
            };

            const submitDirectBookingRequest = async function (event) {
                if (event) {
                    event.preventDefault();
                }

                console.log('[Hall booking] Submit event fired');

                if (isDirectBookingSubmitting) {
                    console.log('[Hall booking] Submission ignored because another request is running');
                    return;
                }

                if (!validateBookingCard()) {
                    console.log('[Hall booking] Browser validation blocked submission');
                    return;
                }

                if (!isLoggedIn) {
                    window.location.href = baseUrl || 'login.php';
                    return;
                }

                if (availabilityBlocked) {
                    console.warn('[Hall booking] Availability check blocked submission');
                    if (availabilityMessage) {
                        availabilityMessage.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                    return;
                }

                if (!fillDirectBookingForm()) {
                    const missingFormMessage = 'Booking form is not ready. Please refresh the page and try again.';
                    console.error('[Hall booking] Missing direct booking form fields');
                    if (availabilityMessage) {
                        setAvailabilityMessage(missingFormMessage, 'error');
                    } else {
                        alert(missingFormMessage);
                    }
                    return;
                }

                setSubmitting(true);

                const controller = new AbortController();
                const timeoutId = window.setTimeout(function () {
                    controller.abort();
                }, 20000);

                try {
                    const formData = new FormData(directBookingForm);
                    console.log('[Hall booking] Sending request to', directBookingForm.action || 'book.php');
                    const response = await fetch(directBookingForm.action || 'book.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        body: formData,
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        signal: controller.signal
                    });

                    const responseText = await response.text();
                    console.log('[Hall booking] Response status:', response.status, responseText);
                    const json = parseJsonResponse(responseText);

                    if (!response.ok || !(json.success || json.ok)) {
                        throw new Error(json.message || json.error || 'Failed to submit booking. Please try again.');
                    }

                    const successMessage = json.message || 'Booking submitted successfully. Pending admin approval.';
                    alert(successMessage);
                    window.location.href = json.redirect || 'my-bookings.php';
                } catch (error) {
                    const errorMessage = error.name === 'AbortError'
                        ? 'Booking request timed out. Please check your connection and try again.'
                        : (error.message || 'Unable to submit booking. Please try again.');

                    console.error('[Hall booking] Submission failed:', error);
                    if (availabilityMessage) {
                        setAvailabilityMessage(errorMessage, 'error');
                        availabilityMessage.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    } else {
                        alert(errorMessage);
                    }
                } finally {
                    window.clearTimeout(timeoutId);
                    setSubmitting(false);
                }
            };

            const handleBookingButtonClick = function () {
                console.log('[Hall booking] Confirm button clicked');
            };

            if (requestButton) {
                requestButton.addEventListener('click', handleBookingButtonClick);
            }

            if (confirmBookingButton) {
                confirmBookingButton.addEventListener('click', handleBookingButtonClick);
            }

            if (directBookingForm) {
                directBookingForm.addEventListener('submit', submitDirectBookingRequest);
            }

            if (useSecurePaymentFlow && paymentCloseBtn) {
                paymentCloseBtn.addEventListener('click', closePaymentModal);
            }

            if (useSecurePaymentFlow && paymentProceedBtn) {
                paymentProceedBtn.addEventListener('click', function (event) {
                    event.preventDefault();
                    closePaymentModal();
                    openGatewayModal();
                });
            }

            if (useSecurePaymentFlow && gatewayBackBtn) {
                gatewayBackBtn.addEventListener('click', function () {
                    closeGatewayModal();
                    openPaymentModal();
                });
            }

            if (useSecurePaymentFlow && gatewayCloseBtn) {
                gatewayCloseBtn.addEventListener('click', closeGatewayModal);
            }

            if (useSecurePaymentFlow && gatewayOverlay) {
                gatewayOverlay.addEventListener('click', function (event) {
                    if (event.target === gatewayOverlay) {
                        closeGatewayModal();
                    }
                });
            }

            if (useSecurePaymentFlow && gatewayVerifyPayBtn) {
                gatewayVerifyPayBtn.addEventListener('click', function () {
                    if (gatewayUpiInput && gatewayUpiInput.value.trim() === '') {
                        gatewayUpiInput.focus();
                        return;
                    }

                    runPaymentSuccessFlow();
                });
            }

            // Payment method toggles
            const gatewayMethodOnline = document.getElementById('gatewayMethodOnline');
            const gatewayMethodCash = document.getElementById('gatewayMethodCash');
            const gatewayCashPanel = document.getElementById('gatewayCashPanel');
            const gatewayCashRef = document.getElementById('gatewayCashRef');
            const gatewayPaymentMethodHidden = document.getElementById('gatewayPaymentMethod');
            const gatewayCashBtn = document.getElementById('gatewayCashBtn');
            const gatewayUpiPanel = document.querySelector('.gateway-upi-panel');

            function updateGatewayMethodDisplay() {
                const method = gatewayMethodCash && gatewayMethodCash.checked ? 'cash' : 'online';
                if (gatewayPaymentMethodHidden) gatewayPaymentMethodHidden.value = method;
                if (gatewayCashPanel) gatewayCashPanel.style.display = method === 'cash' ? 'block' : 'none';
                if (gatewayUpiPanel) gatewayUpiPanel.style.display = method === 'online' ? 'block' : 'none';
            }

            if (gatewayMethodOnline) gatewayMethodOnline.addEventListener('change', updateGatewayMethodDisplay);
            if (gatewayMethodCash) gatewayMethodCash.addEventListener('change', updateGatewayMethodDisplay);

            if (gatewayCashBtn) {
                gatewayCashBtn.addEventListener('click', function () {
                    // Set journal to cash ref (if provided) and mark method as cash
                    if (gatewayPaymentMethodHidden) gatewayPaymentMethodHidden.value = 'cash';
                    if (gatewayJournalNumber) gatewayJournalNumber.value = gatewayCashRef ? gatewayCashRef.value.trim() : 'CASH';
                    if (gatewayPaymentConfirmed) gatewayPaymentConfirmed.value = '0';
                    // Submit booking (cash) without running online success flow
                    submitConfirmedBooking();
                });
            }

            if (useSecurePaymentFlow && paymentOverlay) {
                paymentOverlay.addEventListener('click', function (event) {
                    if (event.target === paymentOverlay) {
                        closePaymentModal();
                    }
                });
            }

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    if (useSecurePaymentFlow) {
                        closePaymentModal();
                        closeGatewayModal();
                        closeProcessing();
                    }
                }
            });

            startDateInput.addEventListener('change', updateEstimate);
            endDateInput.addEventListener('change', updateEstimate);
            timeInput.addEventListener('change', updateEstimate);
            bookingModeRadios.forEach(function (radio) {
                radio.addEventListener('change', updateBookingMode);
            });
            updateBookingMode();

            if (useSecurePaymentFlow && openPaymentOnLoad) {
                const bookingCard = document.getElementById('bookingCard');
                if (bookingCard && typeof bookingCard.scrollIntoView === 'function') {
                    bookingCard.scrollIntoView({ behavior: 'auto', block: 'start' });
                }

                window.requestAnimationFrame(function () {
                    openPaymentModal();
                });
            }
        })();
    </script>
</body>
</html>

