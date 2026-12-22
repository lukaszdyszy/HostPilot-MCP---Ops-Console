<?php

declare(strict_types=1);

namespace App\Enum;

enum PlanTier: string
{
    case Starter = 'starter';
    case Business = 'business';
    case EcommercePro = 'ecommerce_pro';

    /**
     * Maksymalna liczba backupów usługi w oknie 24 h (joby queued, running i completed).
     */
    public function backupsPer24Hours(): int
    {
        return match ($this) {
            self::Starter => 1,
            self::Business => 3,
            self::EcommercePro => 10,
        };
    }
}
