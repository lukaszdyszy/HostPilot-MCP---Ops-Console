<?php

declare(strict_types=1);

namespace App\Repository;

use App\Enum\AuditDecision;
use App\Support\Iso8601;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final readonly class AuditLogRepository
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public function insert(
        string $actorType,
        string $actionName,
        AuditDecision $decision,
        ?string $userId,
        ?string $clientAccountId,
        ?string $hostingServiceId,
        array $metadata,
    ): void {
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO audit_logs (id, user_id, client_account_id, hosting_service_id, actor_type, action_name, decision, metadata)
                VALUES (gen_random_uuid(), :user, :account, :service, :actor_type, :action, :decision, CAST(:metadata AS JSONB))
                SQL,
            [
                'user' => $userId,
                'account' => $clientAccountId,
                'service' => $hostingServiceId,
                'actor_type' => $actorType,
                'action' => $actionName,
                'decision' => $decision->value,
                'metadata' => json_encode((object) $metadata, \JSON_THROW_ON_ERROR),
            ],
        );
    }

    /**
     * @param list<string> $clientAccountIds
     *
     * @return list<array<string, mixed>>
     */
    public function findRecent(array $clientAccountIds, ?string $hostingServiceId, ?AuditDecision $decision, int $limit): array
    {
        if ([] === $clientAccountIds) {
            return [];
        }

        $sql = 'SELECT id, created_at, actor_type, action_name, decision, user_id, client_account_id, hosting_service_id, metadata FROM audit_logs WHERE client_account_id IN (:accounts)';
        $params = ['accounts' => $clientAccountIds, 'limit' => $limit];
        if (null !== $hostingServiceId) {
            $sql .= ' AND hosting_service_id = :service';
            $params['service'] = $hostingServiceId;
        }
        if (null !== $decision) {
            $sql .= ' AND decision = :decision';
            $params['decision'] = $decision->value;
        }
        $sql .= ' ORDER BY created_at DESC, id LIMIT :limit';

        $rows = $this->connection->fetchAllAssociative($sql, $params, ['accounts' => ArrayParameterType::STRING, 'limit' => ParameterType::INTEGER]);

        return array_map(static fn (array $row): array => [
            'id' => Row::string($row, 'id'),
            'created_at' => Iso8601::format(Row::dateTime($row, 'created_at')),
            'actor_type' => Row::string($row, 'actor_type'),
            'action_name' => Row::string($row, 'action_name'),
            'decision' => Row::string($row, 'decision'),
            'user_id' => Row::nullableString($row, 'user_id'),
            'client_account_id' => Row::nullableString($row, 'client_account_id'),
            'hosting_service_id' => Row::nullableString($row, 'hosting_service_id'),
            'metadata' => Row::json($row, 'metadata') ?? [],
        ], $rows);
    }
}
