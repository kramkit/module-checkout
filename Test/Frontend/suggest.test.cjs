const {test} = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {webcrypto} = require('node:crypto');
const {runInNewContext} = require('node:vm');
const script = readFileSync(require.resolve('../../view/frontend/web/js/suggest.js'), 'utf8');

function node() {
    const attributes = new Map(), children = [], handlers = {};
    return {
        isConnected: true,
        value: '',
        attributes,
        children,
        events: [],
        setAttribute(name, value) { attributes.set(name, value); },
        getAttribute(name) { return attributes.get(name); },
        removeAttribute(name) { attributes.delete(name); },
        dispatchEvent(event) { this.events.push(event.type); },
        addEventListener(name, handler) { handlers[name] = handler; },
        click() { return handlers.click(); },
        append(child) { children.push(child); },
        contains(child) { return children.includes(child) || children.some(item => item.contains(child)); },
        remove() { this.removed = true; },
        scrollIntoView() { this.scrolled = true; }
    };
}

function checkout(provider, result) {
    const handlers = {}, timers = new Map(), requests = [];
    const form = {
        ...node(),
        dataset: {
            suggest: '/checkout/kramkit/suggest',
            suggestLabel: 'Address suggestions',
            suggestPending: 'Looking up address…',
            suggestFailure: 'Enter the address manually or search again.',
            suggestLocal: '1', suggestStreet: provider ? '1' : ''
        },
        querySelector: () => ({value: 'form-key'})
    };
    const country = {...node(), value: 'CA'}, city = node(), postcode = node();
    const region = {...node(), options: [{value: ''}, {value: '74'}]};
    const street = [node(), {...node(), value: 'Suite 5'}];
    const nodes = {country_id: country, postcode, region_id: region, city};
    const address = {
        closest: () => form,
        querySelector(selector) { return nodes[/\[([a-z_]+)\]/.exec(selector)[1]]; },
        querySelectorAll: () => street
    };
    Object.entries({...nodes, street: street[0], secondary: street[1]}).forEach(([key, field]) => {
        field.closest = selector => selector === '.address' ? address : null;
        field.matches = selector => selector === 'input[name$="[' + key + ']"]';
        field.insertAdjacentElement = (position, popup) => { field.popup = popup; };
    });
    let id = 0;
    runInNewContext(script, {
        document: {
            createElement: node,
            addEventListener(name, handler) { handlers[name] = handler; }
        },
        Event, URLSearchParams, AbortController, crypto: webcrypto,
        setTimeout(fn) { timers.set(++id, fn); return id; },
        clearTimeout(timer) { timers.delete(timer); },
        fetch: async (url, {body, signal}) => {
            const request = Object.fromEntries(body);
            requests.push({url, request, signal});
            return {ok: true, json: async () => result(request)};
        }
    });
    return {
        ...nodes, street, requests,
        async input(field, value) {
            field.value = value;
            handlers.input({target: field});
            const work = [...timers.values()];
            timers.clear();
            for (const task of work) await task();
        },
        key(field, key) {
            let prevented = false;
            handlers.keydown({
                target: field, key, preventDefault() { prevented = true; }, stopImmediatePropagation() {}
            });
            return prevented;
        }
    };
}

test('Street suggestions use the selected country and fill native fields after keyboard selection', async () => {
    const page = checkout('google', request => {
        if (request.lookup === 'street') {
            return {provider: 'google', suggestions: [{label: '47 Rue des Étoiles', token: 'opaque', more: false}]};
        }
        return {
            address: {
                country_id: 'CA', region_id: '74', city: 'Montréal', postcode: 'H1H 1H1',
                street: ['47 Rue des Étoiles', 'Unit from provider']
            }
        };
    });
    const [line, secondary] = page.street;
    await page.input(line, '47 Rue');
    const [source, list] = line.popup.children;
    assert.equal(source.textContent, 'Google Maps');
    assert.equal(source.attributes.get('translate'), 'no');
    assert.equal(list.attributes.get('role'), 'listbox');
    assert.equal(line.attributes.get('aria-expanded'), 'true');
    assert.equal(page.key(line, 'ArrowDown'), true);
    assert.equal(line.attributes.get('aria-activedescendant'), list.children[0].id);
    assert.equal(page.key(line, 'Enter'), true);
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(line.value, '47 Rue des Étoiles');
    assert.equal(secondary.value, 'Suite 5');
    assert.equal(page.city.value, 'Montréal');
    assert.equal(page.postcode.value, 'H1H 1H1');
    assert.equal(page.region_id.value, '74');
    assert.deepEqual(page.city.events, ['input', 'change']);
    assert.deepEqual(page.country_id.events, []);
    assert.equal(page.requests[0].request.country, 'CA');
    assert.match(page.requests[0].request.search, /^[a-f0-9]{32}$/);
    assert.deepEqual(page.requests[1].request, {
        form_key: 'form-key', country: 'CA', lookup: 'choice', token: 'opaque', query: '47 Rue'
    });
});

test('Local mode only sends postcode prefixes and Escape closes autocomplete', async () => {
    const page = checkout('', () => ({suggestions: [{postcode: 'H1H 1H1', city: 'Montréal', region_id: '74'}]}));
    await page.input(page.street[0], '47 Rue');
    assert.equal(page.requests.length, 0);
    await page.input(page.postcode, 'H1H');
    assert.deepEqual(page.requests[0].request, {form_key: 'form-key', country: 'CA', postcode: 'H1H'});
    assert.equal(page.key(page.postcode, 'Escape'), true);
    assert.equal(page.postcode.attributes.get('aria-expanded'), 'false');
    await page.input(page.postcode, 'H1H 1');
    await page.postcode.popup.children[0].children[0].click();
    assert.equal(page.postcode.value, 'H1H 1H1');
    assert.equal(page.city.value, 'Montréal');
    assert.equal(page.region_id.value, '74');
    assert.equal(page.street[0].value, '47 Rue');
});

test('Late street detail responses cannot replace manual edits', async () => {
    let finish;
    const deferred = new Promise(resolve => { finish = resolve; });
    const page = checkout('loqate', request => request.lookup === 'street'
        ? {suggestions: [{label: '47 Rue des Étoiles', token: 'opaque', more: false}]} : deferred);
    const line = page.street[0];
    await page.input(line, '47 Rue');
    const pending = line.popup.children[0].children[0].click();
    assert.equal(line.popup.attributes.get('role'), 'status');
    await page.input(page.city, 'Manual city');
    finish({address: {country_id: 'CA', street: ['47 Rue des Étoiles'], city: 'Montréal'}});
    await pending;
    assert.equal(page.requests[1].signal.aborted, true);
    assert.equal(page.city.value, 'Manual city');
    assert.equal(line.value, '47 Rue');
});
