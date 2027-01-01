/* El monitor usa la misma vista Blade para la página y para la lectura parcial.
 * El refresco conserva el rango y la gráfica y respeta el foco y los diálogos. */
const monitor = document.querySelector('[data-monitor]');

if (monitor) {
    const form = monitor.querySelector('[data-monitor-form]');
    const auto = monitor.querySelector('[data-monitor-auto]');
    const feedback = monitor.querySelector('[data-monitor-feedback]');
    const time = monitor.querySelector('[data-monitor-time]');
    const mode = monitor.querySelector('[data-monitor-mode]');
    const selects = form.elements.namedItem('window');
    const chartPoints = new WeakMap();
    let snapshot = monitor.querySelector('[data-monitor-snapshot]');
    let metric = 'requests';
    let timer;
    let pending;
    auto.hidden = false;
    monitor.dataset.monitorReady = '1';

    function choose(key) {
        metric = key;
        snapshot.querySelectorAll('[data-monitor-metric]').forEach(button =>
            button.setAttribute('aria-pressed', String(button.dataset.monitorMetric === key)));
        snapshot.querySelectorAll('[data-monitor-graph]').forEach(graph => {
            graph.hidden = graph.dataset.monitorGraph !== key;
        });
    }

    function choosePoint(plot, index) {
        if (!chartPoints.has(plot)) chartPoints.set(plot, JSON.parse(plot.dataset.points));
        const points = chartPoints.get(plot);
        const point = Math.max(0, Math.min(points.length - 1, index));
        const { label, priorLabel, current, previous, x, y } = points[point];
        const hair = plot.querySelector('.adm-hair');
        const tooltip = plot.querySelector('.adm-tip');
        const before = [plot.dataset.previous, priorLabel, previous].join(' · ');
        tooltip.children[0].textContent = label;
        tooltip.children[1].textContent = current;
        tooltip.children[2].textContent = before;
        hair.style.left = x + '%';
        hair.firstElementChild.hidden = y === null;
        if (y !== null) hair.firstElementChild.style.top = y + '%';
        hair.hidden = tooltip.hidden = false;
        const offset = plot.clientWidth * x / 100;
        tooltip.style.left = Math.max(0, Math.min(plot.clientWidth - tooltip.offsetWidth,
            offset + (x > 53 ? -tooltip.offsetWidth - 10 : 10))) + 'px';
        tooltip.style.top = y !== null && y > 52 ? '5%' : '49%';
        plot.setAttribute('aria-valuenow', String(point + 1));
        plot.setAttribute('aria-valuetext', [label, current, before].join(' · '));
    }

    function fromPointer(event) {
        const plot = event.target.closest('[data-monitor-plot]');
        if (!plot) return;
        const rect = plot.getBoundingClientRect();
        const count = Number(plot.getAttribute('aria-valuemax'));
        choosePoint(plot, Math.round((count - 1) * (event.clientX - rect.left) / rect.width));
    }

    function setAutomatic(playing) {
        window.clearInterval(timer);
        timer = playing ? window.setInterval(() => refresh(true), 10000) : undefined;
        auto.setAttribute('aria-pressed', String(playing));
        mode.textContent = playing ? monitor.dataset.polling : monitor.dataset.paused;
    }

    function engaged() {
        return document.hidden || snapshot.contains(document.activeElement) || document.querySelector('dialog[open]');
    }

    async function refresh(automatic) {
        if (automatic && (pending || engaged())) return;
        pending?.abort();
        const request = new AbortController();
        pending = request;
        const url = new URL(form.action, location.href);
        url.searchParams.set('window', selects.value);
        monitor.setAttribute('aria-busy', 'true');
        try {
            const result = await fetch(url, {
                signal: request.signal, cache: 'no-store', credentials: 'same-origin', redirect: 'manual',
                headers: { 'X-Monitor-Snapshot': '1' },
            });
            if (request.signal.aborted) return;
            if (result.type === 'opaqueredirect' || [401, 403].includes(result.status)) {
                setAutomatic(false);
                snapshot.replaceChildren();
                feedback.textContent = monitor.dataset.forbidden;
                return;
            }
            if (!result.ok) throw new Error();
            const fragment = new DOMParser().parseFromString(await result.text(), 'text/html');
            const update = fragment.querySelector('[data-monitor-snapshot]');
            if (!update || update.dataset.window !== url.searchParams.get('window')) throw new Error();
            if (request.signal.aborted || (automatic && engaged())) return;
            snapshot.replaceWith(update);
            snapshot = update;
            choose(metric);
            time.dateTime = update.dataset.checked;
            time.setAttribute('aria-label', update.dataset.checkedLabel);
            time.textContent = update.dataset.checkedText;
            history.replaceState(null, '', url);
            feedback.textContent = automatic ? '' : monitor.dataset.updated;
        } catch {
            if (!request.signal.aborted) {
                selects.value = snapshot.dataset.window;
                feedback.textContent = monitor.dataset.error;
            }
        } finally {
            if (pending === request) {
                pending = undefined;
                monitor.removeAttribute('aria-busy');
            }
        }
    }

    form.addEventListener('submit', event => { event.preventDefault(); refresh(false); });
    selects.addEventListener('change', () => refresh(false));
    auto.addEventListener('click', () => setAutomatic(!timer));
    monitor.addEventListener('click', event => {
        const button = event.target.closest('[data-monitor-metric]');
        if (button) choose(button.dataset.monitorMetric);
    });
    monitor.addEventListener('focusin', event => {
        if (event.target.matches('[data-monitor-plot]')) choosePoint(event.target, Number(event.target.getAttribute('aria-valuenow')) - 1);
    });
    monitor.addEventListener('pointermove', fromPointer);
    monitor.addEventListener('pointerdown', fromPointer);
    monitor.addEventListener('keydown', event => {
        const plot = event.target.closest('[data-monitor-plot]');
        if (!plot) return;
        const point = Number(plot.getAttribute('aria-valuenow')) - 1;
        const keys = { ArrowRight: point + 1, ArrowUp: point + 1, ArrowLeft: point - 1, ArrowDown: point - 1,
            Home: 0, End: Number(plot.getAttribute('aria-valuemax')) - 1 };
        if (!Object.hasOwn(keys, event.key)) return;
        event.preventDefault();
        choosePoint(plot, keys[event.key]);
    });
}
