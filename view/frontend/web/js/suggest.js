(() => {
  'use strict';
  let timer, controller, list, field, items = [], active = -1, serial = 0;
  const close = () => {
    list?.remove();
    if (field) {
      field.setAttribute('aria-expanded', 'false');
      field.removeAttribute('aria-activedescendant');
      field.removeAttribute('aria-controls');
    }
    list = null; items = []; active = -1;
  };
  const cancel = () => { clearTimeout(timer); controller?.abort(); serial++; close(); };
  const lookup = (address, name) => address.querySelector('[name$="[' + name + ']"]');
  const select = index => {
    const item = items[index], address = field?.closest('.address');
    if (!item || !address) return;
    const changes = [[field, item.postcode], [lookup(address, 'city'), item.city]];
    const region = lookup(address, 'region_id');
    if (item.region_id && region && [...region.options].some(option => option.value === item.region_id)) {
      changes.push([region, item.region_id]);
    }
    cancel();
    changes.forEach(([element, value]) => { if (element) element.value = value; });
    changes.forEach(([element]) => {
      if (element) {
        element.dispatchEvent(new Event('input', {bubbles: true}));
        element.dispatchEvent(new Event('change', {bubbles: true}));
      }
    });
    cancel();
  };
  document.addEventListener('input', e => {
    const input = e.target;
    if (e.isComposing || !input.matches?.('.address input[name$="[postcode]"]')) return;
    cancel();
    const form = input.closest('form[data-layout][data-suggest]'), address = input.closest('.address');
    const country = lookup(address, 'country_id')?.value, key = form?.querySelector('[name="form_key"]')?.value;
    if (!form || !country || !key || input.value.trim().length < 2) return;
    field = input;
    const value = input.value.trim(), request = serial;
    timer = setTimeout(async () => {
      controller = new AbortController();
      try {
        const body = new URLSearchParams({form_key: key, country, postcode: value});
        const response = await fetch(form.dataset.suggest, {method: 'POST', body, signal: controller.signal, credentials: 'same-origin'});
        if (!response.ok) return;
        const data = await response.json();
        if (request !== serial || !input.isConnected || input.value.trim() !== value || !Array.isArray(data.suggestions) || !data.suggestions.length) return;
        items = data.suggestions;
        list = document.createElement('div');
        list.id = 'postal-suggestions'; list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', form.dataset.suggestLabel || 'Address suggestions');
        input.setAttribute('role', 'combobox'); input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', list.id); input.setAttribute('aria-expanded', 'true');
        items.forEach((item, index) => {
          const option = document.createElement('div');
          option.id = list.id + '-' + index; option.setAttribute('role', 'option');
          option.textContent = item.postcode + ' — ' + item.city;
          option.addEventListener('mousedown', event => event.preventDefault());
          option.addEventListener('click', () => select(index));
          list.append(option);
        });
        input.insertAdjacentElement('afterend', list);
      } catch (error) { if (request === serial && error.name !== 'AbortError') close(); }
    }, 250);
  });
  document.addEventListener('keydown', e => {
    if (e.isComposing || e.target !== field || !list) return;
    if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); cancel(); return; }
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault(); e.stopImmediatePropagation();
      active = (active < 0 && e.key === 'ArrowUp') ? items.length - 1 : (active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
      [...list.children].forEach((option, i) => option.setAttribute('aria-selected', String(i === active)));
      field.setAttribute('aria-activedescendant', list.children[active].id);
      list.children[active].scrollIntoView({block: 'nearest'});
    } else if (e.key === 'Enter' && active >= 0) {
      e.preventDefault(); e.stopImmediatePropagation(); select(active);
    }
  }, true);
  document.addEventListener('kramkit:updated', cancel);
  document.addEventListener('change', e => { if (e.target.matches?.('[id$="-country_id"]')) cancel(); });
  document.addEventListener('focusin', e => { if (field && e.target !== field && !list?.contains(e.target)) cancel(); });
})();
