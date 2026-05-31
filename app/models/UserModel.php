<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class UserModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connection();
    }

    public function create(array $payload): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO users (name, email, role) VALUES (:name, :email, :role)'
        );

        $statement->execute([
            ':name' => $payload['name'],
            ':email' => $payload['email'],
            ':role' => $payload['role'],
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function find(int $id): ?array
    {
        $statement = $this->db->prepare('SELECT id, name, email, role FROM users WHERE id = :id');
        $statement->execute([':id' => $id]);

        $user = $statement->fetch();
        return $user ?: null;
    }
}
