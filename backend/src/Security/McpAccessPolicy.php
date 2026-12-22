<?php

declare(strict_types=1);

namespace App\Security;

use App\Enum\AccessScope;
use App\Enum\McpTool;

/**
 * Decyzja o dostępie do narzędzia MCP na koncie klienta.
 *
 * Wymaga jednocześnie roli globalnej i access_scope na danym koncie. Rola admin
 * nie zastępuje członkostwa: bez wpisu w client_memberships dostęp jest odrzucany.
 */
final class McpAccessPolicy
{
    public function isGranted(McpActor $actor, McpTool $tool, ?AccessScope $scope): bool
    {
        if (null === $scope) {
            return false;
        }
        [$requiredRole, $requiredScope] = $tool->requirements();

        return $actor->role->isAtLeast($requiredRole) && $scope->isAtLeast($requiredScope);
    }
}
