<?php

declare(strict_types=1);

namespace App\Service\Mcp;

use App\Enum\AuditDecision;
use App\Enum\McpTool;
use App\Exception\McpApiException;
use App\Http\McpResult;
use App\Model\HostingService;
use App\Repository\AsyncJobRepository;
use App\Repository\AuditLogRepository;
use App\Repository\ClientMembershipRepository;
use App\Repository\HostingServiceRepository;
use App\Security\McpAccessPolicy;
use App\Security\McpActor;
use App\Service\Mcp\Input\AuditEventsQuery;
use App\Service\Mcp\Input\ListServicesQuery;
use App\Support\Iso8601;

/**
 * Narzędzia MCP tylko do odczytu.
 */
final readonly class McpServiceQueries
{
    private const int SSL_EXPIRING_SOON_DAYS = 14;
    private const int DIAGNOSTICS_RECENT_JOBS = 5;

    public function __construct(
        private ServiceAccessGuard $guard,
        private McpAccessPolicy $policy,
        private ClientMembershipRepository $memberships,
        private HostingServiceRepository $services,
        private AsyncJobRepository $jobs,
        private AuditLogRepository $auditLogs,
        private McpAuditLogger $audit,
    ) {
    }

    public function listClientServices(McpActor $actor, ListServicesQuery $query): McpResult
    {
        $tool = McpTool::ListClientServices;
        if (null !== $query->clientAccountId) {
            $this->guard->assertAccountAccess($actor, $query->clientAccountId, $tool);
            $accountIds = [$query->clientAccountId];
        } else {
            $accountIds = $this->grantedAccountIds($actor, $tool);
        }

        $items = array_map(
            static fn (HostingService $service): array => $service->toArray(),
            $this->services->findByClientAccounts($accountIds, $query->status, $query->limit),
        );

        $this->audit->record($tool, AuditDecision::Allowed, $actor->userId, $query->clientAccountId, null, [
            'filters' => $query->toArray(),
            'result_count' => \count($items),
        ]);

        return new McpResult(200, ['items' => $items]);
    }

    public function getServiceDiagnostics(McpActor $actor, string $serviceId): McpResult
    {
        $tool = McpTool::GetServiceDiagnostics;
        $service = $this->guard->loadAuthorized($actor, $serviceId, $tool);

        $body = [
            'service' => $service->toArray(),
            'ssl' => $this->sslDiagnostics($service->sslExpiresAt, new \DateTimeImmutable()),
            'php' => ['version' => $service->phpVersion],
            'recent_jobs' => $this->jobs->findRecentByService($service->id, self::DIAGNOSTICS_RECENT_JOBS),
        ];

        $this->audit->record($tool, AuditDecision::Allowed, $actor->userId, $service->clientAccountId, $service->id);

        return new McpResult(200, $body);
    }

    public function listRecentAuditEvents(McpActor $actor, AuditEventsQuery $query): McpResult
    {
        $tool = McpTool::ListRecentAuditEvents;
        $accountId = $query->clientAccountId;

        if (null !== $query->hostingServiceId) {
            $service = $this->guard->loadAuthorized($actor, $query->hostingServiceId, $tool);
            if (null !== $accountId && $accountId !== $service->clientAccountId) {
                throw McpApiException::validation(['client_account_id', 'hosting_service_id'])
                    ->withSubject($service->clientAccountId, $service->id);
            }
            $accountId = $service->clientAccountId;
            $accountIds = [$accountId];
        } elseif (null !== $accountId) {
            $this->guard->assertAccountAccess($actor, $accountId, $tool);
            $accountIds = [$accountId];
        } else {
            $accountIds = $this->grantedAccountIds($actor, $tool);
        }

        $items = $this->auditLogs->findRecent($accountIds, $query->hostingServiceId, $query->decision, $query->limit);

        $this->audit->record($tool, AuditDecision::Allowed, $actor->userId, $accountId, $query->hostingServiceId, [
            'filters' => $query->toArray(),
            'result_count' => \count($items),
        ]);

        return new McpResult(200, ['items' => $items]);
    }

    /**
     * @return list<string>
     */
    private function grantedAccountIds(McpActor $actor, McpTool $tool): array
    {
        $granted = array_filter(
            $this->memberships->findScopesByAccount($actor->userId),
            fn ($scope): bool => $this->policy->isGranted($actor, $tool, $scope),
        );

        return array_map(strval(...), array_keys($granted));
    }

    /**
     * @return array{expires_at: string|null, days_remaining: int|null, state: string}
     */
    private function sslDiagnostics(?\DateTimeImmutable $expiresAt, \DateTimeImmutable $now): array
    {
        if (null === $expiresAt) {
            return ['expires_at' => null, 'days_remaining' => null, 'state' => 'missing'];
        }

        $days = (int) floor(($expiresAt->getTimestamp() - $now->getTimestamp()) / 86400);
        $state = match (true) {
            $expiresAt <= $now => 'expired',
            $days < self::SSL_EXPIRING_SOON_DAYS => 'expiring_soon',
            default => 'valid',
        };

        return ['expires_at' => Iso8601::format($expiresAt), 'days_remaining' => $days, 'state' => $state];
    }
}
