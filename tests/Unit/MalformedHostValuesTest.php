<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\Tests\Unit\MalformedHostValues;

use Automattic\WooCommerce\Internal\ProductAttributesLookup\Filterer;
use Automattic\WooCommerce\Internal\ProductAttributesLookup\LookupDataStore;
use Illuminate\Container\Container;
use Meilisearch\Client;
use Meilisearch\Contracts\MultiSearchFederation;
use Modules\MeiliFacets\Contracts\CardProjector;
use Modules\MeiliFacets\Contracts\EngineUnavailable;
use Modules\MeiliFacets\Contracts\SearchableAttributes;
use Modules\MeiliFacets\Discovery\ListingRegistry;
use Modules\MeiliFacets\Http\CurrentListing;
use Modules\MeiliFacets\Http\IndexingPolicy;
use Modules\MeiliFacets\Http\ListingPage;
use Modules\MeiliFacets\Http\PageAddress;
use Modules\MeiliFacets\Indexing\PostText;
use Modules\MeiliFacets\Indexing\SummaryCardProjector;
use Modules\MeiliFacets\Indexing\WooCommerce\EmptyVariantFields;
use Modules\MeiliFacets\Indexing\WooCommerce\ProductPriceProjector;
use Modules\MeiliFacets\Indexing\WooCommerce\ProductVariants;
use Modules\MeiliFacets\Indexing\WordPressTermHierarchy;
use Modules\MeiliFacets\Listing\CatalogOrderSetting;
use Modules\MeiliFacets\Listing\FacetValues;
use Modules\MeiliFacets\Listing\PageSize;
use Modules\MeiliFacets\Listing\StateReader;
use Modules\MeiliFacets\Listing\VariationTaxonomies;
use Modules\MeiliFacets\Listing\WooCommerceDefaultSort;
use Modules\MeiliFacets\Providers\IndexingServiceProvider;
use Modules\MeiliFacets\Providers\RenderingServiceProvider;
use Modules\MeiliFacets\Providers\SearchServiceProvider;
use Modules\MeiliFacets\Search\BrowserConnection;
use Modules\MeiliFacets\Search\DisjunctiveFacetCounter;
use Modules\MeiliFacets\Search\EngineLimits;
use Modules\MeiliFacets\Search\ListingSearch;
use Modules\MeiliFacets\Search\MeilisearchEngine;
use Modules\MeiliFacets\SiteSearch\AttributesToSearchOn;
use Modules\MeiliFacets\SiteSearch\SearchableTypeFactory;
use Modules\MeiliFacets\SiteSearch\SearchTypeRefused;
use Modules\MeiliFacets\Support\NamedEntries;
use Modules\MeiliFacets\Support\ReservedParameters;
use Modules\MeiliFacets\Support\Scalar;
use Modules\MeiliFacets\Support\UrlParameters;
use Modules\MeiliFacets\Tests\Unit\Doubles\FakeDefaultTerms;
use Modules\MeiliFacets\Tests\Unit\Doubles\FakeListing;
use Modules\MeiliFacets\Tests\Unit\Doubles\FakeSearchEngine;
use Modules\MeiliFacets\Tests\Unit\Doubles\FakeTermLabels;
use Modules\MeiliFacets\Tests\Unit\Doubles\FakeTermScope;
use Modules\MeiliFacets\Tests\Unit\Doubles\WordPress;
use Modules\MeiliFacets\View\CardSettings;
use WC_Product_Variable;
use WC_Product_Variation;
use WP;
use WP_Post;
use WP_Post_Type;

/*
 * What a filter, a configuration key or another plugin hands over in a shape the module did not ask for.
 */

beforeEach(function (): void {
    WordPress::boot();
    WordPress::bootWooCommerce();
});

function lookupInUse(): object
{
    Filterer::$active = true;
    LookupDataStore::$regenerating = false;

    return new class
    {
        public function get(string $class): object
        {
            return new $class;
        }
    };
}

/** Every filter answers `$answer` on that hook, and what it was given elsewhere. */
function fakeFilter(string $filtered, mixed $answer): void
{
    WordPress::fake('apply_filters', static fn (string $hook, mixed $value): mixed => $hook === $filtered ? $answer : $value);
}

it('casts a scalar as PHP does, and falls back on anything else', function (): void {
    expect([Scalar::asInt('12 items', 3), Scalar::asInt(false, 3), Scalar::asInt(null, 3), Scalar::asInt([], 3)])
        ->toBe([12, 0, 3, 3])
        ->and([Scalar::asString(12, 'x'), Scalar::asString('', 'x'), Scalar::asString(null, 'x'), Scalar::asString([], 'x')])
        ->toBe(['12', '', 'x', 'x']);
});

it('keeps the named entries of a value, and finds none in anything but an array', function (): void {
    expect([NamedEntries::of(['a' => 1, 7 => 2]), NamedEntries::of('junk')])->toBe([['a' => 1], []]);
});

it('keeps the page size of WooCommerce when the loop filter answers no number', function (): void {
    WordPress::fake('wc_get_default_products_per_row', 4);
    WordPress::fake('wc_get_default_product_rows_per_page', 3);
    fakeFilter('loop_shop_per_page', null);

    expect(PageSize::forProducts())->toBe(12);
});

it('keeps the excerpt length of WordPress when the filter answers no number', function (): void {
    fakeFilter('excerpt_length', null);
    WordPress::fake('strip_shortcodes', static fn (string $markup): string => $markup);
    $asked = [];
    WordPress::fake('wp_trim_words', static function (string $text, int $words) use (&$asked): string {
        $asked[] = $words;

        return $text;
    });
    $inner = new class implements CardProjector
    {
        public function project(WP_Post $post): array
        {
            return [];
        }
    };

    new SummaryCardProjector($inner, new PostText)->project(new WP_Post(['post_content' => 'Hello']));

    expect($asked)->toBe([55]);
});

it('sorts as an unset shop does when the default sort filter answers no text', function (): void {
    WordPress::fake('get_option', 'price');
    fakeFilter('woocommerce_default_catalog_orderby', null);

    expect(new WooCommerceDefaultSort()->expressions())->toBe(CatalogOrderSetting::of('menu_order')->expressions());
});

it('keeps its own limits when the configuration holds something that is no number', function (): void {
    WordPress::$config['meilifacets.engine.reachable_hits'] = [];
    WordPress::$config['meilifacets.engine.max_facet_values'] = [];
    new SearchServiceProvider(app())->register();

    $limits = app()->make(EngineLimits::class);

    expect([$limits->reachableHits, $limits->maxFacetValues])
        ->toBe([EngineLimits::DEFAULT_REACHABLE_HITS, EngineLimits::DEFAULT_MAX_FACET_VALUES]);
});

it('reads a browser address that is no text as unset', function (): void {
    WordPress::$config['meilifacets.browser.url'] = ['https://search.example.test'];
    WordPress::$config['meilifacets.browser.key'] = ['search-only'];
    WordPress::fake('get_option', static fn (string $key, mixed $default = null): mixed => $default);
    WordPress::fake('home_url', 'https://example.test');
    WordPress::fake('is_multisite', false);
    new SearchServiceProvider(app())->register();

    $connection = app()->make(BrowserConnection::class);

    expect([$connection->url, $connection->key])->toBe(['', '']);
});

it('keeps its own eager count when the configuration holds something that is no number', function (): void {
    WordPress::$config['meilifacets.card.eager'] = [];
    new RenderingServiceProvider(app())->register();

    expect(app()->make(CardSettings::class))->toEqual(new CardSettings(CardSettings::DEFAULT_EAGER));
});

it('keeps its own image size when the configuration holds something that is no text', function (): void {
    WordPress::$config['meilifacets.card.image_size'] = ['large'];
    WordPress::fake('get_option', static fn (string $key, mixed $default = null): mixed => $default);
    WordPress::fake('get_the_title', 'T');
    WordPress::fake('get_permalink', 'https://example.test/p');
    WordPress::fake('get_post_thumbnail_id', 9);
    $sizes = [];
    WordPress::fake('wp_get_attachment_image_src', static function (int $id, string $size) use (&$sizes): false {
        $sizes[] = $size;

        return false;
    });
    WordPress::fake('wc_get_product', false);
    WordPress::fake('strip_shortcodes', static fn (string $markup): string => $markup);
    WordPress::fake('wp_trim_words', static fn (string $text): string => $text);
    new IndexingServiceProvider(app())->register();

    app()->make(CardProjector::class)->project(new WP_Post);

    expect(array_unique($sizes))->toBe(['medium']);
});

it('reads a request whose query is no array as an empty one', function (): void {
    WordPress::$query = null;
    fakeFilter(ListingPage::FILTER, true);
    WordPress::fake('is_paged', false);

    expect(new IndexingPolicy(new UrlParameters([]), new ListingPage)->isSecondaryView())->toBeFalse();
});

it('reads the page of a listing off a request whose query is no array', function (): void {
    WordPress::$query = null;
    WordPress::fake('get_query_var', '2');
    $registry = new ListingRegistry(new Container);
    $registry->add(new FakeListing);
    $parameters = new UrlParameters([]);
    $current = new CurrentListing(
        $registry,
        new ListingSearch(new FakeSearchEngine, new DisjunctiveFacetCounter),
        new StateReader($parameters),
        new FacetValues(new FakeTermLabels, new FakeTermScope, new FakeDefaultTerms),
        $parameters,
        new EngineLimits(1000),
    );

    expect($current->onlyOne()->state()->page)->toBe(2);
});

it('reads a query string that is no text as an empty one', function (): void {
    WordPress::$queryString = ['s=lamp'];
    $address = new PageAddress(new ReservedParameters, new UrlParameters([]));

    expect($address->pairsWithout([]))->toBe([]);
});

it('gives a variation price that is no number to nobody', function (): void {
    WordPress::fake('update_meta_cache', null);
    WordPress::fake('_prime_post_caches', null);
    WordPress::fake('get_post_meta', '');
    WordPress::fake('wc_format_decimal', static fn (mixed $value): string => (string) $value);
    $variations = [new WC_Product_Variation(['id' => 11]), new WC_Product_Variation(['id' => 12])];
    WordPress::fake('wc_get_product', new WC_Product_Variable(['prices' => [11 => '', 12 => '30'], 'variations' => $variations]));

    $range = new ProductPriceProjector()->project(new WP_Post);
    $variants = new ProductVariants(new EmptyVariantFields, new WordPressTermHierarchy, 'medium')->project(new WP_Post);

    expect([$range['min'], $range['max']])->toBe([30.0, 30.0])
        ->and(array_column($variants, 'price'))->toBe([30.0]);
});

it('leaves out a variation attribute whose slug is no text', function (): void {
    WordPress::fake('_prime_post_caches', null);
    WordPress::fake('taxonomy_is_product_attribute', true);
    $variation = new WC_Product_Variation(['id' => 1, 'attributes' => ['pa_size' => ['m']]]);
    WordPress::fake('wc_get_product', new WC_Product_Variable(['prices' => [1 => '5'], 'variations' => [$variation]]));

    $variants = new ProductVariants(new EmptyVariantFields, new WordPressTermHierarchy, 'medium')->project(new WP_Post);

    expect($variants[0]['facets'])->toBe([]);
});

it('counts an answer of the engine that is no array as missing', function (): void {
    $client = new class extends Client
    {
        public function __construct() {}

        public function multiSearch(array $queries = [], ?MultiSearchFederation $federation = null): array
        {
            return ['results' => ['junk']];
        }
    };

    new MeilisearchEngine($client, 'posts')->multiSearch(['results' => []]);
})->throws(EngineUnavailable::class);

it('lists every attribute, and reports, when the global $wpdb is not a wpdb', function (): void {
    WordPress::fake('wc_get_attribute_taxonomy_names', ['pa_color', 7]);
    WordPress::fake('wc_get_container', lookupInUse());
    unset($GLOBALS['wpdb']);
    $GLOBALS['wpdb'] = new class
    {
        public function prepare(string $query): string
        {
            return $query;
        }

        /** @return list<string> */
        public function get_col(): array
        {
            return [];
        }
    };

    expect(new VariationTaxonomies()->all())->toBe(['pa_color'])
        ->and(array_column(WordPress::$log, 0))->toContain('report');
});

it('refuses a post type whose label is no text, and names the label', function (): void {
    $type = new WP_Post_Type;
    $type->labels = (object) ['name' => null, 'all_items' => 'All books'];
    WordPress::fake('get_post_type_object', $type);
    WordPress::fake('get_object_taxonomies', []);
    WordPress::fake('get_post_type_archive_link', false);

    $searchOn = new AttributesToSearchOn(new class implements SearchableAttributes
    {
        public function all(): array
        {
            return ['post_title'];
        }
    });

    new SearchableTypeFactory($searchOn)->make('book', [], []);
})->throws(SearchTypeRefused::class, 'no "name" label');

it('reads no query var off a global $wp that is not a WP', function (): void {
    $GLOBALS['wp'] = (object) ['public_query_vars' => ['s']];

    expect(new ReservedParameters()->wordPress())->toBe([]);
});

it('keeps the declared query vars when their filter answers no list, and only names', function (mixed $filtered, array $expected): void {
    $GLOBALS['wp'] = new WP(['s']);
    WordPress::fake('did_action', static fn (string $hook): int => $hook === 'init' ? 1 : 0);
    fakeFilter('query_vars', $filtered);

    expect(new ReservedParameters()->wordPress())->toBe($expected);
})->with([
    'no list' => [null, ['s']],
    'a list holding something else' => [['p', 4, null], ['p']],
]);
