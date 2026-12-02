<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\Listing;

use Automattic\WooCommerce\Internal\ProductAttributesLookup\Filterer;
use Automattic\WooCommerce\Internal\ProductAttributesLookup\LookupDataStore;
use Throwable;
use wpdb;

final class VariationTaxonomies
{
    /** @var list<string>|null */
    private ?array $all = null;

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return $this->all ??= $this->read();
    }

    /**
     * @return list<string>
     */
    private function read(): array
    {
        $attributes = array_values(array_filter(wc_get_attribute_taxonomy_names(), is_string(...)));

        try {
            return $this->isLookupTableInUse()
                ? array_values(array_intersect($attributes, $this->markedInLookupTable()))
                : $attributes;
        } catch (Throwable $failure) {
            // The lookup table is reached through WooCommerce's internal classes, which carry no compatibility promise.
            rescue(static fn () => report($failure), report: false);

            return $attributes;
        }
    }

    private function isLookupTableInUse(): bool
    {
        $isFiltering = wc_get_container()->get(Filterer::class)->filtering_via_lookup_table_is_active();

        return $isFiltering && ! $this->lookupTable()->regeneration_is_in_progress();
    }

    /**
     * @return list<string>
     */
    private function markedInLookupTable(): array
    {
        global $wpdb;

        if (! $wpdb instanceof wpdb) {
            throw LookupTableUnreadable::withoutDatabase();
        }

        $table = $this->lookupTable()->get_lookup_table_name();

        // %i is WordPress's placeholder for an identifier (6.2+): the table name is quoted, not interpolated.
        $marked = $wpdb->get_col($wpdb->prepare('SELECT DISTINCT taxonomy FROM %i WHERE is_variation_attribute = 1', $table));

        return array_values(array_filter($marked, is_string(...)));
    }

    private function lookupTable(): LookupDataStore
    {
        return wc_get_container()->get(LookupDataStore::class);
    }
}
