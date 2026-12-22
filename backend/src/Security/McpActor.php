<?php

declare(strict_types=1);

namespace App\Security;

use App\Enum\UserRole;

/**
 * Operator, w imieniu którego serwer MCP wywołuje narzędzie. Zawsze istniejący i aktywny użytkownik.
 */
final readonly class McpActor
{
    public function __construct(
        public string $userId,
        public UserRole $role,
    ) {
    }
}
