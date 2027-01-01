/* Nota de aprendizaje. Coordina el menú responsive y los desplegables de la cuenta.
   El servidor decide los enlaces renderizados y la autorización de sus destinos. */
const menu = document.querySelector('.menu-toggle');
const sidebar = document.querySelector('#workspace-menu');
const stage = document.querySelector('.z-frame');
const narrow = matchMedia('(max-width: 1000px)');

// Las preferencias de presentación se guardan por navegador y solo contienen booleanos.
function readShellPreference(key) {
    try {
        return localStorage.getItem('nova.shell.' + key) === 'true';
    } catch {
        return false;
    }
}

function saveShellPreference(key, value) {
    try {
        localStorage.setItem('nova.shell.' + key, String(value));
    } catch {
        // El menú sigue operativo cuando el navegador prohíbe el almacenamiento.
    }
}

if (menu && sidebar && stage) {
    const closer = sidebar.querySelector('[data-close-menu]');
    const accountButton = sidebar.querySelector('[data-shell-account]');
    const accountPanel = document.getElementById(accountButton.getAttribute('aria-controls'));
    const modulesButton = sidebar.querySelector('[data-shell-modules]');

    function toggleAccount(open, returnFocus = false) {
        accountPanel.hidden = !open;
        accountButton.setAttribute('aria-expanded', String(open));
        if (open) accountPanel.querySelector('button').focus();
        if (returnFocus) accountButton.focus();
    }

    function toggleDrawer(open) {
        document.body.classList.toggle('z-open', open);
        menu.setAttribute('aria-expanded', String(narrow.matches ? open : !document.body.classList.contains('z-mini')));
        stage.inert = open;
        sidebar.inert = narrow.matches && !open;
        if (open) {
            // Espera al primer pintado visible del cajón antes de mover el foco.
            requestAnimationFrame(() => {
                if (!sidebar.inert && !sidebar.contains(document.activeElement)) closer.focus({ preventScroll: true });
            });
        } else {
            toggleAccount(false);
        }
    }

    document.body.classList.toggle('z-mini', readShellPreference('compact'));
    toggleDrawer(false);
    narrow.addEventListener('change', () => {
        // Si un control va a ocultarse, conserva su origen antes de cerrar el cajón y Cuenta.
        const focused = document.activeElement;
        const fromAccount = accountPanel.contains(focused);
        // El navegador puede retirar el foco del cierre al ocultarlo antes de entregar el cambio de ancho.
        const blurredDrawer = focused === document.body && document.body.classList.contains('z-open');
        const losesFocus = fromAccount || focused === closer || blurredDrawer || (narrow.matches && sidebar.contains(focused));
        toggleDrawer(false);
        if (!losesFocus) return;

        // En escritorio, el disparador de Cuenta continúa la secuencia de Tab del panel.
        const accountAvailable = !narrow.matches && fromAccount && !accountButton.disabled
            && accountButton.getClientRects().length > 0 && getComputedStyle(accountButton).visibility === 'visible';
        (accountAvailable ? accountButton : menu).focus();
    });
    menu.addEventListener('click', () => {
        if (narrow.matches) {
            toggleDrawer(true);
        } else {
            saveShellPreference('compact', document.body.classList.toggle('z-mini'));
            toggleDrawer(false);
        }
    });
    for (const trigger of document.querySelectorAll('[data-close-menu]')) {
        trigger.addEventListener('click', () => {
            toggleDrawer(false);
            menu.focus();
        });
    }

    if (modulesButton) {
        const modules = document.getElementById(modulesButton.getAttribute('aria-controls'));
        const toggleModules = open => {
            modules.hidden = !open;
            modulesButton.setAttribute('aria-expanded', String(open));
        };
        toggleModules(modules.hasAttribute('data-active-module') || readShellPreference('modules'));
        modulesButton.addEventListener('click', () => {
            const open = modules.hidden;
            toggleModules(open);
            saveShellPreference('modules', open);
            if (open) modulesButton.scrollIntoView({ block: 'nearest' });
        });
        sidebar.querySelector('[aria-current="page"]')?.scrollIntoView({ block: 'nearest' });
    }

    accountButton.addEventListener('click', () => toggleAccount(accountPanel.hidden));
    document.addEventListener('click', event => {
        if (!accountPanel.hidden && !accountPanel.contains(event.target) && !accountButton.contains(event.target)) {
            toggleAccount(false);
        }
    });

    document.addEventListener('keydown', event => {
        if (document.querySelector('dialog[open]')) return;
        const drawerOpen = document.body.classList.contains('z-open');
        if (event.key === 'Escape') {
            if (!accountPanel.hidden) {
                toggleAccount(false, true);
            } else if (drawerOpen) {
                toggleDrawer(false);
                menu.focus();
            }
        }
        // Un cajón abierto contiene el foco. Los enlaces de módulos ocultos quedan fuera del ciclo.
        if (drawerOpen && event.key === 'Tab') {
            const focusable = [...sidebar.querySelectorAll('a[href], button:not([disabled])')]
                .filter(element => element.getClientRects().length > 0);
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
    if (finder && !document.body.classList.contains('z-open') && (event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        finder.click();
    }
    if (!event.altKey || event.repeat || document.body.classList.contains('z-open')
        || event.target.matches('input, textarea, select, [contenteditable]')) return;
    const shortcut = event.key.toLowerCase();
    const target = shortcut === 'n'
        ? document.querySelector('[data-new-subscription], a[href$="/subscriptions/create"]')
        : (shortcut === 'c' ? document.querySelector('[data-shell-calendar]') : null);
    if (target) {
        event.preventDefault();
        target.click();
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
        // El botón de identidad conserva foco, acción anunciada e icono al alternar la visibilidad.
        if (button.hasAttribute('aria-pressed')) {
            button.setAttribute('aria-pressed', String(visible));
            button.querySelector('[data-lucide="eye"]').toggleAttribute('hidden', visible);
            button.querySelector('[data-lucide="eye-off"]').toggleAttribute('hidden', !visible);
        }
    });
}

for (const form of document.querySelectorAll('[data-subscription-form]')) {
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
    const forecast = billingSummary.querySelector('[data-forecast]');
    const category = billingSummary.querySelector('[data-preview-category]');
    let scheduled;
    let pending;

    function clearSummary(reason) {
        for (const field of fields) {
            if (field.dataset.summary !== 'name') field.textContent = '—';
            if (['trial', 'end'].includes(field.dataset.summary)) field.parentElement.hidden = true;
        }
        forecast.hidden = true;
        message.hidden = false;
        message.textContent = reason;
    }

    async function updateSummary() {
        const name = billingForm.elements.namedItem('name').value;
        billingSummary.querySelector('[data-summary=name]').textContent = name || '—';
        category.textContent = billingForm.elements.namedItem('plan')?.value || category.dataset.category;
        // Consultar validity no dispara los avisos nativos mientras se escribe.
        if ([...billingForm.elements].some(control => control.willValidate && !control.validity.valid)) {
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
            if (request.signal.aborted) return;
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
            forecast.hidden = !result.forecast;
            message.hidden = Boolean(result.forecast);
            message.textContent = message.dataset.noCharges;
            if (result.forecast) {
                forecast.querySelector('[data-forecast-total]').textContent = result.forecast.total;
                forecast.querySelectorAll('[data-forecast-month]').forEach((button,index) => {
                    const month = result.forecast.months[index];
                    const caption = month.label + ' · ' + month.amount;
                    button.dataset.caption = caption;
                    button.setAttribute('aria-label',caption);
                    button.querySelector('i').style.height = month.height + '%';
                    button.querySelector('b').textContent = month.initial;
                });
            }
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
