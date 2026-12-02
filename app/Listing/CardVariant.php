<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\Listing;

use InvalidArgumentException;
use Modules\MeiliFacets\Enums\PriceField;
use Modules\MeiliFacets\Enums\VariantField;

/**
 * One way a product is sold — a size, a colour — inside the product's card.
 *
 * @phpstan-type StoredVariant array{
 *     facets: array<array-key, list<string>>,
 *     price: float,
 *     fields: array<mixed>,
 *     in_stock: bool,
 *     on_sale: bool,
 * }
 *
 * @phpstan-import-type Selection from ListingState
 */
final readonly class CardVariant
{
    /**
     * @param  array<array-key, list<string>>  $facets  taxonomy to the term slugs this variant carries; PHP makes an all-digit name an integer
     * @param  array<mixed>  $fields  card fields shown instead of the product's when this variant is chosen
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        public array $facets,
        public float $price,
        public array $fields = [],
        public bool $inStock = true,
        public bool $onSale = false,
    ) {
        if (! is_finite($price)) {
            throw new InvalidArgumentException('A variant price must be a finite number: the index cannot hold another.');
        }
    }

    /** Anything without a finite price is not a variant. */
    public static function read(mixed $stored): ?self
    {
        if (! is_array($stored)) {
            return null;
        }

        $price = $stored[VariantField::Price->value] ?? null;

        if (! self::isPrice($price)) {
            return null;
        }

        return new self(
            self::facetsOf($stored[VariantField::Facets->value] ?? null),
            (float) $price,
            self::fieldsOf($stored[VariantField::Fields->value] ?? null),
            ($stored[VariantField::InStock->value] ?? true) !== false,
            ($stored[VariantField::OnSale->value] ?? false) === true,
        );
    }

    /**
     * @return StoredVariant
     */
    public function toArray(): array
    {
        return [
            VariantField::Facets->value => $this->facets,
            VariantField::Price->value => $this->price,
            VariantField::Fields->value => $this->fields,
            VariantField::InStock->value => $this->inStock,
            VariantField::OnSale->value => $this->onSale,
        ];
    }

    /** Of the fields a sort filters on, a variant holds its own on-sale flag; the others are the product's. */
    public function meetsSortFilter(?SortFilter $filter): bool
    {
        if (! $filter instanceof SortFilter || $filter->field !== PriceField::OnSale->path()) {
            return true;
        }

        return $this->onSale;
    }

    /**
     * A facet the variant does not carry does not rule it out.
     *
     * @param  Selection  $selected
     */
    public function matches(array $selected, Range $price): bool
    {
        foreach ($selected as $taxonomy => $slugs) {
            if (isset($this->facets[$taxonomy]) && array_intersect($this->facets[$taxonomy], $slugs) === []) {
                return false;
            }
        }

        return $price->contains($this->price);
    }

    /**
     * @phpstan-assert-if-true int|float $stored
     */
    private static function isPrice(mixed $stored): bool
    {
        return is_int($stored) || (is_float($stored) && is_finite($stored));
    }

    /**
     * @return array<array-key, list<string>>
     */
    private static function facetsOf(mixed $stored): array
    {
        if (! is_array($stored)) {
            return [];
        }

        $facets = [];

        foreach ($stored as $taxonomy => $slugs) {
            if (is_array($slugs)) {
                $facets[$taxonomy] = array_values(array_filter($slugs, is_string(...)));
            }
        }

        return $facets;
    }

    /**
     * @return array<mixed>
     */
    private static function fieldsOf(mixed $stored): array
    {
        return is_array($stored) ? $stored : [];
    }
}
