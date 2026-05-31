<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\UserModel;

final class AuthController extends Controller
{
    private const ALLOWED_ROLES = ['admin', 'student', 'faculty', 'staff', 'guard', 'accountant', 'other_agency'];

    public function register(): void
    {
        $payload = $this->requestBody();
        $role = strtolower((string) ($payload['role'] ?? ''));

        if (!isset($payload['name'], $payload['email']) || !in_array($role, self::ALLOWED_ROLES, true)) {
            $this->json(['message' => 'Invalid user payload.'], 422);
            return;
        }

        $model = new UserModel();
        $userId = $model->create([
            'name' => trim((string) $payload['name']),
            'email' => trim((string) $payload['email']),
            'role' => $role,
        ]);

        $this->json(['message' => 'User created', 'user_id' => $userId], 201);
    }
}
