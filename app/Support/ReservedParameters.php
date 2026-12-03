<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\Support;

use Modules\MeiliFacets\Enums\QueryParameter;
use WP;

/** Names a listing parameter must never take. */
final class ReservedParameters
{
    /** Common caching proxy configurations drop the whole query string when it starts with one of these. */
    private const array STRIPPED_BY_PROXIES = [
        'utm_campaign', 'utm_medium', 'utm_source', 'utm_term',
        'adParams', 'client', 'cx', 'eid', 'fbid', 'feed',
        'ref', 'refid', 'refsrc', 'ver', 'view',
    ];

    /** `WC_Query` reads these from `$_GET`, and `is_filtered()` the price and rating ones, `NativeFiltering` or not. */
    private const array READ_FROM_GET = [
        'min_price', 'max_price', 'rating_filter', 'orderby',
    ];

    /** The same source treats anything starting with this as one of its own. */
    private const string FILTER_PREFIX = 'filter_';

    private const string QUERY_VARS_FILTER = 'query_vars';

    private const string INIT_ACTION = 'init';

    private const string PARSE_REQUEST_ACTION = 'parse_request';

    /** @var list<string>|null */
    private ?array $wordPress = null;

    /**
     * @return list<string>
     */
    public function wordPress(): array
    {
        if (! $this->wordPressHasInitialised()) {
            return $this->declaredQueryVars();
        }

        return $this->wordPress ??= array_values(array_unique($this->filteredQueryVars()));
    }

    /**
     * @return list<string>
     */
    public function proxy(): array
    {
        return self::STRIPPED_BY_PROXIES;
    }

    /**
     * @return list<string>
     */
    public function plugins(): array
    {
        return self::READ_FROM_GET;
    }

    /**
     * Collisions taken on purpose, and only while the bound answers to the name.
     *
     * @return list<string>
     */
    public function acceptedFor(UrlParameters $parameters): array
    {
        $accepted = [];

        foreach ([QueryParameter::MinPrice, QueryParameter::MaxPrice] as $bound) {
            if ($parameters->reserved($bound) === $bound->value) {
                $accepted[] = $bound->value;
            }
        }

        return $accepted;
    }

    public function reason(string $parameter): ?string
    {
        if (in_array($parameter, self::READ_FROM_GET, true) || str_starts_with($parameter, self::FILTER_PREFIX)) {
            return 'read from $_GET by WooCommerce: its query, its widgets or is_filtered() act on it';
        }

        if (in_array($parameter, $this->wordPress(), true)) {
            return 'a public WordPress query var: WordPress would filter its own query in parallel';
        }

        if (in_array($parameter, $this->proxy(), true)) {
            return 'stripped by common caching proxies when it comes first: the whole query string would be dropped';
        }

        return null;
    }

    /**
     * @param  list<string>  $parameters
     * @return array<string, string> offending parameter to reason
     */
    public function conflicts(array $parameters): array
    {
        $conflicts = [];

        foreach ($parameters as $parameter) {
            $reason = $this->reason($parameter);

            if ($reason !== null) {
                $conflicts[$parameter] = $reason;
            }
        }

        return $conflicts;
    }

    /**
     * @return list<string>
     */
    private function declaredQueryVars(): array
    {
        global $wp;

        return $wp instanceof WP ? $this->namesIn($wp->public_query_vars) : [];
    }

    /**
     * @return list<string>
     */
    private function filteredQueryVars(): array
    {
        $declared = $this->declaredQueryVars();

        if ($this->requestWasParsed()) {
            return $declared;
        }

        $filtered = apply_filters(self::QUERY_VARS_FILTER, $declared);

        return is_array($filtered) ? $this->namesIn($filtered) : $declared;
    }

    /**
     * @param  array<mixed>  $vars
     * @return list<string>
     */
    private function namesIn(array $vars): array
    {
        return array_values(array_filter($vars, is_string(...)));
    }

    /** Filtered before `init`, WooCommerce keeps its filter parameters for good, without the product taxonomies. */
    private function wordPressHasInitialised(): bool
    {
        return function_exists('did_action') && did_action(self::INIT_ACTION) > 0;
    }

    /** `WP::parse_request()` applies `query_vars` itself, and the console never parses a request. */
    private function requestWasParsed(): bool
    {
        return did_action(self::PARSE_REQUEST_ACTION) > 0;
    }
}
