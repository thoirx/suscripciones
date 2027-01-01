document.addEventListener('change', event => {
    if (event.target.matches('[data-route-select]')) location.assign(event.target.value);
});
for (const trigger of document.querySelectorAll('[data-go]')) {
    trigger.addEventListener('click', () => location.assign(trigger.dataset.go));
}
// Los filtros de listado actualizan la vista y conservan la URL para volver al mismo estado.
for (const form of document.querySelectorAll('[data-live-filters]')) {
    const input = form.querySelector('input[type=search]');
    const target = document.querySelector('#results');
    const exportLink = document.querySelector('.export');
    exportLink?.addEventListener('click', event => {
        if (exportLink.hasAttribute('data-pending') || exportLink.getAttribute('aria-disabled') === 'true') event.preventDefault();
    });
    let timer, controller;
    async function refresh() {
        const url = new URL(form.action);
        url.search = new URLSearchParams(new FormData(form));
        const active = controller = new AbortController();
        try {
            const response = await fetch(url,{signal:active.signal, headers:{'X-Requested-With':'XMLHttpRequest'}});
            if (!response.ok || response.redirected) throw Error();
            const fragment = new DOMParser().parseFromString(await response.text(),'text/html');
            if (active.signal.aborted) return;
            const results = fragment.querySelector('#results');
            if (!results) throw Error();
            target.replaceChildren(...results.childNodes);
            const count = fragment.querySelector('[data-live-count]');
            if (count) document.querySelector('[data-live-count]').textContent = count.textContent;
            const oldNavigation = document.querySelectorAll('[data-list-state]');
            fragment.querySelectorAll('[data-list-state]').forEach((nav,index) => oldNavigation[index].replaceChildren(...nav.childNodes));
            const download = fragment.querySelector('.export');
            if (download && exportLink) {
                for (const name of ['href','aria-disabled','tabindex']) {
                    if (download.hasAttribute(name)) exportLink.setAttribute(name, download.getAttribute(name));
                    else exportLink.removeAttribute(name);
                }
                exportLink.removeAttribute('data-pending');
            }
            target.removeAttribute('aria-busy');
            history.replaceState(null,'',url);
        } catch {
            if (!active.signal.aborted) location.assign(url);
        }
    }
    function schedule(delay) {
        clearTimeout(timer);
        controller?.abort();
        target.setAttribute('aria-busy', 'true');
        exportLink?.setAttribute('data-pending', '');
        timer = setTimeout(refresh,delay);
    }
    input.addEventListener('input',()=>schedule(200));
    for (const control of form.elements) {
        if (!control.matches('select, input[type=checkbox]')) continue;
        control.addEventListener('change',()=>{
            const destination = control.selectedOptions?.[0]?.dataset.link;
            if (destination) return location.assign(destination);
            schedule(0);
        });
    }

}

for (const form of document.querySelectorAll('form[data-settings]')) {
    form.addEventListener('change', event => {
        const input = event.target;
        if (!input.matches('[data-policy]')) return;
        form.elements.policy.value = input.dataset.policy;
        form.elements.enabled.value = input.checked ? '1' : '0';
        form.requestSubmit();
    });
}

const picker = document.getElementById('service-picker');
if (picker) {
    const field = picker.querySelector('input');
    const choices = [...picker.querySelectorAll('[data-service]')];
    const fold = value => value.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase();
    field.addEventListener('input', () => {
        for (const button of choices) button.hidden = !fold(button.textContent).includes(fold(field.value.trim()));
        picker.querySelector('p').hidden = choices.some(button => !button.hidden);
    });
    picker.addEventListener('keydown', event => {
        const hits = choices.filter(button => !button.hidden);
        if (event.key === 'Enter' && event.target === field) {
            event.preventDefault();
            hits[0]?.click();
        }
        if (!['ArrowDown','ArrowUp'].includes(event.key)) return;
        event.preventDefault();
        const index = hits.indexOf(event.target);
        (hits[index+(event.key==='ArrowDown' ? 1 : -1)] || field).focus();
    });
    picker.addEventListener('click', event => {
        const choice = event.target.closest('[data-service]');
        if (!choice) return;
        const form = document.getElementById('subForm');
        const header = form.querySelector('[data-selected-service]');
        const label = form.querySelector('[data-picker-label]');
        const service = choice.dataset.service;
        const category = choice.querySelector('small')?.textContent ?? '';
        // El alta libre no envía vínculo. Al elegir un servicio se incorpora su ID;
        // en edición, un valor vacío comunica que debe desvincularse.
        let selected = form.elements.catalog_service_id;
        if (!selected && service) {
            selected = document.createElement('input');
            selected.type = 'hidden';
            selected.name = 'catalog_service_id';
            form.append(selected);
        }
        if (selected) selected.value = service;
        if (service) {
            form.elements.namedItem('name').value = choice.dataset.name;
            if (choice.dataset.category) form.elements.expense_category_id.value = choice.dataset.category;
        }
        header.querySelector('b').textContent = choice.dataset.name;
        header.querySelector('small').textContent = category;
        label.textContent = service ? label.dataset.change : label.dataset.pick;
        const mark = choice.querySelector('.logo, .sub-custom');
        for (const [target,size] of [[header.firstElementChild,42],[document.querySelector('[data-preview-logo]'),46]]) {
            const copy = mark.cloneNode(true);
            copy.style.setProperty('--s',size+'px');
            if (size === 46) copy.setAttribute('data-preview-logo','');
            target.replaceWith(copy);
        }
        const previewCategory = document.querySelector('[data-preview-category]');
        previewCategory.dataset.category = category;
        previewCategory.textContent = form.elements.namedItem('plan')?.value || category;
        picker.close();
        form.dispatchEvent(new Event('input'));
    });
    picker.addEventListener('close', () => {field.value='';field.dispatchEvent(new Event('input'));});
}

// Al abrir una confirmación desde el menú solo queda un diálogo activo.
// Escape devuelve el foco al control de más opciones.
document.querySelector('#sub-actions')?.addEventListener('click', event => {
    const option = event.target.closest('[data-sub-transition]');
    if (!option) return;
    option.closest('dialog').close();
    const dialog = document.getElementById(option.dataset.subTransition);
    dialog.showModal();
    dialog.addEventListener('close', () => document.querySelector('[data-dialog=sub-more]').focus(), {once:true});
});

for (const eventName of ['click','keydown','focusout','pointerover']) {
    document.addEventListener(eventName, event => {
        const month = event.target.closest('[data-forecast-month]');
        if (!month) return;
        if (event.type === 'click') month.focus();
        if (event.type === 'keydown' && event.key === 'Escape') month.setAttribute('data-dismissed','');
        if (event.type !== 'keydown') month.removeAttribute('data-dismissed');
    });
}

// Los globos se activan con clic o Enter y Escape los retira sin mover el foco de la cuota.
document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-nova-cost]');
    document.querySelector('[data-nova-cost][aria-expanded=true]:not(:focus)')?.setAttribute('aria-expanded', 'false');
    if (!trigger) return;
    const opening = trigger.getAttribute('aria-expanded') === 'false';
    trigger.setAttribute('aria-expanded', String(opening));
    trigger.toggleAttribute('data-dismissed', !opening);
});
document.addEventListener('focusout', event => {
    if (!event.target.matches('[data-nova-cost]')) return;
    event.target.setAttribute('aria-expanded', 'false');
    event.target.removeAttribute('data-dismissed');
});
document.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || !event.target.matches('[data-nova-cost]')) return;
    event.target.setAttribute('aria-expanded', 'false');
    event.target.setAttribute('data-dismissed', '');
});
