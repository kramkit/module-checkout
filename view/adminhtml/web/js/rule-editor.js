define(['jquery', 'mage/validation'], function ($) {
    'use strict';

    function trimBlackout(value) {
        return value.replace(/^[ \t\v\x00]+|[ \t\v\x00]+$/g, '');
    }

    function validDate(value) {
        if (value.length !== 10 || !/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(value) || value.slice(0, 4) === '0000') {
            return false;
        }
        var date = new Date(value + 'T00:00:00Z');
        return !isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
    }

    function blackoutError(parts) {
        var method = parts[0], start = parts[1], end = parts[2];
        if (method !== '*' && (!method || /[^a-zA-Z0-9_.-]/.test(method))) {
            return 'invalidMethod';
        }
        if (!validDate(start)) {
            return 'invalidStartDate';
        }
        return end && (!validDate(end) || end < start) ? 'invalidEndDate' : '';
    }

    function parseBlackouts(value) {
        return value.split(/[,\r\n]+/).filter(function (entry) {
            return trimBlackout(entry) !== '';
        }).map(function (entry) {
            var parts = entry.split('|').map(trimBlackout), dates, values = null;
            if (parts.length === 1) {
                parts.unshift('*');
            }
            if (parts.length === 2) {
                dates = parts[1].split('..').map(trimBlackout);
                if (dates.length <= 2 && (dates.length === 1 || dates[1])) {
                    values = [parts[0], dates[0], dates[1] || ''];
                }
            }
            return {source: entry, values: values && !blackoutError(values) ? values : null};
        });
    }

    return function (config, root) {
        var input = document.getElementById(config.inputId), text = config.text,
            calendar = config.type === 'calendar', blackouts = config.type === 'blackouts',
            advanced = false, lines = [], blackoutRows = [];

        function button(label, action) {
            var element = document.createElement('button');
            element.type = 'button';
            element.textContent = label;
            element.addEventListener('click', action);
            return element;
        }

        function write() {
            var entries = blackouts ? blackoutRows.map(function (row) { return row.source; }).filter(Boolean) : lines;
            input.value = entries.join('\n');
            input.dispatchEvent(new Event('change', {bubbles: true}));
        }

        function field(container, label, value, placeholder, onChange, type) {
            var wrapper = document.createElement('label'), caption = document.createElement('span'),
                control = document.createElement('input');
            caption.textContent = label;
            control.type = type || 'text';
            if (type === 'number') { control.min = '0'; control.max = '30'; control.step = '1'; }
            control.value = value;
            control.placeholder = placeholder || '';
            control.disabled = input.disabled;
            control.addEventListener('input', function () {
                if (blackouts) {
                    onChange(control.value);
                    return;
                }
                var invalid = /[|\r\n]/.test(control.value);
                control.setCustomValidity(invalid ? text.separator : '');
                if (!invalid) {
                    onChange(control.value);
                }
            });
            wrapper.appendChild(caption);
            wrapper.appendChild(control);
            container.appendChild(wrapper);
            return control;
        }

        function renderBlackout(row, index) {
            var card = document.createElement('fieldset'), title = document.createElement('legend'),
                message = document.createElement('p'), controls, original, remove;

            card.className = 'kk-rule-card';
            card.disabled = input.disabled;
            title.textContent = text.blackout.replace('%1', String(index + 1));
            card.appendChild(title);

            if (row.values) {
                controls = [
                    field(card, text.method, row.values[0], text.anyMethod, function (value) { update(0, value); }),
                    field(card, text.startDate, row.values[1], '', function (value) { update(1, value); }, 'date'),
                    field(card, text.endDate, row.values[2], '', function (value) { update(2, value); }, 'date')
                ];
                message.setAttribute('aria-live', 'polite');
                message.className = 'kk-rule-error';
                row.validate = validate;
                validate();
            } else {
                message.textContent = text.unsupported;
                original = document.createElement('code');
                original.textContent = row.source;
                card.appendChild(original);
            }
            card.appendChild(message);
            remove = button(text.remove, function () {
                blackoutRows.splice(index, 1);
                write();
                render();
                root.querySelector('button').focus();
            });
            remove.disabled = input.disabled;
            card.appendChild(remove);
            root.appendChild(card);

            function validate(focus) {
                var error = blackoutError(row.values),
                    invalidFields = ['invalidMethod', 'invalidStartDate', 'invalidEndDate'];
                if (!error && controls[1].validity.badInput) {
                    error = 'invalidStartDate';
                }
                if (!error && (row.incompleteEnd || controls[2].validity.badInput)) {
                    error = 'invalidEndDate';
                }
                message.textContent = error ? text[error] : '';
                message.hidden = !error;
                controls.forEach(function (control, index) {
                    control.setAttribute('aria-invalid', String(invalidFields[index] === error));
                });
                if (error && focus) {
                    controls[invalidFields.indexOf(error)].focus();
                }
                return !error;
            }

            function update(part, value) {
                row.values[part] = trimBlackout(value);
                if (part === 2) {
                    row.incompleteEnd = controls[2].validity.badInput;
                }
                if (validate()) {
                    row.source = (row.values[0] === '*' ? '' : row.values[0] + '|') + row.values[1] +
                        (row.values[2] ? '..' + row.values[2] : '');
                    write();
                }
            }
        }

        function render() {
            root.textContent = '';
            root.className = 'kk-rule-editor';
            input.hidden = !advanced;
            var toggle = button(advanced ? text.done : text.advanced, function () {
                if (blackouts && !advanced && !input.disabled && blackoutRows.some(function (row) {
                    return row.values && !row.validate(true);
                })) {
                    return;
                }
                advanced = !advanced;
                if (!advanced) {
                    read();
                }
                render();
                root.querySelector('button').focus();
            });
            root.appendChild(toggle);
            if (advanced) {
                return;
            }
            if (blackouts) {
                blackoutRows.forEach(renderBlackout);
                var addBlackout = button(text.addBlackout, function () {
                    blackoutRows.push({source: '', values: ['*', '', '']});
                    render();
                    var cards = root.querySelectorAll('.kk-rule-card');
                    cards[cards.length - 1].querySelector('input[type="date"]').focus();
                });
                addBlackout.disabled = input.disabled;
                root.appendChild(addBlackout);
                return;
            }
            lines.forEach(function (line, index) {
                var parts, card, title, remove, update;
                if (line.trim() === '') {
                    return;
                }
                parts = line.split('|');
                card = document.createElement('fieldset');
                card.className = 'kk-rule-card';
                card.disabled = input.disabled;
                title = document.createElement('legend');
                title.textContent = (calendar ? text.rule : text.question).replace('%1', String(index + 1));
                card.appendChild(title);
                if ((calendar && (parts.length !== 4 || !/^[1-7]+$/.test(parts[2].trim()) ||
                    !/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/.test(parts[3].trim()))) ||
                    (!calendar && (parts.length < 3 || parts.length > 5 ||
                    ['optional', 'required'].indexOf(parts[2].trim()) < 0))) {
                    var warning = document.createElement('p');
                    warning.textContent = text.unsupported;
                    card.appendChild(warning);
                    root.appendChild(card);
                    return;
                }
                while (parts.length < (calendar ? 4 : 5)) {
                    parts.push('');
                }
                update = function (part, value) {
                    parts[part] = value;
                    lines[index] = parts.join('|');
                    write();
                };
                if (calendar) {
                    field(card, text.method, parts[0], text.anyMethod, function (v) { update(0, v); });
                    field(card, text.lead, parts[1], '1', function (v) { update(1, v); }, 'number');
                    var days = document.createElement('fieldset'), legend = document.createElement('legend');
                    days.className = 'kk-rule-days';
                    legend.textContent = text.weekdays;
                    days.appendChild(legend);
                    text.days.forEach(function (day, dayIndex) {
                        var label = document.createElement('label'), check = document.createElement('input');
                        check.type = 'checkbox';
                        check.checked = parts[2].indexOf(String(dayIndex + 1)) !== -1;
                        check.addEventListener('change', function () {
                            var selected = '';
                            days.querySelectorAll('input').forEach(function (entry, i) {
                                if (entry.checked) { selected += String(i + 1); }
                            });
                            update(2, selected);
                        });
                        label.appendChild(check);
                        label.appendChild(document.createTextNode(day));
                        days.appendChild(label);
                    });
                    card.appendChild(days);
                    field(card, text.cutoff, parts[3], '15:30', function (v) { update(3, v); }, 'time');
                } else {
                    field(card, text.code, parts[0], text.codeExample, function (v) { update(0, v); });
                    field(card, text.label, parts[1], text.labelExample, function (v) { update(1, v); });
                    var label = document.createElement('label'), caption = document.createElement('span'),
                        select = document.createElement('select');
                    caption.textContent = text.requirement;
                    ['optional', 'required'].forEach(function (value) {
                        var option = document.createElement('option');
                        option.value = value;
                        option.textContent = text[value];
                        option.selected = parts[2].trim() === value;
                        select.appendChild(option);
                    });
                    select.addEventListener('change', function () { update(2, select.value); });
                    label.appendChild(caption);
                    label.appendChild(select);
                    card.appendChild(label);
                    field(card, text.choices, parts[3], text.choiceExample, function (v) { update(3, v); });
                    field(card, text.method, parts[4], text.anyMethod, function (v) { update(4, v); });
                }
                remove = button(text.remove, function () {
                    lines.splice(index, 1);
                    write();
                    render();
                    root.querySelector('button').focus();
                });
                card.appendChild(remove);
                root.appendChild(card);
            });
            var add = button(calendar ? text.addCalendar : text.addQuestion, function () {
                lines.push(calendar ? '*|1|12345|15:30' : 'question_' + Date.now() + '|' + text.newLabel + '|optional||');
                write();
                render();
                var cards = root.querySelectorAll('.kk-rule-card'), last = cards[cards.length - 1];
                if (last && last.querySelector('input')) { last.querySelector('input').focus(); }
            });
            add.disabled = input.disabled;
            root.appendChild(add);
        }

        function read() {
            if (blackouts) {
                blackoutRows = parseBlackouts(input.value);
            } else {
                lines = input.value === '' ? [] : input.value.split(/\r?\n/);
            }
        }

        if (blackouts) {
            $.validator.addMethod('validate-kk-blackouts', function () {
                if (input.disabled) {
                    return true;
                }
                var rows = advanced ? parseBlackouts(input.value) : blackoutRows;
                return rows.every(function (row) {
                    return row.values && (advanced || row.validate());
                });
            }, text.invalidBlackouts);
            input.classList.add('validate-kk-blackouts');
        }

        read();
        render();
        new MutationObserver(function () { render(); }).observe(input, {attributes: true, attributeFilter: ['disabled']});
    };
});
