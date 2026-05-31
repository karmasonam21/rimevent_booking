<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/csrf.php';
require __DIR__ . '/event-utils.php';

$activePage = 'events';
$currentUserId = current_user_id();
$eventId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$eventId) {
    http_response_code(404);
    echo 'Event not found.';
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!is_logged_in()) {
        header('Location: login.php?next=' . urlencode('events-detail.php?id=' . $eventId));
        exit;
    }

    if (!validate_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
        header('Location: events-detail.php?id=' . $eventId);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $eventStmt = $pdo->prepare("SELECT id, user_id, title FROM community_events WHERE id = :id AND approval_status = 'approved' LIMIT 1");
    $eventStmt->execute([':id' => $eventId]);
    $targetEvent = $eventStmt->fetch();
    if (!$targetEvent) {
        http_response_code(404);
        echo 'Event not found.';
        exit;
    }

    if ($action === 'toggle_like') {
        $existing = $pdo->prepare('SELECT id FROM event_likes WHERE event_id = :event_id AND user_id = :user_id LIMIT 1');
        $existing->execute([':event_id' => $eventId, ':user_id' => $currentUserId]);
        if ($existing->fetch()) {
            $delete = $pdo->prepare('DELETE FROM event_likes WHERE event_id = :event_id AND user_id = :user_id');
            $delete->execute([':event_id' => $eventId, ':user_id' => $currentUserId]);
        } else {
            $insert = $pdo->prepare('INSERT IGNORE INTO event_likes (event_id, user_id) VALUES (:event_id, :user_id)');
            $insert->execute([':event_id' => $eventId, ':user_id' => $currentUserId]);
            if ((int) $targetEvent['user_id'] !== (int) $currentUserId) {
                event_notify_user($pdo, (int) $targetEvent['user_id'], 'Someone liked your event', current_user_display_name() . ' liked "' . (string) $targetEvent['title'] . '".', $eventId, 'event_like');
            }
        }
    } elseif ($action === 'toggle_save') {
        $existing = $pdo->prepare('SELECT id FROM saved_events WHERE event_id = :event_id AND user_id = :user_id LIMIT 1');
        $existing->execute([':event_id' => $eventId, ':user_id' => $currentUserId]);
        if ($existing->fetch()) {
            $delete = $pdo->prepare('DELETE FROM saved_events WHERE event_id = :event_id AND user_id = :user_id');
            $delete->execute([':event_id' => $eventId, ':user_id' => $currentUserId]);
        } else {
            $insert = $pdo->prepare('INSERT IGNORE INTO saved_events (event_id, user_id) VALUES (:event_id, :user_id)');
            $insert->execute([':event_id' => $eventId, ':user_id' => $currentUserId]);
        }
    } elseif ($action === 'comment') {
        $comment = trim((string) ($_POST['comment'] ?? ''));
        if ($comment !== '') {
            $insert = $pdo->prepare('INSERT INTO event_comments (event_id, user_id, comment) VALUES (:event_id, :user_id, :comment)');
            $insert->execute([':event_id' => $eventId, ':user_id' => $currentUserId, ':comment' => substr($comment, 0, 1000)]);
            if ((int) $targetEvent['user_id'] !== (int) $currentUserId) {
                event_notify_user($pdo, (int) $targetEvent['user_id'], 'New comment on your event', current_user_display_name() . ' commented on "' . (string) $targetEvent['title'] . '".', $eventId, 'event_comment');
            }
        }
    } elseif ($action === 'report') {
        $reason = trim((string) ($_POST['reason'] ?? 'Needs review'));
        $insert = $pdo->prepare('INSERT INTO event_reports (event_id, user_id, reason) VALUES (:event_id, :user_id, :reason)');
        $insert->execute([':event_id' => $eventId, ':user_id' => $currentUserId, ':reason' => substr($reason, 0, 255)]);
    }

    header('Location: events-detail.php?id=' . $eventId . ($action === 'comment' ? '#comments' : ''));
    exit;
}

$stmt = $pdo->prepare(
    "SELECT e.*, u.name AS organizer_name, u.avatar_path,
        (SELECT COUNT(*) FROM event_likes l WHERE l.event_id = e.id) AS like_count,
        (SELECT COUNT(*) FROM event_comments c WHERE c.event_id = e.id AND c.is_deleted = 0) AS comment_count,
        " . ($currentUserId ? "(SELECT COUNT(*) FROM event_likes l2 WHERE l2.event_id = e.id AND l2.user_id = :viewer_id) AS viewer_liked,
        (SELECT COUNT(*) FROM saved_events s2 WHERE s2.event_id = e.id AND s2.user_id = :viewer_id) AS viewer_saved" : "0 AS viewer_liked, 0 AS viewer_saved") . "
     FROM community_events e
     JOIN users u ON u.id = e.user_id
     WHERE e.id = :id AND e.approval_status = 'approved'
     LIMIT 1"
);
$stmt->bindValue(':id', $eventId, PDO::PARAM_INT);
if ($currentUserId) {
    $stmt->bindValue(':viewer_id', $currentUserId, PDO::PARAM_INT);
}
$stmt->execute();
$event = $stmt->fetch();
if (!$event) {
    http_response_code(404);
    echo 'Event not found.';
    exit;
}

$commentsStmt = $pdo->prepare(
    'SELECT c.comment, c.created_at, u.name, u.avatar_path
     FROM event_comments c
     JOIN users u ON u.id = c.user_id
     WHERE c.event_id = :id AND c.is_deleted = 0
     ORDER BY c.created_at DESC
     LIMIT 80'
);
$commentsStmt->execute([':id' => $eventId]);
$comments = $commentsStmt->fetchAll();

$statusLabel = event_lifecycle_status((string) $event['event_date'], (string) $event['start_time'], (string) ($event['end_time'] ?? ''));
$statusClass = event_status_class($statusLabel);
$organizerName = (string) ($event['organizer_name'] ?? 'Organizer');
$initial = strtoupper(substr(trim($organizerName) !== '' ? trim($organizerName) : 'U', 0, 1));
$eventImages = event_images_for_event($pdo, $eventId, (string) ($event['banner_path'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo event_h((string) $event['title']); ?> | Community Events</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <?php if (is_logged_in() && (string) current_user_role() === 'accountant'): ?>
        <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <?php endif; ?>
    <link rel="stylesheet" href="navbar.css">
    <style>
        body { margin:0; font-family: "Times New Roman", Times, serif; background:#eef2f7; color:#111827; }
        .page-wrap { min-height:100vh; padding:6.8rem 1rem 2rem; }
        .detail-shell { max-width:760px; margin:0 auto; }
        .detail-card, .comments-card { background:#fff; border:1px solid #e5e7eb; border-radius:12px; box-shadow:0 8px 24px rgba(15,23,42,.08); overflow:hidden; }
        .event-media { position:relative; width:100%; aspect-ratio:5/3; max-height:460px; background:#dbe3ee; overflow:hidden; }
        .event-media .carousel, .event-media .carousel-inner, .event-media .carousel-item { height:100%; }
        .event-media img { width:100%; height:100%; object-fit:cover; display:block; }
        .event-image-count { position:absolute; top:.65rem; right:.65rem; z-index:3; border-radius:999px; padding:.22rem .6rem; background:rgba(15,23,42,.78); color:#fff; font-size:.78rem; font-weight:800; }
        .event-media .carousel-control-prev-icon, .event-media .carousel-control-next-icon { filter:drop-shadow(0 1px 4px rgba(0,0,0,.55)); }
        .event-media-empty { width:100%; height:100%; display:grid; place-items:center; color:#64748b; }
        .detail-body { padding:1rem; }
        .top-row { display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; flex-wrap:wrap; }
        .organizer-row { display:flex; align-items:center; gap:.6rem; }
        .avatar, .avatar-fallback { width:38px; height:38px; border-radius:50%; object-fit:cover; border:2px solid #e5e7eb; }
        .avatar-fallback { display:grid; place-items:center; background:#f0fdf4; color:#166534; font-weight:800; }
        .title { font-size:clamp(1.35rem, 3vw, 2.1rem); margin:.8rem 0 .55rem; line-height:1.1; }
        .description { white-space:pre-wrap; color:#334155; line-height:1.6; font-size:.95rem; }
        .chip { display:inline-flex; align-items:center; gap:.22rem; border-radius:999px; padding:.18rem .5rem; font-size:.72rem; font-weight:800; background:#f1f5f9; color:#334155; }
        .chip.upcoming { background:#dcfce7; color:#166534; }
        .chip.ongoing { background:#fef3c7; color:#92400e; }
        .chip.past { background:#e5e7eb; color:#4b5563; }
        .actions { display:flex; gap:.4rem; flex-wrap:wrap; margin-top:.8rem; }
        .icon-btn { border:1px solid #dbe3ee; background:#fff; color:#334155; display:inline-flex; align-items:center; gap:.3rem; padding:.4rem .62rem; border-radius:8px; font-weight:800; font-size:.9rem; }
        .icon-btn.active, .icon-btn:hover { color:#166534; background:#f0fdf4; border-color:#bbf7d0; }
        .comments-card { margin-top:.85rem; padding:.9rem; }
        .comment-form { display:flex; gap:.6rem; margin-bottom:1rem; }
        .comment-item { display:grid; grid-template-columns:42px minmax(0,1fr); gap:.65rem; padding:.8rem 0; border-top:1px solid #eef2f6; }
        .btn-rim { background:#58b947; border-color:#58b947; color:#fff; border-radius:8px; font-weight:800; }
        @media (max-width:640px) { .comment-form { flex-direction:column; } .page-wrap { padding-left:.75rem; padding-right:.75rem; } }
    </style>
</head>
<body<?php echo is_logged_in() && (string) current_user_role() === 'accountant' ? ' class="accountant"' : ''; ?>>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php if (is_logged_in() && (string) current_user_role() === 'accountant'): ?>
        <?php require __DIR__ . '/accountant-navbar.php'; ?>
    <?php else: ?>
        <?php require __DIR__ . '/public-navbar.php'; ?>
    <?php endif; ?>
    <main class="page-wrap">
        <div class="detail-shell">
            <a class="text-decoration-none mb-3 d-inline-flex align-items-center gap-1" href="events.php"><i class="bi bi-arrow-left"></i>Back to Events</a>
            <article class="detail-card">
                <div class="event-media">
                    <?php if (!empty($eventImages)): ?>
                        <?php if (count($eventImages) > 1): ?><span class="event-image-count">1/<?php echo count($eventImages); ?></span><?php endif; ?>
                        <div id="eventDetailMedia" class="carousel slide" data-bs-touch="true">
                            <div class="carousel-inner">
                                <?php foreach ($eventImages as $index => $imagePath): ?>
                                    <div class="carousel-item <?php echo $index === 0 ? 'active' : ''; ?>">
                                        <img src="<?php echo event_h($imagePath); ?>" alt="<?php echo event_h((string) $event['title']); ?>" loading="lazy" onerror="this.closest('.carousel-item').remove();">
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php if (count($eventImages) > 1): ?>
                                <button class="carousel-control-prev" type="button" data-bs-target="#eventDetailMedia" data-bs-slide="prev"><span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Previous</span></button>
                                <button class="carousel-control-next" type="button" data-bs-target="#eventDetailMedia" data-bs-slide="next"><span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Next</span></button>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="event-media-empty"><i class="bi bi-image"></i></div>
                    <?php endif; ?>
                </div>
                <div class="detail-body">
                    <div class="top-row">
                        <div class="organizer-row">
                            <?php if (!empty($event['avatar_path'])): ?><img class="avatar" src="<?php echo event_h((string) $event['avatar_path']); ?>" alt="<?php echo event_h($organizerName); ?>"><?php else: ?><span class="avatar-fallback"><?php echo event_h($initial); ?></span><?php endif; ?>
                            <div><strong><?php echo event_h($organizerName); ?></strong><div class="text-muted small">Posted <?php echo event_h(date('d M Y', strtotime((string) $event['created_at']))); ?></div></div>
                        </div>
                        <span class="chip <?php echo event_h($statusClass); ?>"><?php echo event_h($statusLabel); ?></span>
                    </div>
                    <h1 class="title"><?php echo event_h((string) $event['title']); ?></h1>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <span class="chip"><i class="bi bi-tag"></i><?php echo event_h((string) $event['category']); ?></span>
                        <span class="chip"><i class="bi bi-calendar-event"></i><?php echo event_h(date('d M Y', strtotime((string) $event['event_date']))); ?></span>
                        <span class="chip"><i class="bi bi-clock"></i><?php echo event_h(substr((string) $event['start_time'], 0, 5)); ?><?php echo !empty($event['end_time']) ? ' - ' . event_h(substr((string) $event['end_time'], 0, 5)) : ''; ?></span>
                        <span class="chip"><i class="bi bi-geo-alt"></i><?php echo event_h((string) $event['location']); ?></span>
                    </div>
                    <p class="description"><?php echo event_h((string) $event['description']); ?></p>
                    <?php if (!empty($event['tags']) || !empty($event['organizer_contact'])): ?>
                        <div class="mt-3 text-muted">
                            <?php if (!empty($event['tags'])): ?><div><strong>Tags:</strong> <?php echo event_h((string) $event['tags']); ?></div><?php endif; ?>
                            <?php if (!empty($event['organizer_contact'])): ?><div><strong>Organizer contact:</strong> <?php echo event_h((string) $event['organizer_contact']); ?></div><?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="actions">
                        <form method="post"><?php echo csrf_input_field(); ?><input type="hidden" name="action" value="toggle_like"><button class="icon-btn <?php echo (int) $event['viewer_liked'] > 0 ? 'active' : ''; ?>" type="submit"><i class="bi bi-heart<?php echo (int) $event['viewer_liked'] > 0 ? '-fill' : ''; ?>"></i><?php echo (int) $event['like_count']; ?> Like</button></form>
                        <form method="post"><?php echo csrf_input_field(); ?><input type="hidden" name="action" value="toggle_save"><button class="icon-btn <?php echo (int) $event['viewer_saved'] > 0 ? 'active' : ''; ?>" type="submit"><i class="bi bi-bookmark<?php echo (int) $event['viewer_saved'] > 0 ? '-fill' : ''; ?>"></i>Save</button></form>
                        <button class="icon-btn" type="button" data-share><i class="bi bi-share"></i>Share</button>
                        <?php if (is_logged_in()): ?><form method="post"><?php echo csrf_input_field(); ?><input type="hidden" name="action" value="report"><input type="hidden" name="reason" value="Community report"><button class="icon-btn" type="submit"><i class="bi bi-flag"></i>Report</button></form><?php endif; ?>
                    </div>
                </div>
            </article>

            <section class="comments-card" id="comments">
                <h2 class="h5 mb-3">Comments (<?php echo (int) $event['comment_count']; ?>)</h2>
                <?php if (is_logged_in()): ?>
                    <form class="comment-form" method="post"><?php echo csrf_input_field(); ?><input type="hidden" name="action" value="comment"><input class="form-control" name="comment" placeholder="Write a comment..." maxlength="1000" required><button class="btn btn-rim" type="submit">Post</button></form>
                <?php else: ?>
                    <a class="btn btn-rim mb-3" href="login.php?next=<?php echo urlencode('events-detail.php?id=' . $eventId . '#comments'); ?>">Login to comment</a>
                <?php endif; ?>
                <?php if (empty($comments)): ?>
                    <p class="text-muted mb-0">No comments yet.</p>
                <?php else: ?>
                    <?php foreach ($comments as $comment): ?>
                        <?php $commentName = (string) ($comment['name'] ?? 'User'); $commentInitial = strtoupper(substr(trim($commentName) !== '' ? trim($commentName) : 'U', 0, 1)); ?>
                        <div class="comment-item">
                            <?php if (!empty($comment['avatar_path'])): ?><img class="avatar" src="<?php echo event_h((string) $comment['avatar_path']); ?>" alt="<?php echo event_h($commentName); ?>"><?php else: ?><span class="avatar-fallback"><?php echo event_h($commentInitial); ?></span><?php endif; ?>
                            <div><strong><?php echo event_h($commentName); ?></strong><div class="text-muted small"><?php echo event_h(date('d M Y, h:i A', strtotime((string) $comment['created_at']))); ?></div><div class="mt-1"><?php echo nl2br(event_h((string) $comment['comment'])); ?></div></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </div>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.querySelector('[data-share]')?.addEventListener('click', function(){ if(navigator.share) navigator.share({url: location.href}); else navigator.clipboard?.writeText(location.href); });
        document.querySelectorAll('.carousel').forEach(function (carousel) {
            var counter = carousel.closest('.event-media')?.querySelector('.event-image-count');
            var total = carousel.querySelectorAll('.carousel-item').length;
            if (!counter || total < 2) return;
            carousel.addEventListener('slid.bs.carousel', function (event) {
                counter.textContent = (event.to + 1) + '/' + total;
            });
        });
    </script>
</body>
</html>
