<?php

declare(strict_types=1);

namespace App\Repository;

use App\Support\Iso8601;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final readonly class AsyncJobRepository
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{id: string, hosting_service_id: string, job_type: string, status: string, created_at: string|null}
     */
    public function createQueued(string $hostingServiceId, string $requestedByUserId, string $jobType, array $payload): array
    {
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                INSERT INTO async_jobs (id, hosting_service_id, requested_by_user_id, job_type, status, payload)
                VALUES (gen_random_uuid(), :service, :user, :type, 'queued', CAST(:payload AS JSONB))
                RETURNING id, status, created_at
                SQL,
            [
                'service' => $hostingServiceId,
                'user' => $requestedByUserId,
                'type' => $jobType,
                'payload' => json_encode($payload, \JSON_THROW_ON_ERROR),
            ],
        );
        if (false === $row) {
            throw new \RuntimeException('INSERT INTO async_jobs returned no row.');
        }

        return [
            'id' => Row::string($row, 'id'),
            'hosting_service_id' => $hostingServiceId,
            'job_type' => $jobType,
            'status' => Row::string($row, 'status'),
            'created_at' => Iso8601::format(Row::dateTime($row, 'created_at')),
        ];
    }

    public function hasActive(string $hostingServiceId, string $jobType): bool
    {
        return false !== $this->connection->fetchOne(
            "SELECT 1 FROM async_jobs WHERE hosting_service_id = :service AND job_type = :type AND status IN ('queued', 'running') LIMIT 1",
            ['service' => $hostingServiceId, 'type' => $jobType],
        );
    }

    /**
     * Liczy joby danego typu utworzone w ostatnich $hours godzinach, z pominięciem failed i rejected.
     */
    public function countRecent(string $hostingServiceId, string $jobType, int $hours): int
    {
        $count = $this->connection->fetchOne(
            <<<'SQL'
                SELECT COUNT(*) FROM async_jobs
                WHERE hosting_service_id = :service AND job_type = :type
                  AND status IN (:statuses)
                  AND created_at > NOW() - make_interval(hours => :hours)
                SQL,
            ['service' => $hostingServiceId, 'type' => $jobType, 'statuses' => ['queued', 'running', 'completed'], 'hours' => $hours],
            ['statuses' => ArrayParameterType::STRING, 'hours' => ParameterType::INTEGER],
        );

        return Row::int(['count' => $count], 'count');
    }

    /**
     * error_message nie jest zwracany: może zawierać szczegóły wewnętrzne workera.
     *
     * @return list<array{id: string, job_type: string, status: string, created_at: string|null, completed_at: string|null, result_summary: array<string, mixed>|null}>
     */
    public function findRecentByService(string $hostingServiceId, int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT id, job_type, status, created_at, completed_at, result_summary
                FROM async_jobs WHERE hosting_service_id = :service
                ORDER BY created_at DESC LIMIT :limit
                SQL,
            ['service' => $hostingServiceId, 'limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        );

        return array_map(static fn (array $row): array => [
            'id' => Row::string($row, 'id'),
            'job_type' => Row::string($row, 'job_type'),
            'status' => Row::string($row, 'status'),
            'created_at' => Iso8601::format(Row::dateTime($row, 'created_at')),
            'completed_at' => Iso8601::format(Row::dateTime($row, 'completed_at')),
            'result_summary' => Row::json($row, 'result_summary'),
        ], $rows);
    }
}
