<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class PaymentModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function create(array $payload): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO payments (booking_id, amount, payment_method, transaction_ref, verified_by, verification_status)
             VALUES (:booking_id, :amount, :payment_method, :transaction_ref, NULL, :verification_status)'
        );

        $statement->execute([
            ':booking_id' => (int) $payload['booking_id'],
            ':amount' => (float) $payload['amount'],
            ':payment_method' => $payload['payment_method'],
            ':transaction_ref' => $payload['transaction_ref'],
            ':verification_status' => 'pending_verification',
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function findByBooking(int $bookingId): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM payments WHERE booking_id = :booking_id ORDER BY id DESC LIMIT 1');
        $statement->execute([':booking_id' => $bookingId]);
        $payment = $statement->fetch();

        return $payment ?: null;
    }

    public function verify(int $paymentId, int $accountantId): bool
    {
        $statement = $this->db->prepare(
            'UPDATE payments SET verified_by = :verified_by, verified_at = NOW(), verification_status = :verification_status WHERE id = :id'
        );

        return $statement->execute([
            ':id' => $paymentId,
            ':verified_by' => $accountantId,
            ':verification_status' => 'verified',
        ]);
    }

    public function transactions(?string $fromDate, ?string $toDate): array
    {
        $where = 'WHERE p.verification_status = :status';
        $params = [':status' => 'verified'];

        if ($fromDate !== null) {
            $where .= ' AND DATE(p.created_at) >= :from_date';
            $params[':from_date'] = $fromDate;
        }

        if ($toDate !== null) {
            $where .= ' AND DATE(p.created_at) <= :to_date';
            $params[':to_date'] = $toDate;
        }

        $statement = $this->db->prepare(
            "SELECT p.id, p.booking_id, p.amount, p.payment_method, p.transaction_ref, p.created_at,
                    b.event_name, b.event_date, u.name AS requester_name
             FROM payments p
             INNER JOIN bookings b ON b.id = p.booking_id
             INNER JOIN users u ON u.id = b.requested_by
             $where
             ORDER BY p.created_at DESC"
        );

        $statement->execute($params);
        return $statement->fetchAll();
    }
}
