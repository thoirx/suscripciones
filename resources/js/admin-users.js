/* El mismo diálogo confirma una transición o un cambio de rango. Si se
 * toca el otro selector, se descarta la primera selección antes de confirmar. */
const adminUsers = document.querySelector('[data-admin-users]');
if (adminUsers) {
    function refresh(form, changed) {
        const rank = form.querySelector('[data-user-rank]');
        const state = form.querySelector('[data-user-access]');
        if (changed === rank && rank.value) state.value = '';
        if (changed === state && state.value) rank.value = '';
        const summary = form.querySelector('[data-user-summary]');
        const chosen = rank.value ? rank : state;
        form.elements.action.value = rank.value ? 'rank' : state.value;
        form.elements.rank.disabled = !rank.value;
        form.elements.rank.value = rank.value;
        const template = rank.value ? summary.dataset.rankText : summary.dataset.accessText;
        summary.textContent = chosen.value
            ? template.replace(rank.value ? ':role' : ':action', () => chosen.selectedOptions[0].textContent)
            : summary.dataset.defaultText;
        form.querySelector('button[type=submit]').disabled = !chosen.value;
    }

    // Los resultados pueden reemplazarse en vivo. El listener sigue en la raíz.
    adminUsers.addEventListener('change', event => {
        if (event.target.matches('[data-user-rank], [data-user-access]')) {
            refresh(event.target.form, event.target);
        }
    });
    adminUsers.addEventListener('close', event => {
        const form = event.target.querySelector('[data-admin-user-edit]');
        if (!form) return;
        form.reset();
        refresh(form);
    }, true);

    const receipt = adminUsers.querySelector('[data-admin-focus]');
    if (receipt) {
        const trigger = document.querySelector('[data-dialog="adm-user-' + Number(receipt.dataset.adminFocus) + '"]');
        (trigger || adminUsers.querySelector('h1')).focus();
    }
}
