const menu = document.querySelector('.menu-toggle');
const sidebar = document.querySelector('#workspace-menu');
const stage = document.querySelector('.stage');
const narrow = matchMedia('(max-width: 1130px)');

function toggleMenu(open) {
    document.body.classList.toggle('menuOpen', open);
    menu.setAttribute('aria-expanded', String(open));
    stage.inert = open;
    sidebar.inert = narrow.matches && !open;
    if (open) sidebar.querySelector('[data-close-menu]').focus();
}

if (menu && sidebar && stage) {
    toggleMenu(false);
    narrow.addEventListener('change', () => toggleMenu(false));
    menu.addEventListener('click', () => toggleMenu(true));
    for (const trigger of document.querySelectorAll('[data-close-menu]')) {
        trigger.addEventListener('click', () => {
            toggleMenu(false);
            menu.focus();
        });
    }
    document.addEventListener('keydown', (event) => {
        if (document.querySelector('dialog[open]') || !document.body.classList.contains('menuOpen')) return;
        if (event.key === 'Escape') {
            toggleMenu(false);
            menu.focus();
        }
        if (event.key === 'Tab') {
            const focusable = [...sidebar.querySelectorAll('a[href], button:not([disabled])')];
            const first = focusable[0];
            const last = focusable.at(-1);
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });
}

for (const date of document.querySelectorAll('[data-user-zone]')) {
    const format = new Intl.DateTimeFormat(document.documentElement.lang === 'es' ? 'es-ES':'en-GB', {
        weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: date.dataset.userZone,
    });
    const iso = new Intl.DateTimeFormat('sv-SE', {
        day: '2-digit', month: '2-digit', year: 'numeric', timeZone: date.dataset.userZone,
    });
    const tick = () => {
        const now = new Date();
        const value = format.format(now).replaceAll('.', '');
        date.textContent = value[0].toUpperCase()+value.slice(1);
        date.dateTime = iso.format(now);
    };
    setInterval(tick, 30_000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) tick(); });
    window.addEventListener('pageshow', tick);
}

const finder = document.querySelector('[data-workspace-search]');
document.addEventListener('keydown', (event) => {
    if (document.querySelector('dialog[open]')) return;
    if (finder && !document.body.classList.contains('menuOpen') && (event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        finder.click();
    }
    const add = document.querySelector('[data-new-subscription]') || document.querySelector('a[href$="/subscriptions/create"]');
    if (add && !event.repeat && event.altKey && event.key.toLowerCase() === 'n' && !event.target.matches('input, textarea, select, [contenteditable]')) {
        event.preventDefault();
        add.click();
    }
});

const searchForm = document.querySelector('[data-search-results]');
if (searchForm) {
    const field = searchForm.querySelector('input[type="search"]');
    const results = [...document.querySelectorAll('[data-search-result]')];
    document.addEventListener('keydown', (event) => {
        const index = results.indexOf(document.activeElement);
        if (event.key === 'Escape' && index >= 0) {
            field.focus();
        }
        if (!results.length || (document.activeElement !== field && index < 0)) return;
        if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;
        event.preventDefault();
        if (event.key === 'ArrowUp' && index === 0) return field.focus();
        const next = index < 0 ? (event.key === 'ArrowUp' ? results.length - 1 : 0) : Math.min(results.length - 1, index + (event.key === 'ArrowDown' ? 1 : -1));
        results[next].focus();
    });
}

for (const button of document.querySelectorAll('[data-password-toggle]')) {
    const field = document.getElementById(button.dataset.passwordToggle);
    if (!field) continue;
    button.addEventListener('click', () => {
        const visible = field.type === 'password';
        field.type = visible ? 'text' : 'password';
        button.setAttribute('aria-label', visible ? button.dataset.hide : button.dataset.show);
    });
}

document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-dialog], [data-brand-dialog]');
    if (!trigger) return;
    const dialog = document.getElementById(trigger.dataset.dialog || trigger.dataset.brandDialog);
    if (!(dialog instanceof HTMLDialogElement)) return;
    if (trigger.dataset.brandDialog) event.preventDefault();
    dialog.showModal();
    dialog.addEventListener('close', () => trigger.focus(), {once:true});
});

for (const form of document.querySelectorAll('[data-subscription-form]')) {
    form.elements.currency.addEventListener('change', () => {
        form.querySelector('[data-price-unit]').textContent = form.elements.currency.value;
    });
    const presets = form.querySelector('[data-frequency-presets]');
    const unit = form.elements.namedItem('frequency_unit');
    const interval = form.elements.namedItem('frequency_interval');
    function syncPreset() {
        const value = interval.value + ':' + unit.value;
        presets.value = Array.from(presets.options).some(option => option.value === value) ? value : 'custom';
    }
    presets.addEventListener('change', () => {
        if (presets.value === 'custom') {
            unit.closest('details').open = true;
            interval.focus();
            return;
        }
        [interval.value, unit.value] = presets.value.split(':');
    });
    unit.addEventListener('change', syncPreset);
    interval.addEventListener('input', syncPreset);
    form.addEventListener('invalid', (event) => {
        const details = event.target.closest('details');
        if (details) details.open = true;
    }, true);
    syncPreset();
}

const billingForm = document.querySelector('[data-subscription-form]');
const billingSummary = document.querySelector('[data-subscription-summary]');

if (billingForm && billingSummary) {
    const message = billingSummary.querySelector('[data-summary-message]');
    const fields = [...billingSummary.querySelectorAll('[data-summary]')];
    let scheduled;
    let pending;

    function clearSummary(reason) {
        for (const field of fields) {
            if (field.dataset.summary !== 'name') field.textContent = '—';
            if (['trial', 'end'].includes(field.dataset.summary)) field.parentElement.hidden = true;
        }
        message.textContent = reason;
    }

    async function updateSummary() {
        const name = billingForm.elements.namedItem('name').value;
        billingSummary.querySelector('[data-summary=name]').textContent = name || '—';
        if (!billingForm.checkValidity()) {
            clearSummary(message.dataset.incomplete);
            return;
        }
        const data = new FormData(billingForm);
        data.set('preview_renewal', '1');
        const request = new AbortController();
        pending = request;
        try {
            const response = await fetch(billingForm.action, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: data,
                signal: request.signal,
            });
            if (!response.ok) {
                clearSummary(message.dataset.unavailable);
                return;
            }
            const result = await response.json();
            if (request.signal.aborted) return;
            for (const field of fields) {
                const value = result[field.dataset.summary];
                field.textContent = value ?? '—';
                if (['trial', 'end'].includes(field.dataset.summary)) field.parentElement.hidden = !value;
            }
            message.textContent = '';
        } catch (error) {
            if (error.name !== 'AbortError') clearSummary(message.dataset.unavailable);
        }
    }

    billingForm.addEventListener('input', () => {
        pending?.abort();
        clearTimeout(scheduled);
        scheduled = setTimeout(updateSummary, 350);
    });
}

document.addEventListener('submit', event => {
    const message = event.target.dataset.confirm;
    if (message && !window.confirm(message)) event.preventDefault();
});
