/* Guarda los interruptores del perfil en orden. Cada envío toma el último estado visible. */
for (const form of document.querySelectorAll('form[data-profile-autosave]')) {
    const status = form.querySelector('[data-profile-save-status]');
    const retry = form.querySelector('[data-profile-save-retry]');
    let saving = false;
    let pending = false;

    const save = async () => {
        pending = true;
        if (saving) return;
        saving = true;
        form.dataset.saveState = 'saving';
        retry.hidden = true;
        try {
            while (pending) {
                pending = false;
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { Accept: 'application/json' },
                });
                const returned = new URL(response.url);
                if (!response.ok || returned.origin !== location.origin || returned.pathname !== form.dataset.profileAutosave) {
                    throw new Error('No se confirmó el guardado del formulario');
                }
            }
            const lead = form.querySelector('[data-profile-lead]');
            if (lead) {
                const days = [...form.querySelectorAll('[name="days[]"]:checked')];
                lead.textContent = days.length === 1
                    ? days[0].closest('label').textContent.trim()
                    : lead.dataset.countLabel.replace(':count', days.length);
            }
            status.textContent = form.dataset.savedMessage;
            form.dataset.saveState = 'saved';
        } catch {
            // Si la respuesta se pierde, repetir el mismo estado es una escritura idempotente.
            status.textContent = form.dataset.failedMessage;
            form.dataset.saveState = 'failed';
            retry.hidden = false;
        } finally {
            saving = false;
        }
    };

    form.addEventListener('change', save);
    retry.addEventListener('click', save);
}
