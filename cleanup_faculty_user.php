<?php
// Script to remove Faculty Sherab Choden account and all associated bookings
require 'plain-php/db.php';

echo "=== Cleanup Faculty 'Sherab Choden' Account ===\n\n";

// Find Sherab Choden with faculty role
$stmt = $pdo->prepare('SELECT id, name, role FROM users WHERE LOWER(name) LIKE LOWER(?) AND role = "faculty" LIMIT 1');
$stmt->execute(['%Sherab Choden%']);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    echo "User 'Sherab Choden' with faculty role not found.\n";
    exit(1);
}

$userId = (int)$user['id'];
echo "Found user: ID={$userId}, Name={$user['name']}, Role={$user['role']}\n\n";

// Count bookings
$countStmt = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE user_id = ?');
$countStmt->execute([$userId]);
$bookingCount = (int)$countStmt->fetchColumn();

echo "User has {$bookingCount} booking(s).\n\n";

if ($bookingCount > 0) {
    echo "Bookings to be deleted:\n";
    $listStmt = $pdo->prepare('SELECT id, event_name, event_date, status FROM bookings WHERE user_id = ? ORDER BY created_at DESC');
    $listStmt->execute([$userId]);
    while ($booking = $listStmt->fetch(PDO::FETCH_ASSOC)) {
        echo "  - Booking #{$booking['id']}: {$booking['event_name']} on {$booking['event_date']} ({$booking['status']})\n";
    }
    echo "\n";
}

// Confirm deletion
echo "This will DELETE:\n";
echo "  1. User account (ID: {$userId})\n";
echo "  2. All {$bookingCount} booking(s) associated with this user\n";
echo "  3. All related payment records\n";
echo "  4. All related reports\n\n";

echo "Type YES to confirm deletion: ";
$input = trim(fgets(STDIN));

if ($input !== 'YES') {
    echo "Deletion cancelled.\n";
    exit(0);
}

echo "\nProceeding with deletion...\n\n";

try {
    $pdo->beginTransaction();

    // Get all booking IDs for this user
    $bookingStmt = $pdo->prepare('SELECT id FROM bookings WHERE user_id = ?');
    $bookingStmt->execute([$userId]);
    $bookingIds = $bookingStmt->fetchAll(PDO::FETCH_COLUMN);

    // Delete payments related to these bookings
    if (!empty($bookingIds)) {
        $placeholders = implode(',', array_fill(0, count($bookingIds), '?'));
        $pdo->prepare("DELETE FROM payments WHERE booking_id IN ({$placeholders})")->execute($bookingIds);
        echo "✓ Deleted payments for {$bookingCount} booking(s)\n";

        // Delete reports for these bookings
        $pdo->prepare("DELETE FROM reports WHERE booking_id IN ({$placeholders})")->execute($bookingIds);
        echo "✓ Deleted reports for {$bookingCount} booking(s)\n";

        // Delete bookings
        $pdo->prepare("DELETE FROM bookings WHERE user_id = ?")->execute([$userId]);
        echo "✓ Deleted {$bookingCount} booking(s)\n";
    }

    // Delete user account
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
    echo "✓ Deleted user account (ID: {$userId})\n";

    $pdo->commit();
    echo "\n✅ Cleanup completed successfully!\n";

} catch (Exception $e) {
    $pdo->rollBack();
    echo "\n❌ Error during cleanup: {$e->getMessage()}\n";
    exit(1);
}
?>
