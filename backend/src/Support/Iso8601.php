<?php

declare(strict_types=1);

namespace App\Support;

final class Iso8601
{
    public static function format(?\DateTimeImmutable $value): ?string
    {
        return $value?->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);
    }
}
