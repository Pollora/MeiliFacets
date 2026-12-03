<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\Support;

final class NamedEntries
{
    /**
     * Anything but an array holds none.
     *
     * @return array<string, mixed>
     */
    public static function of(mixed $value): array
    {
        return is_array($value) ? array_filter($value, is_string(...), ARRAY_FILTER_USE_KEY) : [];
    }
}
