<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final readonly class PendingApprovalRepository
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @param array<string, mixed> $proposedArguments
     */
    public function createPending(
        string $hostingServiceId,
        string $requestedByUserId,
        string $toolName,
        array $proposedArguments,
        string $riskLevel,
        \DateTimeImmutable $expiresAt,
    ): string {
        $id = $this->connection->fetchOne(
            <<<'SQL'
                INSERT INTO pending_approvals (id, hosting_service_id, requested_by_user_id, tool_name, proposed_arguments, risk_level, status, expires_at)
                VALUES (gen_random_uuid(), :service, :user, :tool, CAST(:arguments AS JSONB), :risk, 'pending', :expires)
                RETURNING id
                SQL,
            [
                'service' => $hostingServiceId,
                'user' => $requestedByUserId,
                'tool' => $toolName,
                'arguments' => json_encode($proposedArguments, \JSON_THROW_ON_ERROR),
                'risk' => $riskLevel,
                'expires' => $expiresAt->format(\DATE_ATOM),
            ],
        );
        if (!\is_string($id)) {
            throw new \RuntimeException('INSERT INTO pending_approvals returned no id.');
        }

        return $id;
    }

    public function hasOpenRequest(string $hostingServiceId, string $toolName): bool
    {
        return false !== $this->connection->fetchOne(
            "SELECT 1 FROM pending_approvals WHERE hosting_service_id = :service AND tool_name = :tool AND status = 'pending' AND expires_at > NOW() LIMIT 1",
            ['service' => $hostingServiceId, 'tool' => $toolName],
        );
    }
}
