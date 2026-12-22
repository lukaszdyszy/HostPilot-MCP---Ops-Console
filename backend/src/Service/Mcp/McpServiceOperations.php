<?php

declare(strict_types=1);

namespace App\Service\Mcp;

use App\Enum\AuditDecision;
use App\Enum\McpTool;
use App\Enum\RiskLevel;
use App\Enum\ServiceStatus;
use App\Enum\ServiceType;
use App\Exception\McpApiException;
use App\Http\McpResult;
use App\Model\HostingService;
use App\Repository\AsyncJobRepository;
use App\Repository\HostingServiceRepository;
use App\Repository\PendingApprovalRepository;
use App\Security\McpActor;
use App\Service\Mcp\Input\BackupInput;
use App\Service\Mcp\Input\HealthAuditInput;
use App\Service\Mcp\Input\MaintenanceWindowInput;
use App\Support\Iso8601;

/**
 * Narzędzia MCP zmieniające stan: tworzą async_jobs albo pending_approvals.
 *
 * Kolejność kontroli: uprawnienia -> klucz idempotencji -> blokada usługi -> reguły domenowe.
 * Reguły domenowe są sprawdzane po kluczu, żeby ponowienie udanego wywołania zwróciło
 * zapisaną odpowiedź, a nie np. "backup_in_progress" dla joba utworzonego za pierwszym razem.
 */
final readonly class McpServiceOperations
{
    public const string JOB_HEALTH_AUDIT = 'health_audit';
    public const string JOB_BACKUP_SNAPSHOT = 'backup_snapshot';

    private const int BACKUP_LIMIT_WINDOW_HOURS = 24;
    private const string MAINTENANCE_MIN_LEAD = '+15 minutes';
    private const string MAINTENANCE_MAX_LEAD = '+30 days';
    private const string APPROVAL_MAX_TTL = '+24 hours';
    private const int HIGH_RISK_DURATION_MINUTES = 120;

    public function __construct(
        private ServiceAccessGuard $guard,
        private IdempotentExecutor $idempotency,
        private HostingServiceRepository $services,
        private AsyncJobRepository $jobs,
        private PendingApprovalRepository $approvals,
        private McpAuditLogger $audit,
    ) {
    }

    public function scheduleHealthAudit(McpActor $actor, string $serviceId, string $idempotencyKey, HealthAuditInput $input): McpResult
    {
        $tool = McpTool::ScheduleHealthAudit;
        $service = $this->guard->loadAuthorized($actor, $serviceId, $tool);

        $result = $this->idempotency->run(
            $actor,
            $idempotencyKey,
            $tool,
            ['hosting_service_id' => $service->id] + $input->toArray(),
            function () use ($actor, $service, $input, $tool): McpResult {
                $locked = $this->lockOperable($service);
                if ($this->jobs->hasActive($locked->id, self::JOB_HEALTH_AUDIT)) {
                    throw $this->rejected($locked, 409, 'health_audit_in_progress', 'Audyt tej usługi jest już zakolejkowany lub w toku.');
                }

                $job = $this->jobs->createQueued($locked->id, $actor->userId, self::JOB_HEALTH_AUDIT, $input->toArray() + ['source' => 'mcp']);
                $this->audit->record($tool, AuditDecision::Allowed, $actor->userId, $locked->clientAccountId, $locked->id, [
                    'job_id' => $job['id'],
                ] + $input->toArray());

                return new McpResult(202, ['job' => $job]);
            },
        );

        return $this->auditReplay($result, $tool, $actor, $service);
    }

    public function createBackupSnapshot(McpActor $actor, string $serviceId, string $idempotencyKey, BackupInput $input): McpResult
    {
        $tool = McpTool::CreateBackupSnapshot;
        $service = $this->guard->loadAuthorized($actor, $serviceId, $tool);

        $result = $this->idempotency->run(
            $actor,
            $idempotencyKey,
            $tool,
            ['hosting_service_id' => $service->id] + $input->toArray(),
            function () use ($actor, $service, $input, $tool): McpResult {
                $locked = $this->lockOperable($service);
                if ($this->jobs->hasActive($locked->id, self::JOB_BACKUP_SNAPSHOT)) {
                    throw $this->rejected($locked, 409, 'backup_in_progress', 'Backup tej usługi jest już zakolejkowany lub w toku.');
                }

                $limit = $locked->planTier->backupsPer24Hours();
                $used = $this->jobs->countRecent($locked->id, self::JOB_BACKUP_SNAPSHOT, self::BACKUP_LIMIT_WINDOW_HOURS);
                if ($used >= $limit) {
                    throw $this->rejected($locked, 429, 'backup_limit_reached', 'Wykorzystano limit backupów dla planu usługi w ciągu ostatnich 24 godzin.')
                        ->withAuditMetadata(['plan_tier' => $locked->planTier->value, 'limit' => $limit, 'used' => $used]);
                }

                $job = $this->jobs->createQueued($locked->id, $actor->userId, self::JOB_BACKUP_SNAPSHOT, $input->toArray() + ['source' => 'mcp']);
                $this->audit->record($tool, AuditDecision::Allowed, $actor->userId, $locked->clientAccountId, $locked->id, [
                    'job_id' => $job['id'],
                    'backups_in_window' => $used + 1,
                    'limit' => $limit,
                ] + $input->toArray());

                return new McpResult(202, ['job' => $job]);
            },
        );

        return $this->auditReplay($result, $tool, $actor, $service);
    }

    public function requestMaintenanceWindow(McpActor $actor, string $serviceId, string $idempotencyKey, MaintenanceWindowInput $input): McpResult
    {
        $tool = McpTool::RequestMaintenanceWindow;
        $service = $this->guard->loadAuthorized($actor, $serviceId, $tool);
        $arguments = ['hosting_service_id' => $service->id] + $input->toArray();

        $result = $this->idempotency->run(
            $actor,
            $idempotencyKey,
            $tool,
            $arguments,
            function () use ($actor, $service, $input, $tool, $arguments): McpResult {
                $now = new \DateTimeImmutable();
                if ($input->startsAt < $now->modify(self::MAINTENANCE_MIN_LEAD) || $input->startsAt > $now->modify(self::MAINTENANCE_MAX_LEAD)) {
                    throw McpApiException::validation(['starts_at'])->withSubject($service->clientAccountId, $service->id);
                }

                $locked = $this->lockOperable($service);
                if ($this->approvals->hasOpenRequest($locked->id, $tool->value)) {
                    throw $this->rejected($locked, 409, 'maintenance_request_pending', 'Dla tej usługi istnieje już wniosek o okno serwisowe oczekujący na akceptację.');
                }

                $riskLevel = ServiceType::WooCommerce === $locked->serviceType || $input->durationMinutes > self::HIGH_RISK_DURATION_MINUTES
                    ? RiskLevel::High
                    : RiskLevel::Medium;
                $expiresAt = min($input->startsAt, $now->modify(self::APPROVAL_MAX_TTL));
                $approvalId = $this->approvals->createPending($locked->id, $actor->userId, $tool->value, $arguments, $riskLevel->value, $expiresAt);

                $this->audit->record($tool, AuditDecision::PendingApproval, $actor->userId, $locked->clientAccountId, $locked->id, [
                    'pending_approval_id' => $approvalId,
                    'risk_level' => $riskLevel->value,
                    'ends_at' => Iso8601::format($input->endsAt()),
                ] + $input->toArray());

                // Kształt zgodny z ApprovalRequiredOut w mcp-server/src/hostpilot_mcp/schemas.py.
                return new McpResult(202, [
                    'pending_approval_id' => $approvalId,
                    'risk_level' => $riskLevel->value,
                    'expires_at' => Iso8601::format($expiresAt),
                    'proposed_arguments' => $arguments,
                ]);
            },
        );

        return $this->auditReplay($result, $tool, $actor, $service);
    }

    /**
     * Blokuje usługę do końca transakcji i odrzuca operacje na usłudze zawieszonej.
     */
    private function lockOperable(HostingService $service): HostingService
    {
        $locked = $this->services->findForUpdate($service->id)
            ?? throw McpApiException::notFound('service_not_found')->withSubject($service->clientAccountId, null);
        if (ServiceStatus::Suspended === $locked->status) {
            throw $this->rejected($locked, 409, 'service_suspended', 'Usługa jest zawieszona. Operacja jest niedostępna.');
        }

        return $locked;
    }

    private function rejected(HostingService $service, int $status, string $code, string $message): McpApiException
    {
        return McpApiException::rejected($status, $code, $message)->withSubject($service->clientAccountId, $service->id);
    }

    private function auditReplay(McpResult $result, McpTool $tool, McpActor $actor, HostingService $service): McpResult
    {
        if ($result->replayed) {
            $decision = McpTool::RequestMaintenanceWindow === $tool ? AuditDecision::PendingApproval : AuditDecision::Allowed;
            $this->audit->record($tool, $decision, $actor->userId, $service->clientAccountId, $service->id, ['idempotent_replay' => true]);
        }

        return $result;
    }
}
