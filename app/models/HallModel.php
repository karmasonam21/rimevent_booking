<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class HallModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function all(): array
    {
        return $this->db->query('SELECT * FROM halls ORDER BY id DESC')->fetchAll();
    }

    public function create(array $payload): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO halls (name, location, capacity, is_active) VALUES (:name, :location, :capacity, :is_active)'
        );

        $statement->execute([
            ':name' => $payload['name'],
            ':location' => $payload['location'],
            ':capacity' => (int) $payload['capacity'],
            ':is_active' => isset($payload['is_active']) ? (int) (bool) $payload['is_active'] : 1,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $payload): bool
    {
        $statement = $this->db->prepare(
            'UPDATE halls SET name = :name, location = :location, capacity = :capacity, is_active = :is_active WHERE id = :id'
        );

        return $statement->execute([
            ':id' => $id,
            ':name' => $payload['name'],
            ':location' => $payload['location'],
            ':capacity' => (int) $payload['capacity'],
            ':is_active' => (int) (bool) $payload['is_active'],
        ]);
    }
}
