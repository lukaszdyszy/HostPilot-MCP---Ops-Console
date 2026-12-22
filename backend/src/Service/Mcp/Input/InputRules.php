<?php

declare(strict_types=1);

namespace App\Service\Mcp\Input;

use App\Exception\McpApiException;

/**
 * Wspólne reguły walidacji parametrów. Błędy zawierają tylko nazwy pól, nigdy wartości z wejścia LLM.
 */
final class InputRules
{
    /**
     * @param array<array-key, mixed> $input
     * @param list<string>            $allowed
     *
     * @return list<string> nazwy nieznanych pól
     */
    public static function unknownKeys(array $input, array $allowed): array
    {
        return array_values(array_map(strval(...), array_diff(array_keys($input), $allowed)));
    }

    /**
     * Liczba z query stringa ("20") albo z JSON (20). Zwraca null, gdy wartość jest niepoprawna.
     */
    public static function intInRange(mixed $value, int $min, int $max): ?int
    {
        if (\is_string($value) && 1 === preg_match('/^\d{1,6}$/D', $value)) {
            $value = (int) $value;
        }

        return \is_int($value) && $value >= $min && $value <= $max ? $value : null;
    }

    /**
     * Tekst po przycięciu, w poprawnym UTF-8, bez znaków sterujących (poza \n), o długości z zakresu.
     */
    public static function text(mixed $value, int $minLength, int $maxLength): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $value = trim($value);
        if (1 !== preg_match('/^[^\x00-\x09\x0B-\x1F\x7F]*$/uD', $value)) {
            return null;
        }
        $length = mb_strlen($value);

        return $length >= $minLength && $length <= $maxLength ? $value : null;
    }

    /**
     * @param list<string> $errors
     */
    public static function throwIfAny(array $errors): void
    {
        if ([] !== $errors) {
            throw McpApiException::validation($errors);
        }
    }
}
