for (const control of document.querySelectorAll('[data-route-select]')) {
    control.addEventListener('change', () => location.assign(control.value));
}
for (const trigger of document.querySelectorAll('[data-go]')) {
    trigger.addEventListener('click', () => location.assign(trigger.dataset.go));
}
document.addEventListener('click', event => {
    const modal = event.target.closest('dialog');
    if (!modal) return;
    if (event.target.closest('[data-close-dialog]')) modal.close();
    if (event.target === modal) {
        const box = modal.getBoundingClientRect();
        if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) modal.close();
    }
});

for (const form of document.querySelectorAll('[data-live-filters], [data-quick]')) {
    const quick = form.hasAttribute('data-quick');
    const input = form.querySelector('input[type=search]');
    const target = document.querySelector(quick ? '#hits' : '#results');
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
            if (quick) {
                target.dataset.query = input.value;
                target.replaceChildren(...fragment.querySelectorAll('[data-search-result],.empty'));
            } else {
                const results = fragment.querySelector('#results');
                if (!results) throw Error();
                target.replaceChildren(...results.childNodes);
                showContracts(target);
                const download = fragment.querySelector('.export');
                if (download) document.querySelector('.export').href = download.href;
                history.replaceState(null,'',url);
            }
        } catch {
            if (!active.signal.aborted) location.assign(url);
        }
    }
    function schedule(delay) {
        clearTimeout(timer);
        controller?.abort();
        timer = setTimeout(refresh,delay);
    }
    input.addEventListener('input',()=>schedule(200));
    for (const select of form.querySelectorAll('select')) {
        let previous = select.value;
        const currency = form.elements.currency;
        const updateStatus = () => {
            if (select.name !== 'status' || !currency) return;
            for (const option of select.options) {
                if (option.dataset.currency !== undefined) continue;
                option.dataset.original ??= option.textContent;
                option.textContent = option.dataset.original + (currency.value ? ' · '+currency.value : '');
            }
        };
        updateStatus();
        select.addEventListener('change',()=>{
            const option = select.selectedOptions[0];
            if (option.dataset.link) {
                select.value = previous;
                location.assign(option.dataset.link);
                return;
            }
            if (currency && option.dataset.currency !== undefined) {
                currency.value = option.dataset.currency;
                select.value = previous;
                updateStatus();
            }
            previous = select.value;
            schedule(0);
        });
    }
    if (quick) {
        const dialog = form.closest('dialog');
        input.addEventListener('focus',()=>{ if (!target.childElementCount) schedule(0); });
        dialog.addEventListener('keydown',event=>{
            const links=[...target.querySelectorAll('a')];
            const index=links.indexOf(document.activeElement);
            if (event.key==='Enter' && document.activeElement===input && links.length && target.dataset.query===input.value && !controller?.signal.aborted) {
                event.preventDefault();
                links[0].click();
            }
            if (!['ArrowUp','ArrowDown'].includes(event.key)) return;
            event.preventDefault();
            const next=index+(event.key==='ArrowDown'?1:-1);
            (links[next] || input).focus();
        });
        dialog.addEventListener('close',()=>{clearTimeout(timer);controller?.abort();input.value='';target.replaceChildren();});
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
        const header = form.querySelector('.servicepick');
        let selected = form.elements.catalog_service_id;
        if (!selected) {
            selected = document.createElement('input');
            selected.name = 'catalog_service_id';
            selected.type = 'hidden';
            form.append(selected);
        }
        selected.value = choice.dataset.service;
        form.elements.namedItem('name').value = choice.dataset.name;
        form.elements.expense_category_id.value = choice.dataset.category;
        header.querySelector('h2').textContent = choice.dataset.name;
        header.querySelector('p').textContent = choice.querySelector('small').textContent;
        const logo = choice.querySelector('.logo').cloneNode(true);
        logo.style.setProperty('--s','48px');
        header.querySelector('.logo').replaceWith(logo);
        picker.close();
        form.dispatchEvent(new Event('input'));
    });
    picker.addEventListener('close', () => {field.value='';field.dispatchEvent(new Event('input'));});
}

document.addEventListener('keydown', event => {
    const dialog = event.target.closest('dialog[open]');
    if (event.key === 'Escape' && dialog) {
        event.preventDefault();
        dialog.close();
    }
});

function showContracts(container, limit = 10) {
    const more = container.querySelector('[data-more-contracts]');
    if (!more) return;
    const rows = [...container.querySelectorAll('.subtable.full tbody tr')];
    rows.forEach((row,index) => {row.hidden = index >= limit;});
    more.hidden = limit >= rows.length;
    container.querySelector('[data-count]').textContent = Number(more.dataset.offset)+Math.min(rows.length,limit);
    const next = container.querySelector('[data-next-page]');
    if (next) next.hidden = !more.hidden;
    more.onclick = () => {
        showContracts(container, limit+10);
        rows[limit]?.querySelector('a')?.focus();
    };
}
showContracts(document);
