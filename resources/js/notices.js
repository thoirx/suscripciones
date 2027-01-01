/* Nota de aprendizaje. El mensaje de sesión viene escapado por Blade.
 * Como en core.js, el aviso de éxito dura 3,5 s. Se conserva mientras tiene foco o puntero. */
for (const notice of document.querySelectorAll('[data-toast]')) {
    const dismiss = notice.querySelector('[data-dismiss-toast]');
    let timer;

    function hide() {
        clearTimeout(timer);
        const hadFocus = notice.contains(document.activeElement);
        notice.hidden = true;
        if (hadFocus) document.querySelector('main')?.focus({ preventScroll: true });
    }

    function schedule() {
        clearTimeout(timer);
        if (!notice.matches(':hover, :focus-within')) timer = setTimeout(hide, 3500);
    }

    dismiss.hidden = false;
    notice.classList.add('nova-toast');
    dismiss.addEventListener('click', hide);
    notice.addEventListener('pointerenter', () => clearTimeout(timer));
    notice.addEventListener('pointerleave', schedule);
    notice.addEventListener('focusin', () => clearTimeout(timer));
    notice.addEventListener('focusout', event => {
        if (!notice.contains(event.relatedTarget) && !notice.matches(':hover')) timer = setTimeout(hide, 3500);
    });
    schedule();
}
