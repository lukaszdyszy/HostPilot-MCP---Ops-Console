<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Poziom ryzyka akcji. Akcje medium/high trafiają do pending_approvals.
 */
enum RiskLevel: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';

    public function requiresApproval(): bool
    {
        return self::Low !== $this;
    }
}
