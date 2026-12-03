<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\Listing;

use RuntimeException;

final class LookupTableUnreadable extends RuntimeException
{
    public static function withoutDatabase(): self
    {
        return new self('The attribute lookup table cannot be read: the global $wpdb is not a wpdb. Load WordPress before listing variation taxonomies.');
    }
}
