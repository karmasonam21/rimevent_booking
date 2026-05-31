<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class BookingModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function create(array $payload): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO bookings (hall_id, requested_by, event_name, event_date, attendee_count, purpose, status, approval_stage, payment_status)
             VALUES (:hall_id, :requested_by, :event_name, :event_date, :attendee_count, :purpose, :status, :approval_stage, :payment_status)'
        );

        $statement->execute([
            ':hall_id' => (int) $payload['hall_id'],
            ':requested_by' => (int) $payload['requested_by'],
            ':event_name' => $payload['event_name'],
            ':event_date' => $payload['event_date'],
            ':attendee_count' => (int) $payload['attendee_count'],
            ':purpose' => $payload['purpose'],
            ':status' => 'pending',
            ':approval_stage' => 'pending_guard',
            ':payment_status' => 'unpaid',
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function find(int $bookingId): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM bookings WHERE id = :id');
        $statement->execute([':id' => $bookingId]);
        $booking = $statement->fetch();

        return $booking ?: null;
    }

    public function all(): array
    {
        $query = 'SELECT b.*, h.name AS hall_name, u.name AS requester_name, u.role AS requester_role
                  FROM bookings b
                  INNER JOIN halls h ON h.id = b.hall_id
                  INNER JOIN users u ON u.id = b.requested_by
                  ORDER BY b.id DESC';

        return $this->db->query($query)->fetchAll();
    }

    public function updateStage(int $bookingId, string $stage, string $status): bool
    {
        $statement = $this->db->prepare(
            'UPDATE bookings SET approval_stage = :approval_stage, status = :status WHERE id = :id'
        );

        return $statement->execute([
            ':id' => $bookingId,
            ':approval_stage' => $stage,
            ':status' => $status,
        ]);
    }

    public function setPaymentStatus(int $bookingId, string $status): bool
    {
        $statement = $this->db->prepare('UPDATE bookings SET payment_status = :payment_status WHERE id = :id');
        return $statement->execute([
            ':id' => $bookingId,
            ':payment_status' => $status,
        ]);
    }

    public function addApprovalLog(int $bookingId, int $approverId, string $role, string $action, ?string $remarks = null): bool
    {
        $statement = $this->db->prepare(
            'INSERT INTO booking_approvals (booking_id, approver_id, role, action, remarks) VALUES (:booking_id, :approver_id, :role, :action, :remarks)'
        );

        return $statement->execute([
            ':booking_id' => $bookingId,
            ':approver_id' => $approverId,
            ':role' => $role,
            ':action' => $action,
            ':remarks' => $remarks,
        ]);
    }
}
