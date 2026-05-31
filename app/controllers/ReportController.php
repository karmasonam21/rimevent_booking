<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\PaymentModel;
use App\Services\AuthService;

final class ReportController extends Controller
{
    public function transactions(): void
    {
        if (!AuthService::authorize(['admin', 'accountant'])) {
            $this->json(['message' => 'Unauthorized'], 403);
            return;
        }

        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;

        $paymentModel = new PaymentModel();
        $transactions = $paymentModel->transactions(
            is_string($fromDate) && $fromDate !== '' ? $fromDate : null,
            is_string($toDate) && $toDate !== '' ? $toDate : null
        );

        $totalAmount = array_reduce($transactions, static fn (float $carry, array $item): float => $carry + (float) $item['amount'], 0.0);

        $this->json([
            'transactions' => $transactions,
            'summary' => [
                'count' => count($transactions),
                'total_amount' => $totalAmount,
            ],
        ]);
    }
}
