<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final readonly class IdempotencyKeyRepository
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * Rezerwuje klucz w bieżącej transakcji. Zwraca false, gdy klucz już istnieje.
     *
     * Gdy inna transakcja trzyma ten sam klucz, PostgreSQL czeka na jej zakończenie,
     * więc równoległe ponowienie widzi zapisaną odpowiedź albo przejmuje klucz po ROLLBACK.
     */
    public function claim(string $userId, string $key, string $toolName, string $requestHash): bool
    {
        $inserted = $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO mcp_idempotency_keys (user_id, idempotency_key, tool_name, request_hash)
                VALUES (:user, :key, :tool, :hash)
                ON CONFLICT (user_id, idempotency_key) DO NOTHING
                SQL,
            ['user' => $userId, 'key' => $key, 'tool' => $toolName, 'hash' => $requestHash],
        );

        return 1 === (int) $inserted;
    }

    /**
     * @return array{tool_name: string, request_hash: string, response_status: int, response_body: array<string, mixed>}|null
     */
    public function find(string $userId, string $key): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT tool_name, request_hash, response_status, response_body FROM mcp_idempotency_keys WHERE user_id = :user AND idempotency_key = :key',
            ['user' => $userId, 'key' => $key],
        );
        if (false === $row) {
            return null;
        }

        return [
            'tool_name' => Row::string($row, 'tool_name'),
            'request_hash' => Row::string($row, 'request_hash'),
            'response_status' => Row::int($row, 'response_status'),
            'response_body' => Row::json($row, 'response_body') ?? [],
        ];
    }

    /**
     * @param array<string, mixed> $body
     */
    public function storeResponse(string $userId, string $key, int $status, array $body): void
    {
        $this->connection->executeStatement(
            'UPDATE mcp_idempotency_keys SET response_status = :status, response_body = CAST(:body AS JSONB) WHERE user_id = :user AND idempotency_key = :key',
            ['status' => $status, 'body' => json_encode((object) $body, \JSON_THROW_ON_ERROR), 'user' => $userId, 'key' => $key],
        );
    }
}
