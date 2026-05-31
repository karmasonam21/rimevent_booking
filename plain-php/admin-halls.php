<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

require_login();

$isHallAdmin = current_user_can_admin_view();
$isDirectorReadOnly = current_user_is_director();
if (!$isHallAdmin) {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$bookNowUrl = is_logged_in() ? 'book.php' : 'login.php?next=' . urlencode('book.php');
$activeAdminTab = 'add-halls';

$hallTypes = [
    'mph' => 'MPH',
    'auditorium' => 'Auditorium',
    'it-labs' => 'IT Lab',
    'class-rooms' => 'Class Room',
    'others' => 'Others',
];

$hallTypeTags = [
    'mph' => 'Flagship Venue',
    'auditorium' => 'Formal Programs',
    'it-labs' => 'Hands-On Learning',
    'class-rooms' => 'Academic Sessions',
    'others' => 'Custom Venue',
];

$hallTypeImages = [
    'mph' => 'https://images.unsplash.com/photo-1540575467063-178a50c2df87?auto=format&fit=crop&w=900&q=80',
    'auditorium' => 'https://images.unsplash.com/photo-1511578314322-379afb476865?auto=format&fit=crop&w=900&q=80',
    'it-labs' => 'https://images.unsplash.com/photo-1517430816045-df4b7de11d1d?auto=format&fit=crop&w=900&q=80',
    'class-rooms' => 'https://images.unsplash.com/photo-1509062522246-3755977927d7?auto=format&fit=crop&w=900&q=80',
    'others' => 'https://images.unsplash.com/photo-1515169067868-5387ec356754?auto=format&fit=crop&w=900&q=80',
];

$adminErrors = [];
$adminSuccess = null;

function save_hall_uploaded_file(array $upload, string $label, array &$errors): ?string
{
    $errorCode = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($errorCode !== UPLOAD_ERR_OK || empty($upload['tmp_name']) || !is_uploaded_file((string) $upload['tmp_name'])) {
        $errors[] = $label . ' could not be uploaded. Please try again.';
        return null;
    }

    if ((int) ($upload['size'] ?? 0) > 5 * 1024 * 1024) {
        $errors[] = $label . ' must be 5 MB or smaller.';
        return null;
    }

    $mimeType = mime_content_type((string) $upload['tmp_name']);
    $extensionsByMime = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($extensionsByMime[$mimeType])) {
        $errors[] = $label . ' must be a JPG, PNG, or WEBP image.';
        return null;
    }

    $uploadDir = __DIR__ . '/uploads/hall-images';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        $errors[] = 'Unable to prepare hall image upload folder.';
        return null;
    }

    $filename = date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $extensionsByMime[$mimeType];
    $targetPath = $uploadDir . '/' . $filename;
    if (!move_uploaded_file((string) $upload['tmp_name'], $targetPath)) {
        $errors[] = $label . ' could not be saved. Please try again.';
        return null;
    }

    return 'uploads/hall-images/' . $filename;
}

function save_hall_image_upload(string $fieldName, string $label, array &$errors): ?string
{
    if (empty($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        return null;
    }

    return save_hall_uploaded_file($_FILES[$fieldName], $label, $errors);
}

function save_hall_gallery_uploads(string $fieldName, array &$errors): array
{
    if (empty($_FILES[$fieldName]) || !is_array($_FILES[$fieldName]) || !is_array($_FILES[$fieldName]['name'] ?? null)) {
        return [];
    }

    $files = $_FILES[$fieldName];
    $selectedCount = 0;
    foreach ((array) $files['error'] as $errorCode) {
        if ((int) $errorCode !== UPLOAD_ERR_NO_FILE) {
            $selectedCount++;
        }
    }

    if ($selectedCount > 5) {
        $errors[] = 'Please choose up to 5 gallery images.';
        return [];
    }

    $uploadedPathsBySlot = [];
    $fileCount = count((array) $files['name']);
    for ($fileIndex = 0; $fileIndex < $fileCount; $fileIndex++) {
        $slotNumber = $fileIndex + 1;
        $uploadedPath = save_hall_uploaded_file([
            'name' => $files['name'][$fileIndex] ?? '',
            'type' => $files['type'][$fileIndex] ?? '',
            'tmp_name' => $files['tmp_name'][$fileIndex] ?? '',
            'error' => $files['error'][$fileIndex] ?? UPLOAD_ERR_NO_FILE,
            'size' => $files['size'][$fileIndex] ?? 0,
        ], 'Gallery image ' . $slotNumber, $errors);

        if ($uploadedPath !== null) {
            $uploadedPathsBySlot[$slotNumber] = $uploadedPath;
        }
    }

    return $uploadedPathsBySlot;
}

function is_valid_existing_hall_image(string $imagePath): bool
{
    return $imagePath === ''
        || filter_var($imagePath, FILTER_VALIDATE_URL) !== false
        || preg_match('#^uploads/hall-images/[A-Za-z0-9._-]+\.(?:jpg|jpeg|png|webp)$#i', $imagePath) === 1;
}

$columnExistsStmt = $pdo->query("SHOW COLUMNS FROM halls LIKE 'type_key'");
$hasTypeKeyColumn = (bool) $columnExistsStmt->fetch();
if (!$hasTypeKeyColumn) {
    $pdo->exec("ALTER TABLE halls ADD COLUMN type_key VARCHAR(60) NULL AFTER name");
}

$typeTagColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM halls LIKE 'type_tag'");
$hasTypeTagColumn = (bool) $typeTagColumnExistsStmt->fetch();
if (!$hasTypeTagColumn) {
    $pdo->exec("ALTER TABLE halls ADD COLUMN type_tag VARCHAR(120) NULL AFTER type_key");
}

$typeImageColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM halls LIKE 'type_image_url'");
$hasTypeImageColumn = (bool) $typeImageColumnExistsStmt->fetch();
if (!$hasTypeImageColumn) {
    $pdo->exec("ALTER TABLE halls ADD COLUMN type_image_url VARCHAR(1024) NULL AFTER type_tag");
}

$detailHeadlineColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM halls LIKE 'detail_headline'");
$hasDetailHeadlineColumn = (bool) $detailHeadlineColumnExistsStmt->fetch();
if (!$hasDetailHeadlineColumn) {
    $pdo->exec("ALTER TABLE halls ADD COLUMN detail_headline VARCHAR(255) NULL AFTER type_image_url");
}

$detailHeadingColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM halls LIKE 'detail_heading'");
$hasDetailHeadingColumn = (bool) $detailHeadingColumnExistsStmt->fetch();
if (!$hasDetailHeadingColumn) {
    $pdo->exec("ALTER TABLE halls ADD COLUMN detail_heading VARCHAR(255) NULL AFTER detail_headline");
}

$supportPointsColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM halls LIKE 'support_points'");
$hasSupportPointsColumn = (bool) $supportPointsColumnExistsStmt->fetch();
if (!$hasSupportPointsColumn) {
    $pdo->exec("ALTER TABLE halls ADD COLUMN support_points TEXT NULL AFTER description");
}

$gstRateColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM halls LIKE 'gst_rate'");
$hasGstRateColumn = (bool) $gstRateColumnExistsStmt->fetch();
if (!$hasGstRateColumn) {
    $pdo->exec("ALTER TABLE halls ADD COLUMN gst_rate DECIMAL(5,2) NOT NULL DEFAULT 5.00 AFTER price");
}

for ($imageIndex = 1; $imageIndex <= 5; $imageIndex++) {
    $imageColumnName = 'image_url_' . $imageIndex;
    $imageColumnExistsStmt = $pdo->query("SHOW COLUMNS FROM halls LIKE '" . $imageColumnName . "'");
    if (!(bool) $imageColumnExistsStmt->fetch()) {
        $pdo->exec("ALTER TABLE halls ADD COLUMN " . $imageColumnName . " VARCHAR(1024) NULL AFTER support_points");
    }
}

$editingHallId = filter_input(INPUT_GET, 'edit_id', FILTER_VALIDATE_INT);
$editingHall = null;
if ($editingHallId && $editingHallId > 0) {
    $editStmt = $pdo->prepare(
        'SELECT id, name, type_key, type_tag, type_image_url, detail_headline, detail_heading, location, capacity, price, gst_rate, description, support_points,
                image_url_1, image_url_2, image_url_3, image_url_4, image_url_5, status
         FROM halls
         WHERE id = :id
         LIMIT 1'
    );
    $editStmt->execute([':id' => (int) $editingHallId]);
    $editingHall = $editStmt->fetch() ?: null;
}

$formData = [
    'hall_action' => $editingHall ? 'update' : 'create',
    'hall_id' => $editingHall ? (int) $editingHall['id'] : 0,
    'name' => $editingHall ? (string) ($editingHall['name'] ?? '') : '',
    'type_key' => $editingHall ? (string) ($editingHall['type_key'] ?? '') : '',
    'type_tag' => $editingHall ? (string) ($editingHall['type_tag'] ?? '') : '',
    'type_image_url' => $editingHall ? (string) ($editingHall['type_image_url'] ?? '') : '',
    'detail_headline' => $editingHall ? (string) ($editingHall['detail_headline'] ?? '') : '',
    'detail_heading' => $editingHall ? (string) ($editingHall['detail_heading'] ?? '') : 'Entire venue at Royal Institute of Management',
    'location' => $editingHall ? (string) ($editingHall['location'] ?? '') : '',
    'capacity' => $editingHall ? (string) ((int) ($editingHall['capacity'] ?? 0)) : '',
    'price' => $editingHall ? (string) ((float) ($editingHall['price'] ?? 0)) : '',
    'gst_rate' => $editingHall ? (string) ((float) ($editingHall['gst_rate'] ?? 5)) : '5',
    'description' => $editingHall ? (string) ($editingHall['description'] ?? '') : '',
    'support_points' => $editingHall ? (string) ($editingHall['support_points'] ?? '') : '',
    'status' => $editingHall ? (string) ($editingHall['status'] ?? 'available') : 'available',
    'image_url_1' => $editingHall ? (string) ($editingHall['image_url_1'] ?? '') : '',
    'image_url_2' => $editingHall ? (string) ($editingHall['image_url_2'] ?? '') : '',
    'image_url_3' => $editingHall ? (string) ($editingHall['image_url_3'] ?? '') : '',
    'image_url_4' => $editingHall ? (string) ($editingHall['image_url_4'] ?? '') : '',
    'image_url_5' => $editingHall ? (string) ($editingHall['image_url_5'] ?? '') : '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    deny_director_write_request();

    $hallAction = trim((string) ($_POST['hall_action'] ?? 'create'));
    $hallIdForUpdate = filter_input(INPUT_POST, 'hall_id', FILTER_VALIDATE_INT);
    $name = trim((string) ($_POST['name'] ?? ''));
    $typeKey = trim((string) ($_POST['type_key'] ?? ''));
    $typeTag = trim((string) ($_POST['type_tag'] ?? ''));
    $typeImageUrl = trim((string) ($_POST['type_image_url'] ?? ''));
    $detailHeadline = trim((string) ($_POST['detail_headline'] ?? ''));
    $detailHeading = trim((string) ($_POST['detail_heading'] ?? ''));
    $location = trim((string) ($_POST['location'] ?? ''));
    $capacityRaw = (string) ($_POST['capacity'] ?? '');
    $priceRaw = (string) ($_POST['price'] ?? '');
    $gstRateRaw = (string) ($_POST['gst_rate'] ?? '5');
    $description = trim((string) ($_POST['description'] ?? ''));
    $supportPoints = trim((string) ($_POST['support_points'] ?? ''));
    $status = trim((string) ($_POST['status'] ?? 'available'));
    $galleryImageUrls = [];

    for ($imageIndex = 1; $imageIndex <= 5; $imageIndex++) {
        $galleryImageUrls[$imageIndex] = trim((string) ($_POST['image_url_' . $imageIndex] ?? ''));
    }

    $formData = [
        'hall_action' => $hallAction,
        'hall_id' => (int) ($hallIdForUpdate ?: 0),
        'name' => $name,
        'type_key' => $typeKey,
        'type_tag' => $typeTag,
        'type_image_url' => $typeImageUrl,
        'detail_headline' => $detailHeadline,
        'detail_heading' => $detailHeading,
        'location' => $location,
        'capacity' => $capacityRaw,
        'price' => $priceRaw,
        'gst_rate' => $gstRateRaw,
        'description' => $description,
        'support_points' => $supportPoints,
        'status' => $status,
        'image_url_1' => $galleryImageUrls[1],
        'image_url_2' => $galleryImageUrls[2],
        'image_url_3' => $galleryImageUrls[3],
        'image_url_4' => $galleryImageUrls[4],
        'image_url_5' => $galleryImageUrls[5],
    ];

    if ($hallAction === 'update' && $hallIdForUpdate && $hallIdForUpdate > 0) {
        $existingImagesStmt = $pdo->prepare(
            'SELECT type_image_url, image_url_1, image_url_2, image_url_3, image_url_4, image_url_5
             FROM halls
             WHERE id = :id
             LIMIT 1'
        );
        $existingImagesStmt->execute([':id' => (int) $hallIdForUpdate]);
        $existingImages = $existingImagesStmt->fetch() ?: [];

        if ($typeImageUrl === '' && !empty($existingImages['type_image_url'])) {
            $typeImageUrl = (string) $existingImages['type_image_url'];
            $formData['type_image_url'] = $typeImageUrl;
        }

        for ($imageIndex = 1; $imageIndex <= 5; $imageIndex++) {
            $imageKey = 'image_url_' . $imageIndex;
            if ($galleryImageUrls[$imageIndex] === '' && !empty($existingImages[$imageKey])) {
                $galleryImageUrls[$imageIndex] = (string) $existingImages[$imageKey];
                $formData[$imageKey] = $galleryImageUrls[$imageIndex];
            }
        }
    }

    if ($name === '') {
        $adminErrors[] = 'Hall name is required.';
    }

    if (!isset($hallTypes[$typeKey])) {
        $adminErrors[] = 'Please choose a valid hall type.';
    }

    if ($location === '') {
        $adminErrors[] = 'Location is required.';
    }

    $capacity = filter_var($capacityRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($capacity === false) {
        $adminErrors[] = 'Capacity must be a positive whole number.';
    }

    $price = filter_var($priceRaw, FILTER_VALIDATE_FLOAT);
    if ($price === false || $price < 0) {
        $adminErrors[] = 'Price must be a valid number (0 or higher).';
    }

    $gstRate = filter_var($gstRateRaw, FILTER_VALIDATE_FLOAT);
    if ($gstRate === false || $gstRate < 0 || $gstRate > 100) {
        $adminErrors[] = 'GST must be a valid percentage from 0 to 100.';
    }

    if (!in_array($status, ['available', 'unavailable', 'under renovation', 'maintenance', 'closed'], true)) {
        $adminErrors[] = 'Invalid hall status.';
    }

    if (!is_valid_existing_hall_image($typeImageUrl)) {
        $adminErrors[] = 'Saved card image path is invalid.';
    }

    for ($imageIndex = 1; $imageIndex <= 5; $imageIndex++) {
        if (!is_valid_existing_hall_image($galleryImageUrls[$imageIndex])) {
            $adminErrors[] = 'Saved gallery image ' . $imageIndex . ' path is invalid.';
        }
    }

    if (empty($adminErrors)) {
        $uploadedTypeImage = save_hall_image_upload('type_image_file', 'Card image', $adminErrors);
        if ($uploadedTypeImage !== null) {
            $typeImageUrl = $uploadedTypeImage;
            $formData['type_image_url'] = $uploadedTypeImage;
        }

        $uploadedGalleryImages = save_hall_gallery_uploads('gallery_image_files', $adminErrors);
        if (!empty($uploadedGalleryImages)) {
            for ($imageIndex = 1; $imageIndex <= 5; $imageIndex++) {
                if (isset($uploadedGalleryImages[$imageIndex])) {
                    $galleryImageUrls[$imageIndex] = $uploadedGalleryImages[$imageIndex];
                    $formData['image_url_' . $imageIndex] = $galleryImageUrls[$imageIndex];
                }
            }
        }
    }

    if (empty($adminErrors)) {
        $normalizedTag = $typeTag !== '' ? $typeTag : ($hallTypeTags[$typeKey] ?? 'Custom Venue');
        $normalizedHeading = $detailHeading !== '' ? $detailHeading : 'Entire venue at Royal Institute of Management';
        $normalizedImageUrl = $typeImageUrl !== ''
            ? $typeImageUrl
            : ($galleryImageUrls[1] !== '' ? $galleryImageUrls[1] : ($hallTypeImages[$typeKey] ?? $hallTypeImages['others']));

        if ($hallAction === 'update') {
            if (!$hallIdForUpdate || $hallIdForUpdate <= 0) {
                $adminErrors[] = 'Invalid hall selected for update.';
            } else {
                $updateStmt = $pdo->prepare(
                    'UPDATE halls
                     SET name = :name,
                         type_key = :type_key,
                         type_tag = :type_tag,
                         type_image_url = :type_image_url,
                         detail_headline = :detail_headline,
                         detail_heading = :detail_heading,
                         location = :location,
                         capacity = :capacity,
                         price = :price,
                         gst_rate = :gst_rate,
                         description = :description,
                         support_points = :support_points,
                         image_url_1 = :image_url_1,
                         image_url_2 = :image_url_2,
                         image_url_3 = :image_url_3,
                         image_url_4 = :image_url_4,
                         image_url_5 = :image_url_5,
                         status = :status
                     WHERE id = :id'
                );

                $updateStmt->execute([
                    ':name' => $name,
                    ':type_key' => $typeKey,
                    ':type_tag' => $normalizedTag,
                    ':type_image_url' => $normalizedImageUrl,
                    ':detail_headline' => $detailHeadline !== '' ? $detailHeadline : null,
                    ':detail_heading' => $normalizedHeading,
                    ':location' => $location,
                    ':capacity' => (int) $capacity,
                    ':price' => round((float) $price, 2),
                    ':gst_rate' => round((float) $gstRate, 2),
                    ':description' => $description,
                    ':support_points' => $supportPoints !== '' ? $supportPoints : null,
                    ':image_url_1' => $galleryImageUrls[1] !== '' ? $galleryImageUrls[1] : null,
                    ':image_url_2' => $galleryImageUrls[2] !== '' ? $galleryImageUrls[2] : null,
                    ':image_url_3' => $galleryImageUrls[3] !== '' ? $galleryImageUrls[3] : null,
                    ':image_url_4' => $galleryImageUrls[4] !== '' ? $galleryImageUrls[4] : null,
                    ':image_url_5' => $galleryImageUrls[5] !== '' ? $galleryImageUrls[5] : null,
                    ':status' => $status,
                    ':id' => (int) $hallIdForUpdate,
                ]);

                $adminSuccess = 'Hall updated successfully.';
                $editingHall = null;
                $formData = [
                    'hall_action' => 'create',
                    'hall_id' => 0,
                    'name' => '',
                    'type_key' => '',
                    'type_tag' => '',
                    'type_image_url' => '',
                    'detail_headline' => '',
                    'detail_heading' => 'Entire venue at Royal Institute of Management',
                    'location' => '',
                    'capacity' => '',
                    'price' => '',
                    'gst_rate' => '5',
                    'description' => '',
                    'support_points' => '',
                    'status' => 'available',
                    'image_url_1' => '',
                    'image_url_2' => '',
                    'image_url_3' => '',
                    'image_url_4' => '',
                    'image_url_5' => '',
                ];
            }
        } else {
            $insertStmt = $pdo->prepare(
                'INSERT INTO halls (
                    name, type_key, type_tag, type_image_url, detail_headline, detail_heading, location, capacity, price, gst_rate, description, support_points,
                    image_url_1, image_url_2, image_url_3, image_url_4, image_url_5, status
                 )
                 VALUES (
                    :name, :type_key, :type_tag, :type_image_url, :detail_headline, :detail_heading, :location, :capacity, :price, :gst_rate, :description, :support_points,
                    :image_url_1, :image_url_2, :image_url_3, :image_url_4, :image_url_5, :status
                 )'
            );

            $insertStmt->execute([
                ':name' => $name,
                ':type_key' => $typeKey,
                ':type_tag' => $normalizedTag,
                ':type_image_url' => $normalizedImageUrl,
                ':detail_headline' => $detailHeadline !== '' ? $detailHeadline : null,
                ':detail_heading' => $normalizedHeading,
                ':location' => $location,
                ':capacity' => (int) $capacity,
                ':price' => round((float) $price, 2),
                ':gst_rate' => round((float) $gstRate, 2),
                ':description' => $description,
                ':support_points' => $supportPoints !== '' ? $supportPoints : null,
                ':image_url_1' => $galleryImageUrls[1] !== '' ? $galleryImageUrls[1] : null,
                ':image_url_2' => $galleryImageUrls[2] !== '' ? $galleryImageUrls[2] : null,
                ':image_url_3' => $galleryImageUrls[3] !== '' ? $galleryImageUrls[3] : null,
                ':image_url_4' => $galleryImageUrls[4] !== '' ? $galleryImageUrls[4] : null,
                ':image_url_5' => $galleryImageUrls[5] !== '' ? $galleryImageUrls[5] : null,
                ':status' => $status,
            ]);

            $adminSuccess = 'Hall added successfully.';
            $formData = [
                'hall_action' => 'create',
                'hall_id' => 0,
                'name' => '',
                'type_key' => '',
                'type_tag' => '',
                'type_image_url' => '',
                'detail_headline' => '',
                'detail_heading' => 'Entire venue at Royal Institute of Management',
                'location' => '',
                'capacity' => '',
                'price' => '',
                'gst_rate' => '5',
                'description' => '',
                'support_points' => '',
                'status' => 'available',
                'image_url_1' => '',
                'image_url_2' => '',
                'image_url_3' => '',
                'image_url_4' => '',
                'image_url_5' => '',
            ];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && trim((string) ($_POST['hall_action'] ?? '')) === 'delete_hall') {
    $deleteHallId = filter_input(INPUT_POST, 'hall_id_delete', FILTER_VALIDATE_INT);
    if (!$deleteHallId || $deleteHallId <= 0) {
        $adminErrors[] = 'Invalid hall selected for deletion.';
    } else {
        $activeBookingsStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM bookings WHERE hall_id = :hall_id AND status NOT IN ('cancelled', 'canceled', 'booking_cancelled', 'refund_processing', 'rejected')"
        );
        $activeBookingsStmt->execute([':hall_id' => $deleteHallId]);
        $activeCount = (int) $activeBookingsStmt->fetchColumn();

        if ($activeCount > 0) {
            $adminErrors[] = "Cannot delete this hall — it has {$activeCount} active booking(s). Cancel or reject them first.";
        } else {
            $deleteStmt = $pdo->prepare('DELETE FROM halls WHERE id = :id');
            $deleteStmt->execute([':id' => $deleteHallId]);
            $adminSuccess = 'Hall deleted successfully.';
        }
    }
}

$hallsStmt = $pdo->query('SELECT id, name, type_key, type_tag, type_image_url, detail_headline, detail_heading, location, capacity, price, gst_rate, description, support_points, image_url_1, image_url_2, image_url_3, image_url_4, image_url_5, status FROM halls ORDER BY created_at DESC, id DESC');
$adminHalls = $hallsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Halls | RIM Event Booking</title>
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
    <link rel="stylesheet" href="admin-ui.css">
    <style>
        :root {
            --rim-green: #58b947;
            --rim-green-dark: #3f9633;
        }

        body {
            margin: 0;
            font-family: "Times New Roman", Times, serif;
            font-weight: normal;
            background: #f3f4f6;
            color: #111827;
        }

        .rim-navbar {
            background: rgba(0, 0, 0, 0.55);
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
            backdrop-filter: blur(3px);
        }

        .rim-logo-mark {
            width: 44px;
            height: 28px;
            display: inline-block;
            background-image: url('images/logo.png');
            background-size: contain;
            background-position: center;
            background-repeat: no-repeat;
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

        .page-wrap {
            padding: 9rem 0 2.5rem;
        }

        .admin-card {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            padding: 1rem;
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.06);
        }

        .admin-title {
            font-size: 1.15rem;
            margin-bottom: 0.85rem;
        }

        .gallery-upload-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.75rem;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            background: #f9fafb;
            padding: 0.8rem;
        }

        .gallery-upload-slot {
            padding: 0;
        }

        .gallery-upload-slot .form-label {
            font-size: 0.86rem;
            margin-bottom: 0.4rem;
            color: #374151;
        }

        .current-image-name {
            display: block;
            margin-bottom: 0.45rem;
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            background: #ffffff;
            padding: 0.35rem 0.45rem;
            font-size: 0.75rem;
            color: #6b7280;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        @media (max-width: 575px) {
            .gallery-upload-grid {
                grid-template-columns: 1fr;
            }
        }

        .status-msg {
            border-radius: 10px;
            padding: 0.85rem 1rem;
            margin-bottom: 1rem;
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

        .hall-type-card {
            border-radius: 18px;
            overflow: hidden;
            background: #fff;
            border: 1px solid #e5e7eb;
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.08);
            display: flex;
            flex-direction: column;
            height: 100%;
        }

        .hall-type-image {
            width: 100%;
            height: 170px;
            object-fit: cover;
            display: block;
        }

        .hall-type-body {
            padding: 0.85rem 0.95rem;
        }

        .hall-type-tag {
            display: inline-block;
            background: #eef2f7;
            color: #1f2937;
            border-radius: 999px;
            padding: 0.26rem 0.7rem;
            font-size: 0.72rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .hall-type-name {
            font-size: 1.02rem;
            margin-bottom: 0.2rem;
        }

        .hall-type-meta {
            font-size: 0.88rem;
            color: #374151;
            margin-bottom: 0.2rem;
        }

        .hall-type-rate {
            font-size: 0.88rem;
            color: #4b5563;
            margin-bottom: 0;
        }

        .hall-type-actions {
            border-top: 1px solid #edf0f3;
            padding: 0.85rem 0.95rem 1rem;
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

        .hall-type-buttons {
            display: flex;
            gap: 0.65rem;
            flex-wrap: wrap;
        }

        .detail-direct-btn {
            display: inline-block;
            background: #ffffff;
            color: #1f2937;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            padding: 0.45rem 0.8rem;
            font-size: 0.86rem;
            text-decoration: none;
        }

        .book-direct-btn {
            display: inline-block;
            background: var(--rim-green);
            color: #fff;
            border-radius: 6px;
            padding: 0.45rem 0.8rem;
            font-size: 0.86rem;
        }

        .edit-direct-btn {
            display: inline-block;
            background: #fff7ed;
            color: #9a3412;
            border: 1px solid #fdba74;
            border-radius: 6px;
            padding: 0.45rem 0.8rem;
            font-size: 0.86rem;
            text-decoration: none;
        }

        .book-direct-btn.disabled {
            background: #9ca3af;
            color: #fff;
            cursor: not-allowed;
            pointer-events: none;
        }

        .hall-table {
            font-size: 0.9rem;
        }

        .hall-table th {
            white-space: nowrap;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
    </style>
    <link rel="stylesheet" href="navbar.css">
</head>
<body>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
                <span class="rim-logo-mark"></span>
                <span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span>
            </a>

            <button
                class="navbar-toggler"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#mainNavbar"
                aria-controls="mainNavbar"
                aria-expanded="false"
                aria-label="Toggle navigation"
            >
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mainNavbar">
                <?php $activePage = 'add-halls'; require __DIR__ . '/admin-navbar-links.php'; ?>
            </div>
        </div>
    </nav>

    <main class="page-wrap">
        <div class="container">
            <div class="row g-4">
                <div class="col-lg-5">
                    <section class="admin-card">
                        <h2 class="admin-title mb-3"><?php echo $formData['hall_action'] === 'update' ? 'Edit Hall' : 'Add New Hall'; ?></h2>

                        <?php if ($adminSuccess !== null): ?>
                            <div class="status-msg status-ok"><?php echo htmlspecialchars($adminSuccess, ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php endif; ?>

                        <?php if (!empty($adminErrors)): ?>
                            <div class="status-msg status-error">
                                <?php foreach ($adminErrors as $error): ?>
                                    <div><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="admin-halls.php<?php echo $formData['hall_action'] === 'update' && $formData['hall_id'] > 0 ? '?edit_id=' . (int) $formData['hall_id'] : ''; ?>" class="row g-3" enctype="multipart/form-data">
                            <input type="hidden" name="hall_action" value="<?php echo htmlspecialchars((string) $formData['hall_action'], ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="hall_id" value="<?php echo (int) $formData['hall_id']; ?>">
                            <div class="col-12">
                                <label class="form-label" for="name">Hall Name</label>
                                <input class="form-control" id="name" name="name" value="<?php echo htmlspecialchars((string) $formData['name'], ENT_QUOTES, 'UTF-8'); ?>" required>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label" for="type_key">Hall Type</label>
                                <select class="form-select" id="type_key" name="type_key" required>
                                    <option value="">Choose type</option>
                                    <?php foreach ($hallTypes as $typeKey => $typeLabel): ?>
                                        <option value="<?php echo htmlspecialchars($typeKey, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $formData['type_key'] === $typeKey ? 'selected' : ''; ?>><?php echo htmlspecialchars($typeLabel, ENT_QUOTES, 'UTF-8'); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label" for="status">Availability</label>
                                <select class="form-select" id="status" name="status" required>
                                    <option value="available" <?php echo $formData['status'] === 'available' ? 'selected' : ''; ?>>Available</option>
                                    <option value="unavailable" <?php echo $formData['status'] === 'unavailable' ? 'selected' : ''; ?>>Unavailable</option>
                                    <option value="under renovation" <?php echo $formData['status'] === 'under renovation' ? 'selected' : ''; ?>>Under Renovation</option>
                                    <option value="maintenance" <?php echo $formData['status'] === 'maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                                    <option value="closed" <?php echo $formData['status'] === 'closed' ? 'selected' : ''; ?>>Closed</option>
                                </select>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label" for="type_tag">Card Tag Line</label>
                                <input class="form-control" id="type_tag" name="type_tag" value="<?php echo htmlspecialchars((string) $formData['type_tag'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. Flagship Venue">
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label" for="type_image_file">Card Image Upload</label>
                                <input type="hidden" name="type_image_url" value="<?php echo htmlspecialchars((string) $formData['type_image_url'], ENT_QUOTES, 'UTF-8'); ?>">
                                <?php if ((string) $formData['type_image_url'] !== ''): ?>
                                    <span class="current-image-name" title="<?php echo htmlspecialchars((string) $formData['type_image_url'], ENT_QUOTES, 'UTF-8'); ?>">
                                        Selected: <?php echo htmlspecialchars(basename((string) $formData['type_image_url']), ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                <?php endif; ?>
                                <input class="form-control" type="file" id="type_image_file" name="type_image_file" accept="image/jpeg,image/png,image/webp">
                                <?php if ((string) $formData['type_image_url'] !== ''): ?>
                                    <div class="form-text">Current image will stay unless you choose a new file.</div>
                                <?php endif; ?>
                            </div>

                            <div class="col-12">
                                <label class="form-label" for="detail_headline">Top Subtitle</label>
                                <input class="form-control" id="detail_headline" name="detail_headline" value="<?php echo htmlspecialchars((string) $formData['detail_headline'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Short text below the hall name on the detail page">
                            </div>

                            <div class="col-12">
                                <label class="form-label" for="detail_heading">Main Detail Heading</label>
                                <input class="form-control" id="detail_heading" name="detail_heading" value="<?php echo htmlspecialchars((string) $formData['detail_heading'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Entire venue at Royal Institute of Management">
                            </div>

                            <div class="col-12">
                                <label class="form-label" for="location">Location</label>
                                <input class="form-control" id="location" name="location" value="<?php echo htmlspecialchars((string) $formData['location'], ENT_QUOTES, 'UTF-8'); ?>" required>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label" for="capacity">Capacity</label>
                                <input class="form-control" type="number" min="1" id="capacity" name="capacity" value="<?php echo htmlspecialchars((string) $formData['capacity'], ENT_QUOTES, 'UTF-8'); ?>" required>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label" for="price">Price (Nu)</label>
                                <input class="form-control" type="number" min="0" step="0.01" id="price" name="price" value="<?php echo htmlspecialchars((string) $formData['price'], ENT_QUOTES, 'UTF-8'); ?>" required>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label" for="gst_rate">GST (%)</label>
                                <input class="form-control" type="number" min="0" max="100" step="0.01" id="gst_rate" name="gst_rate" value="<?php echo htmlspecialchars((string) $formData['gst_rate'], ENT_QUOTES, 'UTF-8'); ?>" required>
                            </div>

                            <div class="col-12">
                                <label class="form-label" for="description">Description (Optional)</label>
                                <textarea class="form-control" id="description" name="description" rows="3"><?php echo htmlspecialchars((string) $formData['description'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>

                            <div class="col-12">
                                <label class="form-label" for="support_points">Key Features / Facilities</label>
                                <textarea class="form-control" id="support_points" name="support_points" rows="4" placeholder="One support point per line"><?php echo htmlspecialchars((string) $formData['support_points'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Detail Page Gallery Images (Optional)</label>
                            </div>

                            <?php for ($imageIndex = 1; $imageIndex <= 5; $imageIndex++): ?>
                                <input type="hidden" name="image_url_<?php echo $imageIndex; ?>" value="<?php echo htmlspecialchars((string) $formData['image_url_' . $imageIndex], ENT_QUOTES, 'UTF-8'); ?>">
                            <?php endfor; ?>

                            <div class="col-12">
                                <div class="gallery-upload-grid">
                                    <?php for ($imageIndex = 1; $imageIndex <= 5; $imageIndex++): ?>
                                        <div class="gallery-upload-slot">
                                            <label class="form-label" for="gallery_image_file_<?php echo $imageIndex; ?>">Gallery Image <?php echo $imageIndex; ?></label>
                                            <?php if ((string) $formData['image_url_' . $imageIndex] !== ''): ?>
                                                <span class="current-image-name" title="<?php echo htmlspecialchars((string) $formData['image_url_' . $imageIndex], ENT_QUOTES, 'UTF-8'); ?>">
                                                    Selected: <?php echo htmlspecialchars(basename((string) $formData['image_url_' . $imageIndex]), ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            <?php endif; ?>
                                            <input class="form-control" type="file" id="gallery_image_file_<?php echo $imageIndex; ?>" name="gallery_image_files[]" accept="image/jpeg,image/png,image/webp" aria-label="Gallery image <?php echo $imageIndex; ?> upload">
                                        </div>
                                    <?php endfor; ?>
                                </div>
                                <?php if ((string) $formData['image_url_1'] !== '' || (string) $formData['image_url_2'] !== '' || (string) $formData['image_url_3'] !== '' || (string) $formData['image_url_4'] !== '' || (string) $formData['image_url_5'] !== ''): ?>
                                    <div class="form-text">Current gallery images will stay unless you choose new files.</div>
                                <?php endif; ?>
                            </div>

                            <div class="col-12 d-grid">
                                <button class="btn btn-success" type="submit"><?php echo $formData['hall_action'] === 'update' ? 'Update Hall' : 'Add Hall'; ?></button>
                            </div>

                            <?php if ($formData['hall_action'] === 'update'): ?>
                            <div class="col-12 d-grid">
                                <a class="btn btn-outline-secondary" href="admin-halls.php">Cancel Edit</a>
                            </div>
                            <?php endif; ?>
                        </form>
                    </section>
                </div>

                <div class="col-lg-7">
                    <section class="admin-card mb-4">
                        <h2 class="admin-title mb-3">Hall Cards Preview</h2>
                        <div class="row g-3">
                            <?php foreach ($adminHalls as $hall): ?>
                                <?php
                                    $typeKey = (string) ($hall['type_key'] ?: 'others');
                                    $typeLabel = $hallTypes[$typeKey] ?? 'Others';
                                    $typeTag = trim((string) ($hall['type_tag'] ?? ''));
                                    if ($typeTag === '') {
                                        $typeTag = $hallTypeTags[$typeKey] ?? 'Custom Venue';
                                    }
                                    $typeImageRaw = trim((string) ($hall['type_image_url'] ?? ''));
                                    $typeImage = $typeImageRaw !== ''
                                        ? $typeImageRaw
                                        : ($hallTypeImages[$typeKey] ?? $hallTypeImages['others']);
                                    $hallStatus = strtolower((string) ($hall['status'] ?? 'unavailable'));
                                ?>
                                <div class="col-12 col-md-6">
                                    <article class="hall-type-card">
                                        <img class="hall-type-image" src="<?php echo htmlspecialchars($typeImage, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($typeLabel, ENT_QUOTES, 'UTF-8'); ?>">
                                        <div class="hall-type-body">
                                            <span class="hall-type-tag"><?php echo htmlspecialchars($typeTag, ENT_QUOTES, 'UTF-8'); ?></span>
                                            <h4 class="hall-type-name"><?php echo htmlspecialchars((string) $hall['name'], ENT_QUOTES, 'UTF-8'); ?></h4>
                                            <p class="hall-type-meta">Capacity: <?php echo (int) $hall['capacity']; ?> people</p>
                                            <p class="hall-type-rate">Nu <?php echo number_format((float) $hall['price'], 2); ?> per day</p>
                                            <p class="hall-type-meta">GST: <?php echo number_format((float) ($hall['gst_rate'] ?? 5), 2); ?>%</p>
                                        </div>
                                        <div class="hall-type-actions">
                                            <span class="hall-type-status <?php echo $hallStatus === 'available' ? 'available' : 'unavailable'; ?>">
                                                <?php echo htmlspecialchars(ucwords(str_replace(['_', '-'], ' ', $hallStatus)), ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                            <div class="hall-type-buttons">
                                                <!-- View Details removed from admin hall listing -->
                                                <?php if ($hallStatus === 'available'): ?>
                                                    <a class="book-direct-btn" href="<?php echo is_logged_in() ? 'book.php?hall_id=' . (int) $hall['id'] : 'login.php?next=' . urlencode('book.php?hall_id=' . (int) $hall['id']); ?>">Book Now</a>
                                                <?php else: ?>
                                                    <span class="book-direct-btn disabled">Book Now</span>
                                                <?php endif; ?>
                                                <a class="edit-direct-btn" href="admin-halls.php?edit_id=<?php echo (int) $hall['id']; ?>">Edit</a>
                                            </div>
                                        </div>
                                    </article>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <section class="admin-card">
                        <h2 class="admin-title mb-3">All Halls</h2>
                        <div class="table-responsive hall-table">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Name</th>
                                        <th>Type</th>
                                        <th>Location</th>
                                        <th>Capacity</th>
                                        <th>Price</th>
                                        <th>GST</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($adminHalls)): ?>
                                        <tr>
                                            <td colspan="9" class="text-center text-muted py-3">No halls added yet.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($adminHalls as $index => $hall): ?>
                                            <?php $typeKey = (string) ($hall['type_key'] ?: 'others'); ?>
                                            <tr>
                                                <td><?php echo $index + 1; ?></td>
                                                <td><?php echo htmlspecialchars((string) $hall['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td><?php echo htmlspecialchars($hallTypes[$typeKey] ?? 'Others', ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td><?php echo htmlspecialchars((string) $hall['location'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td><?php echo (int) $hall['capacity']; ?></td>
                                                <td>Nu <?php echo number_format((float) $hall['price'], 2); ?></td>
                                                <td><?php echo number_format((float) ($hall['gst_rate'] ?? 5), 2); ?>%</td>
                                                <td>
                                                    <span class="hall-type-status <?php echo strtolower((string) $hall['status']) === 'available' ? 'available' : 'unavailable'; ?>">
                                                        <?php echo strtolower((string) $hall['status']) === 'available' ? 'Available' : 'Not Available'; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <form method="post" action="admin-halls.php" class="d-inline delete-hall-form">
                                                        <input type="hidden" name="hall_action" value="delete_hall">
                                                        <input type="hidden" name="hall_id_delete" value="<?php echo (int) $hall['id']; ?>">
                                                        <button type="button" class="btn btn-sm btn-outline-danger delete-hall-btn" data-bs-toggle="modal" data-bs-target="#deleteHallModal" data-hall-name="<?php echo htmlspecialchars((string) $hall['name'], ENT_QUOTES, 'UTF-8'); ?>">Delete</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </main>

    <div class="modal fade" id="deleteHallModal" tabindex="-1" aria-labelledby="deleteHallModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-danger">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="deleteHallModalLabel">Delete Hall</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">Are you sure you want to delete <strong id="deleteHallName">this hall</strong>?</p>
                    <p class="text-danger mb-0">This action cannot be undone.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" id="confirmDeleteHallBtn" class="btn btn-danger">Yes, delete hall</button>
                </div>
            </div>
        </div>
    </div>

    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
        crossorigin="anonymous"
    ></script>
    <script>
        (function () {
            var currentDeleteForm = null;
            var deleteHallNameEl = document.getElementById('deleteHallName');
            var confirmBtn = document.getElementById('confirmDeleteHallBtn');

            document.querySelectorAll('.delete-hall-btn').forEach(function (button) {
                button.addEventListener('click', function () {
                    currentDeleteForm = button.closest('form');
                    var hallName = button.getAttribute('data-hall-name') || 'this hall';
                    deleteHallNameEl.textContent = hallName;
                });
            });

            if (confirmBtn) {
                confirmBtn.addEventListener('click', function () {
                    if (currentDeleteForm) {
                        currentDeleteForm.submit();
                    }
                });
            }
        })();
    </script>
</body>
</html>

