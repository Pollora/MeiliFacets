import assert from 'node:assert/strict'
import { describe, it } from 'node:test'

import { CardView } from '../../resources/assets/ts/results/card-view.ts'
import { Contract } from '../../resources/assets/ts/shared/contract.ts'
import { find, listingMarkup, open } from './dom.ts'

const IMAGE = 'https://example.test/creme.jpg'

describe('CardView', () => {
    const shown = (card: Record<string, unknown>) => {
        const { root } = open(listingMarkup())
        const template = find<HTMLTemplateElement>(root, Contract.selector('card-template'))
        const node = find(template.content, Contract.selector('card'))

        return new CardView(new Contract(root)).show(node, card)
    }

    const has = (card: Element, hook: string) => card.querySelector(Contract.selector(hook)) !== null

    it('writes a figure as text', () => {
        assert.equal(find(shown({ title: 12 }), Contract.selector('title')).textContent, '12')
    })

    it('leaves out a title that is not a finite number', () => {
        assert.equal(has(shown({ title: Number.NaN }), 'title'), false)
    })

    it('names an image after the product when its alt text is empty', () => {
        const image = (card: Record<string, unknown>) => find<HTMLImageElement>(shown(card), Contract.selector('image'))

        assert.equal(image({ title: 'Crème Hydratante Riche', image_url: IMAGE, image_alt: '' }).alt, 'Crème Hydratante Riche')
        assert.equal(image({ title: 'Crème', image_url: IMAGE, image_alt: 'Un pot ouvert' }).alt, 'Un pot ouvert')
    })

    it('writes nothing for a field that is neither text nor a figure', () => {
        const card = shown({ title: { fr: 'Crème' }, url: ['https://example.test/creme'], image_url: IMAGE, image_alt: true })

        assert.equal(has(card, 'title'), false)
        assert.equal(find(card, Contract.selector('url')).hasAttribute('href'), false)
        assert.equal(find<HTMLImageElement>(card, Contract.selector('image')).hasAttribute('alt'), false)
    })

    it('leaves out the image and the price a card does not have', () => {
        const card = shown({ title: 'Crème' })

        assert.equal(has(card, 'image'), false)
        assert.equal(has(card, 'price'), false)
    })

    it('writes the price as the markup WooCommerce formatted', () => {
        assert.equal(find(shown({ price: '<bdi>12,00</bdi>' }), Contract.selector('price')).innerHTML, '<bdi>12,00</bdi>')
    })

    const priceOf = (price: string) => find(shown({ price }), Contract.selector('price'))

    /** What WooCommerce 10.9.4 writes, its formatting functions run with a euro after the amount. */
    const amount = (figure: string, hidden = '') => `<span class="woocommerce-Price-amount amount"${hidden}><bdi>${figure}&nbsp;`
        + '<span class="woocommerce-Price-currencySymbol" translate="no">€</span></bdi></span>'
    const hidden = ' aria-hidden="true"'
    const WOOCOMMERCE_PRICES = {
        'a simple product': amount('32,00'),
        'a free product': amount('0,00'),
        'a product on sale': `<del aria-hidden="true">${amount('39,00')}</del> `
            + '<span class="screen-reader-text">Original price was: 39,00&nbsp;€.</span>'
            + `<ins aria-hidden="true">${amount('26,00')}</ins>`
            + '<span class="screen-reader-text">Current price is: 26,00&nbsp;€.</span>',
        'a variable product': `${amount('26,00', hidden)} <span aria-hidden="true">–</span> ${amount('39,00', hidden)}`
            + '<span class="screen-reader-text">Price range: 26,00&nbsp;€ through 39,00&nbsp;€</span>',
        'a price with its tax label': `${amount('10,00')} <small class="woocommerce-Price-taxLabel tax_label">(ex. VAT)</small>`,
        'a price with its suffix': `${amount('10,00')} <small class="woocommerce-price-suffix">incl. VAT</small>`,
    }

    for (const [product, price] of Object.entries(WOOCOMMERCE_PRICES)) {
        it(`keeps the markup of ${product}`, () => {
            assert.equal(priceOf(price).innerHTML, price)
        })
    }

    const HOSTILE_MARKUP = {
        'an image with an error handler': '<img src="x" onerror="alert(1)">',
        'a script': '<script>alert(1)</script>',
        'an SVG with a load handler': '<svg onload="alert(1)"><script>alert(1)</script></svg>',
        'a frame': '<iframe src="javascript:alert(1)"></iframe>',
        'a link to a script': '<a href="javascript:alert(1)"></a>',
        'a form button': '<form action="javascript:alert(1)"><button formaction="javascript:alert(1)"></button></form>',
        'a refresh': '<meta http-equiv="refresh" content="0;url=https://example.test">',
        'a style sheet': '<style>body { display: none }</style>',
    }

    for (const [attack, markup] of Object.entries(HOSTILE_MARKUP)) {
        it(`writes nothing of ${attack} found in a price`, () => {
            assert.equal(priceOf(`<bdi>12</bdi>${markup}`).innerHTML, '<bdi>12</bdi>')
        })
    }

    it('keeps no attribute of a price element but its class, translate and aria-hidden', () => {
        const written = priceOf('<span class="amount" onclick="alert(1)" ONMOUSEOVER="alert(1)" style="x:y" id="a"'
            + ' data-meili="url" href="javascript:alert(1)" translate="no" aria-hidden="true">12</span>')

        assert.equal(written.innerHTML, '<span class="amount" translate="no" aria-hidden="true">12</span>')
    })

    it('keeps the words of an element it does not write, however deep', () => {
        const written = priceOf('<a href="javascript:alert(1)"><strong>From <bdi onclick="alert(1)">12</bdi></strong></a>')

        assert.equal(written.innerHTML, 'From <bdi>12</bdi>')
    })

    it('leaves out a comment', () => {
        assert.equal(priceOf('<!-- <img src="x" onerror="alert(1)"> --><bdi>12</bdi>').innerHTML, '<bdi>12</bdi>')
    })

    it('shows an escaped tag as text', () => {
        const written = priceOf('&lt;img src="x" onerror="alert(1)"&gt;')

        assert.equal(written.childElementCount, 0)
        assert.equal(written.textContent, '<img src="x" onerror="alert(1)">')
    })

    it('hands a card the id of its document, over any id the card holds', () => {
        assert.deepEqual(CardView.fieldsOf({ ID: 393, card: { title: 'Crème', id: 7 } }), { title: 'Crème', id: 393 })
        assert.deepEqual(CardView.fieldsOf({ card: { title: 'Crème' } }), { title: 'Crème' })
    })

    it('hands a card read off a variant the id of its product', () => {
        const hit = { ID: '393-1', parent_id: 393, card: { title: 'Crème' } }

        assert.deepEqual(CardView.fieldsOf(hit), { title: 'Crème', id: 393 })
    })
})
