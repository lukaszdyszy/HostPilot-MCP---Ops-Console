<?php

declare(strict_types=1);

namespace App\Repository;

/**
 * Typowany odczyt kolumn z wierszy DBAL (fetchAssociative zwraca mixed).
 */
final class Row
{
    /**
     * @param array<string, mixed> $row
     */
    public static function string(array $row, string $column): string
    {
        $value = $row[$column] ?? null;
        if (!\is_string($value)) {
            throw new \UnexpectedValueException(\sprintf('Column "%s" is not a string.', $column));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableString(array $row, string $column): ?string
    {
        return null === ($row[$column] ?? null) ? null : self::string($row, $column);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function int(array $row, string $column): int
    {
        $value = $row[$column] ?? null;
        if (\is_int($value)) {
            return $value;
        }
        if (\is_string($value) && 1 === preg_match('/^-?\d+$/D', $value)) {
            return (int) $value;
        }

        throw new \UnexpectedValueException(\sprintf('Column "%s" is not an integer.', $column));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function bool(array $row, string $column): bool
    {
        return match ($row[$column] ?? null) {
            true, 1, 't', '1' => true,
            false, 0, 'f', '0' => false,
            default => throw new \UnexpectedValueException(\sprintf('Column "%s" is not a boolean.', $column)),
        };
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function dateTime(array $row, string $column): ?\DateTimeImmutable
    {
        $value = self::nullableString($row, $column);

        return null === $value ? null : new \DateTimeImmutable($value);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>|null
     */
    public static function json(array $row, string $column): ?array
    {
        $value = self::nullableString($row, $column);
        if (null === $value) {
            return null;
        }
        $decoded = json_decode($value, true, 64, \JSON_THROW_ON_ERROR);
        if (!\is_array($decoded)) {
            throw new \UnexpectedValueException(\sprintf('Column "%s" is not a JSON object.', $column));
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
