<?php
require 'plain-php/db.php';

$stmt = $pdo->query('SELECT COUNT(*) as total FROM payment_transactions');
$count = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
echo "Total transactions: $count\n";

if ($count > 0) {
    $stmt = $pdo->query('SELECT MIN(created_at) as earliest, MAX(created_at) as latest FROM payment_transactions');
    $dates = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "Date range: " . $dates['earliest'] . " to " . $dates['latest'] . "\n";
    
    echo "\nSample transactions:\n";
    $stmt = $pdo->query('SELECT id, booking_id, action_type, created_at FROM payment_transactions LIMIT 5');
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "  ID: " . $row['id'] . " - Booking: " . $row['booking_id'] . " - Action: " . $row['action_type'] . " - Date: " . $row['created_at'] . "\n";
    }
} else {
    echo "\nNo transactions found in database.\n";
}
?>
