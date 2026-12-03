<?php

declare(strict_types=1);

namespace Modules\MeiliFacets\View;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Rebuilds a price's markup from an allow list: any other element gives way to what it holds. The twin of
 * `results/price-markup.ts`, held to it by `tests/price-markup-cases.json`.
 */
final readonly class PriceMarkup
{
    /** The elements WooCommerce writes a price with: `wc_price()`, the sale price, the range, the tax label and suffix. */
    private const array KEPT_ELEMENTS = ['bdi', 'del', 'ins', 'small', 'span'];

    /** `aria-hidden` hides the visual price WooCommerce doubles with a text for screen readers. */
    private const array KEPT_ATTRIBUTES = ['aria-hidden', 'class', 'translate'];

    /** What these hold is not text a visitor reads. */
    private const array DROPPED_ELEMENTS = [
        'iframe', 'math', 'noscript', 'object', 'script', 'style', 'svg', 'template', 'textarea',
    ];

    private const string HOLDER = 'div';

    private HTMLDocument $document;

    public function __construct()
    {
        $this->document = HTMLDocument::createEmpty();
    }

    public function htmlOf(string $markup): string
    {
        $read = $this->document->createElement(self::HOLDER);
        $read->innerHTML = $markup;

        $written = $this->document->createElement(self::HOLDER);
        $written->append(...$this->copiesOf($read));

        return $written->innerHTML;
    }

    /**
     * @return list<Node>
     */
    private function copiesOf(Element $parent): array
    {
        $copies = [];

        foreach ($parent->childNodes as $node) {
            array_push($copies, ...$this->copyOf($node));
        }

        return $copies;
    }

    /**
     * @return list<Node>
     */
    private function copyOf(Node $node): array
    {
        if ($node instanceof Text) {
            return [$this->document->createTextNode($node->data)];
        }

        return $node instanceof Element ? $this->copyOfElement($node) : [];
    }

    /**
     * @return list<Node>
     */
    private function copyOfElement(Element $element): array
    {
        if (in_array($element->localName, self::DROPPED_ELEMENTS, true)) {
            return [];
        }

        $held = $this->copiesOf($element);

        return in_array($element->localName, self::KEPT_ELEMENTS, true) ? [$this->rebuilt($element, $held)] : $held;
    }

    /**
     * @param  list<Node>  $held
     */
    private function rebuilt(Element $element, array $held): Element
    {
        $copy = $this->document->createElement($element->localName);

        foreach ($element->attributes as $attribute) {
            if (in_array($attribute->name, self::KEPT_ATTRIBUTES, true)) {
                $copy->setAttribute($attribute->name, $attribute->value);
            }
        }

        $copy->append(...$held);

        return $copy;
    }
}
