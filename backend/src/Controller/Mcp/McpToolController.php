<?php

declare(strict_types=1);

namespace App\Controller\Mcp;

use App\Enum\McpTool;
use App\Http\McpRequest;
use App\Security\McpActor;
use App\Service\Mcp\Input\AuditEventsQuery;
use App\Service\Mcp\Input\BackupInput;
use App\Service\Mcp\Input\HealthAuditInput;
use App\Service\Mcp\Input\ListServicesQuery;
use App\Service\Mcp\Input\MaintenanceWindowInput;
use App\Service\Mcp\McpServiceOperations;
use App\Service\Mcp\McpServiceQueries;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Wewnętrzne API dla serwera MCP. Uwierzytelnianie i kontekst operatora: McpAuthenticationListener.
 * Odmowy i błędy walidacji (z wpisem w audit_logs): McpExceptionListener.
 */
#[Route(McpRequest::PATH_PREFIX, name: 'mcp_')]
final readonly class McpToolController
{
    public function __construct(
        private McpServiceQueries $queries,
        private McpServiceOperations $operations,
    ) {
    }

    #[Route('/services', name: 'list_client_services', methods: ['GET'], defaults: [McpRequest::ATTR_TOOL => McpTool::ListClientServices->value])]
    public function listClientServices(Request $request, McpActor $actor): JsonResponse
    {
        $query = ListServicesQuery::fromQuery($request->query->all());

        return $this->queries->listClientServices($actor, $query)->toResponse();
    }

    #[Route('/services/{serviceId}/diagnostics', name: 'get_service_diagnostics', methods: ['GET'], defaults: [McpRequest::ATTR_TOOL => McpTool::GetServiceDiagnostics->value])]
    public function getServiceDiagnostics(McpActor $actor, string $serviceId): JsonResponse
    {
        return $this->queries->getServiceDiagnostics($actor, McpRequest::serviceId($serviceId))->toResponse();
    }

    #[Route('/audit-events', name: 'list_recent_audit_events', methods: ['GET'], defaults: [McpRequest::ATTR_TOOL => McpTool::ListRecentAuditEvents->value])]
    public function listRecentAuditEvents(Request $request, McpActor $actor): JsonResponse
    {
        $query = AuditEventsQuery::fromQuery($request->query->all());

        return $this->queries->listRecentAuditEvents($actor, $query)->toResponse();
    }

    #[Route('/services/{serviceId}/audits', name: 'schedule_health_audit', methods: ['POST'], defaults: [McpRequest::ATTR_TOOL => McpTool::ScheduleHealthAudit->value])]
    public function scheduleHealthAudit(Request $request, McpActor $actor, string $serviceId): JsonResponse
    {
        $serviceId = McpRequest::serviceId($serviceId);
        $key = McpRequest::idempotencyKey($request);
        $input = HealthAuditInput::fromPayload(McpRequest::jsonBody($request));

        return $this->operations->scheduleHealthAudit($actor, $serviceId, $key, $input)->toResponse();
    }

    #[Route('/services/{serviceId}/backups', name: 'create_backup_snapshot', methods: ['POST'], defaults: [McpRequest::ATTR_TOOL => McpTool::CreateBackupSnapshot->value])]
    public function createBackupSnapshot(Request $request, McpActor $actor, string $serviceId): JsonResponse
    {
        $serviceId = McpRequest::serviceId($serviceId);
        $key = McpRequest::idempotencyKey($request);
        $input = BackupInput::fromPayload(McpRequest::jsonBody($request));

        return $this->operations->createBackupSnapshot($actor, $serviceId, $key, $input)->toResponse();
    }

    #[Route('/services/{serviceId}/maintenance-requests', name: 'request_maintenance_window', methods: ['POST'], defaults: [McpRequest::ATTR_TOOL => McpTool::RequestMaintenanceWindow->value])]
    public function requestMaintenanceWindow(Request $request, McpActor $actor, string $serviceId): JsonResponse
    {
        $serviceId = McpRequest::serviceId($serviceId);
        $key = McpRequest::idempotencyKey($request);
        $input = MaintenanceWindowInput::fromPayload(McpRequest::jsonBody($request));

        return $this->operations->requestMaintenanceWindow($actor, $serviceId, $key, $input)->toResponse();
    }
}
