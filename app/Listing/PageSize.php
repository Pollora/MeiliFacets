<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\Listing;

use Modules\MeiliFacets\Support\Scalar;

final readonly class PageSize
{
    private const string WOOCOMMERCE_FILTER = 'loop_shop_per_page';

    /**
     * WooCommerce only fills `wc_get_loop_prop('per_page')` from the main query,
     * so reading the filter directly is what keeps WP_Query out of the way.
     */
    public static function forProducts(): int
    {
        $default = wc_get_default_products_per_row() * wc_get_default_product_rows_per_page();

        return Scalar::asInt(apply_filters(self::WOOCOMMERCE_FILTER, $default), $default);
    }
}
