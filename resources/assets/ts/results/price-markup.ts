/** The elements WooCommerce writes a price with: `wc_price()`, the sale price, the range, the tax label and suffix. */
const KEPT_ELEMENTS: ReadonlySet<string> = new Set(['bdi', 'del', 'ins', 'small', 'span'])
/** `aria-hidden` hides the visual price WooCommerce doubles with a text for screen readers. */
const KEPT_ATTRIBUTES: ReadonlySet<string> = new Set(['aria-hidden', 'class', 'translate'])
/** What these hold is not text a visitor reads. */
const DROPPED_ELEMENTS: ReadonlySet<string> = new Set([
    'iframe', 'math', 'noscript', 'object', 'script', 'style', 'svg', 'template', 'textarea',
])

/** Rebuilds a price's markup from an allow list: any other element gives way to what it holds. */
export class PriceMarkup {
    #document: Document

    constructor(document: Document) {
        this.#document = document
    }

    nodesOf(markup: string) {
        // A template's content is inert: nothing in it loads or runs while it is read.
        const inert = this.#document.createElement('template')

        inert.innerHTML = markup

        return this.#copiesOf(inert.content)
    }

    #copiesOf(parent: ParentNode): Node[] {
        return [...parent.childNodes].flatMap((node) => this.#copyOf(node))
    }

    #copyOf(node: ChildNode): Node[] {
        if (node.nodeType === Node.TEXT_NODE) {
            return [this.#document.createTextNode((node as Text).data)]
        }

        return node.nodeType === Node.ELEMENT_NODE ? this.#copyOfElement(node as Element) : []
    }

    #copyOfElement(element: Element) {
        if (DROPPED_ELEMENTS.has(element.localName)) {
            return []
        }

        const held = this.#copiesOf(element)

        return KEPT_ELEMENTS.has(element.localName) ? [this.#rebuilt(element, held)] : held
    }

    #rebuilt(element: Element, held: Node[]) {
        const copy = this.#document.createElement(element.localName)

        for (const { name, value } of element.attributes) {
            if (KEPT_ATTRIBUTES.has(name)) {
                copy.setAttribute(name, value)
            }
        }

        copy.append(...held)

        return copy
    }
}
