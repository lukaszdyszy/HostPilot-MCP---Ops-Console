<?php

declare(strict_types=1);

namespace App\Service\Mcp;

use App\Enum\McpTool;
use App\Exception\McpApiException;
use App\Http\McpResult;
use App\Repository\IdempotencyKeyRepository;
use App\Security\McpActor;
use Doctrine\DBAL\Connection;

/**
 * Wykonuje operację zapisu co najwyżej raz dla pary (operator, Idempotency-Key).
 *
 * Klucz jest rezerwowany w tej samej transakcji co operacja. Jeśli operacja rzuci wyjątek,
 * transakcja jest wycofywana razem z kluczem i ponowienie zostanie ocenione od nowa.
 */
final readonly class IdempotentExecutor
{
    public function __construct(
        private Connection $connection,
        private IdempotencyKeyRepository $keys,
    ) {
    }

    /**
     * @param array<string, mixed>  $fingerprint parametry, które muszą być identyczne przy ponowieniu
     * @param callable(): McpResult $operation   wykonywana w transakcji
     */
    public function run(McpActor $actor, string $idempotencyKey, McpTool $tool, array $fingerprint, callable $operation): McpResult
    {
        $hash = hash('sha256', json_encode([$tool->value, $fingerprint], \JSON_THROW_ON_ERROR));

        return $this->connection->transactional(function () use ($actor, $idempotencyKey, $tool, $hash, $operation): McpResult {
            if (!$this->keys->claim($actor->userId, $idempotencyKey, $tool->value, $hash)) {
                $stored = $this->keys->find($actor->userId, $idempotencyKey)
                    ?? throw new \LogicException('Idempotency key conflict without a stored row.');
                if ($stored['tool_name'] !== $tool->value || $stored['request_hash'] !== $hash) {
                    throw McpApiException::validation(['Idempotency-Key'], 422, 'idempotency_key_reused');
                }

                return new McpResult($stored['response_status'], $stored['response_body'], replayed: true);
            }

            $result = $operation();
            $this->keys->storeResponse($actor->userId, $idempotencyKey, $result->status, $result->body);

            return $result;
        });
    }
}
