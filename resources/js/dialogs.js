/* Nota de aprendizaje. El diálogo nativo delimita el foco. El módulo unifica
 * la apertura, el clic fuera y el punto de retorno con los controles de Blade. */
document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-dialog], [data-brand-dialog]');
    if (trigger) {
        const dialog = document.getElementById(trigger.dataset.dialog || trigger.dataset.brandDialog);
        if (!(dialog instanceof HTMLDialogElement)) return;
        // Un enlace conserva su destino con modificadores o si el diálogo no está disponible.
        if (trigger instanceof HTMLAnchorElement) {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
        }
        if (dialog.open) return;
        dialog.showModal();
        dialog.scrollTop = 0;
        dialog.addEventListener('close', () => {
            if (trigger.isConnected && trigger.getClientRects().length) trigger.focus({ preventScroll: true });
        }, { once: true });
        return;
    }

    const dialog = event.target.closest('dialog[open]');
    if (!dialog) return;
    if (event.target.closest('[data-close-dialog]')) {
        dialog.close();
        return;
    }
    // El clic sobre el fondo llega al propio diálogo. Su espacio interior sigue activo.
    if (event.target === dialog) {
        const { left, right, top, bottom } = dialog.getBoundingClientRect();
        if (event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom) {
            dialog.close();
        }
    }
});

/* La fila sigue siendo el punto de retorno si su menú deja de mostrarse. */
const compactRenewals = matchMedia('(max-width: 560px)');
compactRenewals.addEventListener('change', ({ matches }) => {
    if (!matches) return;

    const dialog = document.querySelector('[data-table-variant="renewals"] dialog[open]');
    if (!dialog) return;

    const service = dialog.closest('tr')?.querySelector('a.identity');
    dialog.close();
    service?.focus();
});

// Un límite inválido regresa al diálogo de la moneda enviada y conserva el foco del formulario.
const budgetError = document.querySelector('dialog[data-budget-reopen]');
if (budgetError) {
    document.querySelector('[data-dialog="' + budgetError.id + '"]')?.click();
}
