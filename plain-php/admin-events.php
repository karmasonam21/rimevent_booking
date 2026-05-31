<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/csrf.php';
require __DIR__ . '/event-utils.php';

require_login();

if (!event_is_admin()) {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$activePage = 'admin-events';
$activeAdminTab = 'events';
event_ensure_images_table($pdo);
$tab = strtolower(trim((string) ($_GET['tab'] ?? 'pending')));
$allowedTabs = ['pending', 'approved', 'rejected', 'reported'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'pending';
}
$message = $_SESSION['admin_events_flash'] ?? null;
unset($_SESSION['admin_events_flash']);

function admin_events_flash(string $message): void
{
    $_SESSION['admin_events_flash'] = $message;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!validate_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
        admin_events_flash('Security check failed. Please try again.');
        header('Location: admin-events.php?tab=' . urlencode($tab));
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $eventId = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);
    if ($eventId) {
        $eventStmt = $pdo->prepare('SELECT e.id, e.user_id, e.title, u.name AS user_name FROM community_events e JOIN users u ON u.id = e.user_id WHERE e.id = :id LIMIT 1');
        $eventStmt->execute([':id' => $eventId]);
        $event = $eventStmt->fetch();

        if ($event) {
            if ($action === 'approve') {
                $stmt = $pdo->prepare("UPDATE community_events SET approval_status = 'approved', rejection_reason = NULL, approved_by_user_id = :admin_id, approved_at = NOW() WHERE id = :id");
                $stmt->execute([':admin_id' => current_user_id(), ':id' => $eventId]);
                event_notify_user($pdo, (int) $event['user_id'], 'Event approved', '"' . (string) $event['title'] . '" is now public.', $eventId, 'event_approved');
                admin_events_flash('Event approved.');
            } elseif ($action === 'reject') {
                $reason = trim((string) ($_POST['reason'] ?? 'Does not meet community posting guidelines.'));
                $stmt = $pdo->prepare("UPDATE community_events SET approval_status = 'rejected', rejection_reason = :reason, approved_by_user_id = NULL, approved_at = NULL WHERE id = :id");
                $stmt->execute([':reason' => substr($reason, 0, 1000), ':id' => $eventId]);
                require_once __DIR__ . '/notifications.php';
                create_notification($pdo, (int) $event['user_id'], null, 'Event rejected', '"' . (string) $event['title'] . '" was rejected. Reason: ' . $reason, 'my-posts.php', 'event_rejected');
                admin_events_flash('Event rejected.');
            } elseif ($action === 'delete') {
                $deleteImagesStmt = $pdo->prepare('DELETE FROM event_images WHERE event_id = :id');
                $deleteImagesStmt->execute([':id' => $eventId]);
                $stmt = $pdo->prepare('DELETE FROM community_events WHERE id = :id');
                $stmt->execute([':id' => $eventId]);
                admin_events_flash('Event deleted.');
            } elseif ($action === 'resolve_reports') {
                $stmt = $pdo->prepare("UPDATE event_reports SET status = 'resolved' WHERE event_id = :id");
                $stmt->execute([':id' => $eventId]);
                admin_events_flash('Reports marked resolved.');
            } elseif ($action === 'suspend_user') {
                $stmt = $pdo->prepare('UPDATE users SET is_deleted = 1, deleted_at = NOW() WHERE id = :id');
                $stmt->execute([':id' => (int) $event['user_id']]);
                admin_events_flash('User suspended.');
            }
        }
    }

    header('Location: admin-events.php?tab=' . urlencode($tab));
    exit;
}

$counts = [];
foreach (['pending', 'approved', 'rejected'] as $status) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM community_events WHERE approval_status = :status');
    $stmt->execute([':status' => $status]);
    $counts[$status] = (int) $stmt->fetchColumn();
}
$counts['reported'] = (int) $pdo->query("SELECT COUNT(DISTINCT event_id) FROM event_reports WHERE status = 'open'")->fetchColumn();

if ($tab === 'reported') {
    $eventsStmt = $pdo->query(
        "SELECT e.*, u.name AS organizer_name, u.email AS organizer_email,
                (SELECT COUNT(*) FROM event_reports r WHERE r.event_id = e.id AND r.status = 'open') AS report_count,
                (SELECT MAX(r.created_at) FROM event_reports r WHERE r.event_id = e.id AND r.status = 'open') AS latest_report
         FROM community_events e
         JOIN users u ON u.id = e.user_id
         WHERE EXISTS (SELECT 1 FROM event_reports r WHERE r.event_id = e.id AND r.status = 'open')
         ORDER BY latest_report DESC"
    );
} else {
    $eventsStmt = $pdo->prepare(
        "SELECT e.*, u.name AS organizer_name, u.email AS organizer_email, 0 AS report_count
         FROM community_events e
         JOIN users u ON u.id = e.user_id
         WHERE e.approval_status = :status
         ORDER BY e.created_at DESC, e.id DESC"
    );
    $eventsStmt->execute([':status' => $tab]);
}
$events = $eventsStmt->fetchAll();
$eventIds = array_map(static fn (array $event): int => (int) $event['id'], $events);
$eventFallbackImages = [];
foreach ($events as $event) {
    $eventFallbackImages[(int) $event['id']] = (string) ($event['banner_path'] ?? '');
}
$eventImagesByEvent = event_images_for_events($pdo, $eventIds, $eventFallbackImages);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Events | RIM Event Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="navbar.css">
    <style>
        body { margin:0; font-family: "Times New Roman", Times, serif; background:#f3f4f6; color:#111827; }
        .page-wrap { min-height:100vh; padding:7rem 1rem 2rem; }
        .shell { max-width:1240px; margin:0 auto; }
        .head, .event-row { background:#fff; border:1px solid #e5e7eb; border-radius:12px; box-shadow:0 8px 24px rgba(15,23,42,.08); }
        .head { padding:1.1rem; margin-bottom:1rem; }
        .tabs { display:flex; gap:.6rem; flex-wrap:wrap; margin-top:1rem; }
        .tab-link { text-decoration:none; border:1px solid #dbe3ee; background:#fff; color:#334155; border-radius:999px; padding:.45rem .8rem; font-weight:800; }
        .tab-link.active { background:#58b947; color:#fff; border-color:#58b947; }
        .event-row { display:grid; grid-template-columns:180px minmax(0,1fr); overflow:hidden; margin-bottom:1rem; }
        .event-img { width:100%; height:100%; min-height:180px; object-fit:cover; background:#dbe3ee; }
        .event-body { padding:1rem; }
        .badge-soft { display:inline-flex; border-radius:999px; padding:.22rem .65rem; font-size:.76rem; font-weight:800; background:#f1f5f9; color:#334155; }
        .btn-rim { background:#58b947; border-color:#58b947; color:#fff; border-radius:8px; font-weight:800; }
        .btn-soft { background:#fff; border:1px solid #dbe3ee; color:#334155; border-radius:8px; font-weight:800; }
        .flash { background:#ecfdf5; color:#065f46; border:1px solid #bbf7d0; border-radius:10px; padding:.8rem 1rem; margin-bottom:1rem; }
        @media (max-width:720px) { .event-row { grid-template-columns:1fr; } }
    </style>
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php"><span class="rim-logo-mark"></span><span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span></a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
            <div class="collapse navbar-collapse" id="mainNavbar"><?php require __DIR__ . '/admin-navbar-links.php'; ?></div>
        </div>
    </nav>
    <main class="page-wrap">
        <div class="shell">
            <section class="head">
                <h1 class="h3 mb-1">Community Events Moderation</h1>
                <p class="text-muted mb-0">Review user-submitted event posts before they appear publicly.</p>
                <nav class="tabs" aria-label="Event moderation tabs">
                    <?php foreach ($allowedTabs as $item): ?>
                        <a class="tab-link <?php echo $tab === $item ? 'active' : ''; ?>" href="admin-events.php?tab=<?php echo event_h($item); ?>"><?php echo event_h(ucfirst($item)); ?> <span class="ms-1"><?php echo (int) ($counts[$item] ?? 0); ?></span></a>
                    <?php endforeach; ?>
                </nav>
            </section>

            <?php if ($message): ?><div class="flash"><?php echo event_h((string) $message); ?></div><?php endif; ?>

            <?php if (empty($events)): ?>
                <section class="head text-muted">No <?php echo event_h($tab); ?> event posts right now.</section>
            <?php else: ?>
                <?php foreach ($events as $event): ?>
                    <?php
                    $life = event_lifecycle_status((string) $event['event_date'], (string) $event['start_time'], (string) ($event['end_time'] ?? ''));
                    $eventImages = $eventImagesByEvent[(int) $event['id']] ?? [];
                    $eventCover = $eventImages[0] ?? '';
                    ?>
                    <article class="event-row">
                        <?php if ($eventCover !== ''): ?><img class="event-img" src="<?php echo event_h($eventCover); ?>" alt="<?php echo event_h((string) $event['title']); ?>" loading="lazy" onerror="this.remove();"><?php else: ?><div class="event-img"></div><?php endif; ?>
                        <div class="event-body">
                            <div class="d-flex justify-content-between gap-2 flex-wrap mb-2"><span class="badge-soft"><?php echo event_h((string) $event['approval_status']); ?></span><span class="badge-soft"><?php echo event_h($life); ?></span><?php if ((int) ($event['report_count'] ?? 0) > 0): ?><span class="badge-soft text-danger"><?php echo (int) $event['report_count']; ?> reports</span><?php endif; ?></div>
                            <h2 class="h4 mb-1"><?php echo event_h((string) $event['title']); ?></h2>
                            <div class="text-muted mb-2">By <?php echo event_h((string) $event['organizer_name']); ?> · <?php echo event_h((string) $event['organizer_email']); ?> · <?php echo event_h(date('d M Y', strtotime((string) $event['event_date']))); ?> · <?php echo event_h((string) $event['location']); ?></div>
                            <p><?php echo event_h(event_excerpt((string) $event['description'], 240)); ?></p>
                            <?php if (!empty($event['rejection_reason'])): ?><div class="alert alert-danger py-2"><strong>Rejected:</strong> <?php echo event_h((string) $event['rejection_reason']); ?></div><?php endif; ?>
                            <div class="d-flex gap-2 flex-wrap align-items-center">
                                <?php if ($event['approval_status'] === 'approved'): ?><a class="btn btn-sm btn-soft" href="events-detail.php?id=<?php echo (int) $event['id']; ?>">View Public</a><?php endif; ?>
                                <form method="post"><?php echo csrf_input_field(); ?><input type="hidden" name="action" value="approve"><input type="hidden" name="event_id" value="<?php echo (int) $event['id']; ?>"><button class="btn btn-sm btn-rim" type="submit">Approve</button></form>
                                <form method="post" class="d-flex gap-2 flex-wrap"><?php echo csrf_input_field(); ?><input type="hidden" name="action" value="reject"><input type="hidden" name="event_id" value="<?php echo (int) $event['id']; ?>"><input class="form-control form-control-sm" name="reason" placeholder="Reason" style="width:220px;"><button class="btn btn-sm btn-warning" type="submit">Reject</button></form>
                                <?php if ($tab === 'reported'): ?><form method="post"><?php echo csrf_input_field(); ?><input type="hidden" name="action" value="resolve_reports"><input type="hidden" name="event_id" value="<?php echo (int) $event['id']; ?>"><button class="btn btn-sm btn-soft" type="submit">Resolve Reports</button></form><?php endif; ?>
                                <form method="post" class="confirm-action-form">
                                    <?php echo csrf_input_field(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="event_id" value="<?php echo (int) $event['id']; ?>">
                                    <button type="button" class="btn btn-sm btn-outline-danger confirm-action-btn" data-bs-toggle="modal" data-bs-target="#confirmActionModal" data-confirm-title="Delete Event" data-confirm-message="Delete this event?" data-confirm-details="This will submit a delete request for this event to admin-events.php." data-confirm-subtext="This action cannot be undone." data-confirm-button="Yes, delete event">Delete</button>
                                </form>
                                <form method="post" class="confirm-action-form">
                                    <?php echo csrf_input_field(); ?>
                                    <input type="hidden" name="action" value="suspend_user">
                                    <input type="hidden" name="event_id" value="<?php echo (int) $event['id']; ?>">
                                    <button type="button" class="btn btn-sm btn-outline-danger confirm-action-btn" data-bs-toggle="modal" data-bs-target="#confirmActionModal" data-confirm-title="Suspend User Account" data-confirm-message="Suspend this user account?" data-confirm-details="This will submit a suspend request for the event organizer to admin-events.php." data-confirm-subtext="The user will lose access until you reactivate them." data-confirm-button="Yes, suspend user">Suspend User</button>
                                </form>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>

    <div class="modal fade" id="confirmActionModal" tabindex="-1" aria-labelledby="confirmActionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-danger">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="confirmActionModalLabel">Confirm action</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2" id="confirmActionMessage">Are you sure?</p>
                    <p class="text-muted mb-2" id="confirmActionDetails">This will permanently remove the event or suspend the user.</p>
                    <p class="text-danger mb-0" id="confirmActionSubtext">This action cannot be undone.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" id="confirmActionSubmitBtn" class="btn btn-danger">Yes, continue</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function () {
            var currentForm = null;
            var modalTitle = document.getElementById('confirmActionModalLabel');
            var modalMessage = document.getElementById('confirmActionMessage');
            var modalSubtext = document.getElementById('confirmActionSubtext');
            var submitBtn = document.getElementById('confirmActionSubmitBtn');

            var modalDetails = document.getElementById('confirmActionDetails');

            document.querySelectorAll('.confirm-action-btn').forEach(function (button) {
                button.addEventListener('click', function () {
                    currentForm = button.closest('form');
                    modalTitle.textContent = button.getAttribute('data-confirm-title') || 'Confirm action';
                    modalMessage.textContent = button.getAttribute('data-confirm-message') || 'Are you sure?';
                    modalDetails.textContent = button.getAttribute('data-confirm-details') || 'This will permanently remove the event or suspend the user.';
                    modalSubtext.textContent = button.getAttribute('data-confirm-subtext') || 'This action cannot be undone.';
                    submitBtn.textContent = button.getAttribute('data-confirm-button') || 'Yes, continue';
                });
            });

            submitBtn.addEventListener('click', function () {
                if (currentForm) {
                    currentForm.submit();
                }
            });
        })();
    </script>
</body>
</html>
