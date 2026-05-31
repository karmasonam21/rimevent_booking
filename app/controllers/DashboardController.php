<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\DashboardModel;
use App\Services\AuthService;

final class DashboardController extends Controller
{
    public function adminSummary(): void
    {
        if (!AuthService::authorize(['admin'])) {
            $this->json(['message' => 'Unauthorized'], 403);
            return;
        }

        $model = new DashboardModel();
        $this->json(['dashboard' => $model->summary()]);
    }
}
