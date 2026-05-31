<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class DashboardModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function summary(): array
    {
        $bookingsByStatus = $this->db->query('SELECT status, COUNT(*) AS total FROM bookings GROUP BY status')->fetchAll();
        $halls = $this->db->query('SELECT COUNT(*) AS total, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_halls FROM halls')->fetch();
        $pendingPayments = $this->db->query("SELECT COUNT(*) AS total FROM payments WHERE verification_status = 'pending_verification'")->fetch();
        $revenue = $this->db->query("SELECT COALESCE(SUM(amount), 0) AS total_revenue FROM payments WHERE verification_status = 'verified'")->fetch();

        return [
            'bookings_by_status' => $bookingsByStatus,
            'hall_capacity' => [
                'total_halls' => (int) ($halls['total'] ?? 0),
                'active_halls' => (int) ($halls['active_halls'] ?? 0),
            ],
            'pending_payment_verifications' => (int) ($pendingPayments['total'] ?? 0),
            'total_verified_revenue' => (float) ($revenue['total_revenue'] ?? 0),
        ];
    }
}
