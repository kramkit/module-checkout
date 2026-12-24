(() => {
    'use strict';
    const root = document.querySelector('#checkout');
    if (!root || !HTMLFormElement.prototype.requestSubmit) return;
    let loading;
    const widgets = new WeakMap();

    function fail(box) {
        if (!box.isConnected) return;
        const warning = box.querySelector('p');
        warning.hidden = false;
        box.querySelector('input').value = '';
        box.removeAttribute('aria-busy');
        box.scrollIntoView({block: 'center'});
    }

    function mount(box) {
        if (!box.isConnected || widgets.has(box)) return;
        const data = box.dataset;
        const checkbox = data.type === 'recaptcha';
        const input = box.querySelector('input');
        const state = {};
        const reset = () => {
            clearTimeout(state.timer);
            input.value = '';
            state.button = null;
            box.removeAttribute('aria-busy');
        };
        state.fail = () => { reset(); fail(box); };
        try {
            state.id = window.grecaptcha.render(box.querySelector('.challenge'), {
                sitekey: data.sitekey,
                theme: data.theme,
                size: checkbox ? (box.clientWidth < 310 ? 'compact' : data.size) : 'invisible',
                badge: data.badge,
                'expired-callback': reset,
                'error-callback': state.fail,
                callback: token => {
                    if (!box.isConnected || !token) return;
                    const button = state.button;
                    reset();
                    box.querySelector('p').hidden = true;
                    input.value = token;
                    if (button?.isConnected) button.form.requestSubmit(button);
                }
            });
            widgets.set(box, state);
        } catch { fail(box); }
    }

    function refresh() {
        const boxes = [...root.querySelectorAll('.verification')]
            .filter(box => !box.closest('details:not([open])') && !widgets.has(box));
        if (!boxes.length) return;
        if (!loading) {
            loading = new Promise((resolve, reject) => {
                window.kramkitVerificationReady = resolve;
                const script = document.createElement('script');
                script.src = 'https://www.google.com/recaptcha/api.js?render=explicit&onload=kramkitVerificationReady'
                    + (boxes[0].dataset.lang ? '&hl=' + encodeURIComponent(boxes[0].dataset.lang) : '');
                script.onerror = reject;
                document.head.append(script);
            });
        }
        loading.then(() => boxes.forEach(mount), () => {
            loading = null;
            boxes.forEach(fail);
        });
    }

    root.addEventListener('submit', event => {
        const button = event.submitter;
        if (!button || !['place', 'apply'].includes(button.value)) return;
        const box = event.target.querySelector('.verification[data-action="' + button.value + '"]');
        if (!box || box.querySelector('input').value) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        const state = widgets.get(box);
        if (!state) refresh();
        if (!state || box.dataset.type === 'recaptcha') return fail(box);
        if (state.button) return;
        state.button = button;
        box.setAttribute('aria-busy', 'true');
        state.timer = setTimeout(state.fail, 120000);
        try {
            window.grecaptcha.execute(state.id, {action: button.value})?.catch(() => {
                if (state.button === button) state.fail();
            });
        } catch {
            state.fail();
        }
    }, true);
    root.addEventListener('kramkit:updated', refresh);
    root.addEventListener('toggle', refresh, true);
    refresh();
})();
