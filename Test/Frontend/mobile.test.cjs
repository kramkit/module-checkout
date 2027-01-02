const {test} = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {runInNewContext} = require('node:vm');
const script = readFileSync(require.resolve('../../view/frontend/web/js/checkout.js'), 'utf8');

function phone({wide = false, fetchResponse} = {}) {
    const handlers = {}, windowHandlers = {}, requests = [], submitted = [];
    const timers = new Map();
    let id = 0;
    const form = {
        dataset: {layout: 'adaptive', failure: 'Connection lost'},
        hasAttribute() { return this.busy; },
        setAttribute() { this.busy = true; },
        removeAttribute() { this.busy = false; },
        getAttribute() { return '/checkout/kramkit/update/'; }
    };
    const retry = {hidden: true}, jump = {hidden: true};
    const receipt = {}, primary = {}, pending = {};
    const focusable = {
        focus() { this.focused = true; },
        scrollIntoView() { this.scrolled = true; }
    };
    const error = {...focusable, hidden: true};
    const quantity = {
        ...focusable, type: 'number', name: 'qty[1]', defaultValue: '1', value: '1',
        dataset: {}, closest: () => null
    };
    const main = {
        addEventListener(name, fn) { handlers[name] = fn; },
        querySelectorAll(css) { return css === '.quantity input' ? [quantity] : []; },
        querySelector(css) {
            const button = /^button\[value="([^"]+)"\]$/.exec(css);
            if (button?.[1] === 'place') return primary;
            if (button) return {click: () => submitted.push(button[1])};
            return ({
                form, '.flow': {before() {}, after() {}}, '.receipt': receipt, '.pending': pending,
                '.error': error, '.retry': retry, '.review-quantity': jump, '.primary:not([hidden])': primary
            })[css] ?? null;
        }
    };
    const arrival = {remove() { this.removed = true; }};
    runInNewContext(script, {
        document: {querySelector: css => css === '#checkout-arrival' ? arrival : main, documentElement: {classList: {add() {}}}},
        HTMLFormElement: {prototype: {requestSubmit() {}}},
        addEventListener(name, fn) { windowHandlers[name] = fn; }, matchMedia: () => ({matches: !wide}),
        setTimeout(fn, ms, action) {
            timers.set(++id, {ms, run: () => fn(action)});
            return id;
        },
        clearTimeout(key) { timers.delete(key); },
        FormData: class { set(name, value) { this[name] = value; } },
        fetch: async (url, {body}) => {
            requests.push(body.action);
            if (fetchResponse) return fetchResponse();
            throw Error('Offline');
        }
    });
    return {
        form, error, primary, retry, receipt, pending, jump, quantity, requests, submitted, arrival,
        hide() { windowHandlers.pagehide(); },
        show() { windowHandlers.pageshow(); },
        changeEntry() {
            handlers.change({target: {name: 'city', matches: () => false, closest: () => true}});
        },
        typeEntry() {
            handlers.input({target: {name: 'city', dataset: {}, closest: () => true}});
        },
        choose(name, keyboard = false) {
            handlers.change({target: {
                name, type: 'radio', matches: css => keyboard && css === ':focus-visible'
            }});
        },
        timers,
        change(value) {
            quantity.value = value;
            handlers.input({target: quantity});
        },
        async submit(value, manual = false, name = 'action') {
            let prevented = false;
            await handlers.submit({
                target: form,
                submitter: {value, name, matches: selector => manual && selector === '.manual'},
                preventDefault() { prevented = true; }
            });
            return prevented;
        }
    };
}

test('Touch changes queue an immediate update and lock placement until review', () => {
    for (const name of ['payment', 'shipping']) {
        const page = phone();
        page.choose(name);
        assert.equal(page.primary.disabled, true);
        assert.equal(page.timers.size, 1);
        const [update] = page.timers.values();
        assert.equal(update.ms, 0);
        update.run();
        assert.deepEqual(page.submitted, ['options']);
    }
});

test('Rapid keyboard choices share one delayed update and a tap replaces it', () => {
    const page = phone();
    page.choose('shipping', true);
    page.choose('shipping', true);
    assert.equal(page.timers.size, 1);
    assert.equal([...page.timers.values()][0].ms, 140);
    page.choose('payment');
    assert.equal(page.timers.size, 1);
    const [last] = page.timers.values();
    assert.equal(last.ms, 0);
    last.run();
    assert.deepEqual(page.submitted, ['options']);
});

test('A manual update cancels the queued selection before sending the form', async () => {
    const page = phone();
    page.choose('payment');
    await page.submit('options', true);
    assert.equal(page.timers.size, 0);
    assert.deepEqual(page.requests, ['options']);
    assert.ok(page.primary.disabled);
    assert.equal(page.retry.hidden, false);
});

for (const action of ['fields', 'load_address', 'load_billing', 'options', 'locations']) {
    test('An interrupted ' + action + ' refresh offers an explicit retry of the same action', async () => {
        const page = phone();
        await page.submit(action, action !== 'locations');
        assert.equal(page.form.busy, false);
        assert.equal(page.form.inert, false);
        assert.equal(page.error.textContent, 'Connection lost');
        assert.ok(page.error.focused && page.error.scrolled);
        assert.equal(page.retry.hidden, false);
        assert.deepEqual(page.requests, [action]);
        assert.deepEqual(page.submitted, []);
        page.retry.onclick();
        assert.deepEqual(page.submitted, [action]);
    });
}

test('A failed cart mutation cannot reuse a previous retry, and placement stays a native submission', async () => {
    const page = phone();
    await page.submit('fields', true);
    assert.equal(page.retry.hidden, false);
    await page.submit('delete_item:1');
    assert.equal(page.retry.hidden, true);
    assert.equal(page.retry.onclick, null);
    assert.equal(page.arrival.removed, undefined);
    assert.equal(await page.submit('place'), false);
    assert.equal(page.arrival.removed, true);
    assert.equal(await page.submit('place'), true);
    assert.deepEqual(page.requests, ['fields', 'delete_item:1']);
    assert.equal(page.form.busy, true);
});

test('A collapsed mobile summary can return to an unconfirmed quantity without placing an order', async () => {
    const page = phone();
    assert.equal(page.receipt.open, false);
    page.receipt.open = true;
    page.change('2');
    assert.ok(page.primary.disabled && !page.pending.hidden && !page.jump.hidden);
    page.receipt.open = false;
    assert.equal(await page.submit('locate'), true);
    assert.ok(page.receipt.open && page.quantity.focused && page.quantity.scrolled);
    page.receipt.open = false;
    assert.equal(await page.submit('place'), true);
    assert.ok(page.receipt.open);
    assert.deepEqual(page.requests, []);
    assert.ok(!page.form.busy);
    page.change('1');
    assert.ok(!page.primary.disabled && page.pending.hidden && page.jump.hidden);
});

test('Wallet starts use a single native post and cannot skip unfinished quantity edits', async () => {
    const page = phone();
    page.change('2');
    assert.equal(await page.submit('paypal_express:ticket', false, 'wallet'), true);
    assert.equal(page.quantity.focused, true);
    page.change('1');
    assert.equal(page.arrival.removed, undefined);
    assert.equal(await page.submit('paypal_express:ticket', false, 'wallet'), false);
    assert.equal(page.arrival.removed, true);
    assert.equal(await page.submit('paypal_express:ticket', false, 'wallet'), true);
    assert.deepEqual(page.requests, []);
});

test('Editing again cancels the earlier automatic review timer', () => {
    const page = phone({wide: true});
    page.changeEntry();
    page.changeEntry();
    assert.equal(page.timers.size, 1);
    page.typeEntry();
    assert.equal(page.timers.size, 0);
    assert.deepEqual(page.submitted, []);
});

test('Returning to a page with a queued selection offers a fresh update', () => {
    const page = phone();
    page.choose('payment', true);
    page.hide();
    assert.equal(page.timers.size, 0);
    page.show();
    assert.equal(page.retry.hidden, false);
    assert.equal(page.primary.disabled, true);
    page.retry.onclick();
    assert.deepEqual(page.submitted, ['options']);
});

test('A fragment interrupted by navigation cannot update the restored page', async () => {
    let reject;
    const page = phone({fetchResponse: () => new Promise((resolve, fail) => { reject = fail; })});
    const pending = page.submit('fields', true);
    assert.equal(page.form.inert, true);
    page.hide();
    page.show();
    assert.equal(page.form.inert, false);
    assert.equal(page.form.busy, false);
    assert.equal(page.retry.hidden, false);
    page.error.textContent = 'Restored';
    reject(Error('Aborted'));
    await pending;
    assert.equal(page.error.textContent, 'Restored');
    page.retry.onclick();
    assert.deepEqual(page.submitted, ['fields']);
});
