define([], function () {
    'use strict';
    return function (config, root) {
        const input = document.getElementById(config.target);
        if (!input || !input.multiple || !input.options.length || root.childElementCount) return;

        const text = config.text, checks = config.rows, scoped = Object.keys(checks).length > 0;
        function add(parent, name, value) {
            const node = document.createElement(name);
            if (value) node.textContent = value;
            parent.appendChild(node);
            return node;
        }
        const controls = add(root, 'div'), search = add(controls, 'input'), filter = add(controls, 'select');
        search.type = 'search';
        search.placeholder = text.search;
        search.setAttribute('aria-label', text.search);
        search.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') event.preventDefault();
        });
        filter.setAttribute('aria-label', text.all);
        const modes = scoped ? ['all', 'selected', 'ready', 'issues'] : ['all', 'selected'];
        modes.forEach(key => { add(filter, 'option', text[key]).value = key; });
        const status = add(root, 'small'), list = add(root, 'div');
        status.setAttribute('role', 'status');
        list.className = 'kk-payment-list';
        const rows = Array.from(input.options, function (option) {
            const code = option.value, info = checks[code] || {};
            const label = add(list, 'label'), box = add(label, 'input'), body = add(label, 'span');
            box.type = 'checkbox';
            add(body, 'strong', option.text);
            add(body, 'small', [code, text[info.flow], text[info.status]].filter(Boolean).join(' · '));
            if (info.issue) add(body, 'small', info.issue);
            box.addEventListener('change', function () {
                if (!input.disabled && !option.disabled) {
                    option.selected = box.checked;
                    input.dispatchEvent(new Event('change', {bubbles: true}));
                }
                update();
            });
            return {label, box, option, state: info.status, query: (code + ' ' + option.text).toLowerCase()};
        });
        function update() {
            const term = search.value.toLowerCase().trim(), mode = filter.value;
            let visible = 0, selected = 0;
            rows.forEach(function (row) {
                const marked = row.option.selected;
                row.box.checked = marked;
                row.box.disabled = input.disabled || row.option.disabled;
                if (marked) selected++;
                const match = mode === 'all' || (mode === 'selected' && marked) ||
                    (mode === 'ready' && row.state === 'ready') ||
                    (mode === 'issues' && marked && row.state !== 'ready');
                row.label.hidden = !match || !row.query.includes(term);
                if (!row.label.hidden) visible++;
            });
            status.textContent = text.counts.replace('%1', visible).replace('%2', selected);
        }
        Object.keys(checks).forEach(function (code) {
            if (checks[code].status === 'missing') add(root, 'p', text.missing + ' · ' + code);
        });
        add(root, 'small', scoped ? text.hint : text.scope);
        search.addEventListener('input', update);
        filter.addEventListener('change', update);
        input.addEventListener('change', update);
        new MutationObserver(update).observe(input, {attributes: true, attributeFilter: ['disabled']});
        if (input.form) input.form.addEventListener('reset', () => setTimeout(update, 0));
        update();
        input.style.display = 'none';
    };
});
