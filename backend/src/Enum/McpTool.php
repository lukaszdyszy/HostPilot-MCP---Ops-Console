<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Narzędzia MCP obsługiwane przez /api/internal/mcp. Wartość jest zapisywana jako audit_logs.action_name.
 */
enum McpTool: string
{
    case ListClientServices = 'list_client_services';
    case GetServiceDiagnostics = 'get_service_diagnostics';
    case ListRecentAuditEvents = 'list_recent_audit_events';
    case ScheduleHealthAudit = 'schedule_health_audit';
    case CreateBackupSnapshot = 'create_backup_snapshot';
    case RequestMaintenanceWindow = 'request_maintenance_window';

    /**
     * Minimalna rola globalna i minimalny access_scope na koncie klienta. Oba warunki muszą być spełnione.
     *
     * @return array{UserRole, AccessScope}
     */
    public function requirements(): array
    {
        return match ($this) {
            self::ListClientServices, self::GetServiceDiagnostics => [UserRole::Viewer, AccessScope::ReadOnly],
            self::ListRecentAuditEvents,
            self::ScheduleHealthAudit,
            self::CreateBackupSnapshot,
            self::RequestMaintenanceWindow => [UserRole::SupportAgent, AccessScope::Operations],
        };
    }
}
