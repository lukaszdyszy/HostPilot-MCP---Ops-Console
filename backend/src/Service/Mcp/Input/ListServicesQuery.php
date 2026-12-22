<?php

declare(strict_types=1);

namespace App\Service\Mcp\Input;

use App\Enum\ServiceStatus;
use App\Support\Uuid;

final readonly class ListServicesQuery
{
    public const int DEFAULT_LIMIT = 50;
    public const int MAX_LIMIT = 100;

    private function __construct(
        public ?string $clientAccountId,
        public ?ServiceStatus $status,
        public int $limit,
    ) {
    }

    /**
     * @param array<array-key, mixed> $query
     */
    public static function fromQuery(array $query): self
    {
        $errors = InputRules::unknownKeys($query, ['client_account_id', 'status', 'limit']);

        $clientAccountId = null;
        if (\array_key_exists('client_account_id', $query)) {
            $clientAccountId = Uuid::normalize($query['client_account_id']);
            if (null === $clientAccountId) {
                $errors[] = 'client_account_id';
            }
        }

        $status = null;
        if (\array_key_exists('status', $query)) {
            $status = \is_string($query['status']) ? ServiceStatus::tryFrom($query['status']) : null;
            if (null === $status) {
                $errors[] = 'status';
            }
        }

        $limit = self::DEFAULT_LIMIT;
        if (\array_key_exists('limit', $query)) {
            $limit = InputRules::intInRange($query['limit'], 1, self::MAX_LIMIT) ?? 0;
            if (0 === $limit) {
                $errors[] = 'limit';
            }
        }

        InputRules::throwIfAny($errors);

        return new self($clientAccountId, $status, $limit);
    }

    /**
     * @return array<string, string|int|null>
     */
    public function toArray(): array
    {
        return ['client_account_id' => $this->clientAccountId, 'status' => $this->status?->value, 'limit' => $this->limit];
    }
}
