<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Zakres uprawnień użytkownika na koncie klienta (client_memberships.access_scope).
 */
enum AccessScope: string
{
    case ReadOnly = 'read_only';
    case Operations = 'operations';
    case FullAdmin = 'full_admin';

    public function isAtLeast(self $required): bool
    {
        return $this->rank() >= $required->rank();
    }

    private function rank(): int
    {
        return match ($this) {
            self::ReadOnly => 1,
            self::Operations => 2,
            self::FullAdmin => 3,
        };
    }
}
