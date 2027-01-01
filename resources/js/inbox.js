/* Recupera el foco al regresar de una escritura normal del formulario. */
const inbox = document.querySelector('.nova-inbox');
if (inbox) {
    const type = inbox.querySelector('#ac-kind');
    type.addEventListener('change', () => type.form.requestSubmit());

    const focus = inbox.dataset.inboxFocus;
    if (focus) {
        const requested = focus === 'all' ? inbox.querySelector('#ac-mark-all')
            : [...inbox.querySelectorAll('[data-ac-message]')].find(button => button.dataset.acMessage === focus);
        const target = requested && !requested.disabled ? requested
            : inbox.querySelector('#ac-undo') || inbox.querySelector('[data-inbox-status][aria-current]');
        target?.focus();
    }
}
