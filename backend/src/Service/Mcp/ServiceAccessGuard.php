<?php

declare(strict_types=1);

namespace App\Service\Mcp;

use App\Enum\AccessScope;
use App\Enum\McpTool;
use App\Exception\McpApiException;
use App\Model\HostingService;
use App\Repository\ClientMembershipRepository;
use App\Repository\HostingServiceRepository;
use App\Security\McpAccessPolicy;
use App\Security\McpActor;

final readonly class ServiceAccessGuard
{
    public function __construct(
        private HostingServiceRepository $services,
        private ClientMembershipRepository $memberships,
        private McpAccessPolicy $policy,
    ) {
    }

    /**
     * Zwraca usługę, jeśli operator ma do niej dostęp dla danego narzędzia.
     *
     * Brak członkostwa na koncie daje 404 (jak nieistniejąca usługa), żeby nie ujawniać
     * istnienia usług innych klientów. Zbyt niska rola lub zakres daje 403.
     */
    public function loadAuthorized(McpActor $actor, string $serviceId, McpTool $tool): HostingService
    {
        $service = $this->services->find($serviceId) ?? throw McpApiException::notFound('service_not_found');
        $this->assertAccountAccess($actor, $service->clientAccountId, $tool, $service->id);

        return $service;
    }

    public function assertAccountAccess(McpActor $actor, string $clientAccountId, McpTool $tool, ?string $serviceId = null): AccessScope
    {
        $scope = $this->memberships->findScope($actor->userId, $clientAccountId);
        if (null === $scope) {
            // Konto może nie istnieć: client_account_id w audycie tylko przy znanej usłudze (klucz obcy).
            throw McpApiException::notFound('no_membership')
                ->withSubject(null !== $serviceId ? $clientAccountId : null, $serviceId)
                ->withAuditMetadata(['requested_client_account_id' => $clientAccountId]);
        }

        if (!$this->policy->isGranted($actor, $tool, $scope)) {
            [$requiredRole, $requiredScope] = $tool->requirements();

            throw McpApiException::forbidden('insufficient_permissions')
                ->withSubject($clientAccountId, $serviceId)
                ->withAuditMetadata([
                    'actor_role' => $actor->role->value,
                    'access_scope' => $scope->value,
                    'required_role' => $requiredRole->value,
                    'required_scope' => $requiredScope->value,
                ]);
        }

        return $scope;
    }
}
