/* La matriz mantiene los cambios de todas las columnas al cambiar de rango en móvil. */
const matrix = document.querySelector('#adm-grants');
if (matrix) {
    const role = matrix.querySelector('[data-adm-field="tab"]');
    const syncColumn = () => { matrix.dataset.admTab = role.value; };
    syncColumn();
    role.addEventListener('change', syncColumn);
    matrix.addEventListener('reset', () => queueMicrotask(syncColumn));

    const opener = matrix.querySelector('[data-dialog="adm-permissions-confirm"]');
    const summary = document.querySelector('[data-permission-changes]');
    opener.addEventListener('click', () => {
        // La confirmación enumera los cambios del formulario completo, incluidas las columnas ocultas.
        const changes = Array.from(matrix.querySelectorAll('input[type="checkbox"][name]'))
            .filter(control => control.checked !== control.defaultChecked)
            .map(control => (control.checked ? summary.dataset.enabled : summary.dataset.disabled) +
                ' · ' + control.getAttribute('aria-label'));
        const items = (changes.length ? changes : [summary.dataset.unchanged]).map(text => {
            const item = document.createElement('li');
            item.textContent = text;
            return item;
        });
        summary.replaceChildren(...items);
    });

    if (matrix.hasAttribute('data-permissions-saved')) opener.focus({ preventScroll: true });
}
