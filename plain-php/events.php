<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/csrf.php';
require __DIR__ . '/event-utils.php';

$activePage = 'events';
$categories = event_categories();
$currentUserId = current_user_id();
$flash = $_SESSION['events_flash'] ?? null;
unset($_SESSION['events_flash']);

function events_flash(string $message): void
{
    $_SESSION['events_flash'] = $message;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!is_logged_in()) {
        header('Location: login.php?next=' . urlencode('events.php'));
        exit;
    }

    if (!validate_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
        events_flash('Security check failed. Please try again.');
        header('Location: events.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $eventId = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);
    if (!$eventId) {
        events_flash('Invalid event selected.');
        header('Location: events.php');
        exit;
    }

    $eventStmt = $pdo->prepare("SELECT id, user_id, title FROM community_events WHERE id = :id AND approval_status = 'approved' LIMIT 1");
    $eventStmt->execute([':id' => $eventId]);
    $targetEvent = $eventStmt->fetch();
    if (!$targetEvent) {
        events_flash('That event is not available.');
        header('Location: events.php');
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
        events_flash('Thanks, this event was reported to admin.');
    }

    $redirect = trim((string) ($_POST['redirect'] ?? 'events.php'));
    header('Location: ' . ($redirect !== '' ? $redirect : 'events.php'));
    exit;
}

$category = trim((string) ($_GET['category'] ?? 'all'));
$status = strtolower(trim((string) ($_GET['status'] ?? 'all')));
$date = trim((string) ($_GET['date'] ?? ''));
$q = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 9;
$offset = ($page - 1) * $perPage;

$where = ["e.approval_status = 'approved'"];
$params = [];
if ($category !== 'all' && in_array($category, $categories, true)) {
    $where[] = 'e.category = :category';
    $params[':category'] = $category;
}
if (in_array($status, ['upcoming', 'ongoing', 'past'], true)) {
    if ($status === 'upcoming') {
        $where[] = "TIMESTAMP(e.event_date, e.start_time) > NOW()";
    } elseif ($status === 'ongoing') {
        $where[] = "TIMESTAMP(e.event_date, e.start_time) <= NOW() AND TIMESTAMP(e.event_date, COALESCE(e.end_time, '23:59:59')) >= NOW()";
    } else {
        $where[] = "TIMESTAMP(e.event_date, COALESCE(e.end_time, '23:59:59')) < NOW()";
    }
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $where[] = 'e.event_date = :event_date';
    $params[':event_date'] = $date;
}
if ($q !== '') {
    $where[] = '(e.title LIKE :q OR e.description LIKE :q OR e.location LIKE :q OR e.tags LIKE :q)';
    $params[':q'] = '%' . $q . '%';
}

$whereSql = implode(' AND ', $where);
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM community_events e WHERE {$whereSql}");
$countStmt->execute($params);
$totalEvents = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalEvents / $perPage));

$eventsSql = "SELECT e.*, u.name AS organizer_name, u.avatar_path,
        (SELECT COUNT(*) FROM event_likes l WHERE l.event_id = e.id) AS like_count,
        (SELECT COUNT(*) FROM event_comments c WHERE c.event_id = e.id AND c.is_deleted = 0) AS comment_count,
        (SELECT COUNT(*) FROM saved_events s WHERE s.event_id = e.id) AS save_count,
        " . ($currentUserId ? "(SELECT COUNT(*) FROM event_likes l2 WHERE l2.event_id = e.id AND l2.user_id = :viewer_id) AS viewer_liked,
        (SELECT COUNT(*) FROM saved_events s2 WHERE s2.event_id = e.id AND s2.user_id = :viewer_id) AS viewer_saved" : "0 AS viewer_liked, 0 AS viewer_saved") . "
     FROM community_events e
     JOIN users u ON u.id = e.user_id
     WHERE {$whereSql}
     ORDER BY e.created_at DESC, e.id DESC
     LIMIT {$perPage} OFFSET {$offset}";
$eventsStmt = $pdo->prepare($eventsSql);
foreach ($params as $key => $value) {
    $eventsStmt->bindValue($key, $value);
}
if ($currentUserId) {
    $eventsStmt->bindValue(':viewer_id', $currentUserId, PDO::PARAM_INT);
}
$eventsStmt->execute();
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
    <title>Community Events | RIM Event Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <?php if (is_logged_in() && (string) current_user_role() === 'accountant'): ?>
        <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <?php endif; ?>
    <link rel="stylesheet" href="navbar.css">
    <style>
        :root { --rim-green:#58b947; --rim-dark:#111827; }
        body { margin:0; font-family: "Times New Roman", Times, serif; background:#eef2f7; color:#111827; }
        .page-wrap { min-height:100vh; padding:6.8rem 1rem 2rem; }
        .events-shell { max-width:1020px; margin:0 auto; }
        .feed-head, .filters, .event-card { background:#fff; border:1px solid #e5e7eb; border-radius:12px; box-shadow:0 8px 24px rgba(15,23,42,.08); }
        .feed-head { padding:1.2rem; margin-bottom:1rem; display:flex; justify-content:space-between; gap:1rem; align-items:end; flex-wrap:wrap; }
        .feed-title { margin:0; font-size:1.9rem; font-weight:400; }
        .feed-subtitle { margin:.35rem 0 0; color:#64748b; }
        .filters { padding:1rem; margin-bottom:1rem; display:grid; grid-template-columns:1.3fr repeat(3, minmax(130px, .7fr)) auto; gap:.7rem; align-items:end; }
        .form-control, .form-select { border-radius:8px; border-color:#dbe3ee; min-height:40px; }
        .filter-label { color:#64748b; font-size:.72rem; letter-spacing:.08em; text-transform:uppercase; margin-bottom:.25rem; }
        .events-grid { display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); gap:.75rem; }
        .event-card {
            overflow:hidden;
            display:flex;
            flex-direction:column;
            min-width:0;
            opacity:0;
            transform:translateY(18px);
            animation:eventCardFadeUp .55s ease forwards;
            transition:transform .22s ease, box-shadow .22s ease;
        }
        .event-card:nth-child(2) { animation-delay:.07s; }
        .event-card:nth-child(3) { animation-delay:.14s; }
        .event-card:nth-child(4) { animation-delay:.21s; }
        .event-card:nth-child(5) { animation-delay:.28s; }
        .event-card:nth-child(6) { animation-delay:.35s; }
        .event-card:hover {
            transform:translateY(-6px);
            box-shadow:0 14px 34px rgba(15,23,42,.14);
        }
        .event-post-head { display:flex; align-items:center; gap:.55rem; padding:.6rem .75rem; }
        .event-media { position:relative; width:100%; aspect-ratio:5/3; background:#dbe3ee; overflow:hidden; }
        .event-media .carousel, .event-media .carousel-inner, .event-media .carousel-item { height:100%; }
        .event-media img { width:100%; height:100%; object-fit:cover; display:block; transition:transform .35s ease; }
        .event-card:hover .event-media img { transform:scale(1.04); }
        .event-image-count { position:absolute; top:.65rem; right:.65rem; z-index:3; border-radius:999px; padding:.22rem .6rem; background:rgba(15,23,42,.78); color:#fff; font-size:.78rem; font-weight:800; }
        .event-media .carousel-control-prev, .event-media .carousel-control-next { width:15%; opacity:.72; transition:opacity .18s ease, transform .18s ease; }
        .event-media .carousel-control-prev:hover, .event-media .carousel-control-next:hover { opacity:1; transform:scale(1.04); }
        .event-media .carousel-control-prev-icon, .event-media .carousel-control-next-icon { width:1.6rem; height:1.6rem; filter:drop-shadow(0 1px 4px rgba(0,0,0,.55)); }
        .event-media-empty { width:100%; height:100%; display:grid; place-items:center; color:#64748b; }
        .event-body { padding:.75rem; }
        .event-top { display:flex; align-items:center; gap:.65rem; margin-bottom:.8rem; }
        .avatar, .avatar-fallback { width:34px; height:34px; border-radius:50%; flex:0 0 auto; object-fit:cover; border:2px solid #e5e7eb; }
        .avatar-fallback { display:grid; place-items:center; background:#f0fdf4; color:#166534; font-weight:800; }
        .organizer { font-weight:800; color:#0f172a; line-height:1.1; }
        .timestamp { color:#64748b; font-size:.78rem; margin-top:.12rem; }
        .event-title { font-size:.95rem; margin:0 0 .3rem; color:#0f172a; font-weight:800; }
        .event-desc { color:#475569; line-height:1.4; margin:0 0 .55rem; font-size:.88rem; }
        .meta-row { display:flex; flex-wrap:wrap; gap:.3rem; margin-bottom:.55rem; }
        .chip { display:inline-flex; align-items:center; gap:.22rem; border-radius:999px; padding:.16rem .45rem; font-size:.68rem; font-weight:800; background:#f1f5f9; color:#334155; }
        .chip.upcoming { background:#dcfce7; color:#166534; }
        .chip.ongoing { background:#fef3c7; color:#92400e; }
        .chip.past { background:#e5e7eb; color:#4b5563; }
        .event-actions { display:flex; align-items:center; justify-content:space-between; gap:.45rem; border-top:1px solid #eef2f6; padding:.55rem .75rem; }
        .action-row { display:flex; gap:.35rem; flex-wrap:wrap; }
        .icon-btn { border:0; background:transparent; color:#334155; display:inline-flex; align-items:center; gap:.22rem; padding:.28rem .38rem; border-radius:8px; font-weight:700; font-size:.9rem; transition:background-color .18s ease, color .18s ease, transform .18s ease; }
        .icon-btn:hover, .icon-btn.active { color:#166534; background:#f0fdf4; transform:translateY(-1px); }
        .details-link { color:#166534; font-weight:800; text-decoration:none; white-space:nowrap; transition:color .18s ease, transform .18s ease; }
        .details-link:hover, .details-link:focus { color:#0f5132; transform:translateX(2px); }
        .comment-box { display:flex; gap:.45rem; padding:0 .75rem .75rem; }
        .comment-box .form-control { min-height:38px; }
        .btn-rim { background:var(--rim-green); border-color:var(--rim-green); color:#fff; border-radius:8px; font-weight:800; }
        .btn-soft { background:#fff; border:1px solid #dbe3ee; color:#334155; border-radius:8px; font-weight:800; }
        .empty-state { background:#fff; border:1px dashed #cbd5e1; border-radius:12px; padding:2rem; text-align:center; color:#64748b; }
        .toast-msg { background:#ecfdf5; border:1px solid #bbf7d0; color:#065f46; border-radius:10px; padding:.8rem 1rem; margin-bottom:1rem; }
        @keyframes eventCardFadeUp {
            to { opacity:1; transform:translateY(0); }
        }
        @media (prefers-reduced-motion:reduce) {
            .event-card { opacity:1; transform:none; animation:none; transition:none; }
            .event-media img, .icon-btn, .details-link, .event-media .carousel-control-prev, .event-media .carousel-control-next { transition:none; }
            .event-card:hover, .event-card:hover .event-media img, .icon-btn:hover, .details-link:hover { transform:none; }
        }
        @media (max-width:1050px) { .filters { grid-template-columns:1fr 1fr; } }
        @media (max-width:720px) { .page-wrap { padding:6.2rem .75rem 1.5rem; } .events-grid, .filters { grid-template-columns:1fr; } .event-actions { align-items:flex-start; flex-direction:column; } }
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
        <div class="events-shell">
            <div>
                <section class="feed-head">
                    <div class="d-flex gap-2 flex-wrap">
                        <?php if (is_logged_in()): ?>
                            <a class="btn btn-rim" href="my-posts.php"><i class="bi bi-plus-lg me-1"></i>Create Event</a>
                        <?php else: ?>
                            <a class="btn btn-rim" href="login.php?next=<?php echo urlencode('my-posts.php'); ?>">Login to Post</a>
                        <?php endif; ?>
                    </div>
                    <div>
                        <h1 class="feed-title">Community Events</h1>
                        <p class="feed-subtitle">Discover approved academic, cultural, sports, workshop, and community moments shared by stakeholders.</p>
                    </div>
                </section>

                <?php if ($flash): ?><div class="toast-msg"><?php echo event_h((string) $flash); ?></div><?php endif; ?>

                <form class="filters" method="get" action="events.php">
                    <div><div class="filter-label">Search</div><input class="form-control" type="search" name="q" value="<?php echo event_h($q); ?>" placeholder="Search events, tags, location"></div>
                    <div><div class="filter-label">Category</div><select class="form-select" name="category"><option value="all">All categories</option><?php foreach ($categories as $item): ?><option value="<?php echo event_h($item); ?>" <?php echo $category === $item ? 'selected' : ''; ?>><?php echo event_h($item); ?></option><?php endforeach; ?></select></div>
                    <div><div class="filter-label">Status</div><select class="form-select" name="status"><option value="all">All status</option><option value="upcoming" <?php echo $status === 'upcoming' ? 'selected' : ''; ?>>Upcoming</option><option value="ongoing" <?php echo $status === 'ongoing' ? 'selected' : ''; ?>>Ongoing</option><option value="past" <?php echo $status === 'past' ? 'selected' : ''; ?>>Past</option></select></div>
                    <div><div class="filter-label">Date</div><input class="form-control" type="date" name="date" value="<?php echo event_h($date); ?>"></div>
                    <button class="btn btn-rim" type="submit"><i class="bi bi-search"></i></button>
                </form>

                <?php if (empty($events)): ?>
                    <div class="empty-state">No events</div>
                <?php else: ?>
                    <section class="events-grid" aria-label="Approved event feed">
                        <?php foreach ($events as $event): ?>
                            <?php
                            $eventId = (int) $event['id'];
                            $statusLabel = event_lifecycle_status((string) $event['event_date'], (string) $event['start_time'], (string) ($event['end_time'] ?? ''));
                            $statusClass = event_status_class($statusLabel);
                            $organizerName = (string) ($event['organizer_name'] ?? 'Organizer');
                            $initial = strtoupper(substr(trim($organizerName) !== '' ? trim($organizerName) : 'U', 0, 1));
                            $detailUrl = 'events-detail.php?id=' . $eventId;
                            $eventImages = $eventImagesByEvent[$eventId] ?? [];
                            $carouselId = 'eventMedia' . $eventId;
                            ?>
                            <article class="event-card">
                                <div class="event-post-head">
                                    <?php if (!empty($event['avatar_path'])): ?><img class="avatar" src="<?php echo event_h((string) $event['avatar_path']); ?>" alt="<?php echo event_h($organizerName); ?>"><?php else: ?><span class="avatar-fallback"><?php echo event_h($initial); ?></span><?php endif; ?>
                                    <div><div class="organizer"><?php echo event_h($organizerName); ?></div><div class="timestamp"><?php echo event_h(date('d M Y', strtotime((string) $event['created_at']))); ?></div></div>
                                </div>
                                <div class="event-media">
                                    <?php if (!empty($eventImages)): ?>
                                        <?php if (count($eventImages) > 1): ?><span class="event-image-count">1/<?php echo count($eventImages); ?></span><?php endif; ?>
                                        <div id="<?php echo event_h($carouselId); ?>" class="carousel slide" data-bs-touch="true">
                                            <div class="carousel-inner">
                                                <?php foreach ($eventImages as $index => $imagePath): ?>
                                                    <div class="carousel-item <?php echo $index === 0 ? 'active' : ''; ?>">
                                                        <img src="<?php echo event_h($imagePath); ?>" alt="<?php echo event_h((string) $event['title']); ?>" loading="lazy" onerror="this.closest('.carousel-item').remove();">
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php if (count($eventImages) > 1): ?>
                                                <button class="carousel-control-prev" type="button" data-bs-target="#<?php echo event_h($carouselId); ?>" data-bs-slide="prev"><span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Previous</span></button>
                                                <button class="carousel-control-next" type="button" data-bs-target="#<?php echo event_h($carouselId); ?>" data-bs-slide="next"><span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Next</span></button>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="event-media-empty"><i class="bi bi-image"></i></div>
                                    <?php endif; ?>
                                </div>
                                <div class="event-body">
                                    <h2 class="event-title"><?php echo event_h((string) $event['title']); ?></h2>
                                    <p class="event-desc"><?php echo event_h(event_excerpt((string) $event['description'])); ?></p>
                                    <div class="meta-row">
                                        <span class="chip <?php echo event_h($statusClass); ?>"><?php echo event_h($statusLabel); ?></span>
                                        <span class="chip"><i class="bi bi-tag"></i><?php echo event_h((string) $event['category']); ?></span>
                                        <span class="chip"><i class="bi bi-calendar-event"></i><?php echo event_h(date('d M Y', strtotime((string) $event['event_date']))); ?></span>
                                        <span class="chip"><i class="bi bi-geo-alt"></i><?php echo event_h((string) $event['location']); ?></span>
                                    </div>
                                </div>
                                <div class="event-actions">
                                    <div class="action-row">
                                        <form method="post"><?php echo csrf_input_field(); ?><input type="hidden" name="action" value="toggle_like"><input type="hidden" name="event_id" value="<?php echo $eventId; ?>"><input type="hidden" name="redirect" value="<?php echo event_h($_SERVER['REQUEST_URI'] ?? 'events.php'); ?>"><button class="icon-btn <?php echo (int) $event['viewer_liked'] > 0 ? 'active' : ''; ?>" type="submit"><i class="bi bi-heart<?php echo (int) $event['viewer_liked'] > 0 ? '-fill' : ''; ?>"></i><?php echo (int) $event['like_count']; ?></button></form>
                                        <a class="icon-btn text-decoration-none" href="<?php echo event_h($detailUrl); ?>#comments"><i class="bi bi-chat"></i><?php echo (int) $event['comment_count']; ?></a>
                                        <form method="post"><?php echo csrf_input_field(); ?><input type="hidden" name="action" value="toggle_save"><input type="hidden" name="event_id" value="<?php echo $eventId; ?>"><input type="hidden" name="redirect" value="<?php echo event_h($_SERVER['REQUEST_URI'] ?? 'events.php'); ?>"><button class="icon-btn <?php echo (int) $event['viewer_saved'] > 0 ? 'active' : ''; ?>" type="submit"><i class="bi bi-bookmark<?php echo (int) $event['viewer_saved'] > 0 ? '-fill' : ''; ?>"></i></button></form>
                                        <button class="icon-btn" type="button" data-share="<?php echo event_h($detailUrl); ?>"><i class="bi bi-share"></i></button>
                                    </div>
                                    <a class="details-link" href="<?php echo event_h($detailUrl); ?>">View Details</a>
                                </div>
                                <?php if (is_logged_in()): ?>
                                    <form class="comment-box" method="post">
                                        <?php echo csrf_input_field(); ?><input type="hidden" name="action" value="comment"><input type="hidden" name="event_id" value="<?php echo $eventId; ?>"><input type="hidden" name="redirect" value="<?php echo event_h($detailUrl); ?>#comments">
                                        <input class="form-control" name="comment" placeholder="Add a comment..." maxlength="1000">
                                        <button class="btn btn-soft" type="submit"><i class="bi bi-send"></i></button>
                                    </form>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </section>
                    <?php if ($totalPages > 1): ?>
                        <nav class="mt-3" aria-label="Event pages"><ul class="pagination justify-content-center"><?php for ($i = 1; $i <= $totalPages; $i++): ?><li class="page-item <?php echo $i === $page ? 'active' : ''; ?>"><a class="page-link" href="?<?php echo event_h(http_build_query(array_merge($_GET, ['page' => $i]))); ?>"><?php echo $i; ?></a></li><?php endfor; ?></ul></nav>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.querySelectorAll('[data-share]').forEach(function (button) {
            button.addEventListener('click', function () {
                var url = new URL(button.getAttribute('data-share'), window.location.href).href;
                if (navigator.share) navigator.share({url: url});
                else navigator.clipboard?.writeText(url);
            });
        });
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
