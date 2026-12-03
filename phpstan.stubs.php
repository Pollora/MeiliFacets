<?php

/**
 * What the host application provides and the module is analysed without. PHPStan reads these declarations
 * (`scanFiles`); nothing loads or runs this file.
 *
 * Each signature is copied from the source named above it, PHPDoc types included. A class lists only the members the
 * module reaches, so a new use of another one is reported until it is copied here.
 */

declare(strict_types=1);

// laravel/framework v13.45.0, src/Illuminate/Foundation/helpers.php

namespace {
    use Illuminate\Config\Repository;
    use Illuminate\Contracts\Support\Arrayable;
    use Illuminate\Contracts\View\Factory;
    use Illuminate\Contracts\View\Factory as ViewFactory;
    use Illuminate\Contracts\View\View;
    use Illuminate\Contracts\View\View as ViewContract;
    use Illuminate\Foundation\Application;
    use Illuminate\Http\Request;
    use Yoast\WP\SEO\Main;

    /**
     * @template TClass of object
     *
     * @param  string|class-string<TClass>|null  $abstract
     * @return ($abstract is class-string<TClass> ? TClass : ($abstract is null ? Application : mixed))
     */
    function app($abstract = null, array $parameters = []) {}

    /**
     * @param  string  $path
     * @param  bool|null  $secure
     */
    function asset($path, $secure = null): string {}

    /**
     * @param  array<string, mixed>|string|null  $key
     * @param  mixed  $default
     * @return ($key is null ? Repository : ($key is string ? mixed : null))
     */
    function config($key = null, $default = null) {}

    /**
     * @param  string  $path
     */
    function public_path($path = ''): string {}

    /**
     * @param  Throwable|string  $exception
     */
    function report($exception): void {}

    /**
     * @param  list<string>|string|null  $key
     * @param  mixed  $default
     * @return ($key is null ? Request : ($key is string ? mixed : array<string, mixed>))
     */
    function request($key = null, $default = null) {}

    /**
     * @template TValue
     * @template TFallback
     *
     * @param  callable(): TValue  $callback
     * @param  (callable(Throwable): TFallback)|TFallback  $rescue
     * @param  bool|callable(Throwable): bool  $report
     * @return TValue|TFallback
     */
    function rescue(callable $callback, $rescue = null, $report = true) {}

    /**
     * @param  string|null  $view
     * @param  Arrayable|array  $data
     * @param  array  $mergeData
     * @return ($view is null ? Factory : View)
     */
    function view($view = null, $data = [], $mergeData = []): ViewFactory|ViewContract {}

    // nwidart/laravel-modules 13.3.0, src/helpers.php
    function module_path(string $name, string $path = ''): string {}

    // Yoast SEO 28.3, src/functions.php
    /**
     * @return Main
     */
    function YoastSEO() {}
}

// laravel/framework v13.45.0, src/Illuminate/Foundation/Application.php. The real class implements more interfaces.

namespace Illuminate\Foundation {
    use Illuminate\Container\Container;

    class Application extends Container implements \Illuminate\Contracts\Foundation\Application
    {
        /**
         * @return string
         */
        public function getLocale() {}
    }
}

// laravel/framework v13.45.0, src/Illuminate/Http/Request.php; `query()` and `server()` come from its
// Concerns/InteractsWithInput.php trait.

namespace Illuminate\Http {
    use Illuminate\Contracts\Support\Arrayable;

    class Request extends \Symfony\Component\HttpFoundation\Request implements \ArrayAccess, Arrayable
    {
        /**
         * @param  string|null  $key
         * @param  string|array|null  $default
         * @return string|array|null
         */
        public function query($key = null, $default = null) {}

        /**
         * @param  string|null  $key
         * @param  string|array|null  $default
         * @return string|array|null
         */
        public function server($key = null, $default = null) {}
    }
}

// laravel/framework v13.45.0, src/Illuminate/Foundation/Http/Kernel.php

namespace Illuminate\Foundation\Http {
    class Kernel implements \Illuminate\Contracts\Http\Kernel
    {
        /**
         * @param  string  $middleware
         * @return $this
         */
        public function pushMiddleware($middleware) {}
    }
}

// symfony/http-foundation v8.1.11: Request.php, Response.php, HeaderBag.php, ResponseHeaderBag.php

namespace Symfony\Component\HttpFoundation {
    class Request {}

    class Response
    {
        public ResponseHeaderBag $headers;

        /**
         * @return $this
         *
         * @throws \InvalidArgumentException
         */
        public function setStatusCode(int $code, ?string $text = null): static {}
    }

    class HeaderBag
    {
        /**
         * @param  string|string[]|null  $values
         */
        public function set(string $key, string|array|null $values, bool $replace = true): void {}

        public function remove(string $key): void {}
    }

    class ResponseHeaderBag extends HeaderBag {}
}

// Yoast SEO 28.3, src/main.php

namespace Yoast\WP\SEO {
    use Yoast\WP\SEO\Surfaces\Helpers_Surface;
    use Yoast\WP\SEO\Surfaces\Meta_Surface;

    /**
     * @property Meta_Surface $meta
     * @property Helpers_Surface $helpers
     */
    class Main
    {
        /**
         * Declared on the parent class, lib/abstract-main.php.
         *
         * @param  string  $property
         * @return mixed
         */
        public function __get($property) {}
    }
}

// Yoast SEO 28.3, src/surfaces/meta-surface.php and src/surfaces/helpers-surface.php

namespace Yoast\WP\SEO\Surfaces {
    use Yoast\WP\SEO\Helpers\Options_Helper;
    use Yoast\WP\SEO\Helpers\Pagination_Helper;
    use Yoast\WP\SEO\Surfaces\Values\Meta;

    class Meta_Surface
    {
        /**
         * @return Meta
         */
        public function for_current_page() {}
    }

    /**
     * @property Options_Helper $options
     * @property Pagination_Helper $pagination
     */
    class Helpers_Surface
    {
        /**
         * @param  string  $helper
         * @return mixed
         */
        public function __get($helper) {}
    }
}

// Yoast SEO 28.3, src/surfaces/values/meta.php

namespace Yoast\WP\SEO\Surfaces\Values {
    use Yoast\WP\SEO\Models\Indexable;

    /**
     * @property string $canonical
     * @property Indexable $indexable
     * @property mixed $permalink Not declared by the class: `__get()` forwards it to the presentation.
     */
    class Meta
    {
        /**
         * @param  string  $name
         * @return mixed
         */
        public function __get($name) {}
    }
}

// Yoast SEO 28.3, src/models/indexable.php

namespace Yoast\WP\SEO\Models {
    /**
     * @property string $permalink
     * @property string $canonical
     */
    class Indexable
    {
        /**
         * Declared on the parent class, lib/model.php.
         *
         * @param  string  $property
         * @return mixed
         */
        public function __get($property) {}
    }
}

// Yoast SEO 28.3, src/helpers/options-helper.php and src/helpers/pagination-helper.php

namespace Yoast\WP\SEO\Helpers {
    class Options_Helper
    {
        /**
         * @return string
         */
        public function get_title_separator() {}
    }

    class Pagination_Helper
    {
        /**
         * @param  string  $url
         * @param  string  $page
         * @param  bool  $add_pagination_base
         * @param  string  $pagination_query_name
         * @return string
         */
        public function get_paginated_url($url, $page, $add_pagination_base = true, $pagination_query_name = 'page') {}

        /**
         * @return int
         */
        public function get_current_archive_page_number() {}
    }
}

// WooCommerce 11.0.1, src/Internal/ProductAttributesLookup/Filterer.php and LookupDataStore.php

namespace Automattic\WooCommerce\Internal\ProductAttributesLookup {
    class Filterer
    {
        /**
         * @return bool
         */
        public function filtering_via_lookup_table_is_active() {}
    }

    class LookupDataStore
    {
        /**
         * @return bool
         */
        public function regeneration_is_in_progress() {}

        /**
         * @return string
         */
        public function get_lookup_table_name() {}
    }
}
