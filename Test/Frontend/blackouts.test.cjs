const {test} = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {runInNewContext} = require('node:vm');
const script = readFileSync(require.resolve('../../view/adminhtml/web/js/rule-editor.js'), 'utf8');

function editor(value, disabled = false) {
    let observeDisabled, validate, focused, changes = 0;

    class Element extends EventTarget {
        children = [];
        attributes = {};
        validity = {badInput: false};
        disabled = false;
        classList = new Set();

        constructor(tag) {
            super();
            this.tag = tag;
        }

        set textContent(value) { this.text = value; this.children = []; }
        get textContent() { return (this.text || '') + this.children.map(child => child.textContent).join(''); }
        setAttribute(name, value) { this.attributes[name] = value; }
        appendChild(child) { this.children.push(child); }
        focus() { focused = this; }
        querySelector(selector) { return this.querySelectorAll(selector)[0]; }
        querySelectorAll(selector) {
            const matches = child => selector === child.tag || selector === '.' + child.className ||
                selector === child.tag + '[type="' + child.type + '"]';
            return this.children.flatMap(child => (matches(child) ? [child] : []).concat(child.querySelectorAll(selector)));
        }

        click() {
            if (!this.disabled) {
                this.dispatchEvent(new Event('click'));
            }
        }

        edit(value, badInput = false) {
            if (!this.disabled) {
                this.value = value;
                this.validity.badInput = badInput;
                this.dispatchEvent(new Event('input'));
            }
        }
    }

    const input = Object.assign(new Element('textarea'), {value, disabled});
    const root = new Element('div');
    const text = {
        advanced: 'Edit plain text',
        done: 'Return to structured editor',
        method: 'Delivery method',
        blackout: 'Unavailable dates %1',
        startDate: 'Start date',
        endDate: 'End date (optional)',
        addBlackout: 'Add unavailable dates',
        remove: 'Remove',
        unsupported: 'This line cannot be edited here.',
        invalidMethod: 'Enter a shipping method code or * for all methods.',
        invalidStartDate: 'Enter a valid start date.',
        invalidEndDate: 'Enter a valid end date on or after the start date.',
        invalidBlackouts: 'Review the unavailable date entries before saving.'
    };
    input.addEventListener('change', () => { changes++; });
    runInNewContext(script, {
        Event,
        document: {getElementById: () => input, createElement: tag => new Element(tag)},
        MutationObserver: class {
            constructor(callback) { observeDisabled = callback; }
            observe() {}
        },
        define(dependencies, factory) {
            const validator = {addMethod(name, callback) {
                assert.equal(name, 'validate-kk-blackouts');
                validate = callback;
            }};
            factory({validator})({inputId: 'blackouts', type: 'blackouts', text}, root);
        }
    });

    return {
        input,
        rows: () => root.querySelectorAll('.kk-rule-card'),
        button: label => root.querySelectorAll('button').find(button => button.textContent === label),
        valid: () => validate(),
        focused: () => focused,
        changes: () => changes,
        setInherited(value) { input.disabled = value; observeDisabled(); }
    };
}

test('The blackout editor round-trips legacy dates and scoped ranges through plain text', () => {
    const value = ' 2027-01-01,\t* | 2027-01-02 .. 2027-01-03\r\n' +
        'custom.Method-1 | 2027-01-04 , 2027-01-05..2027-01-06,\n2027-01-07';
    const admin = editor(value);
    const readRows = () => admin.rows().map(row => row.querySelectorAll('input').map(field => field.value));
    const rows = [
        ['*', '2027-01-01', ''],
        ['*', '2027-01-02', '2027-01-03'],
        ['custom.Method-1', '2027-01-04', ''],
        ['*', '2027-01-05', '2027-01-06'],
        ['*', '2027-01-07', '']
    ];

    assert.ok(admin.valid());
    assert.deepEqual(readRows(), rows);
    assert.equal(admin.input.hidden, true);
    admin.button('Edit plain text').click();
    assert.equal(admin.input.hidden, false);
    assert.equal(admin.input.value, value);
    admin.button('Return to structured editor').click();
    assert.deepEqual(readRows(), rows);
    assert.equal(admin.changes(), 0);

    admin.rows()[0].querySelector('input').edit('flatrate_flatrate');
    assert.equal(admin.input.value.split('\n')[0], 'flatrate_flatrate|2027-01-01');
    assert.deepEqual(readRows()[0], ['flatrate_flatrate', '2027-01-01', '']);
});

test('The blackout editor blocks incomplete rows and retains the last valid value during edits', () => {
    const admin = editor('2027-01-01');
    admin.button('Add unavailable dates').click();
    const [method, start, end] = admin.rows()[1].querySelectorAll('input');
    assert.equal(admin.focused(), start);
    assert.equal(method.value, '*');
    assert.equal(admin.input.value, '2027-01-01');
    assert.equal(admin.valid(), false);

    start.edit('2027-02-29');
    assert.equal(admin.valid(), false);
    start.edit('2028-02-29');
    assert.equal(admin.input.value, '2027-01-01\n2028-02-29');
    assert.ok(admin.valid());

    end.edit('', true);
    assert.equal(admin.valid(), false);
    assert.equal(admin.input.value, '2027-01-01\n2028-02-29');
    end.edit('2028-02-28');
    assert.equal(admin.valid(), false);
    end.edit('2028-03-01');
    assert.ok(admin.valid());

    method.edit('wrong|method');
    assert.equal(admin.valid(), false);
    assert.equal(admin.input.value, '2027-01-01\n2028-02-29..2028-03-01');
    method.edit('tablerate_bestway');
    assert.equal(admin.input.value, '2027-01-01\ntablerate_bestway|2028-02-29..2028-03-01');
    assert.ok(admin.valid());
    admin.rows()[1].querySelector('button').click();
    assert.equal(admin.input.value, '2027-01-01');
});

test('Malformed entries remain visible and intact until explicitly corrected', () => {
    const invalid = ' 2027-01-03.. ,invalid carrier|2027-01-05, 2027-02-30 ';
    const admin = editor('2027-01-01,' + invalid);
    assert.deepEqual(admin.rows().slice(1).map(row => row.querySelector('code').textContent), invalid.split(','));
    assert.equal(admin.valid(), false);

    admin.rows()[0].querySelector('input').edit('flatrate_flatrate');
    assert.deepEqual(admin.input.value.split('\n').slice(1), invalid.split(','));
    admin.button('Edit plain text').click();
    assert.equal(admin.valid(), false);
    admin.input.edit('flatrate_flatrate|2027-01-01, * | 2027-02-28 .. 2027-03-02');
    assert.ok(admin.valid());
    admin.button('Return to structured editor').click();
    assert.equal(admin.rows().length, 2);
    assert.ok(admin.valid());
});

test('Inherited blackout settings cannot be changed and reenable when inheritance is lifted', () => {
    const admin = editor('2027-01-01', true);
    const row = admin.rows()[0];
    assert.equal(row.disabled, true);
    assert.equal(row.querySelectorAll('input').every(field => field.disabled), true);
    assert.equal(row.querySelector('button').disabled, true);
    assert.equal(admin.button('Add unavailable dates').disabled, true);
    admin.button('Edit plain text').click();
    admin.input.edit('2027-01-02');
    assert.equal(admin.input.value, '2027-01-01');
    assert.equal(admin.changes(), 0);

    admin.setInherited(false);
    admin.button('Return to structured editor').click();
    assert.equal(admin.rows()[0].querySelector('input').disabled, false);
    admin.button('Add unavailable dates').click();
    assert.equal(admin.valid(), false);
    admin.setInherited(true);
    assert.ok(admin.valid());
    assert.equal(admin.input.value, '2027-01-01');
});
