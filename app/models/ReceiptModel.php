<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class ReceiptModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function findByBooking(int $bookingId): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM receipts WHERE booking_id = :booking_id ORDER BY id DESC LIMIT 1');
        $statement->execute([':booking_id' => $bookingId]);
        $receipt = $statement->fetch();

        return $receipt ?: null;
    }

    public function create(int $bookingId, int $paymentId, float $amount): int
    {
        $receiptNumber = 'RCPT-' . date('YmdHis') . '-' . $bookingId;

        $statement = $this->db->prepare(
            'INSERT INTO receipts (booking_id, payment_id, receipt_number, amount) VALUES (:booking_id, :payment_id, :receipt_number, :amount)'
        );

        $statement->execute([
            ':booking_id' => $bookingId,
            ':payment_id' => $paymentId,
            ':receipt_number' => $receiptNumber,
            ':amount' => $amount,
        ]);

        return (int) $this->db->lastInsertId();
    }
}
