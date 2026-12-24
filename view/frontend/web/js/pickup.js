(() => {
  'use strict';
  const normalize = value => value.normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase().replace(/\s+/g, '');
  const refresh = wrapper => {
    const form = wrapper.closest('form');
    const select = form?.querySelector('select#pickup');
    const input = wrapper.querySelector('input[type="search"]');
    const status = wrapper.querySelector('[role="status"]');
    if (!select || !input || !status) return;
    const options = [...select.options].filter(option => option.value !== '');
    wrapper.hidden = options.length <= 5;
    const query = wrapper.hidden ? '' : normalize(input.value.trim());
    let matches = 0;
    options.forEach(option => {
      const match = normalize(option.textContent).includes(query);
      if (match) matches++;
      option.hidden = !match && !option.selected;
    });
    status.textContent = (wrapper.dataset.count || 'Matching locations %1').replace('%1', String(matches));
  };
  const setup = root => root.querySelectorAll('.pickup-filter').forEach(refresh);
  document.addEventListener('input', event => {
    const input = event.target;
    if (input.matches?.('.pickup-filter input[type="search"]')) refresh(input.closest('.pickup-filter'));
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Enter' && event.target.matches?.('.pickup-filter input[type="search"]')) {
      event.preventDefault();
      event.stopPropagation();
    }
  }, true);
  document.addEventListener('change', event => {
    if (event.target.matches?.('select#pickup')) {
      const wrapper = event.target.form?.querySelector('.pickup-filter');
      if (wrapper) refresh(wrapper);
    }
  });
  document.addEventListener('kramkit:updated', event => setup(event.target));
  setup(document);
})();
