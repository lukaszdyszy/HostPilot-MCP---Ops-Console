<?php

declare(strict_types=1);

namespace App\Service\Mcp\Input;

use App\Support\Iso8601;

final readonly class MaintenanceWindowInput
{
    public const int MIN_DURATION_MINUTES = 15;
    public const int MAX_DURATION_MINUTES = 480;

    private const string RFC3339 = '/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/D';

    private function __construct(
        public \DateTimeImmutable $startsAt,
        public int $durationMinutes,
        public string $reason,
    ) {
    }

    /**
     * Body: {"starts_at": RFC 3339 ze strefą, "duration_minutes": 15-480, "reason": 10-500 znaków}.
     *
     * Położenie okna względem bieżącego czasu sprawdza McpServiceOperations, po weryfikacji
     * klucza idempotencji, żeby ponowienie po czasie zwróciło pierwotną odpowiedź.
     *
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): self
    {
        $errors = InputRules::unknownKeys($payload, ['starts_at', 'duration_minutes', 'reason']);

        $startsAt = self::parseDateTime($payload['starts_at'] ?? null);
        if (null === $startsAt) {
            $errors[] = 'starts_at';
        }

        $duration = $payload['duration_minutes'] ?? null;
        if (!\is_int($duration) || $duration < self::MIN_DURATION_MINUTES || $duration > self::MAX_DURATION_MINUTES) {
            $errors[] = 'duration_minutes';
        }

        $reason = InputRules::text($payload['reason'] ?? null, 10, 500);
        if (null === $reason) {
            $errors[] = 'reason';
        }

        InputRules::throwIfAny($errors);
        \assert($startsAt instanceof \DateTimeImmutable && \is_int($duration) && \is_string($reason));

        return new self($startsAt, $duration, $reason);
    }

    public function endsAt(): \DateTimeImmutable
    {
        return $this->startsAt->modify(\sprintf('+%d minutes', $this->durationMinutes));
    }

    /**
     * @return array{starts_at: string, duration_minutes: int, reason: string}
     */
    public function toArray(): array
    {
        return [
            'starts_at' => (string) Iso8601::format($this->startsAt),
            'duration_minutes' => $this->durationMinutes,
            'reason' => $this->reason,
        ];
    }

    private static function parseDateTime(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || 1 !== preg_match(self::RFC3339, $value, $parts)) {
            return null;
        }

        // Odrzuca daty, które PHP przesunąłby po cichu (np. 2026-02-30 -> 2026-03-02).
        $local = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', $parts[1]);
        if (false === $local || $local->format('Y-m-d\TH:i:s') !== $parts[1]) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }
}
