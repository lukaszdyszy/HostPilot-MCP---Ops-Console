<?php

declare(strict_types=1);

namespace App\Support;

final class Uuid
{
    private const string ANY_VERSION = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';
    private const string VERSION_4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    /**
     * Zwraca UUID małymi literami albo null, gdy wartość nie jest UUID.
     */
    public static function normalize(mixed $value): ?string
    {
        return self::match($value, self::ANY_VERSION);
    }

    public static function normalizeV4(mixed $value): ?string
    {
        return self::match($value, self::VERSION_4);
    }

    private static function match(mixed $value, string $pattern): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $lower = strtolower($value);

        return 1 === preg_match($pattern, $lower) ? $lower : null;
    }
}
