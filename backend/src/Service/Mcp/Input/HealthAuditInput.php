<?php

declare(strict_types=1);

namespace App\Service\Mcp\Input;

final readonly class HealthAuditInput
{
    public const array CHECKS = ['ssl', 'php', 'http_headers', 'disk_usage'];

    /**
     * @param non-empty-list<string> $checks
     */
    private function __construct(public array $checks)
    {
    }

    /**
     * Body: {"checks": ["ssl", "php"]}. Bez "checks" audyt obejmuje wszystkie kontrole.
     *
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): self
    {
        $errors = InputRules::unknownKeys($payload, ['checks']);
        $checks = self::CHECKS;

        if (\array_key_exists('checks', $payload)) {
            $raw = $payload['checks'];
            $valid = \is_array($raw) && [] !== $raw && array_is_list($raw)
                && \count($raw) === \count(array_unique($raw, \SORT_REGULAR))
                && [] === array_filter($raw, static fn (mixed $check): bool => !\in_array($check, self::CHECKS, true));
            if ($valid) {
                // Kolejność kanoniczna: ten sam zestaw kontroli daje ten sam odcisk idempotencji.
                $checks = array_values(array_filter(self::CHECKS, static fn (string $check): bool => \in_array($check, $raw, true)));
            } else {
                $errors[] = 'checks';
            }
        }

        InputRules::throwIfAny($errors);

        /** @var non-empty-list<string> $checks */
        return new self($checks);
    }

    /**
     * @return array{checks: non-empty-list<string>}
     */
    public function toArray(): array
    {
        return ['checks' => $this->checks];
    }
}
