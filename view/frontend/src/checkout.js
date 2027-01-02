(() => {
  'use strict';
  const main = document.querySelector('#checkout');
  if (!main || !HTMLFormElement.prototype.requestSubmit) return;
  const $ = (css, root = main) => root.querySelector(css);
  const small = matchMedia('(max-width:760px)'), drafts = new Map();
  const btn = (v, root) => $(`button[value="${v}"]`, root);
  const {layout} = $('form').dataset;
  const inline = () => layout === 'continuous' || layout === 'adaptive' && !small.matches;
  const submit = v => btn(v)?.click();
  const position = (open = !small.matches) => {
    if (!$('aside iframe')) $('.flow')[small.matches ? 'before' : 'after']($('aside'));
    $('.receipt').open = open;
  };
  let auto, wait, request, interrupted;
  const clearUpdates = () => {
    clearTimeout(auto);
    clearTimeout(wait);
    auto = wait = null;
  };
  const dirty = () => [...main.querySelectorAll('.quantity input')].find(i => i.value !== i.defaultValue);
  const focus = (el, scroll = true) => {
    el.focus({preventScroll: true});
    if (scroll) el.scrollIntoView({block: 'center'});
  };
  document.documentElement.classList.add('enhanced');
  position();
  small.addEventListener?.('change', () => position());
  if (inline() && !$('.wallets') && $('#email[readonly]') && !$(':invalid,.error:not([hidden])'))
    auto = setTimeout(submit, 250, 'review');

  const on = main.addEventListener.bind(main);
  on('input', ({target: el}) => {
    clearTimeout(auto);
    if (el.dataset.po) drafts.set(el.dataset.po, el.value);
    if (el.name && el.closest('#entry')) $('.saved-review')?.remove();
    if (el.name && el.closest('#entry') && $('#pay')) {
      $('#pay').remove();
      $('.primary[value=review]').hidden = false;
    }
    if (el.type === 'number') {
      const edit = dirty();
      $('.pending').hidden = $('.review-quantity').hidden = !edit;
      $('.primary:not([hidden])').disabled = !!(edit || wait);
    }
  });
  on('change', ({target: el}) => {
    clearTimeout(auto);
    auto = null;
    if (el.matches('[id$="-country_id"],#separate,#pickup')) return submit('fields');
    if (el.matches('.saved-address')) return submit(el.name.replace('saved_', 'load_'));
    if (el.type === 'radio') {
      btn('place').disabled = true;
      clearTimeout(wait);
      wait = setTimeout(() => {
        wait = null;
        submit('options');
      }, el.matches(':focus-visible') ? 140 : 0);
    } else if (el.name && el.closest('#entry') && inline()) {
      auto = setTimeout(() => {
        if (!$('#pay,:invalid,#entry input:focus:not([type=checkbox]),#entry select:focus')) submit('review');
      }, 180);
    }
  });
  const failure = (form, action, retryable) => {
    form.inert = false;
    form.removeAttribute('aria-busy');
    const retry = $('.retry');
    retry.hidden = !retryable;
    retry.onclick = retryable ? () => submit(action) : null;
    const error = $('.error');
    error.textContent = form.dataset.failure;
    error.hidden = false;
    focus(error);
  };
  on('keydown', e => {
    const el = e.target;
    if (e.key !== 'Enter' || e.isComposing || e.keyCode === 229 || !el.matches('input')) return;
    e.preventDefault();
    if (el.type === 'number') return submit(el.nextElementSibling.value);
    if (el.closest('.coupon')) submit('apply');
    else if (!$('#pay')) submit('review');
    else btn('place').focus();
  });
  on('submit', async e => {
    clearUpdates();
    const form = e.target, action = e.submitter?.value;
    if ($('form[aria-busy]') || form.hasAttribute('aria-busy')) return e.preventDefault();
    if (!action) return;
    const edit = dirty();
    if (action === 'locate' || edit && !/^(quantity|delete_item):/.test(action)) {
      e.preventDefault();
      $('.receipt').open = true;
      return focus(edit || $('.receipt > summary'));
    }
    form.setAttribute('aria-busy', 'true');
    if (action === 'place' || e.submitter.name === 'wallet') {
      // The next page may be a redirect or a confirmation without view transitions.
      document.querySelector('#checkout-arrival')?.remove();
      return;
    }
    e.preventDefault();
    const data = new FormData(form);
    data.set('action', action);
    const old = document.activeElement, {open} = $('.receipt'), entry = $('#entry');
    const current = request = {
      action,
      retryable: action === 'locations' || !!e.submitter.matches?.('.manual'),
      controller: typeof AbortController === 'undefined' ? null : new AbortController()
    };
    form.inert = true;
    try {
      const res = await fetch(form.getAttribute('action'), {
        method: 'POST', body: data, headers: {'X-Checkout-Fragment': 'form'}, signal: current.controller?.signal
      });
      if (request !== current) return;
      if (res.redirected) return location.assign(res.url);
      if (!res.ok) throw Error();
      const html = await res.text();
      if (request !== current) return;
      const next = $('form[data-layout]', new DOMParser().parseFromString(html, 'text/html'));
      if (!next) throw Error();
      const pay = $('#pay', next);
      if (pay && entry && inline()) {
        $('.primary[value=review]', entry).hidden = true;
        $('.wallets', entry)?.remove();
        $('#confirmed', next).replaceWith(entry);
      }
      const po = next.elements.po_number;
      if (po) po.value = drafts.get(po.dataset.po) ?? po.value;
      form.replaceWith(next);
      position(open || !!$('.coupon[open]'));
      main.dispatchEvent(new CustomEvent('kramkit:updated', {bubbles: true, detail: {action}}));
      const error = $('.error:not([hidden])');
      $('#updates').textContent = $('.total').textContent.trim().replace(/\s+/g, ' ');
      const same = old.id ? $('#' + old.id) :
        [...next.elements].find(el => el.name === old.name && el.value === old.value && el.name);
      const locations = action === 'locations' && $('#pickup,#pickup-result');
      focus(error || locations || action === 'review' && pay?.querySelector(':checked') || same || $('h1'),
        error || locations || /^(review|edit)$/.test(action));
    } catch {
      if (request === current) failure(form, action, current.retryable);
    } finally {
      if (request === current) request = null;
    }
  });
  addEventListener('pagehide', () => {
    if (request) {
      interrupted = request;
      request = null;
      interrupted.controller?.abort();
    } else if (wait != null) {
      interrupted = {action: 'options', retryable: true};
    }
    clearUpdates();
  });
  addEventListener('pageshow', () => {
    $('form').removeAttribute('aria-busy');
    $('#express-start')?.removeAttribute('aria-busy');
    if (interrupted) {
      const {action, retryable} = interrupted;
      interrupted = null;
      failure($('form'), action, retryable);
    }
  });
})();
