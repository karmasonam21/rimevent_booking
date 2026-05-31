<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\HallModel;
use App\Services\AuthService;

final class HallController extends Controller
{
    public function index(): void
    {
        $hallModel = new HallModel();
        $this->json(['halls' => $hallModel->all()]);
    }

    public function create(): void
    {
        if (!AuthService::authorize(['admin'])) {
            $this->json(['message' => 'Unauthorized'], 403);
            return;
        }

        $payload = $this->requestBody();

        if (!isset($payload['name'], $payload['location'], $payload['capacity'])) {
            $this->json(['message' => 'Invalid hall payload.'], 422);
            return;
        }

        $hallModel = new HallModel();
        $hallId = $hallModel->create($payload);

        $this->json(['message' => 'Hall created', 'hall_id' => $hallId], 201);
    }

    public function update(array $params): void
    {
        if (!AuthService::authorize(['admin'])) {
            $this->json(['message' => 'Unauthorized'], 403);
            return;
        }

        $payload = $this->requestBody();

        if (!isset($payload['name'], $payload['location'], $payload['capacity'], $payload['is_active'])) {
            $this->json(['message' => 'Invalid hall payload.'], 422);
            return;
        }

        $hallModel = new HallModel();
        $updated = $hallModel->update((int) $params['id'], $payload);

        $this->json(['message' => $updated ? 'Hall updated' : 'Hall not found']);
    }
}
