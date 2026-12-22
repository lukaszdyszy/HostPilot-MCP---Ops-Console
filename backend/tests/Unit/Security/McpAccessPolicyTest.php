<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Enum\AccessScope;
use App\Enum\UserRole;
use App\Enum\McpTool;
use App\Security\McpAccessPolicy;
use App\Security\McpActor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class McpAccessPolicyTest extends TestCase
{
    /**
     * @return iterable<string, array{UserRole, ?AccessScope, McpTool, bool}>
     */
    public static function decisions(): iterable
    {
        yield 'viewer read_only can list services' => [UserRole::Viewer, AccessScope::ReadOnly, McpTool::ListClientServices, true];
        yield 'viewer read_only can read diagnostics' => [UserRole::Viewer, AccessScope::ReadOnly, McpTool::GetServiceDiagnostics, true];
        yield 'admin without membership cannot list services' => [UserRole::Admin, null, McpTool::ListClientServices, false];
        yield 'viewer with full_admin scope cannot create backup' => [UserRole::Viewer, AccessScope::FullAdmin, McpTool::CreateBackupSnapshot, false];
        yield 'support_agent read_only cannot create backup' => [UserRole::SupportAgent, AccessScope::ReadOnly, McpTool::CreateBackupSnapshot, false];
        yield 'support_agent operations can create backup' => [UserRole::SupportAgent, AccessScope::Operations, McpTool::CreateBackupSnapshot, true];
        yield 'admin full_admin can request maintenance' => [UserRole::Admin, AccessScope::FullAdmin, McpTool::RequestMaintenanceWindow, true];
        yield 'support_agent read_only cannot read audit events' => [UserRole::SupportAgent, AccessScope::ReadOnly, McpTool::ListRecentAuditEvents, false];
        yield 'support_agent operations can schedule audit' => [UserRole::SupportAgent, AccessScope::Operations, McpTool::ScheduleHealthAudit, true];
    }

    #[DataProvider('decisions')]
    public function testDecision(UserRole $role, ?AccessScope $scope, McpTool $tool, bool $expected): void
    {
        $actor = new McpActor('00000000-0000-4000-8000-000000000001', $role);

        self::assertSame($expected, (new McpAccessPolicy())->isGranted($actor, $tool, $scope));
    }
}
