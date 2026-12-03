<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\Search;

use Modules\MeiliFacets\Enums\CardField;
use Modules\MeiliFacets\Enums\DocumentField;

final readonly class ListingResults
{
    /**
     * @param  list<array<mixed>>  $hits
     * @param  array<string, array<array-key, int>>  $distributions  taxonomy to slug to count; PHP makes an all-digit slug an integer
     * @param  array<array<float>>  $facetStats  numeric field to its min and max
     * @param  array<string, array<array-key, int>>  $unfilteredDistributions  taxonomy to slug to count, before any visitor filter; empty when there was none
     * @param  array<string, int>  $sortMatches  filtering sort to the hits it would keep
     */
    public function __construct(
        public array $hits,
        public int $total,
        public array $distributions,
        public array $facetStats = [],
        public array $unfilteredDistributions = [],
        public array $sortMatches = [],
    ) {}

    /**
     * @return list<array<mixed>>
     */
    public function cards(): array
    {
        $cards = array_map($this->card(...), $this->hits);

        return array_values(array_filter($cards, is_array(...)));
    }

    /**
     * @return array<array-key, int>
     */
    public function distribution(string $taxonomy): array
    {
        return $this->distributions[$taxonomy] ?? [];
    }

    /**
     * @return array<array-key, int>|null null when the whole catalogue was not counted for it: nothing narrowed the
     *                                    listing, or the listing does not measure this taxonomy
     */
    public function unfilteredDistribution(string $taxonomy): ?array
    {
        return $this->unfilteredDistributions[$taxonomy] ?? null;
    }

    /**
     * @param  array<mixed>  $hit
     * @return array<mixed>|null
     */
    private function card(array $hit): ?array
    {
        $card = $hit[DocumentField::Card->value] ?? null;

        if (! is_array($card)) {
            return null;
        }

        $id = $hit[DocumentField::ParentId->value] ?? $hit[DocumentField::Id->value] ?? null;

        return $id === null ? $card : [...$card, CardField::Id->value => $id];
    }
}
