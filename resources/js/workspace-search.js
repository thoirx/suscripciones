/* Nota de aprendizaje. Coordina el diálogo de búsqueda y el avance de notificaciones.
   Los enlaces siguen siendo destinos reales y el servidor siempre decide el acceso. */
const form = document.querySelector('[data-quick]');
if (form) {
    const dialog = form.closest('dialog');
    const field = form.elements.q;
    const results = dialog.querySelector('[data-quick-results]');
    const status = dialog.querySelector('[data-quick-status]');
    const error = dialog.querySelector('[data-quick-error]');
    const shortcut = document.querySelector('[data-quick-key]');
    if (shortcut && /Mac/.test(navigator.platform)) shortcut.textContent = '⌘ K';

    let timer;
    let pending;
    let loadedQuery;

    async function refresh() {
        const url = new URL(form.action);
        const query = field.value;
        url.search = new URLSearchParams(new FormData(form));
        const request = pending = new AbortController();
        try {
            const response = await fetch(url, {
                signal: request.signal,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok || response.redirected) throw new Error();
            const fragment = new DOMParser().parseFromString(await response.text(), 'text/html')
                .querySelector('[data-workspace-fragment]');
            if (request.signal.aborted || query !== field.value || !dialog.open) return;
            if (!fragment) throw new Error();

            results.replaceChildren(...fragment.childNodes);
            results.scrollTop = 0;
            loadedQuery = query;
            const count = results.querySelectorAll('[data-search-result]').length;
            status.textContent = count ? status.dataset.results.replace(':count', String(count)) : status.dataset.empty;
        } catch {
            if (request.signal.aborted || !dialog.open) return;
            // Una persona aún puede enviar el formulario normal si falla la petición en segundo plano.
            error.hidden = false;
            status.textContent = error.textContent.trim();
        } finally {
            if (pending === request) {
                pending = undefined;
                results.removeAttribute('aria-busy');
            }
        }
    }

    function reset() {
        clearTimeout(timer);
        pending?.abort();
        pending = undefined;
        loadedQuery = undefined;
        results.removeAttribute('aria-busy');
        results.replaceChildren();
        error.hidden = true;
        status.textContent = '';
    }

    function schedule(delay) {
        reset();
        results.setAttribute('aria-busy', 'true');
        status.textContent = status.dataset.loading;
        timer = setTimeout(refresh, delay);
    }

    field.addEventListener('focus', () => {
        if (dialog.open && loadedQuery === undefined && !results.hasAttribute('aria-busy')) schedule(0);
    });
    field.addEventListener('input', () => schedule(200));
    dialog.addEventListener('close', () => {
        reset();
        field.value = '';
    });

    form.addEventListener('submit', event => {
        const first = results.querySelector('[data-search-result]');
        if (first && loadedQuery === field.value) {
            event.preventDefault();
            first.click();
        }
    });
    dialog.addEventListener('keydown', event => {
        if (event.isComposing) return;
        // Chrome puede usar Escape para vaciar el campo antes de cerrar un diálogo.
        if (event.key === 'Escape' && event.target === field) {
            event.preventDefault();
            dialog.close();
            return;
        }
        if (!['ArrowUp', 'ArrowDown'].includes(event.key)) return;
        const stops = [field, ...results.querySelectorAll('[data-search-result]')];
        const index = stops.indexOf(document.activeElement);
        if (index < 0 || stops.length === 1) return;
        event.preventDefault();
        const step = event.key === 'ArrowDown' ? 1 : -1;
        stops[(index + step + stops.length) % stops.length].focus();
    });
}

const bell = document.querySelector('[data-inbox-preview]');
if (bell) {
    const preview = document.getElementById(bell.getAttribute('aria-controls'));

    function togglePreview(open, returnFocus = false) {
        preview.hidden = !open;
        bell.setAttribute('aria-expanded', String(open));
        if (open) preview.querySelector('a').focus();
        if (returnFocus) bell.focus();
    }

    bell.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        togglePreview(preview.hidden);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !preview.hidden) {
            togglePreview(false, true);
        }
    });
    for (const type of ['click', 'focusin']) {
        document.addEventListener(type, event => {
            if (!preview.hidden && !bell.contains(event.target) && !preview.contains(event.target)) {
                togglePreview(false);
            }
        });
    }
}
