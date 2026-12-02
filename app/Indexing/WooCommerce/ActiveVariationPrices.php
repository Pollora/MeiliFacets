<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\Indexing\WooCommerce;

use Modules\MeiliFacets\Enums\VariationPrices;
use WC_Product_Variable;

final class ActiveVariationPrices
{
    /**
     * An entry that is no number is no price.
     *
     * @return array<array-key, float> variation ID to the price the shop shows, cheapest first
     */
    public static function of(WC_Product_Variable $product): array
    {
        $prices = $product->get_variation_prices(for_display: true)[VariationPrices::Active->value] ?? [];

        return is_array($prices) ? array_map(floatval(...), array_filter($prices, is_numeric(...))) : [];
    }
}
