const {test} = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {runInNewContext} = require('node:vm');
const script = readFileSync(require.resolve('../../view/frontend/web/js/verification.js'), 'utf8');

function checkout(type, action, closed = false) {
    const listeners = {};
    const answer = {value: ''};
    const warning = {hidden: true};
    const box = {
        isConnected: true,
        dataset: {type, action, sitekey: 'test-site'},
        closest: () => closed,
        querySelector: key => key === 'input' ? answer : warning,
        setAttribute: () => {},
        removeAttribute: () => {},
        scrollIntoView: () => {}
    };
    const root = {
        querySelectorAll: () => [box],
        querySelector: key => key.includes('"' + action + '"') ? box : null,
        addEventListener: (key, fn) => { listeners[key] = fn; }
    };
    const api = {
        scripts: 0, renders: 0, runs: 0, submissions: 0,
        render(container, options) {
            api.renders++;
            api.options = options;
            return 0;
        },
        execute() { api.runs++; },
        open() { closed = false; listeners.toggle(); },
        click(value = action) {
            let prevented = false;
            listeners.submit({
                target: root,
                submitter: {value, isConnected: true, form: {requestSubmit() { api.submissions++; }}},
                preventDefault() { prevented = true; },
                stopImmediatePropagation() {}
            });
            return prevented;
        }
    };
    const window = {grecaptcha: api};
    const document = {
        querySelector: () => root,
        createElement: () => ({}),
        head: {append() { api.scripts++; window.kramkitVerificationReady(); }}
    };
    runInNewContext(script, {
        document, window, HTMLFormElement: {prototype: {requestSubmit() {}}},
        setTimeout() {}, clearTimeout() {}
    });
    return {api, answer, warning, box};
}

test('A closed coupon does not load the remote script or intercept order placement', async () => {
    const {api, answer} = checkout('recaptcha', 'apply', true);
    assert.equal(api.scripts, 0);
    assert.equal(api.click('place'), false);
    api.open();
    await Promise.resolve();
    api.open();
    assert.equal(api.scripts, 1);
    assert.equal(api.renders, 1);
    assert.equal(api.click(), true);
    assert.equal(api.runs, 0);
    api.options.callback('test-response');
    assert.equal(api.click(), false);
    api.options['expired-callback']();
    assert.equal(answer.value, '');
    assert.equal(api.click(), true);
});

for (const type of ['invisible', 'recaptcha_v3']) {
    test(type + ' permits one pending execution and ignores a detached form', async () => {
        const {api, box} = checkout(type, 'place');
        await Promise.resolve();
        assert.equal(api.click(), true);
        assert.equal(api.click(), true);
        assert.equal(api.runs, 1);
        api.options.callback('test-response');
        assert.equal(api.submissions, 1);
        api.options['expired-callback']();
        api.click();
        box.isConnected = false;
        api.options.callback('old-response');
        assert.equal(api.submissions, 1);
    });
}

test('A rejected execution lets the shopper try again', async () => {
    const {api, warning, answer} = checkout('invisible', 'apply');
    await Promise.resolve();
    api.execute = () => Promise.reject(new Error('Offline'));
    api.click();
    await Promise.resolve();
    assert.equal(warning.hidden, false);
    assert.equal(answer.value, '');
    assert.equal(api.submissions, 0);
    api.execute = () => {};
    api.click();
    api.options.callback('retry');
    assert.equal(api.submissions, 1);
    assert.equal(warning.hidden, true);
});
