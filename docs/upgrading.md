# Upgrading

This page lists, for each release, what a project has to change when it updates MeiliFacets. The full list of
changes is in the [changelog](../CHANGELOG.md).

0.1.0 was the first release, a beta; 0.2.0 is the second; 0.2.1 is the third; 0.2.2 is the fourth; 0.2.3 is the fifth;
0.2.4 is the sixth; 0.3.0 is the seventh; 0.4.0 is the eighth; 0.5.0 is the ninth; 0.6.0 is the tenth; 0.7.0 is the
eleventh.

## 0.7.0

- **Require `pollora/meilifacets:^0.7`**: `composer require pollora/meilifacets:^0.7 -W`. Below 1.0, `^0.6` does not
  reach 0.7.
- **MeiliScout is now `pollora/meiliscout`** (2.8 or later, 3.x included); the module requires it in place of `amphibee/meiliscout`.
  Same plugin, same folder, nothing to re-index. A project that requires the old name itself swaps it:
  `composer remove amphibee/meiliscout --no-update`, then `composer require pollora/meiliscout:^2.8 -W`.
- **Run `php artisan module:publish MeiliFacets`, then clear the page cache.** The browser script changed.
- **A price that carries more than WooCommerce's own markup** (a link or an image in the price display suffix, a
  plugin adding `style` or `data-*` to the price) loses it in every card, from the first render. Clearing the page cache
  is enough, nothing to re-index. See [The card rules](customising/card.md#rules).

## 0.6.0

- **Require `pollora/meilifacets:^0.6`**: `composer require pollora/meilifacets:^0.6 -W`. Below 1.0, `^0.5` does not
  reach 0.6.
- **Run `wp meiliscout index` again** (it writes the settings and re-indexes the products) if the
  shop's default sorting is « Popularity (sales) » or « Average rating »: the products now carry
  `total_sales`, `average_rating` and `rating_count`, and the index declares them and `ID` sortable. Until then, these
  two sortings fail like any sort on a field that is not sortable.
- **Run `php artisan module:publish MeiliFacets`**: the browser script changed. Clear the page cache too.

## 0.5.0

- **Require `pollora/meilifacets:^0.5`**: `composer require pollora/meilifacets:^0.5 -W`. Below 1.0, `^0.4` does not
  reach 0.5.
- **Run `php artisan module:publish MeiliFacets`, then clear the page cache.** The browser script changed, and the
  cached listing pages still carry the old pagination buttons, which it no longer follows. An address in `?pg=N` now
  shows the first page.
- **Turn permalinks on** if the site runs on "Plain": `php artisan meilifacets:check-parameters` now fails without
  them.
- **A theme that copied `components/listing/pagination.blade.php`** replaces its `<button type="button" value="N">`
  with `<a href="{{ $linkTo(N) }}">`, keeping the `data-meili` hooks and `{{ $scrollMark() }}` on the `<nav>`, and
  printing no `href` on an empty slot. A copy left with buttons renders controls that do nothing.
- **A project on an SEO plugin other than Yoast SEO** (Rank Math, SEOPress…) binds its own `PageMetadata` for the
  title and the canonical of a page the client turns to; without it, they stay those of the page loaded. See
  [The title and the canonical of a turned page](listing/results-sort-pagination.md#the-title-and-the-canonical-of-a-turned-page).
- **Nine classes moved namespace**, unchanged otherwise; update the `use` statements and any container binding:
  - `Search\FilterExpression`, `Search\PublishedPosts`, `Search\VisibleProducts` → `Listing\…`;
  - `SiteSearch\SearchableType`, `SiteSearch\NoFieldToSearch` → `Listing\…`;
  - `Search\EngineUnavailable` → `Contracts\EngineUnavailable`;
  - `Listing\CurrentListing` → `Http\CurrentListing`, now bound by `RenderingServiceProvider`;
  - `Listing\ResolvedListing` → `Search\ResolvedListing`.
- **A project class calling `ListingPage::markAsCurrent()`** passes the listing it renders:
  `markAsCurrent($listing)`. The `meilifacets/is_listing_page` filter is unchanged.
- **A copied view or a project class calling `ResolvedListing`** follows its smaller surface:
  - plain state is read on `$listing->state()`: `currentSort()` → `state()->sort`, `typedTerm()` → `state()->query`,
    `askedPrice()` → `state()->price`, `isPristine()`, `activeFilterCount()` and `priceFilterCount()` →
    `state()->isPristine()`…;
  - placement is on `$listing->placement()`: `placeFacet($filter, $kind)` → `placeFilter()` for a declaration or
    `placeNamed()` for a name, `remainingFacets()` → `remainingFilters()`, and `placeSort()`, `startRow()`, `endRow()`,
    `isBeyondRow()`, `placedFilterCount()`, and `shownFilterCountSince()` → `catalogFilterCountSince()`, which counts
    the filters of the whole catalogue; a copy of
    `components/listing/facets.blade.php` loops on `$remainingFilters()`;
  - URL names come from `Modules\MeiliFacets\Support\UrlParameters`, injected: `parameterFor($taxonomy)` →
    `for($taxonomy)`, `parameterForReserved($parameter)` → `reserved($parameter)`;
  - `ResolvedListing::CARD` is `View\Components\Listing\Card::COMPONENT`, and `cardComponent()` returns `null` when
    the listing declares no card of its own.

## 0.4.0

- **Require `pollora/meilifacets:^0.4`, which brings MeiliScout 2.6.1**: `composer require pollora/meilifacets:^0.4 -W`.
  Below 1.0, `^0.3` does not reach 0.4.
- **Run `php artisan module:publish MeiliFacets`, then clear the page cache.** The browser script changed; until it
  is published, `php artisan meilifacets:check-assets` exits with `1`.
- **Run `wp meiliscout index --clear` once if a selected taxonomy is registered only in the admin.** Before
  MeiliScout 2.6.1, a full indexation from WP-CLI then left the taxonomies index empty, and `get_terms()` ran on
  MySQL. `wp meiliscout index` now names such a taxonomy in a `Warning:` and leaves it out: unselect it in
  MeiliScout › Content › Taxonomies unless the search needs it.
- **Update the imports of the moved classes.** The WooCommerce indexing classes are in
  `Modules\MeiliFacets\Indexing\WooCommerce` (for instance `Indexing\ProductStock` is
  `Indexing\WooCommerce\ProductStock`); a project test using the module's helpers imports them from
  `Modules\MeiliFacets\Tests\Feature\Concerns` (`KeepsTheIndexOut`…).
- **Rename the calls**, if the project makes them: `Facet::presentedAs()` to `acceptedPresentation()`,
  `TermScope::childrenOf()` to `childrenOfCurrentTerm()` (a project implementing `TermScope` renames its method),
  `PriceBound::of($range)` to `$range->bound($bound)`, `SearchScope::searching($listing)` to
  `QueryPlan::searchScope($listing)`. `ResolvedListing::baseFilter()` now returns a list of clauses; the joined
  expression is `baseFilterExpression()`. `new VariantChoice($selected, $price, …)` becomes
  `new VariantChoice(new ListingState($selected, price: $price), …)`.
- **A `catch (RuntimeException)` around a module component** catches `Listing\PlacementRefused` or
  `Support\NameRefused` instead: both are `LogicException`.
- **Two listings declared under the same name**: the second one is now left out and reported in the log. Give each
  its own name.
- **A theme that copied `components/listing/results.blade.php`** adds `<x-meilifacets::listing.unavailable
  when-search-fails />` above the results to show the outage message when a search fails in the browser; without it,
  the grid keeps its last results. A copy of `components/listing/price/fields.blade.php` replaces
  `$handle->bound->of($bounds)` with `$bounds->bound($handle->bound)`: `PriceBound::of()` is removed, and the page fails.

## 0.3.0

- **Require `pollora/meilifacets:^0.3`, which brings MeiliScout 2.5.1.** Below 1.0, `^0.2` does not reach 0.3. A
  project that requires `amphibee/meiliscout:dev-feat/meilifacets` itself, as the installation of earlier versions
  asked, removes that constraint from its `composer.json` first, then runs `composer require pollora/meilifacets:^0.3 -W`.
  MeiliScout 2.5.1 adds `symfony/http-client` and `nyholm/psr7` to the project.
- **Give the search key access to the prefixed indexes before indexing.** Since MeiliScout 2.0, an index name
  starts with a prefix, `MEILI_INDEX_PREFIX` or the site's domain: on `shop.example.com`, `shop_example_com_posts`. The key in
  `MEILI_SEARCH_KEY` searches for PHP and for the browser alike; a key restricted to `posts` gets a `403` on the new
  index, and the listing answers `503`. A key's indexes cannot be changed: create a search-only key on
  `<prefix>*` (and on `posts` while the migration is pending), then replace `MEILI_SEARCH_KEY`. The prefix differs
  from one environment to the next.
- **Then run a full indexation**, `wp meiliscout index --clear`. Until it is done, MeiliScout and the module keep
  searching the index built by MeiliScout 1. Once done, `wp meiliscout delete-legacy-indexes` removes it.
- MeiliScout serves `WP_Query` and `get_terms()` from the same index when its query integration is on (off by
  default). With the module's narrowed `displayedAttributes`, `get_terms()` with `object_ids` and `WP_Query` with
  `fields => 'id=>parent'` run on MySQL, as do `search_columns` on the excerpt or the content. To have them served by
  Meilisearch, add `taxonomies` and `post_parent` to `meilifacets.displayed_attributes`, knowing the search key can
  then read them.
- MeiliScout's suggestion field (2.5, off until a field is declared) reads `post_title` and `thumbnail`, which the
  module does not display: its suggestions would come back without a title or an image. It is not supported alongside
  the module; the module's site search covers the same need.

## 0.2.4

- **The drawer's « Filters » and the site search section's label are no longer headings**, but `<p>` elements: they
  sat outside the page's outline, the search sections even before its `<h1>`. A theme stylesheet that selected them
  as `h2` selects them by their class (`meilifacetsDrawerTitle`, `meilifacetsSearchHeading`) or their hook. The card
  keeps its heading, at the level its `heading` attribute sets.
- **The `heading` attribute of `<x-meilifacets::listing.drawer>` is removed.** Drop it: left in place, it lands in the
  attribute bag and is written as is on the drawer's `<div>`. A view override of `listing/drawer` that wrote
  `$heading` copies the view again.
- **`<x-meilifacets::listing.active-values>` renders a `<div>`**, holding a visually hidden « Active filters » and the
  `<ul>` of pills: an attribute bag lands on the `<div>`. A view override keeps the `<template>` inside the element
  that holds the pills.
- **Run `php artisan module:publish MeiliFacets`**: the stylesheets and the browser script changed.

## 0.2.3

- **Run `wp meiliscout index` once.** The product listing now follows WooCommerce's « Default product sorting », and
  `menu_order`, the default sorting's field, is sortable only once the index settings are written. Until then, every
  product search fails with the listing's unavailable message.
- **Run `php artisan module:publish MeiliFacets`.** The browser script changed: until it is published, a visitor who
  changes page gets the engine's order instead of the default one. Clear the page cache too, for the same reason.
- **The shop's first page changes order** when no sort is chosen: it was the indexing order, it is now the one
  chosen under Appearance › Customize › WooCommerce › Product Catalog › Default product sorting. « Popularity » and
  « Average rating » are no longer offered there; a shop set on one of them keeps the indexing order until another
  sorting is picked.
- **A project that builds `ProductListing` by hand** passes a `WooCommerceDefaultSort` after `VariationTaxonomies`.
- **A theme that copied `components/listing/results.blade.php`** copies it again: the old copy passes `card` to the
  card, and the page fails.
- **`<x-meilifacets::listing.card-template>` is removed**: write
  `<x-meilifacets::listing.card :binding="Modules\MeiliFacets\View\CardBinding::template()" />`.
- **`<x-meilifacets::listing.card>` takes a `binding`, no longer a `card`**: write
  `:binding="Modules\MeiliFacets\View\CardBinding::of($card)"` where `:card="$card"` was. A view override of
  `listing/card.blade.php` changes nothing: it already read `$binding`. A class extending `Listing\Card` calls
  `parent::__construct($binding, $heading, $priority)`: `prepare()` is gone.
- **With several listings, the `name` of a component inside a named root can go**: it belongs to the root's listing.
  Nothing breaks if it stays.
- **`meilifacets.drawer.row_limit` becomes `meilifacets.drawer.row.limit`**, with no alias: a published config that
  keeps the old key falls back to the default limit, 5. Move the value under `'drawer' => ['row' => ['limit' => …]]`.
- **`data-apply` moves to the listing root.** A theme rule on `.meilifacetsFacets[data-apply]` names the root instead:
  `[data-listing][data-apply="submit"] …`. A copied `components/listing/facets.blade.php` no longer receives `$applyMode`:
  copy it again.
- **A theme that copied `components/listing/drawer.blade.php`** copies it again: the old copy calls `$isSideSheet()`,
  which is gone, and the page fails. The drawer now carries `data-overflow` from the server; `data-side-sheet` is set
  by the client, so a theme rule on `[data-side-sheet]` keeps working with JavaScript. A copied
  `components/listing/facet.blade.php` or `price.blade.php` keeps working, but its filters are never put behind
  « Show more »: copy it again to use `row-overflow="show-more"`.
- **A card rendered outside a listing** builds its binding with `CardBinding::standalone($card)` instead of `of()`:
  the browser console stops naming its `url`, `image` and `price` as misplaced. Its parts lose their `data-meili`
  hooks: a theme rule on one of them targets a class of the theme's own.

## 0.2.2

- **Update Pollora to 13.35.3 or later first.** The module now declares a conflict with `pollora/framework` below
  13.35.3: run `composer update pollora/framework laravel/framework --with-dependencies` before updating the module.
  From then on, Plugins › Modules, Site Health and `php artisan pollora:module:outdated` say when a newer
  MeiliFacets is available.
- **Past 5 filters, the desktop row becomes a side sheet.** A page that loads with more filters in its drawer shows
  the « Filters » button on wide screens too. To keep the row, raise `meilifacets.drawer.row_limit`, or the drawer's
  `row-limit` on one template ([Mobile drawer and filter bar](listing/drawer.md#past-the-row-limit)).
- **A copied `components/listing/facet.blade.php` calls `$isShown()`** in place of `$hasReadableValues()`, which is
  gone: the old call fails the page. A copied `components/listing/price.blade.php` keeps working; `$isShown()` is
  there too.
- **A copied `components/listing/drawer.blade.php`** never turns into a side sheet: copy it again.

## 0.2.1

- **Update Pollora to 13.35 or later first.** The module now declares a conflict with `pollora/framework` below 13.35:
  run `composer update pollora/framework laravel/framework --with-dependencies` before updating the module. Under
  Pollora 13.34.3 and later, the previous release declares no listing at all.

## 0.2.0

- **Update MeiliScout first.** The module now implements MeiliScout's `HasDependentDocuments` and fires
  `meiliscout/reindex_post`: run `composer update amphibee/meiliscout` before updating the module, or the indexable
  fails to load.
- **Reindex, then publish; same contract.** `Contract::VERSION` is unchanged. Every listing with a facet on a variation
  attribute counts it on `document_kind` and `parent_id`, filtered or not, and the engine refuses those queries until
  the new settings are pushed: run `wp meiliscout index --clear` right after deploying the code, before it serves a
  page, or those listings answer with the outage view until it is done. It also writes one document per variant, under
  the post type `product_variation`: your own queries on `post_type = "product"` keep reading one document per product.
  Then publish the client scripts in `dist/` and the site search stylesheet with `php artisan module:publish
  MeiliFacets`, and clear the page cache: a page cached before the release sends the engine the queries of the old
  client.
- **Robots, canonical and preconnect follow the listing, not the archive.** They applied on every archive and search
  page; they now apply on the pages that render `<x-meilifacets::listing>` before their `<head>`, which a view that
  extends its layout does. A blog archive with no listing loses its `noindex` and its `?pg=N` canonical. If your
  layout prints the `<head>` before the listing, return `true` from `meilifacets/is_listing_page` on those pages. See
  [What search engines see](listing/README.md#what-search-engines-see).
- **If you projected `variants`.** A `variants` list your `CardProjector` returns is now always dropped: only the
  module's is indexed. Remove the code that built it, and move the fields of your own — a size label, a cart link —
  to a `Contracts\VariantFields` you bind. See [Card variants](customising/card.md#card-variants).
- **Reserved card fields.** `variants`, `several_variants` and `out_of_stock` belong to the module. A `variants` or
  `out_of_stock` your `CardProjector` returns is dropped, a variant's fields cannot set any of them, and whenever a
  variant is shown the module clears `several_variants` and `out_of_stock` before setting them again.
- **The default image size of a product card is WooCommerce's.** Products and their variants now default to
  `woocommerce_thumbnail` instead of `medium`; other posts keep `medium`. Set `card.image_size` to keep one size for
  every card, then reindex.
- **Binding attributes leave the cards the server renders.** `data-meili-text`, `data-meili-attr`, `data-meili-class`,
  `data-meili-class-list` and `data-meili-if` are now written in the card `<template>` only. A card rendered with its
  values keeps its values, its classes and its `data-meili` hooks. Search the theme's stylesheets and scripts for
  these attributes: a selector or a script that reads them on a rendered card now finds nothing. Target the card's
  own classes or its `data-meili` hook instead.
- **The canonical of a secondary listing view.** A filtered, sorted, searched or paginated view, still served
  `noindex, follow`, now declares the bare path as its canonical, page number kept, instead of none. Nothing to
  change in a project; watch the indexing status of the bare paths in your Search Console after the release.

## Before any upgrade

- **Overridden views.** A view copied into the theme keeps its old markup when the module changes its own. Compare
  each overridden view with the module's new version.
- **The markup contract.** The listing and the site search check the `data-meili` hooks they need when they start,
  and the root element states the contract version it was rendered for (`data-meili-contract`). When the version
  changes, the client refuses older markup and names what is missing in the browser console. A release that changes
  the contract says so in this page.
- **The index.** A release that changes what is indexed asks for a full reindex: `wp meiliscout index --clear`.
- **Published assets.** Copy the new stylesheet and client into `public/` with
  `php artisan module:publish MeiliFacets`, then clear the page cache.
