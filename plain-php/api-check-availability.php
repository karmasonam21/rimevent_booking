<?php
declare(strict_types=1);

require __DIR__ . '/db.php';

$hallId = (int) ($_GET['hall_id'] ?? 0);
$eventDate = trim((string) ($_GET['event_date'] ?? ''));
$endDate = trim((string) ($_GET['end_date'] ?? $eventDate));
$eventTime = trim((string) ($_GET['event_time'] ?? ''));
$bookingId = (int) ($_GET['booking_id'] ?? 0);

header('Content-Type: application/json; charset=utf-8');

if ($hallId <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid hall id.']);
    exit;
}

// Normalize dates: expect Y-m-d; try to parse others
function normalizeDate(string $d): ?string {
    $d = trim($d);
    if ($d === '') return null;
    $formats = ['Y-m-d','d/m/Y','d-m-Y','m/d/Y','Y/m/d'];
    foreach ($formats as $fmt) {
        $dt = DateTime::createFromFormat($fmt, $d);
        if ($dt !== false) return $dt->format('Y-m-d');
    }
    $ts = strtotime($d);
    if ($ts !== false) return date('Y-m-d', $ts);
    return null;
}

$start = normalizeDate($eventDate);
$end = normalizeDate($endDate) ?? $start;

if ($start === null) {
    echo json_encode(['ok' => false, 'message' => 'Please provide a valid event date.']);
    exit;
}

if ($eventTime !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $eventTime)) {
    echo json_encode(['ok' => false, 'message' => 'Please provide a valid event time.']);
    exit;
}

$bookedTimesStmt = $pdo->prepare(
    "SELECT event_date, COALESCE(end_date, event_date) AS end_date, event_time
     FROM bookings
     WHERE hall_id = :hall_id
       AND status NOT IN ('rejected','cancelled','canceled','booking_cancelled','refund_processing')
       AND :start <= COALESCE(end_date, event_date)
       AND :end >= event_date
       AND (:booking_id_filter = 0 OR id <> :booking_id)
     ORDER BY created_at DESC, id DESC"
);
$bookedTimesStmt->execute([
    ':hall_id' => $hallId,
    ':start' => $start,
    ':end' => $end,
    ':booking_id_filter' => $bookingId,
    ':booking_id' => $bookingId,
]);
$bookedRows = $bookedTimesStmt->fetchAll();
$bookedDates = [];
$bookedTimes = [];
foreach ($bookedRows as $row) {
    $bookingStart = normalizeDate((string) ($row['event_date'] ?? ''));
    $bookingEnd = normalizeDate((string) ($row['end_date'] ?? '')) ?? $bookingStart;
    $timeKey = substr((string) ($row['event_time'] ?? ''), 0, 5);
    if ($bookingStart === null || $bookingEnd === null) {
        continue;
    }

    $overlapStart = max(strtotime($start), strtotime($bookingStart));
    $overlapEnd = min(strtotime($end), strtotime($bookingEnd));
    if ($overlapStart === false || $overlapEnd === false || $overlapStart > $overlapEnd) {
        continue;
    }

    for ($current = $overlapStart; $current <= $overlapEnd; $current = strtotime('+1 day', $current)) {
        $dateKey = date('Y-m-d', $current);
        $bookedDates[$dateKey] = true;
        if ($timeKey !== '') {
            $bookedTimes[$dateKey][] = $timeKey;
        }
    }
}
$bookedDateList = array_keys($bookedDates);
sort($bookedDateList);

$stmt = $pdo->prepare(
    "SELECT 1 FROM bookings
     WHERE hall_id = :hall_id
       AND status NOT IN ('rejected','cancelled','canceled','booking_cancelled','refund_processing')
       AND :start <= COALESCE(end_date, event_date)
       AND :end >= event_date
       AND (:booking_id_filter = 0 OR id <> :booking_id)
     LIMIT 1"
);
$stmt->execute([
    ':hall_id' => $hallId,
    ':start' => $start,
    ':end' => $end,
    ':booking_id_filter' => $bookingId,
    ':booking_id' => $bookingId,
]);
$exists = (bool) $stmt->fetchColumn();

if ($exists) {
    $datePreview = implode(', ', array_slice($bookedDateList, 0, 5));
    if (count($bookedDateList) > 5) {
        $datePreview .= ', +' . (count($bookedDateList) - 5) . ' more';
    }

    $timeMessage = $eventTime !== '' ? ' at ' . $eventTime : '';
    echo json_encode([
        'ok' => false,
        'message' => 'This venue is already booked' . $timeMessage . ' for ' . count($bookedDateList) . ' selected day(s)' . ($datePreview !== '' ? ': ' . $datePreview : '') . '.',
        'booked_dates' => $bookedDateList,
        'booked_times' => $bookedTimes,
    ]);
} else {
    echo json_encode([
        'ok' => true,
        'message' => 'Venue available. Proceeding for booking.',
        'booked_dates' => $bookedDateList,
        'booked_times' => $bookedTimes,
    ]);
}

exit;
