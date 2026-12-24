define([], function () {
    'use strict';

    return function (config, root) {
        var input = document.getElementById(config.inputId), text = config.text,
            calendar = config.type === 'calendar', advanced = false, lines = [];

        function button(label, action) {
            var element = document.createElement('button');
            element.type = 'button';
            element.textContent = label;
            element.addEventListener('click', action);
            return element;
        }

        function write() {
            input.value = lines.join('\n');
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
                var invalid = /[|\r\n]/.test(control.value);
                control.setCustomValidity(invalid ? text.separator : '');
                if (!invalid) {
                    onChange(control.value);
                }
            });
            wrapper.appendChild(caption);
            wrapper.appendChild(control);
            container.appendChild(wrapper);
        }

        function render() {
            root.textContent = '';
            root.className = 'kk-rule-editor';
            input.hidden = !advanced;
            var toggle = button(advanced ? text.done : text.advanced, function () {
                advanced = !advanced;
                if (!advanced) {
                    lines = input.value === '' ? [] : input.value.split(/\r?\n/);
                }
                render();
                root.querySelector('button').focus();
            });
            root.appendChild(toggle);
            if (advanced) {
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

        lines = input.value === '' ? [] : input.value.split(/\r?\n/);
        render();
        new MutationObserver(function () { render(); }).observe(input, {attributes: true, attributeFilter: ['disabled']});
    };
});
