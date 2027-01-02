(() => {
  'use strict';
  let timer, controller, popup, list, context, items = [], active = -1, serial = 0, applying = false, choosing = false;
  const lookup = (address, name) => address.querySelector('[name$="[' + name + ']"]');
  const streetLines = address => [...address.querySelectorAll('input[name$="[street][]"]')];

  function close() {
    popup?.remove();
    const input = context?.input;
    if (input) {
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
      input.removeAttribute('aria-controls');
    }
    popup = list = null;
    items = [];
    active = -1;
  }

  function interrupt() {
    clearTimeout(timer);
    controller?.abort();
    serial++;
    choosing = false;
    close();
  }

  function reset() {
    interrupt();
    context = null;
  }

  function valid(current) {
    return context === current && current.input.isConnected && !current.form.getAttribute('aria-busy')
      && current.input.value.trim() === current.query && lookup(current.address, 'country_id')?.value === current.country;
  }

  async function request(current, parameters) {
    const sequence = serial;
    controller = new AbortController();
    try {
      const body = new URLSearchParams({form_key: current.key, country: current.country, ...parameters});
      const response = await fetch(current.form.dataset.suggest, {
        method: 'POST', body, signal: controller.signal, mode: 'same-origin', redirect: 'error'
      });
      const data = response.ok ? await response.json() : {};
      if (sequence === serial && valid(current)) return data;
    } catch (error) {
      if (sequence === serial && valid(current) && error.name !== 'AbortError') return {};
    }
    return null;
  }

  function apply(changes) {
    reset();
    applying = true;
    try {
      const changed = changes.filter(([element, value]) => element && typeof value === 'string' && element.value !== value);
      changed.forEach(([element, value]) => {
        element.value = value;
        if (value) {
          const details = element.closest('details.optional');
          if (details) details.open = true;
        }
      });
      changed.forEach(([element]) => {
        element.dispatchEvent(new Event('input', {bubbles: true}));
        element.dispatchEvent(new Event('change', {bubbles: true}));
      });
    } finally {
      applying = false;
    }
  }

  function regionValue(region, id) {
    return typeof id === 'string' && [...region.options].some(option => option.value === id) ? id : '';
  }

  function status(input, text) {
    popup = document.createElement('div');
    popup.setAttribute('role', 'status');
    popup.textContent = text;
    input.insertAdjacentElement('afterend', popup);
  }

  async function select(index) {
    const current = context, item = items[index];
    if (!current || !item || !valid(current) || choosing) return;
    const {address, input, country} = current;
    const region = lookup(address, 'region_id');
    if (current.kind === 'postcode') {
      const changes = [[input, item.postcode], [lookup(address, 'city'), item.city]];
      if (region && item.region_id) changes.push([region, regionValue(region, item.region_id) || region.value]);
      apply(changes);
      return;
    }

    interrupt();
    choosing = true;
    if (!item.more) current.search = '';
    status(input, current.form.dataset.suggestPending);
    const data = await request(current, {lookup: 'choice', token: item.token, query: current.query});
    if (data === null) return;
    choosing = false;
    close();
    if (item.more && data.suggestions?.length) {
      show(current, data);
      return;
    }
    const selected = data.address;
    if (!selected || selected.country_id !== country || !Array.isArray(selected.street)
        || !selected.street[0] || typeof selected.city !== 'string') {
      status(input, current.form.dataset.suggestFailure);
      return;
    }
    const changes = [
      [lookup(address, 'country_id'), selected.country_id],
      [lookup(address, 'city'), selected.city],
      [lookup(address, 'postcode'), selected.postcode],
      region ? [region, regionValue(region, selected.region_id)] : [lookup(address, 'region'), selected.region]
    ];
    streetLines(address).forEach((line, offset) => {
      if (!offset || !line.value.trim()) changes.push([line, selected.street[offset]]);
    });
    apply(changes);
  }

  function show(current, data) {
    if (!Array.isArray(data.suggestions) || !data.suggestions.length) return;
    const {input, form} = current;
    items = data.suggestions;
    popup = document.createElement('div');
    if (data.provider === 'google') {
      const source = document.createElement('small');
      source.className = 'address-suggestion-source';
      source.setAttribute('translate', 'no');
      source.textContent = 'Google Maps';
      popup.append(source);
    }
    list = document.createElement('div');
    list.id = 'postal-suggestions';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', form.dataset.suggestLabel);
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', list.id);
    input.setAttribute('aria-expanded', 'true');
    items.forEach((item, index) => {
      const option = document.createElement('div');
      option.id = list.id + '-' + index;
      option.setAttribute('role', 'option');
      option.setAttribute('aria-selected', 'false');
      option.textContent = current.kind === 'postcode' ? item.postcode + ' — ' + item.city : item.label;
      option.addEventListener('mousedown', event => event.preventDefault());
      option.addEventListener('click', () => select(index));
      list.append(option);
    });
    popup.append(list);
    input.insertAdjacentElement('afterend', popup);
  }

  document.addEventListener('input', e => {
    if (applying) return;
    const input = e.target;
    const address = input.closest?.('.address'), form = address?.closest('form[data-layout][data-suggest]');
    if (e.isComposing || !form) return;
    const country = lookup(address, 'country_id')?.value, key = form.querySelector('[name="form_key"]')?.value;
    const postcode = form.dataset.suggestLocal && input.matches('input[name$="[postcode]"]');
    const street = form.dataset.suggestStreet && input === streetLines(address)[0];
    const search = context?.input === input ? context.search : '';
    reset();
    if (!country || !key || !postcode && !street) return;
    const query = input.value.trim(), length = [...query].length;
    if (length < (street ? 4 : 2) || length > (street ? 128 : 32)) return;
    const current = context = {input, form, address, country, key, query, kind: street ? 'street' : 'postcode', search};
    if (street && !current.search) {
      const random = globalThis.crypto?.getRandomValues(new Uint8Array(16));
      if (!random) return;
      current.search = [...random].map(byte => byte.toString(16).padStart(2, '0')).join('');
    }
    timer = setTimeout(async () => {
      const data = await request(current, street
        ? {lookup: 'street', query, search: current.search} : {postcode: query});
      if (data) show(current, data);
    }, street ? 300 : 200);
  });

  document.addEventListener('keydown', e => {
    if (e.isComposing || e.target !== context?.input) return;
    if (e.key === 'Escape' || e.key === 'Enter' && choosing) {
      e.preventDefault();
      e.stopImmediatePropagation();
      if (e.key === 'Escape') reset();
      return;
    }
    if (!list) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      e.stopImmediatePropagation();
      active = (active < 0 && e.key === 'ArrowUp') ? items.length - 1 : (active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
      [...list.children].forEach((option, i) => option.setAttribute('aria-selected', String(i === active)));
      context.input.setAttribute('aria-activedescendant', list.children[active].id);
      list.children[active].scrollIntoView({block: 'nearest'});
    } else if (e.key === 'Enter' && active >= 0) {
      e.preventDefault();
      e.stopImmediatePropagation();
      select(active);
    }
  }, true);
  document.addEventListener('kramkit:updated', reset);
  document.addEventListener('change', e => { if (e.target.matches?.('[id$="-country_id"]')) reset(); });
  const outside = e => { if (context && e.target !== context.input && !popup?.contains(e.target)) reset(); };
  document.addEventListener('focusin', outside);
  document.addEventListener('pointerdown', outside);
})();
