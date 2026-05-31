<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/csrf.php';

require_login();

if ((string) current_user_role() !== 'guard') {
    header('Location: home.php');
    exit;
}

$todayEventsStmt = $pdo->query(
    "SELECT b.id, b.event_name, b.event_date, COALESCE(b.end_date, b.event_date) AS end_date, b.event_time, b.status, b.updated_at, b.created_at,
            b.remaining_balance_amount, b.balance_payment_status, b.program_completed_at,
            COALESCE(NULLIF(b.contact_name, ''), u.name) AS organizer_name,
            COALESCE(NULLIF(b.contact_email, ''), u.email) AS organizer_email,
            h.name AS hall_name, h.location AS hall_location
     FROM bookings b
     JOIN users u ON u.id = b.user_id
     JOIN halls h ON h.id = b.hall_id
     WHERE b.status IN ('approved', 'confirmed')
       AND b.event_date = CURDATE()
     ORDER BY b.created_at DESC, b.id DESC"
);
$todayEvents = $todayEventsStmt->fetchAll();

$upcomingEventsStmt = $pdo->query(
    "SELECT b.id, b.event_name, b.event_date, COALESCE(b.end_date, b.event_date) AS end_date, b.event_time, b.status, b.updated_at, b.created_at,
            b.remaining_balance_amount, b.balance_payment_status, b.program_completed_at,
            COALESCE(NULLIF(b.contact_name, ''), u.name) AS organizer_name,
            COALESCE(NULLIF(b.contact_email, ''), u.email) AS organizer_email,
            h.name AS hall_name, h.location AS hall_location
     FROM bookings b
     JOIN users u ON u.id = b.user_id
     JOIN halls h ON h.id = b.hall_id
     WHERE b.status IN ('approved', 'confirmed')
       AND COALESCE(b.end_date, b.event_date) >= CURDATE()
     ORDER BY b.created_at DESC, b.id DESC"
);
$upcomingEvents = $upcomingEventsStmt->fetchAll();

$finishedEventsStmt = $pdo->prepare(
    "SELECT b.id, b.event_name, b.event_date, COALESCE(b.end_date, b.event_date) AS end_date, b.event_time, b.status,
            b.actual_finish_time, b.completion_status, b.guard_remarks,
            h.name AS hall_name, h.location AS hall_location
     FROM bookings b
     JOIN halls h ON h.id = b.hall_id
     WHERE b.status IN ('completed', 'finished') AND b.finished_by = :guard_id
     ORDER BY COALESCE(b.program_completed_at, b.finished_at, b.updated_at, b.created_at) DESC, b.id DESC
     LIMIT 20"
);
$finishedEventsStmt->execute([':guard_id' => current_user_id()]);
$finishedEvents = $finishedEventsStmt->fetchAll();

$todayCount = count($todayEvents);
$upcomingCount = count($upcomingEvents);
$totalCount = $upcomingCount;
$todayDate = date('Y-m-d');
$currentTime = date('H:i:s');


?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Guard Dashboard | RIM Event Booking</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="navbar.css">
    <style>
        body { margin: 0; font-family: "Times New Roman", Times, serif; background: #f8fafc; color: #111827; font-size: 0.9rem; }
        .rim-navbar { background: rgba(0, 0, 0, 0.72); border-bottom: 1px solid rgba(255, 255, 255, 0.12); }
        .rim-navbar .navbar-brand, .rim-navbar .nav-link, .rim-navbar .dropdown-toggle { color: #ffffff; }
        .rim-navbar .nav-link.active, .rim-navbar .nav-link:hover, .rim-navbar .dropdown-toggle:hover { color: #f8fafc; }
        .rim-navbar .dropdown-menu {
            background: rgba(47, 52, 58, 0.98);
            border: 1px solid rgba(255, 255, 255, 0.08);
            box-shadow: 0 18px 40px rgba(0, 0, 0, 0.28);
            border-radius: 16px;
            padding: 0.35rem 0;
        }
        .rim-navbar .dropdown-item, .rim-navbar .dropdown-item-text {
            color: #ffffff;
            padding: 0.75rem 1.2rem;
            font-size: 14px;
            letter-spacing: 0.01em;
        }
        .rim-navbar .dropdown-item:hover, .rim-navbar .dropdown-item:focus {
            background: rgba(88, 185, 71, 0.12);
            color: #58b947;
        }
        .rim-navbar .dropdown-divider { border-top-color: rgba(255, 255, 255, 0.08); }
        .rim-navbar .dropdown-item.active { background: rgba(88, 185, 71, 0.14); color: #58b947; }
        .rim-navbar .dropdown-item-text { color: #58b947; font-weight: 700; }
        .page-content { padding: 6.5rem 0 3rem; }
        .dashboard-hero { background: #ffffff; border: 1px solid #e5e7eb; box-shadow: 0 18px 60px rgba(15, 23, 42, 0.08); border-radius: 32px; padding: 2rem 1.5rem; margin-bottom: 1.75rem; }
        .dashboard-hero h1 { font-size: clamp(1.4rem, 2.3vw, 1.8rem); line-height: 1.2; margin-bottom: 0.65rem; color: #111827; }
        .dashboard-hero p { max-width: 720px; color: #475569; font-size: 0.88rem; margin-bottom: 1.25rem; }
        .dashboard-hero .hero-badge { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.55rem 0.85rem; border-radius: 999px; background: #e2e8f0; color: #0f172a; font-size: 0.8rem; margin-bottom: 1rem; }
        .stat-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            justify-content: space-between;
            margin-bottom: 1rem;
        }
        .stat-col {
            flex: 1 1 32%;
            min-width: 160px;
            max-width: 32%;
        }
        .stat-card { padding: 1.15rem; border-radius: 24px; background: #ffffff; border: 1px solid #e5e7eb; min-height: 150px; display: flex; flex-direction: column; justify-content: space-between; }
        .stat-card .stat-icon { width: 2.3rem; height: 2.3rem; display: grid; place-items: center; border-radius: 14px; background: #e2e8f0; color: #0f172a; margin-bottom: 0.75rem; }
        .stat-card .stat-value { font-size: 1.8rem; font-weight: 700; color: #111827; margin-bottom: 0.35rem; }
        .stat-card .stat-label { color: #64748b; font-size: 0.8rem; letter-spacing: 0.12em; text-transform: uppercase; }
        .data-panel { background: #ffffff; border: 1px solid #e5e7eb; border-radius: 28px; padding: 1.75rem; }
        .data-panel h2 { font-size: 1.2rem; color: #0f172a; margin-bottom: 1rem; }
        .data-panel table { font-size: 0.9rem; color: #0f172a; }
        .data-panel th, .data-panel td { padding: 0.85rem 0.75rem; border-color: #e5e7eb; }
        .data-panel .table thead th { color: #475569; }
        .empty-state { text-align: center; padding: 2.5rem 1rem; color: #475569; }
        .empty-state svg { width: 64px; height: 64px; margin-bottom: 0.85rem; }
        .empty-state h3 { color: #111827; margin-bottom: 0.45rem; font-size: 1.2rem; }
        .empty-state p { color: #64748b; margin-bottom: 0; }
        .highlight-row {
            background: #dcfce7 !important;
            border: 2px solid #22c55e;
            box-shadow: 0 0 12px rgba(34, 197, 94, 0.3);
            animation: pulse-highlight 6s ease-in-out;
        }
        .status-note { color: #64748b; font-size: 0.82rem; }
        @keyframes pulse-highlight {
            0% { box-shadow: 0 0 12px rgba(34, 197, 94, 0.3); }
            70% { box-shadow: 0 0 24px rgba(34, 197, 94, 0.5); }
            100% { box-shadow: 0 0 0 rgba(34, 197, 94, 0); }
        }
    </style>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php $activePage = 'dashboard'; ?>
    <?php require __DIR__ . '/guard-navbar.php'; ?>
    <main class="page-content">
        <div class="container">
            <section class="dashboard-hero">
                <div class="hero-badge"><i class="bi bi-lock-fill"></i> Security View</div>
                <h1>Event Schedule — Security View</h1>
                <p>All approved upcoming events. Verify organizer identity before granting hall access.</p>
            </section>
            <div class="stat-grid mb-4">
                <div class="stat-col">
                    <div class="stat-card">
                        <div class="stat-icon"><i class="bi bi-calendar-event-fill"></i></div>
                        <div class="stat-value"><?php echo $todayCount; ?></div>
                        <div class="stat-label">Today's Events</div>
                    </div>
                </div>
                <div class="stat-col">
                    <div class="stat-card">
                        <div class="stat-icon"><i class="bi bi-calendar2-week-fill"></i></div>
                        <div class="stat-value"><?php echo $upcomingCount; ?></div>
                        <div class="stat-label">Upcoming Events</div>
                    </div>
                </div>
                <div class="stat-col">
                    <div class="stat-card">
                        <div class="stat-icon"><i class="bi bi-journal-check"></i></div>
                        <div class="stat-value"><?php echo $totalCount; ?></div>
                        <div class="stat-label">Total Scheduled</div>
                    </div>
                </div>
            </div>
            <div class="data-panel">
                <?php if (empty($upcomingEvents)): ?>
                    <div class="empty-state">
                        <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="8" y="18" width="48" height="34" rx="8" fill="#0B1220" stroke="#334155" stroke-width="2"/><path d="M22 26H42" stroke="#94A3B8" stroke-width="2" stroke-linecap="round"/><path d="M22 34H42" stroke="#94A3B8" stroke-width="2" stroke-linecap="round"/><path d="M22 42H34" stroke="#94A3B8" stroke-width="2" stroke-linecap="round"/></svg>
                        <h3>No Upcoming Events</h3>
                        <p>No approved events scheduled.</p>
                    </div>
                <?php else: ?>
                    <h2>Today's Events</h2>
                    <?php if (empty($todayEvents)): ?>
                        <p class="text-muted mb-4">No events scheduled for today.</p>
                    <?php else: ?>
                        <div class="table-responsive mb-4">
                            <table class="table table-hover align-middle">
                                <thead>
                                    <tr class="text-secondary">
                                        <th>Event</th>
                                        <th>Hall</th>
                                        <th>Organizer</th>
                                        <th>Contact</th>
                                        <th>Time</th>
                                        <th>Location</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($todayEvents as $note): ?>
                                        <?php
                                            $shouldHighlight = isset($_GET['highlight_booking']) && (int) $_GET['highlight_booking'] === (int) $note['id'];
                                            $noteEndDate = (string) ($note['end_date'] ?? '');
                                            $noteEventDate = (string) ($note['event_date'] ?? '');
                                        ?>
                                        <tr id="booking-<?php echo (int) $note['id']; ?>" data-booking-id="<?php echo (int) $note['id']; ?>"<?php echo $shouldHighlight ? ' class="highlight-row"' : ''; ?>>
                                            <td><?php echo htmlspecialchars((string) ($note['event_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($note['hall_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($note['organizer_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($note['organizer_email'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($note['event_time'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($note['hall_location'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                    <h2>Upcoming Events</h2>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr class="text-secondary">
                                    <th>Booking ID</th>
                                    <th>Event</th>
                                    <th>Hall</th>
                                    <th>Organizer</th>
                                    <th>Contact</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Location</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($upcomingEvents as $note): ?>
                                    <?php
                                        $shouldHighlight = isset($_GET['highlight_booking']) && (int) $_GET['highlight_booking'] === (int) $note['id'];
                                        $status = strtolower((string) ($note['status'] ?? 'unknown'));
                                        $badge = $status === 'approved' || $status === 'confirmed' ? 'badge bg-success' : 'badge bg-secondary';
                                        $noteEventDate = (string) ($note['event_date'] ?? '');
                                    ?>
                                    <tr id="booking-<?php echo (int) $note['id']; ?>" data-booking-id="<?php echo (int) $note['id']; ?>"<?php echo $shouldHighlight ? ' class="highlight-row"' : ''; ?>>
                                        <td>#<?php echo (int) ($note['id'] ?? 0); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($note['event_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($note['hall_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($note['organizer_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($note['organizer_email'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($note['event_date'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($note['event_time'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($note['hall_location'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><span class="<?php echo $badge; ?>"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $status)), ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="table-responsive mt-4">
                        <h2>Finished Programs</h2>
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr class="text-secondary">
                                    <th>Event</th>
                                    <th>Hall</th>
                                    <th>Scheduled End</th>
                                    <th>Finished At</th>
                                    <th>Status</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody id="finishedProgramsBody">
                                <?php if (empty($finishedEvents)): ?>
                                    <tr><td colspan="6" class="text-center text-muted py-3">No completed programs yet.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($finishedEvents as $finished): ?>
                                        <tr class="<?php echo htmlspecialchars($finished['completion_status'] === 'Finished Late' ? 'table-danger' : '', ENT_QUOTES, 'UTF-8'); ?>">
                                            <td><?php echo htmlspecialchars((string) ($finished['event_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($finished['hall_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($finished['event_time'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($finished['actual_finish_time'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($finished['completion_status'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($finished['guard_remarks'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var urlParams = new URLSearchParams(window.location.search);
        var highlightBookingId = urlParams.get('highlight_booking');
        
        if (highlightBookingId) {
            var row = document.getElementById('booking-' + highlightBookingId);
            if (row) {
                // Scroll the row into view
                row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                // Add the highlight class if not already present
                row.classList.add('highlight-row');
                // Remove highlight after 6 seconds
                setTimeout(function() {
                    row.classList.remove('highlight-row');
                }, 6000);
            }
        }
    });
    </script>
</body>
</html>
