<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class BookingWorkflowService
{
    private const APPROVAL_MAP = [
        'pending_guard' => 'guard',
        'pending_accountant' => 'accountant',
        'pending_admin' => 'admin',
    ];

    private const NEXT_STAGE = [
        'pending_guard' => 'pending_accountant',
        'pending_accountant' => 'pending_admin',
        'pending_admin' => 'approved',
    ];

    public static function canApprove(string $stage, string $role): bool
    {
        return (self::APPROVAL_MAP[$stage] ?? null) === strtolower($role);
    }

    public static function nextStage(string $stage): string
    {
        if (!isset(self::NEXT_STAGE[$stage])) {
            throw new InvalidArgumentException('Invalid booking stage.');
        }

        return self::NEXT_STAGE[$stage];
    }

    public static function isTerminal(string $stage): bool
    {
        return in_array($stage, ['approved', 'rejected'], true);
    }
}
