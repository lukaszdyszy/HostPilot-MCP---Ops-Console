<?php

declare(strict_types=1);

namespace App\Enum;

enum UserRole: string
{
    case Viewer = 'viewer';
    case SupportAgent = 'support_agent';
    case Admin = 'admin';

    public function isAtLeast(self $required): bool
    {
        return $this->rank() >= $required->rank();
    }

    private function rank(): int
    {
        return match ($this) {
            self::Viewer => 1,
            self::SupportAgent => 2,
            self::Admin => 3,
        };
    }
}
