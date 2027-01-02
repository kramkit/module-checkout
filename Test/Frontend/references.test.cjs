const {test} = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {runInNewContext} = require('node:vm');
const script = readFileSync(require.resolve('../../view/frontend/web/js/checkout.js'), 'utf8');

function page() {
    const handlers = {};
    const receipt = {};
    let next, current;
    const form = (method, value) => ({
        dataset: {layout: 'steps'},
        elements: {po_number: method ? {dataset: {po: method}, name: 'po_number', value, closest: () => null} : null},
        hasAttribute: () => false,
        setAttribute() {},
        getAttribute: () => '/checkout/kramkit/update/',
        querySelector: () => null,
        replaceWith(other) { current = other; }
    });
    current = form(null, '');
    const main = {
        addEventListener(key, fn) { handlers[key] = fn; },
        querySelectorAll: () => [],
        querySelector(css) {
            return ({
                form: current, '.receipt': receipt, '.flow': {after() {}},
                '#updates': {}, '.total': {textContent: '$90'}, 'h1': {focus() {}}
            })[css] || null;
        },
        dispatchEvent() {}
    };
    runInNewContext(script, {
        document: {querySelector: () => main, documentElement: {classList: {add() {}}}, activeElement: {id: 'old'}},
        HTMLFormElement: {prototype: {requestSubmit() {}}},
        addEventListener() {}, matchMedia: () => ({matches: false}), clearTimeout,
        FormData: class { set() {} },
        CustomEvent: class {},
        DOMParser: class { parseFromString() { return {querySelector: () => next}; } },
        fetch: async () => ({ok: true, text: async () => ''})
    });
    return {
        type(value) {
            const target = current.elements.po_number;
            target.value = value;
            handlers.input({target});
        },
        async switchTo(method, value = '') {
            next = form(method, value);
            await handlers.submit({target: current, submitter: {value: 'options'}, preventDefault() {}});
            assert.equal(current, next);
            return current.elements.po_number?.value;
        }
    };
}

test('payment fragments keep separate PO drafts and respect a deliberate clear', async () => {
    const order = page();
    assert.equal(await order.switchTo('credit'), '');
    order.type('PO-Δ-42');
    assert.equal(await order.switchTo('purchaseorder'), '');
    order.type('OTHER-PO');
    assert.equal(await order.switchTo(null), undefined);
    assert.equal(await order.switchTo('credit'), 'PO-Δ-42');
    order.type('');
    assert.equal(await order.switchTo('purchaseorder'), 'OTHER-PO');
    assert.equal(await order.switchTo('credit', 'stale'), '');
});

test('a new page uses its own server value and inherits no earlier buyer draft', async () => {
    const old = page();
    await old.switchTo('credit');
    old.type('PRIVATE-DRAFT');
    assert.equal(await page().switchTo('credit'), '');
    assert.equal(await page().switchTo('credit', 'PO-NEW'), 'PO-NEW');
});
