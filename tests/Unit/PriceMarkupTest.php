<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\Tests\Unit\PriceMarkup;

use Generator;
use Modules\MeiliFacets\Enums\CardField;
use Modules\MeiliFacets\View\CardBinding;
use Modules\MeiliFacets\View\PriceMarkup;
use ReflectionClassConstant;

// The server half of `tests/price-markup-cases.json`; `tests/ts/card-view.test.ts` writes the same cases in the browser.

const CLIENT = __DIR__.'/../../resources/assets/ts/results/price-markup.ts';

/**
 * @return Generator<string, array{string, string}>
 */
function priceCases(): Generator
{
    /** @var list<array{case: string, price: string, written: string}> $cases */
    $cases = json_decode((string) file_get_contents(__DIR__.'/../price-markup-cases.json'), true, flags: JSON_THROW_ON_ERROR);

    foreach ($cases as ['case' => $case, 'price' => $price, 'written' => $written]) {
        yield $case => [$price, $written];
    }
}

/**
 * @return list<string> the strings of a `Set` the browser's twin declares
 */
function clientList(string $name): array
{
    preg_match('/const '.$name.': ReadonlySet<string> = new Set\(\[(.*?)\]\)/s', (string) file_get_contents(CLIENT), $set);
    preg_match_all("/'([^']+)'/", $set[1] ?? '', $strings);

    return $strings[1];
}

it('writes a card price from the allow list', function (string $price, string $written): void {
    expect(CardBinding::of([CardField::Price->value => $price])->price()->toHtml())->toBe($written);
})->with(priceCases(...));

it('writes a price it already wrote unchanged', function (string $price, string $written): void {
    expect(new PriceMarkup()->htmlOf($written))->toBe($written);
})->with(priceCases(...));

it('allows and drops what the browser does', function (string $list): void {
    $server = new ReflectionClassConstant(PriceMarkup::class, $list)->getValue();

    expect(clientList($list))->not->toBeEmpty()->toBe($server);
})->with(['KEPT_ELEMENTS', 'KEPT_ATTRIBUTES', 'DROPPED_ELEMENTS']);
