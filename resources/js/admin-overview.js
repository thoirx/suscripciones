/* Nota de aprendizaje. Cambia la serie visible y recorre puntos ya conciliados
 * por Laravel. Los valores solo se escriben como texto, nunca como HTML. */
const admin = document.querySelector('[data-admin-overview]');
if (admin) {
    const metrics = [...admin.querySelectorAll('[data-admin-metric]')];
    const charts = [...admin.querySelectorAll('[data-admin-graph]')];
    const live = admin.querySelector('[data-admin-status]');
    const range = admin.querySelector('.adm-range select');
    const showPoints = new Map();

    range.addEventListener('change', () => range.form.requestSubmit());
    metrics.forEach(button => button.addEventListener('click', () => {
        metrics.forEach(metric => metric.setAttribute('aria-pressed', String(metric === button)));
        charts.forEach(chart => { chart.hidden = chart.dataset.adminGraph !== button.dataset.adminMetric; });
        showPoints.get(button.dataset.adminMetric)?.();
        live.textContent = button.querySelector('.adm-kpi-title').textContent.trim();
    }));

    const format = new Intl.NumberFormat(document.documentElement.lang);
    charts.forEach(chart => {
        const plot = chart.querySelector('.adm-plot-area');
        const points = JSON.parse(plot.dataset.points);
        const hair = plot.querySelector('.adm-hair');
        const tooltip = plot.querySelector('.adm-tip');
        let index = Math.round(.69 * (points.length - 1));

        function selectPoint(target) {
            index = Math.max(0, Math.min(points.length - 1, target));
            const point = points[index];
            tooltip.children[0].textContent = point.label;
            tooltip.children[1].textContent = format.format(point.current);
            tooltip.children[2].textContent = plot.dataset.previous + ' · ' + format.format(point.previous);
            hair.hidden = tooltip.hidden = false;
            hair.style.left = point.x + '%';
            hair.firstElementChild.style.top = point.y + '%';
            const x = plot.clientWidth * point.x / 100;
            const edge = plot.clientWidth - tooltip.offsetWidth;
            tooltip.style.left = Math.max(0, Math.min(edge, x + (point.x > 53 ? -tooltip.offsetWidth - 14 : 14))) + 'px';
            tooltip.style.top = (point.y > 52 ? 5 : 49) + '%';
            plot.setAttribute('aria-valuenow', String(index + 1));
            plot.setAttribute('aria-valuetext', point.label + ' · ' + format.format(point.current));
        }

        function fromPointer(event) {
            const rect = plot.getBoundingClientRect();
            const relative = (event.clientX - rect.left) / rect.width;
            selectPoint(Math.round(relative * (points.length - 1)));
        }

        plot.addEventListener('pointermove', fromPointer);
        plot.addEventListener('pointerdown', fromPointer);
        const refreshPoint = () => {
            if (plot.clientWidth) selectPoint(index);
        };
        showPoints.set(chart.dataset.adminGraph, refreshPoint);
        new ResizeObserver(refreshPoint).observe(plot);
        plot.addEventListener('focus', () => selectPoint(index));
        plot.addEventListener('keydown', event => {
            const keys = { ArrowRight: index + 1, ArrowUp: index + 1, ArrowLeft: index - 1,
                ArrowDown: index - 1, Home: 0, End: points.length - 1 };
            if (!(event.key in keys)) return;
            event.preventDefault();
            selectPoint(keys[event.key]);
        });
    });
}
