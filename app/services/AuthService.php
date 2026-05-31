<?php

declare(strict_types=1);

namespace App\Services;

final class AuthService
{
    public static function actor(): array
    {
        $userId = isset($_SERVER['HTTP_X_USER_ID']) ? (int) $_SERVER['HTTP_X_USER_ID'] : 0;
        $role = strtolower(trim($_SERVER['HTTP_X_USER_ROLE'] ?? ''));

        return [
            'id' => $userId,
            'role' => $role,
        ];
    }

    public static function authorize(array $roles): bool
    {
        $actor = self::actor();

        if ($actor['id'] <= 0 || $actor['role'] === '') {
            return false;
        }

        return in_array($actor['role'], array_map('strtolower', $roles), true);
    }
}
