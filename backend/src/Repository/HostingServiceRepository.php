<?php

declare(strict_types=1);

namespace App\Repository;

use App\Enum\PlanTier;
use App\Enum\ServiceStatus;
use App\Enum\ServiceType;
use App\Model\HostingService;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final readonly class HostingServiceRepository
{
    private const string SELECT = <<<'SQL'
        SELECT s.id, s.client_account_id, s.domain_name, s.service_type, s.status, s.ssl_expires_at, s.php_version, a.plan_tier
        FROM hosting_services s
        JOIN client_accounts a ON a.id = s.client_account_id
        SQL;

    public function __construct(private Connection $connection)
    {
    }

    public function find(string $id): ?HostingService
    {
        $row = $this->connection->fetchAssociative(self::SELECT.' WHERE s.id = :id', ['id' => $id]);

        return false === $row ? null : self::hydrate($row);
    }

    /**
     * Blokuje wiersz usługi do końca transakcji, żeby równoległe zapisy dla tej samej usługi
     * sprawdzały limity i trwające operacje po kolei.
     */
    public function findForUpdate(string $id): ?HostingService
    {
        $row = $this->connection->fetchAssociative(self::SELECT.' WHERE s.id = :id FOR UPDATE OF s', ['id' => $id]);

        return false === $row ? null : self::hydrate($row);
    }

    /**
     * @param list<string> $clientAccountIds
     *
     * @return list<HostingService>
     */
    public function findByClientAccounts(array $clientAccountIds, ?ServiceStatus $status, int $limit): array
    {
        if ([] === $clientAccountIds) {
            return [];
        }

        $sql = self::SELECT.' WHERE s.client_account_id IN (:accounts)';
        $params = ['accounts' => $clientAccountIds, 'limit' => $limit];
        $types = ['accounts' => ArrayParameterType::STRING, 'limit' => ParameterType::INTEGER];
        if (null !== $status) {
            $sql .= ' AND s.status = :status';
            $params['status'] = $status->value;
        }
        $sql .= ' ORDER BY s.domain_name LIMIT :limit';

        return array_map(self::hydrate(...), $this->connection->fetchAllAssociative($sql, $params, $types));
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): HostingService
    {
        return new HostingService(
            Row::string($row, 'id'),
            Row::string($row, 'client_account_id'),
            Row::string($row, 'domain_name'),
            ServiceType::from(Row::string($row, 'service_type')),
            ServiceStatus::from(Row::string($row, 'status')),
            Row::dateTime($row, 'ssl_expires_at'),
            Row::nullableString($row, 'php_version'),
            PlanTier::from(Row::string($row, 'plan_tier')),
        );
    }
}
