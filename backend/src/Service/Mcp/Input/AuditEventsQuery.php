<?php

declare(strict_types=1);

namespace App\Service\Mcp\Input;

use App\Enum\AuditDecision;
use App\Support\Uuid;

final readonly class AuditEventsQuery
{
    public const int DEFAULT_LIMIT = 20;
    public const int MAX_LIMIT = 100;

    private function __construct(
        public ?string $clientAccountId,
        public ?string $hostingServiceId,
        public ?AuditDecision $decision,
        public int $limit,
    ) {
    }

    /**
     * @param array<array-key, mixed> $query
     */
    public static function fromQuery(array $query): self
    {
        $errors = InputRules::unknownKeys($query, ['client_account_id', 'hosting_service_id', 'decision', 'limit']);

        $ids = [];
        foreach (['client_account_id', 'hosting_service_id'] as $field) {
            $ids[$field] = null;
            if (\array_key_exists($field, $query)) {
                $ids[$field] = Uuid::normalize($query[$field]);
                if (null === $ids[$field]) {
                    $errors[] = $field;
                }
            }
        }

        $decision = null;
        if (\array_key_exists('decision', $query)) {
            $decision = \is_string($query['decision']) ? AuditDecision::tryFrom($query['decision']) : null;
            if (null === $decision) {
                $errors[] = 'decision';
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

        return new self($ids['client_account_id'], $ids['hosting_service_id'], $decision, $limit);
    }

    /**
     * @return array<string, string|int|null>
     */
    public function toArray(): array
    {
        return [
            'client_account_id' => $this->clientAccountId,
            'hosting_service_id' => $this->hostingServiceId,
            'decision' => $this->decision?->value,
            'limit' => $this->limit,
        ];
    }
}
