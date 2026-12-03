<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\Support;

/** What a filter or a configuration key hands over: PHP's cast of a scalar, the fallback for anything else. */
final class Scalar
{
    public static function asInt(mixed $value, int $fallback): int
    {
        return is_scalar($value) ? (int) $value : $fallback;
    }

    public static function asString(mixed $value, string $fallback): string
    {
        return is_scalar($value) ? (string) $value : $fallback;
    }
}
