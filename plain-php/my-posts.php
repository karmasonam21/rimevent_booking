<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/csrf.php';
require __DIR__ . '/event-utils.php';

require_login();

$activePage = 'my-posts';
$userId = (int) current_user_id();
$categories = event_categories();
event_ensure_images_table($pdo);
$errors = [];
$success = null;
$editingId = filter_input(INPUT_GET, 'edit_id', FILTER_VALIDATE_INT);
$editingEvent = null;

if ($editingId) {
    $editStmt = $pdo->prepare("SELECT * FROM community_events WHERE id = :id AND user_id = :user_id AND approval_status IN ('pending', 'rejected', 'approved') LIMIT 1");
    $editStmt->execute([':id' => $editingId, ':user_id' => $userId]);
    $editingEvent = $editStmt->fetch() ?: null;
}

$form = [
    'title' => (string) ($editingEvent['title'] ?? ''),
    'description' => (string) ($editingEvent['description'] ?? ''),
    'event_date' => (string) ($editingEvent['event_date'] ?? ''),
    'start_time' => !empty($editingEvent['start_time']) ? substr((string) $editingEvent['start_time'], 0, 5) : '',
    'end_time' => !empty($editingEvent['end_time']) ? substr((string) $editingEvent['end_time'], 0, 5) : '',
    'location' => (string) ($editingEvent['location'] ?? ''),
    'category' => (string) ($editingEvent['category'] ?? 'Community'),
    'tags' => (string) ($editingEvent['tags'] ?? ''),
    'organizer_contact' => (string) ($editingEvent['organizer_contact'] ?? ''),
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!validate_csrf_token((string) ($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Security check failed. Please try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'delete_event') {
            $deleteId = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);
            if ($deleteId) {
                $deleteImagesStmt = $pdo->prepare('DELETE FROM event_images WHERE event_id = :event_id AND EXISTS (SELECT 1 FROM community_events e WHERE e.id = :check_id AND e.user_id = :user_id)');
                $deleteImagesStmt->execute([':event_id' => $deleteId, ':check_id' => $deleteId, ':user_id' => $userId]);
                $deleteStmt = $pdo->prepare("DELETE FROM community_events WHERE id = :id AND user_id = :user_id AND approval_status IN ('pending', 'rejected', 'approved')");
                $deleteStmt->execute([':id' => $deleteId, ':user_id' => $userId]);
                $success = 'Event post deleted.';
            }
        } elseif (in_array($action, ['create_event', 'update_event'], true)) {
            [$form, $errors] = event_validate_form($_POST);
            $imagePaths = event_upload_images('images', $errors);
            $bannerPath = $imagePaths[0] ?? null;
            $targetId = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);

            if (empty($errors)) {
                if ($action === 'update_event' && $targetId) {
                    $ownStmt = $pdo->prepare("SELECT banner_path FROM community_events WHERE id = :id AND user_id = :user_id AND approval_status IN ('pending', 'rejected', 'approved') LIMIT 1");
                    $ownStmt->execute([':id' => $targetId, ':user_id' => $userId]);
                    $existing = $ownStmt->fetch();
                    if ($existing) {
                        $params = [
                            ':id' => $targetId,
                            ':user_id' => $userId,
                            ':title' => $form['title'],
                            ':description' => $form['description'],
                            ':event_date' => $form['event_date'],
                            ':start_time' => $form['start_time'],
                            ':end_time' => $form['end_time'] !== '' ? $form['end_time'] : null,
                            ':location' => $form['location'],
                            ':category' => $form['category'],
                            ':tags' => $form['tags'],
                            ':organizer_contact' => $form['organizer_contact'],
                        ];
                        $bannerSql = '';
                        if ($bannerPath !== null) {
                            $bannerSql = ', banner_path = :banner_path';
                            $params[':banner_path'] = $bannerPath;
                        }
                        $update = $pdo->prepare(
                            "UPDATE community_events
                             SET title = :title, description = :description, event_date = :event_date, start_time = :start_time, end_time = :end_time,
                                 location = :location, category = :category, tags = :tags, organizer_contact = :organizer_contact,
                                 approval_status = 'pending', rejection_reason = NULL {$bannerSql}
                             WHERE id = :id AND user_id = :user_id"
                        );
                        $update->execute($params);
                        event_save_images($pdo, $targetId, $imagePaths);
                        event_notify_admins($pdo, $targetId, $form['title']);
                        header('Location: my-posts.php?updated=1');
                        exit;
                    }
                    $errors[] = 'You can only edit your own posts.';
                } else {
                    $insert = $pdo->prepare(
                        "INSERT INTO community_events (user_id, title, description, banner_path, event_date, start_time, end_time, location, category, tags, organizer_contact, approval_status)
                         VALUES (:user_id, :title, :description, :banner_path, :event_date, :start_time, :end_time, :location, :category, :tags, :organizer_contact, 'pending')"
                    );
                    $insert->execute([
                        ':user_id' => $userId,
                        ':title' => $form['title'],
                        ':description' => $form['description'],
                        ':banner_path' => $bannerPath,
                        ':event_date' => $form['event_date'],
                        ':start_time' => $form['start_time'],
                        ':end_time' => $form['end_time'] !== '' ? $form['end_time'] : null,
                        ':location' => $form['location'],
                        ':category' => $form['category'],
                        ':tags' => $form['tags'],
                        ':organizer_contact' => $form['organizer_contact'],
                    ]);
                    $newId = (int) $pdo->lastInsertId();
                    event_save_images($pdo, $newId, $imagePaths);
                    event_notify_admins($pdo, $newId, $form['title']);
                    header('Location: my-posts.php?created=1');
                    exit;
                }
            }
        }
    }
}

if (isset($_GET['created'])) {
    $success = 'Event submitted for admin approval.';
}
if (isset($_GET['updated'])) {
    $success = 'Event updated and sent back for approval.';
}

$postsStmt = $pdo->prepare(
    "SELECT e.*,
            (SELECT COUNT(*) FROM event_likes l WHERE l.event_id = e.id) AS like_count,
            (SELECT COUNT(*) FROM event_comments c WHERE c.event_id = e.id AND c.is_deleted = 0) AS comment_count
     FROM community_events e
     WHERE e.user_id = :user_id
     ORDER BY e.created_at DESC, e.id DESC"
);
$postsStmt->execute([':user_id' => $userId]);
$posts = $postsStmt->fetchAll();
$hallTypeLabels = [
    'mph' => 'MPH',
    'auditorium' => 'Auditorium',
    'class-room' => 'Class Room',
    'class-rooms' => 'Class Room',
    'it-labs' => 'IT Labs',
    'other' => 'Others',
    'others' => 'Others',
];
$typeKeyColumnExists = (bool) $pdo->query("SHOW COLUMNS FROM halls LIKE 'type_key'")->fetch();
$availableHallsSql = $typeKeyColumnExists
    ? "SELECT id, name, location, type_key FROM halls WHERE LOWER(TRIM(status)) = 'available' ORDER BY type_key ASC, name ASC"
    : "SELECT id, name, location, NULL AS type_key FROM halls WHERE LOWER(TRIM(status)) = 'available' ORDER BY name ASC";
$availableHalls = $pdo->query($availableHallsSql)->fetchAll();
$postIds = array_map(static fn (array $post): int => (int) $post['id'], $posts);
$postFallbackImages = [];
foreach ($posts as $post) {
    $postFallbackImages[(int) $post['id']] = (string) ($post['banner_path'] ?? '');
}
$postImagesByEvent = event_images_for_events($pdo, $postIds, $postFallbackImages);
$editingImages = $editingEvent ? event_images_for_event($pdo, (int) $editingEvent['id'], (string) ($editingEvent['banner_path'] ?? '')) : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Posts | RIM Event Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <?php if (is_logged_in() && (string) current_user_role() === 'accountant'): ?>
        <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <?php endif; ?>
    <link rel="stylesheet" href="navbar.css">
    <style>
        body { margin:0; font-family: "Times New Roman", Times, serif; background:#eef2f7; color:#111827; }
        .page-wrap { min-height:100vh; padding:6.8rem 1rem 2rem; }
        .shell { max-width:1180px; margin:0 auto; display:grid; grid-template-columns:420px minmax(0,1fr); gap:1rem; align-items:start; }
        .panel, .post-card { background:#fff; border:1px solid #e5e7eb; border-radius:12px; box-shadow:0 8px 24px rgba(15,23,42,.08); }
        .panel { padding:1rem; }
        .page-title { font-size:1.8rem; font-weight:400; margin:0 0 .3rem; }
        .form-label { color:#334155; font-size:.78rem; font-weight:800; text-transform:uppercase; letter-spacing:.05em; }
        .form-control, .form-select { border-radius:8px; border-color:#dbe3ee; min-height:42px; }
        .btn-rim { background:#58b947; border-color:#58b947; color:#fff; border-radius:8px; font-weight:800; }
        .btn-soft { background:#fff; border:1px solid #dbe3ee; color:#334155; border-radius:8px; font-weight:800; }
        .post-card { overflow:hidden; margin-bottom:1rem; display:grid; grid-template-columns:160px minmax(0,1fr); }
        .post-img { width:100%; height:100%; min-height:150px; object-fit:cover; background:#dbe3ee; }
        .post-image-stack { position:relative; min-height:150px; background:#dbe3ee; }
        .post-image-stack .post-img { position:absolute; inset:0; }
        .post-image-count { position:absolute; top:.5rem; right:.5rem; z-index:2; display:inline-flex; align-items:center; gap:.25rem; border-radius:999px; padding:.2rem .55rem; background:rgba(15,23,42,.78); color:#fff; font-size:.75rem; font-weight:800; }
        .current-gallery { display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:.45rem; }
        .current-gallery img, .selected-gallery img { width:100%; aspect-ratio:1; object-fit:cover; border-radius:8px; background:#dbe3ee; }
        .selected-gallery { display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:.45rem; margin-top:.5rem; }
        .post-body { padding:1rem; }
        .status { display:inline-flex; border-radius:999px; padding:.22rem .65rem; font-size:.76rem; font-weight:800; }
        .status.pending { background:#fef3c7; color:#92400e; }
        .status.approved { background:#dcfce7; color:#166534; }
        .status.rejected { background:#fee2e2; color:#991b1b; }
        .alert-list { background:#fff1f2; color:#991b1b; border:1px solid #fecaca; border-radius:10px; padding:.8rem 1rem; margin-bottom:1rem; }
        .success-msg { background:#ecfdf5; color:#065f46; border:1px solid #bbf7d0; border-radius:10px; padding:.8rem 1rem; margin-bottom:1rem; }
        @media (max-width:960px) { .shell { grid-template-columns:1fr; } }
        @media (max-width:620px) { .post-card { grid-template-columns:1fr; } }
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
        <div class="shell">
            <section class="panel">
                <h1 class="page-title"><?php echo $editingEvent ? 'Edit Event Post' : 'Create Event Post'; ?></h1>
                <p class="text-muted">Posts are reviewed by admin before appearing publicly.</p>
                <?php if (!empty($errors)): ?><div class="alert-list"><?php echo event_h(implode(' ', $errors)); ?></div><?php endif; ?>
                <?php if ($success): ?><div class="success-msg"><?php echo event_h($success); ?></div><?php endif; ?>
                <form method="post" enctype="multipart/form-data" class="row g-3">
                    <?php echo csrf_input_field(); ?>
                    <input type="hidden" name="action" value="<?php echo $editingEvent ? 'update_event' : 'create_event'; ?>">
                    <?php if ($editingEvent): ?><input type="hidden" name="event_id" value="<?php echo (int) $editingEvent['id']; ?>"><?php endif; ?>
                    <div class="col-12"><label class="form-label">Event Title</label><input class="form-control" name="title" value="<?php echo event_h($form['title']); ?>" required></div>
                    <div class="col-12"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="5" required><?php echo event_h($form['description']); ?></textarea></div>
                    <div class="col-12">
                        <label class="form-label">Event Images</label>
                        <input class="form-control" id="eventImagesInput" type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple>
                        <div class="selected-gallery" id="selectedImagesPreview" aria-live="polite"></div>
                        <?php if (!empty($editingImages)): ?>
                            <div class="current-gallery mt-2">
                                <?php foreach ($editingImages as $imagePath): ?>
                                    <img src="<?php echo event_h($imagePath); ?>" alt="" loading="lazy" onerror="this.remove();">
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-6"><label class="form-label">Event Date</label><input class="form-control" type="date" name="event_date" value="<?php echo event_h($form['event_date']); ?>" required></div>
                    <div class="col-md-3"><label class="form-label">Start</label><input class="form-control" type="time" name="start_time" value="<?php echo event_h($form['start_time']); ?>" required></div>
                    <div class="col-md-3"><label class="form-label">End</label><input class="form-control" type="time" name="end_time" value="<?php echo event_h($form['end_time']); ?>"></div>
                    <div class="col-12">
                        <label class="form-label">Hall Type / Hall</label>
                        <select class="form-select" name="location" required>
                            <option value="">Select available hall</option>
                            <?php foreach ($availableHalls as $hall): ?>
                                <?php
                                $hallTypeKey = strtolower(trim((string) ($hall['type_key'] ?? '')));
                                $hallTypeLabel = $hallTypeLabels[$hallTypeKey] ?? ($hallTypeKey !== '' ? ucwords(str_replace(['-', '_'], ' ', $hallTypeKey)) : 'Hall');
                                $hallOptionLabel = $hallTypeLabel . ' - ' . (string) $hall['name'] . ' - ' . (string) $hall['location'];
                                ?>
                                <option value="<?php echo event_h($hallOptionLabel); ?>" <?php echo $form['location'] === $hallOptionLabel ? 'selected' : ''; ?>>
                                    <?php echo event_h($hallOptionLabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6"><label class="form-label">Category</label><select class="form-select" name="category"><?php foreach ($categories as $cat): ?><option value="<?php echo event_h($cat); ?>" <?php echo $form['category'] === $cat ? 'selected' : ''; ?>><?php echo event_h($cat); ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-6"><label class="form-label">Tags</label><input class="form-control" name="tags" value="<?php echo event_h($form['tags']); ?>" placeholder="leadership, culture"></div>
                    <div class="col-12"><label class="form-label">Organizer Contact</label><input class="form-control" name="organizer_contact" value="<?php echo event_h($form['organizer_contact']); ?>"></div>
                    <div class="col-12 d-flex gap-2 flex-wrap"><button class="btn btn-rim" type="submit"><?php echo $editingEvent ? 'Update and Resubmit' : 'Submit for Approval'; ?></button><?php if ($editingEvent): ?><a class="btn btn-soft" href="my-posts.php">Cancel Edit</a><?php endif; ?></div>
                </form>
            </section>

            <section>
                <div class="panel mb-3">
                    <h2 class="h5 mb-1">My Posts</h2>
                    <p class="text-muted mb-0">Track pending, approved, and rejected event submissions.</p>
                </div>
                <?php if (empty($posts)): ?>
                    <div class="panel text-muted">You have not created any event posts yet.</div>
                <?php else: ?>
                    <?php foreach ($posts as $post): ?>
                        <?php
                        $approval = strtolower((string) $post['approval_status']);
                        $life = event_lifecycle_status((string) $post['event_date'], (string) $post['start_time'], (string) ($post['end_time'] ?? ''));
                        $postImages = $postImagesByEvent[(int) $post['id']] ?? [];
                        $postCover = $postImages[0] ?? '';
                        ?>
                        <article class="post-card">
                            <div class="post-image-stack">
                                <?php if ($postCover !== ''): ?>
                                    <img class="post-img" src="<?php echo event_h($postCover); ?>" alt="<?php echo event_h((string) $post['title']); ?>" loading="lazy" onerror="this.remove();">
                                    <?php if (count($postImages) > 1): ?><span class="post-image-count"><i class="bi bi-images"></i><?php echo count($postImages); ?></span><?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <div class="post-body">
                                <div class="d-flex justify-content-between gap-2 flex-wrap mb-2"><span class="status <?php echo event_h($approval); ?>"><?php echo event_h(ucfirst($approval)); ?></span><span class="text-muted small"><?php echo event_h($life); ?></span></div>
                                <h3 class="h5 mb-1"><?php echo event_h((string) $post['title']); ?></h3>
                                <p class="text-muted mb-2"><?php echo event_h(event_excerpt((string) $post['description'], 120)); ?></p>
                                <div class="small text-muted mb-2"><?php echo event_h(date('d M Y', strtotime((string) $post['event_date']))); ?> · <?php echo event_h((string) $post['location']); ?> · <?php echo (int) $post['like_count']; ?> likes · <?php echo (int) $post['comment_count']; ?> comments</div>
                                <?php if ($approval === 'rejected' && !empty($post['rejection_reason'])): ?><div class="alert-list py-2 mb-2"><strong>Reason:</strong> <?php echo event_h((string) $post['rejection_reason']); ?></div><?php endif; ?>
                                <div class="d-flex gap-2 flex-wrap">
                                    <?php if ($approval === 'approved'): ?><a class="btn btn-sm btn-soft" href="events-detail.php?id=<?php echo (int) $post['id']; ?>">View Public Post</a><?php endif; ?>
                                    <?php if (in_array($approval, ['pending', 'rejected', 'approved'], true)): ?><a class="btn btn-sm btn-soft" href="my-posts.php?edit_id=<?php echo (int) $post['id']; ?>">Edit</a><?php endif; ?>
                                    <form method="post" onsubmit="return confirm('Delete this event post?');"><?php echo csrf_input_field(); ?><input type="hidden" name="action" value="delete_event"><input type="hidden" name="event_id" value="<?php echo (int) $post['id']; ?>"><button class="btn btn-sm btn-outline-danger" type="submit">Delete</button></form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </div>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        var imageInput = document.getElementById('eventImagesInput');
        var preview = document.getElementById('selectedImagesPreview');
        imageInput?.addEventListener('change', function () {
            preview.innerHTML = '';
            Array.from(imageInput.files || []).forEach(function (file) {
                if (!file.type.startsWith('image/')) return;
                var image = document.createElement('img');
                image.alt = '';
                image.src = URL.createObjectURL(file);
                image.addEventListener('load', function () { URL.revokeObjectURL(image.src); }, {once: true});
                preview.appendChild(image);
            });
        });
    </script>
</body>
</html>
