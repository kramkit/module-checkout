(() => {
  'use strict';
  const main = document.querySelector('#checkout');
  if (!main || !HTMLFormElement.prototype.requestSubmit) return;
  const small = matchMedia('(max-width: 760px)');
  const find = css => main.querySelector(css);
  const layout = find('form').dataset.layout;
  const inline = () => layout === 'continuous' || !small.matches && layout === 'adaptive';
  const submit = action => {
    const btn = find('button[value="' + action + '"]');
    if (btn && !btn.disabled) btn.form.requestSubmit(btn);
  };
  const position = open => {
    if (!find('aside iframe')) find('.flow')[small.matches ? 'before' : 'after'](find('aside'));
    find('.receipt').open = open;
  };
  let timer, delay;
  const dirty = () => [...main.querySelectorAll('.quantity input')].find(el => el.value !== el.defaultValue);
  document.documentElement.classList.add('enhanced');
  position(!small.matches);
  small.addEventListener?.('change', () => position(!small.matches));
  if (inline() && find('#email[readonly]') && !find(':invalid,.error:not([hidden])')) {
    timer = setTimeout(() => submit('review'), 250);
  }

  main.addEventListener('input', ({target: el}) => {
    clearTimeout(timer);
    if (el.name && el.closest('#entry') && find('#pay')) {
      find('#pay').remove();
      find('button[value="review"]').hidden = false;
    }
    if (el.type === 'number') {
      const edit = dirty();
      find('.pending').hidden = !edit;
      find('.primary:not([hidden])').disabled = !!(edit || delay);
    }
  });
  main.addEventListener('change', ({target: el}) => {
    if (el.matches('[id$="-country_id"], #separate, #pickup')) return submit('fields');
    if (el.matches('.saved-address')) return submit(el.name.replace('saved_', 'load_'));
    if (el.type === 'radio') {
      find('button[value="place"]').disabled = true;
      clearTimeout(delay);
      delay = setTimeout(() => submit('options'), 140);
    } else if (el.name && el.closest('#entry') && inline()) {
      timer = setTimeout(() => {
        if (!find('#pay,:invalid,#entry input:focus:not([type=checkbox]),#entry select:focus')) submit('review');
      }, 180);
    }
  });
  main.addEventListener('keydown', e => {
    const field = e.target;
    if (e.key !== 'Enter' || e.isComposing || e.keyCode === 229 || !field.matches('input')) return;
    e.preventDefault();
    if (field.type === 'number') return submit(field.nextElementSibling.value);
    if (field.closest('.coupon')) submit('apply');
    else if (!find('#pay')) submit('review');
    else find('button[value="place"]').focus();
  });
  main.addEventListener('submit', async e => {
    clearTimeout(timer);
    clearTimeout(delay);
    delay = null;
    const form = e.target;
    if (form.hasAttribute('aria-busy')) return e.preventDefault();
    const action = e.submitter?.value;
    if (!action) return;
    const changed = dirty();
    if (changed && !/^(quantity|delete_item):/.test(action)) {
      e.preventDefault();
      find('.receipt').open = true;
      changed.focus();
      return;
    }
    form.setAttribute('aria-busy', 'true');
    if (action === 'place') return;
    e.preventDefault();
    const data = new FormData(form);
    data.set('action', action);
    const focus = document.activeElement;
    const open = find('.receipt').open;
    const entry = find('#entry');
    form.inert = true;
    try {
      const res = await fetch(form.getAttribute('action'), {
        method: 'POST', body: data, headers: {'X-Checkout-Fragment': 'form'}
      });
      if (res.redirected) return location.assign(res.url);
      if (!res.ok) throw Error();
      const next = new DOMParser().parseFromString(await res.text(), 'text/html')
        .querySelector('form[data-layout]');
      if (!next) throw Error();
      const pay = next.querySelector('#pay');
      if (pay && entry && inline()) {
        entry.querySelector('button[value="review"]').hidden = true;
        next.querySelector('#confirmed').replaceWith(entry);
      }
      form.replaceWith(next);
      position(open || !!find('.coupon[open]'));
      main.dispatchEvent(new CustomEvent('kramkit:updated', {bubbles: true, detail: {action}}));
      const error = find('.error:not([hidden])');
      find('#updates').textContent = find('.total').textContent.trim().replace(/\s+/g, ' ');
      const same = focus.id ? find('#' + focus.id) :
        [...next.elements].find(el => el.name === focus.name && el.value === focus.value && el.name);
      const dest = error || (action === 'review' && pay?.querySelector(':checked'))
        || same || find('h1');
      dest.focus({preventScroll: true});
      if (error || ['review', 'edit'].includes(action)) dest.scrollIntoView({block: 'center'});
    } catch {
      form.inert = false;
      form.removeAttribute('aria-busy');
      find('button[value="options"]')?.classList.remove('manual');
      const error = find('.error');
      error.textContent = form.dataset.failure;
      error.hidden = false;
      error.focus();
    }
  });
  window.addEventListener('pageshow', () => find('form').removeAttribute('aria-busy'));
})();
