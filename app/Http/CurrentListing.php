<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\Http;

use Modules\MeiliFacets\Discovery\ListingRegistry;
use Modules\MeiliFacets\Enums\QueryParameter;
use Modules\MeiliFacets\Listing\FacetValues;
use Modules\MeiliFacets\Listing\StateReader;
use Modules\MeiliFacets\Search\EngineLimits;
use Modules\MeiliFacets\Search\ListingSearch;
use Modules\MeiliFacets\Search\ResolvedListing;
use Modules\MeiliFacets\Support\UrlParameters;

/** One per name for the whole request: components placed anywhere share a single search. */
final class CurrentListing
{
    /** @var array<string, ResolvedListing> */
    private array $resolved = [];

    public function __construct(
        private readonly ListingRegistry $registry,
        private readonly ListingSearch $search,
        private readonly StateReader $reader,
        private readonly FacetValues $values,
        private readonly UrlParameters $parameters,
        private readonly EngineLimits $limits,
    ) {}

    public function named(string $name): ResolvedListing
    {
        return $this->resolved[$name] ??= $this->resolve($name);
    }

    /** What a template means when it names no listing. */
    public function onlyOne(): ResolvedListing
    {
        return $this->named($this->registry->onlyOne()->name());
    }

    private function resolve(string $name): ResolvedListing
    {
        $listing = $this->registry->named($name);
        $query = $this->requestQuery();

        return new ResolvedListing(
            $listing,
            $this->reader->read($listing, $query),
            $this->search,
            $this->values,
            $this->limits,
        );
    }

    /**
     * The page is the one WordPress resolved from `/page/N`: a page parameter in the query is not read.
     *
     * @return array<mixed>
     */
    private function requestQuery(): array
    {
        $page = $this->parameters->reserved(QueryParameter::Page);

        $paged = get_query_var(PageAddress::PAGED_QUERY_VAR);

        $query = request()->query();

        return [...is_array($query) ? $query : [], $page => is_scalar($paged) ? (string) $paged : ''];
    }
}
