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

// Fetch past events/duties. Completed events are archived here immediately and shown newest first.
$pastEventsStmt = $pdo->prepare(
    "SELECT b.id, b.event_name, b.event_date, COALESCE(b.end_date, b.event_date) AS end_date, b.event_time, b.status, b.created_at,
            b.remaining_balance_amount, b.balance_payment_status, b.program_completed_at,
            b.actual_finish_time, b.completion_status, b.guard_remarks,
            COALESCE(NULLIF(b.contact_name, ''), u.name) AS organizer_name,
            COALESCE(NULLIF(b.contact_email, ''), u.email) AS organizer_email,
            h.name AS hall_name, h.location AS hall_location,
            guard.name AS completed_by_name
     FROM bookings b
     JOIN users u ON u.id = b.user_id
     JOIN halls h ON h.id = b.hall_id
     LEFT JOIN users guard ON guard.id = b.finished_by
     WHERE (
        b.status IN ('completed', 'finished')
        OR (
            b.status IN ('approved', 'confirmed', 'cancelled', 'canceled', 'booking_cancelled')
            AND COALESCE(b.end_date, b.event_date) < CURDATE()
        )
     )
     ORDER BY
        CASE WHEN b.status IN ('completed', 'finished') THEN 0 ELSE 1 END,
        COALESCE(b.program_completed_at, b.finished_at, b.updated_at, b.created_at) DESC,
        b.id DESC
     LIMIT 100"
);
$pastEventsStmt->execute();
$pastEvents = $pastEventsStmt->fetchAll();

$pastCountStmt = $pdo->query(
    "SELECT COUNT(*) AS total
     FROM bookings
     WHERE status IN ('completed', 'finished')
        OR (status IN ('approved', 'confirmed', 'cancelled', 'canceled', 'booking_cancelled') AND COALESCE(end_date, event_date) < CURDATE())"
);
$pastCount = (int) ($pastCountStmt->fetchColumn() ?? 0);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Past Events | RIM Event Booking</title>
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
            flex: 1 1 100%;
        }
        .stat-card { padding: 1.25rem; border-radius: 24px; background: #ffffff; border: 1px solid #e5e7eb; min-height: 120px; display: flex; flex-direction: column; justify-content: space-between; }
        .stat-card .stat-icon { width: 2.6rem; height: 2.6rem; display: grid; place-items: center; border-radius: 14px; background: #e2e8f0; color: #0f172a; margin-bottom: 0.85rem; }
        .stat-card .stat-value { font-size: 2rem; font-weight: 700; color: #111827; margin-bottom: 0.4rem; }
        .stat-card .stat-label { color: #64748b; font-size: 0.85rem; letter-spacing: 0.12em; text-transform: uppercase; }
        .data-panel { background: #ffffff; border: 1px solid #e5e7eb; border-radius: 28px; padding: 1.75rem; }
        .data-panel h2 { font-size: 1.2rem; color: #0f172a; margin-bottom: 1rem; }
        .data-panel table { font-size: 0.9rem; color: #0f172a; }
        .data-panel th, .data-panel td { padding: 0.85rem 0.75rem; border-color: #e5e7eb; }
        .data-panel .table thead th { color: #475569; }
        .empty-state { text-align: center; padding: 2.5rem 1rem; color: #475569; }
        .empty-state svg { width: 64px; height: 64px; margin-bottom: 0.85rem; }
        .empty-state h3 { color: #111827; margin-bottom: 0.45rem; font-size: 1.2rem; }
        .empty-state p { color: #64748b; margin-bottom: 0; }
        .badge-cancelled { background-color: #ef4444; color: white; }
        .badge-approved { background-color: #10b981; color: white; }
        .badge-confirmed { background-color: #8b5cf6; color: white; }
        .badge-completed { background-color: #0f766e; color: white; }
        .status-note { color: #64748b; font-size: 0.82rem; }
        .event-actions { display: flex; flex-wrap: wrap; gap: 0.4rem; }
        .details-list { display: grid; gap: 0.65rem; }
        .details-row { display: flex; justify-content: space-between; gap: 1rem; padding-bottom: 0.65rem; border-bottom: 1px solid #e5e7eb; }
        .details-row span { color: #64748b; }
        .details-row strong { color: #0f172a; text-align: right; }
    </style>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php $activePage = 'schedule'; ?>
    <?php require __DIR__ . '/guard-navbar.php'; ?>
    <main class="page-content">
        <div class="container">
            <section class="dashboard-hero">
                <div class="hero-badge"><i class="bi bi-clock-history"></i> Past Events</div>
                <h1>Completed & Previous Events</h1>
                <p>View completed programs and older guard duties, with the newest completed events first.</p>
            </section>
            <div class="stat-grid mb-4">
                <div class="stat-col">
                    <div class="stat-card">
                        <div class="stat-icon"><i class="bi bi-calendar-check-fill"></i></div>
                        <div class="stat-value"><?php echo $pastCount; ?></div>
                        <div class="stat-label">Total Past Events</div>
                    </div>
                </div>
            </div>
            <div class="data-panel">
                <?php if (empty($pastEvents)): ?>
                    <div class="empty-state">
                        <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="8" y="18" width="48" height="34" rx="8" fill="#0B1220" stroke="#334155" stroke-width="2"/><path d="M22 26H42" stroke="#94A3B8" stroke-width="2" stroke-linecap="round"/><path d="M22 34H42" stroke="#94A3B8" stroke-width="2" stroke-linecap="round"/><path d="M22 42H34" stroke="#94A3B8" stroke-width="2" stroke-linecap="round"/></svg>
                        <h3>No Previous Events</h3>
                        <p>No past events in the schedule history.</p>
                    </div>
                <?php else: ?>
                    <h2>Past Events & Duties</h2>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr class="text-secondary">
                                    <th>#</th>
                                    <th>Event</th>
                                    <th>Hall</th>
                                    <th>Location</th>
                                    <th>Organizer</th>
                                    <th>Contact</th>
                                    <th>Event Date</th>
                                    <th>Time</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pastEvents as $event): ?>
                                    <?php
                                        $status = strtolower((string) ($event['status'] ?? 'unknown'));
                                        $isCompleted = in_array($status, ['completed', 'finished'], true) || !empty($event['program_completed_at']);
                                        $badgeClass = 'badge ';
                                        if ($status === 'cancelled' || $status === 'canceled' || $status === 'booking_cancelled') {
                                            $badgeClass .= 'badge-cancelled';
                                        } elseif ($isCompleted) {
                                            $badgeClass .= 'badge-completed';
                                        } elseif ($status === 'approved') {
                                            $badgeClass .= 'badge-approved';
                                        } elseif ($status === 'confirmed') {
                                            $badgeClass .= 'badge-confirmed';
                                        } else {
                                            $badgeClass .= 'badge bg-secondary';
                                        }
                                    ?>
                                    <tr data-past-event-row="<?php echo (int) ($event['id'] ?? 0); ?>">
                                        <td><?php echo (int) ($event['id'] ?? 0); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($event['event_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($event['hall_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($event['hall_location'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($event['organizer_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($event['organizer_email'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($event['event_date'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars((string) ($event['event_time'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><span class="<?php echo $badgeClass; ?>"><?php echo $isCompleted ? 'Completed' : ucfirst($status); ?></span></td>
                                        <td>
                                            <div class="event-actions">
                                                <button type="button"
                                                    class="btn btn-sm btn-outline-primary view-event-details-btn"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#pastEventDetailsModal"
                                                    data-id="<?php echo (int) ($event['id'] ?? 0); ?>"
                                                    data-event="<?php echo htmlspecialchars((string) ($event['event_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-hall="<?php echo htmlspecialchars((string) ($event['hall_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-location="<?php echo htmlspecialchars((string) ($event['hall_location'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-organizer="<?php echo htmlspecialchars((string) ($event['organizer_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-contact="<?php echo htmlspecialchars((string) ($event['organizer_email'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-date="<?php echo htmlspecialchars((string) ($event['event_date'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-time="<?php echo htmlspecialchars((string) ($event['event_time'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-status="<?php echo htmlspecialchars($isCompleted ? 'Completed' : ucfirst($status), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-completed-at="<?php echo htmlspecialchars((string) ($event['program_completed_at'] ?? $event['actual_finish_time'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-completed-by="<?php echo htmlspecialchars((string) ($event['completed_by_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-remarks="<?php echo htmlspecialchars((string) ($event['guard_remarks'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>"
                                                >View Details</button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <div class="modal fade" id="pastEventDetailsModal" tabindex="-1" aria-labelledby="pastEventDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="pastEventDetailsModalLabel">Completed Event Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="details-list">
                        <div class="details-row"><span>Booking ID</span><strong id="detailBookingId">-</strong></div>
                        <div class="details-row"><span>Event</span><strong id="detailEventName">-</strong></div>
                        <div class="details-row"><span>Hall</span><strong id="detailHallName">-</strong></div>
                        <div class="details-row"><span>Location</span><strong id="detailLocation">-</strong></div>
                        <div class="details-row"><span>Organizer</span><strong id="detailOrganizer">-</strong></div>
                        <div class="details-row"><span>Contact</span><strong id="detailContact">-</strong></div>
                        <div class="details-row"><span>Event Date</span><strong id="detailDate">-</strong></div>
                        <div class="details-row"><span>Time</span><strong id="detailTime">-</strong></div>
                        <div class="details-row"><span>Status</span><strong id="detailStatus">-</strong></div>
                        <div class="details-row"><span>Completed At</span><strong id="detailCompletedAt">-</strong></div>
                        <div class="details-row"><span>Completed By</span><strong id="detailCompletedBy">-</strong></div>
                        <div class="details-row"><span>Remarks</span><strong id="detailRemarks">-</strong></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script>
        function setDetail(id, value) {
            var el = document.getElementById(id);
            if (el) {
                el.textContent = value || '-';
            }
        }

        document.addEventListener('click', function (ev) {
            var detailsBtn = ev.target.closest && ev.target.closest('.view-event-details-btn');
            if (!detailsBtn) return;

            setDetail('detailBookingId', '#' + (detailsBtn.dataset.id || '-'));
            setDetail('detailEventName', detailsBtn.dataset.event || '-');
            setDetail('detailHallName', detailsBtn.dataset.hall || '-');
            setDetail('detailLocation', detailsBtn.dataset.location || '-');
            setDetail('detailOrganizer', detailsBtn.dataset.organizer || '-');
            setDetail('detailContact', detailsBtn.dataset.contact || '-');
            setDetail('detailDate', detailsBtn.dataset.date || '-');
            setDetail('detailTime', detailsBtn.dataset.time || '-');
            setDetail('detailStatus', detailsBtn.dataset.status || '-');
            setDetail('detailCompletedAt', detailsBtn.dataset.completedAt || '-');
            setDetail('detailCompletedBy', detailsBtn.dataset.completedBy || '-');
            setDetail('detailRemarks', detailsBtn.dataset.remarks || '-');
        }, false);

    </script>
</body>
</html>
