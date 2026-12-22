<?php

declare(strict_types=1);

namespace App\Service\Mcp\Input;

final readonly class BackupInput
{
    public const array BACKUP_TYPES = ['full', 'files', 'database'];

    private function __construct(
        public string $backupType,
        public ?string $note,
    ) {
    }

    /**
     * Body: {"backup_type": "full"|"files"|"database", "note": "..."}. Oba pola są opcjonalne.
     *
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): self
    {
        $errors = InputRules::unknownKeys($payload, ['backup_type', 'note']);

        $backupType = 'full';
        if (\array_key_exists('backup_type', $payload)) {
            if (\is_string($payload['backup_type']) && \in_array($payload['backup_type'], self::BACKUP_TYPES, true)) {
                $backupType = $payload['backup_type'];
            } else {
                $errors[] = 'backup_type';
            }
        }

        $note = null;
        if (null !== ($payload['note'] ?? null)) {
            $note = InputRules::text($payload['note'], 1, 255);
            if (null === $note) {
                $errors[] = 'note';
            }
        }

        InputRules::throwIfAny($errors);

        return new self($backupType, $note);
    }

    /**
     * @return array{backup_type: string, note: string|null}
     */
    public function toArray(): array
    {
        return ['backup_type' => $this->backupType, 'note' => $this->note];
    }
}
