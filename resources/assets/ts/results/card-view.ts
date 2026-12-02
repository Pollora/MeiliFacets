import { CardFieldValue } from './card-field-value.ts'
import { CardBinding } from './card-binding.ts'
import { PriceMarkup } from './price-markup.ts'
import { ID_FIELD, VariantChoice } from './variant-choice.ts'

import type { Contract } from '../shared/contract.ts'
import type { Card } from '../shared/description.ts'
import type { SearchHit } from '../shared/search-client.ts'

/** Writes one projected card into a node the theme rendered. */
export class CardView {
    #contract: Contract

    constructor(contract: Contract) {
        this.#contract = contract
    }

    static fieldsOf(hit: SearchHit, choice = new VariantChoice()): Card {
        const id = hit.parent_id ?? hit.ID

        return choice.shown(id === undefined ? { ...hit.card } : { ...hit.card, [ID_FIELD]: id })
    }

    /** A copy of the template's first node, filled; nothing when the template holds no element. */
    stamp(template: HTMLTemplateElement, card: Card) {
        const node = template.content.firstElementChild?.cloneNode(true)

        return node instanceof Element ? [this.show(node, card)] : []
    }

    show(node: Element, card: Card) {
        new CardBinding(card).apply(node)
        this.#markup(this.#contract.one('price', node), card.price)

        return node
    }

    /**
     * WooCommerce formats a price with markup, and the server escaped it once
     * already: writing it as text would show the tags.
     */
    #markup(node: Element | null, value: unknown) {
        const markup = new CardFieldValue(value).text

        if (markup === '') {
            node?.remove()
        } else if (node !== null) {
            node.replaceChildren(...new PriceMarkup(node.ownerDocument).nodesOf(markup))
        }
    }
}
