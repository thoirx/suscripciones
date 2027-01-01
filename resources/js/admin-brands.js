/* El enlace a un lote conserva un destino navegable. JavaScript abre el diálogo
 * nativo de la revisión y devuelve el foco si se cierra con Escape. */
const batch = document.querySelector('[data-brands-batch="open"]');
if (batch instanceof HTMLDialogElement) {
    if (!batch.open) batch.showModal();
    batch.addEventListener('close', () => document.querySelector('[data-dialog="adm-brand-categories"]')?.focus(), { once: true });
}
