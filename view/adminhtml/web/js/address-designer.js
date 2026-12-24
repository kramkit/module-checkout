define([], function () {
    'use strict';

    return function (config, root) {
        var input = document.getElementById(config.inputId),
            items = config.items,
            text = config.text,
            wide = ['company', 'vat_id', 'country_id', 'street'],
            original = input.value,
            previewOpen = false,
            state = [];

        function initial() {
            return items.map(function (item) {
                return {code: item.code, width: wide.indexOf(item.code) >= 0 ? 'full' : 'half'};
            });
        }

        function read() {
            var parsed, seen = {};
            try {
                parsed = JSON.parse(input.value);
            } catch (e) {
                parsed = [];
            }
            if (!Array.isArray(parsed) || input.value.length > 4096) {
                parsed = [];
            }
            state = parsed.filter(function (row) {
                if (!row || typeof row.code !== 'string' || seen[row.code] || !items.some(function (item) {
                    return item.code === row.code;
                })) {
                    return false;
                }
                seen[row.code] = true;
                return true;
            }).map(function (row) {
                return {
                    code: row.code,
                    width: ['full', 'half'].indexOf(row.width) >= 0 ? row.width :
                        (wide.indexOf(row.code) >= 0 ? 'full' : 'half')
                };
            });
            initial().forEach(function (row) {
                if (!seen[row.code]) {
                    state.push(row);
                }
            });
        }

        function button(label, action) {
            var element = document.createElement('button');
            element.type = 'button';
            element.textContent = label;
            element.addEventListener('click', action);
            return element;
        }

        function save(code, control) {
            input.value = JSON.stringify(state);
            input.dispatchEvent(new Event('change', {bubbles: true}));
            render(code, control);
        }

        function render(focusCode, focusControl) {
            var hint, presets, body, list, preview, summary, grid;
            root.textContent = '';
            root.className = 'kk-address-designer';
            hint = document.createElement('p');
            hint.textContent = text.hint;
            root.appendChild(hint);
            presets = document.createElement('div');
            presets.className = 'kk-presets';
            ['default', 'compact', 'business', 'reset'].forEach(function (preset) {
                var presetButton = button(text[preset], function () {
                    if (preset === 'reset') {
                        input.value = original;
                        read();
                        input.dispatchEvent(new Event('change', {bubbles: true}));
                        render(undefined, preset);
                        return;
                    }
                    state = initial();
                    if (preset === 'compact') {
                        state.forEach(function (row) {
                            row.width = row.code === 'street' ? 'full' : 'half';
                        });
                    }
                    if (preset === 'business') {
                        state = state.filter(function (row) {
                            return ['company', 'vat_id'].indexOf(row.code) >= 0;
                        }).concat(state.filter(function (row) {
                            return ['company', 'vat_id'].indexOf(row.code) < 0;
                        }));
                    }
                    save(undefined, preset);
                });
                presetButton.dataset.control = preset;
                presets.appendChild(presetButton);
            });
            root.appendChild(presets);
            body = document.createElement('div');
            body.className = 'kk-designer-body';
            list = document.createElement('ol');
            list.className = 'kk-field-list';
            preview = document.createElement('details');
            preview.className = 'kk-preview';
            preview.open = previewOpen;
            preview.addEventListener('toggle', function () { previewOpen = preview.open; });
            summary = document.createElement('summary');
            summary.textContent = text.preview;
            preview.appendChild(summary);
            grid = document.createElement('div');
            grid.className = 'kk-preview-grid';
            preview.appendChild(grid);
            state.forEach(function (row, index) {
                var item = items.filter(function (entry) { return entry.code === row.code; })[0],
                    li = document.createElement('li'), name = document.createElement('span'), up, down, select, field, box;
                name.textContent = item.label;
                li.appendChild(name);
                up = button('↑', function () {
                    var old = state[index - 1];
                    state[index - 1] = row;
                    state[index] = old;
                    save(row.code, index === 1 ? 'down' : 'up');
                });
                up.setAttribute('aria-label', text.up.replace('%1', item.label));
                up.dataset.code = row.code;
                up.dataset.control = 'up';
                up.disabled = index === 0;
                li.appendChild(up);
                down = button('↓', function () {
                    var old = state[index + 1];
                    state[index + 1] = row;
                    state[index] = old;
                    save(row.code, index === state.length - 2 ? 'up' : 'down');
                });
                down.setAttribute('aria-label', text.down.replace('%1', item.label));
                down.dataset.code = row.code;
                down.dataset.control = 'down';
                down.disabled = index === state.length - 1;
                li.appendChild(down);
                select = document.createElement('select');
                select.setAttribute('aria-label', text.width.replace('%1', item.label));
                select.dataset.code = row.code;
                select.dataset.control = 'width';
                ['half', 'full'].forEach(function (width) {
                    var option = document.createElement('option');
                    option.value = width;
                    option.textContent = text[width];
                    option.selected = row.width === width;
                    select.appendChild(option);
                });
                select.addEventListener('change', function () {
                    row.width = select.value;
                    save(row.code, 'width');
                });
                li.appendChild(select);
                list.appendChild(li);
                field = document.createElement('div');
                field.className = row.width === 'full' ? 'kk-full' : '';
                field.textContent = item.label;
                box = document.createElement('div');
                box.className = 'kk-preview-input';
                field.appendChild(box);
                grid.appendChild(field);
            });
            body.appendChild(list);
            body.appendChild(preview);
            root.appendChild(body);
            root.querySelectorAll('button, select').forEach(function (element) {
                if (input.disabled) {
                    element.disabled = true;
                }
                if (element.dataset.code === focusCode && element.dataset.control === focusControl && !element.disabled) {
                    element.focus();
                }
            });
        }

        input.hidden = true;
        read();
        render();
        new MutationObserver(function () { render(); }).observe(input, {attributes: true, attributeFilter: ['disabled']});
    };
});
