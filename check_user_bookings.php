<?php
// Check user bookings data integrity
require 'plain-php/db.php';

echo "=== Checking Faculty Users and Bookings ===\n\n";

// Get all faculty users and their booking counts
$stmt = $pdo->query('SELECT u.id, u.name, u.role, COUNT(b.id) as booking_count 
    FROM users u 
    LEFT JOIN bookings b ON b.user_id = u.id 
    WHERE u.role = "faculty" 
    GROUP BY u.id, u.name, u.role 
    ORDER BY u.created_at DESC');

$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($results as $row) {
    echo "ID: {$row['id']} | Name: {$row['name']} | Role: {$row['role']} | Bookings: {$row['booking_count']}\n";
    
    // Show booking details for this user
    if ($row['booking_count'] > 0) {
        $bookingStmt = $pdo->prepare('SELECT id, event_name, event_date, status, created_at FROM bookings WHERE user_id = ? ORDER BY created_at DESC');
        $bookingStmt->execute([$row['id']]);
        while ($booking = $bookingStmt->fetch(PDO::FETCH_ASSOC)) {
            echo "  - Booking #{$booking['id']}: {$booking['event_name']} on {$booking['event_date']} ({$booking['status']}) created {$booking['created_at']}\n";
        }
    }
    echo "\n";
}
?>
