for (const form of document.querySelectorAll('form[data-processing]')) {
    const button = form.querySelector('button[type="submit"], button:not([type])');
    const label = button?.querySelector('[data-submit-label]');
    const original = label?.textContent;
    const confirmation = form.querySelector('[data-confirm-password]');
    const password = form.elements.namedItem('password');
    let submitting = false;

    function checkMatch() {
        const mismatch = confirmation.value !== '' && confirmation.value !== password.value;
        confirmation.setCustomValidity(mismatch ? confirmation.dataset.confirmPassword : '');
    }

    if (confirmation && password) {
        password.addEventListener('input', checkMatch);
        confirmation.addEventListener('input', checkMatch);
    }

    form.addEventListener('submit', event => {
        if (submitting) {
            event.preventDefault();
            return;
        }
        queueMicrotask(() => {
            if (event.defaultPrevented || !label) return;
            submitting = true;
            form.setAttribute('aria-busy', 'true');
            button.disabled = true;
            label.textContent = form.dataset.processing;
        });
    });

    window.addEventListener('pageshow', () => {
        if (!submitting) return;
        submitting = false;
        form.removeAttribute('aria-busy');
        button.disabled = false;
        label.textContent = original;
    });
}

const editable = field => field.name && !field.disabled && !field.readOnly &&
    !['hidden', 'submit', 'button', 'reset', 'image'].includes(field.type);
const normalize = name => name.replace(/\[([^\]]*)\]/g, '.$1').replace(/\.$/, '');
const errorTemplate = document.querySelector('#zs-form-error-icon');
const errorIcon = errorTemplate?.content;

function focusField(field) {
    for (let details = field.closest('details'); details; details = details.parentElement.closest('details')) {
        details.open = true;
    }
    field.focus();
}

function attachMessage(control, message, id) {
    const field = control.closest('.field') ?? control.closest('label') ?? control;
    field.classList.add('zs-field');

    const detail = document.createElement('p');
    detail.id = id;
    detail.className = 'zs-message';
    if (errorIcon) detail.append(errorIcon.cloneNode(true));
    const text = document.createElement('span');
    text.textContent = message;
    detail.append(text);

    control.setAttribute('aria-invalid', 'true');
    const previous = control.getAttribute('aria-describedby');
    control.setAttribute('aria-describedby', [previous, detail.id].filter(Boolean).join(' '));
    field.after(detail);
    return detail;
}

function showScopedFeedback(summary) {
    const forms = Array.from(document.forms).filter(form => {
        const action = new URL(form.action);
        const method = form.querySelector('input[name="_method"]')?.value ?? form.method;
        return action.origin === location.origin && action.pathname === summary.dataset.feedbackPath &&
            method.toUpperCase() === summary.dataset.feedbackMethod;
    });
    if (!forms.length) return;

    const items = Array.from(summary.querySelectorAll('[data-field-name]'));
    // Several GET filters can share an action. Prefer the form with the rejected control.
    const form = forms.find(candidate => items.some(item => Array.from(candidate.elements).some(field =>
        editable(field) && normalize(field.name) === item.dataset.fieldName))) ?? forms[0];

    const controls = Array.from(form.elements).filter(editable);
    const oldInput = JSON.parse(summary.dataset.feedbackInput || '{}');
    for (const control of controls) {
        const name = normalize(control.name);
        if (!Object.hasOwn(oldInput, name) || ['password', 'file'].includes(control.type) ||
            control.autocomplete === 'one-time-code') continue;
        const value = oldInput[name];
        if (['checkbox', 'radio'].includes(control.type)) {
            control.checked = Array.isArray(value) ? value.includes(control.value) : value === control.value;
        } else if (typeof value === 'string') {
            control.value = value;
        }
    }

    const marked = new Set();
    for (const [index, item] of items.entries()) {
        const key = item.dataset.fieldName;
        const control = controls.find(field => {
            const name = normalize(field.name);
            return name === key || key.startsWith(`${name}.`);
        });
        if (!control || marked.has(control)) continue;

        control.id ||= `form-validation-field-${index}`;
        const message = item.textContent;
        attachMessage(control, message, `form-validation-detail-${index}`);
        const link = document.createElement('a');
        link.href = '#' + control.id;
        link.dataset.feedbackLink = '';
        link.textContent = control.labels?.[0]?.textContent.trim() || control.getAttribute('aria-label') || message;
        item.replaceChildren(link);
        marked.add(control);
    }
    const dialog = form.closest('dialog');
    if (dialog && !dialog.open) dialog.showModal();
    form.prepend(summary);
}

for (const summary of document.querySelectorAll('[data-form-feedback]')) {
    if (summary.dataset.feedbackPath) showScopedFeedback(summary);
    const form = summary.closest('form');
    summary.addEventListener('click', event => {
        const link = event.target.closest('a[data-feedback-link]');
        if (!link || !form) return;
        const field = form.querySelector('#' + CSS.escape(link.hash.slice(1)));
        if (!field) return;
        event.preventDefault();
        focusField(field);
    });
    const first = form?.querySelector('[aria-invalid="true"], [data-verification-rejected]');
    focusField(first ?? summary);
}

let invalidSequence = 0;
document.addEventListener('invalid', event => {
    const control = event.target;
    if (!editable(control) || !control.form || !errorTemplate) return;
    event.preventDefault();
    if (control.getAttribute('aria-invalid') !== 'true') {
        const { validity } = control;
        const message = validity.customError ? control.validationMessage : errorTemplate.dataset[
            validity.valueMissing ? 'required' : validity.typeMismatch && control.type === 'email' ? 'email' : 'invalid'
        ];
        attachMessage(control, message, `form-native-error-${++invalidSequence}`);
    }
    const first = Array.from(control.form.elements).find(field => field.willValidate && !field.validity.valid);
    if (first === control) queueMicrotask(() => focusField(control));
}, true);

function clearFieldError(event) {
    const control = event.target;
    if (!control.matches('[aria-invalid="true"]') || !control.validity?.valid) return;
    const ids = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
    const keep = ids.filter(id => {
        const message = document.getElementById(id);
        if (!message?.matches('.zs-message')) return true;
        message.remove();
        return false;
    });
    if (keep.length) control.setAttribute('aria-describedby', keep.join(' '));
    else control.removeAttribute('aria-describedby');
    control.removeAttribute('aria-invalid');

    const form = control.form;
    const summary = form?.querySelector('[data-form-feedback]');
    if (summary && control.id) {
        const link = Array.from(summary.querySelectorAll('a[data-feedback-link]'))
            .find(item => item.getAttribute('href') === '#' + control.id);
        link?.closest('li').remove();
        if (!summary.querySelector('li')) summary.hidden = true;
    }
}

document.addEventListener('input', clearFieldError);
document.addEventListener('change', clearFieldError);

let turnstileScript;

function loadTurnstile() {
    turnstileScript ??= new Promise((resolve, reject) => {
        const script = document.createElement('script');
        const timeout = window.setTimeout(unavailable, 10000);

        function clearLoader() {
            window.clearTimeout(timeout);
            delete window.zanevTurnstileReady;
        }

        function unavailable() {
            clearLoader();
            script.remove();
            reject(new Error('Turnstile script unavailable'));
        }

        window.zanevTurnstileReady = () => {
            if (typeof window.turnstile?.render !== 'function') {
                unavailable();
                return;
            }
            clearLoader();
            resolve(window.turnstile);
        };

        script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=zanevTurnstileReady';
        script.async = true;
        script.addEventListener('error', unavailable, { once: true });
        document.head.append(script);
    }).catch(error => {
        turnstileScript = undefined;
        throw error;
    });
    return turnstileScript;
}

for (const panel of document.querySelectorAll('[data-turnstile]')) {
    const status = panel.querySelector('[data-turnstile-status]');
    const retry = panel.querySelector('[data-turnstile-retry]');
    let widget;

    function show(state) {
        status.textContent = panel.dataset[state];
        if (state === 'verified') panel.removeAttribute('data-verification-rejected');
        panel.dataset.turnstileState = state;
        retry.hidden = state === 'pending' || state === 'verified';
    }

    async function start() {
        if (!panel.hasAttribute('data-verification-rejected')) show('pending');
        panel.removeAttribute('data-verification-rejected');
        retry.disabled = true;
        try {
            const api = await loadTurnstile();
            if (widget !== undefined) {
                api.reset(widget);
                return;
            }
            widget = api.render(panel.querySelector('[data-turnstile-widget]'), {
                sitekey: panel.dataset.turnstile,
                action: panel.dataset.action,
                language: panel.dataset.language,
                theme: 'dark',
                size: 'flexible',
                retry: 'never',
                'refresh-expired': 'manual',
                'refresh-timeout': 'manual',
                callback: () => show('verified'),
                'error-callback': () => { show('error'); return true; },
                'expired-callback': () => show('expired'),
                'timeout-callback': () => show('timeout'),
                'unsupported-callback': () => show('unavailable'),
            }) ?? undefined;
            if (widget === undefined) show('unavailable');
        } catch {
            show('unavailable');
        } finally {
            retry.disabled = false;
        }
    }

    retry.addEventListener('click', start);
    start();
}
