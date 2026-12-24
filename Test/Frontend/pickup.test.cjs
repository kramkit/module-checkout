const {test} = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {runInNewContext} = require('node:vm');
const script = readFileSync(require.resolve('../../view/frontend/web/js/pickup.js'), 'utf8');

function list(count) {
    const options = ['Delivery', 'München', 'São Paulo', 'London W1A 1AA', 'Vancouver', 'Leeds', 'Helsinki']
        .slice(0, count + 1).map((textContent, i) => ({textContent, value: i ? String(i) : '', selected: i === 1}));
    const status = {};
    const select = {options};
    const input = {
        value: '', matches: () => true, closest: () => wrapper
    };
    const wrapper = {
        dataset: {count: 'Matches %1'},
        closest: () => ({querySelector: () => select}),
        querySelector: name => name.startsWith('input') ? input : status
    };
    const listeners = {};
    const document = {
        querySelectorAll: () => [wrapper],
        addEventListener(name, fn) { listeners[name] = fn; }
    };
    runInNewContext(script, {document});
    return {options, status, wrapper, change(value) { input.value = value; listeners.input({target: input}); }};
}

test('Pickup matching preserves delivery and the current selection', () => {
    const {options, status, wrapper, change} = list(6);
    assert.equal(wrapper.hidden, false);
    change('sao paulo');
    assert.equal(options[2].hidden, false);
    assert.equal(options[1].hidden, false);
    assert.equal(options[1].selected, true);
    assert.equal(options[0].hidden, undefined);
    assert.equal(status.textContent, 'Matches 1');
    change('w1a1aa');
    assert.equal(options[3].hidden, false);
    assert.equal(options[2].hidden, true);
    change('');
    assert.equal(options.some(option => option.hidden), false);
});

test('A short list stays a native selector without a search field', () => {
    assert.equal(list(5).wrapper.hidden, true);
});
