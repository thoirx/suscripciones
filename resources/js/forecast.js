/* Blade entrega las series exactas. Este módulo acota los globos y comparte la
 * interacción entre los puntos, las barras, los sectores y sus enlaces de teclado. */
function positionTooltip(plot, point) {
    const tooltip = point.querySelector('.h-tip');
    const plotBounds = plot.getBoundingClientRect();
    const pointBounds = point.getBoundingClientRect();
    if (!plotBounds.width) return;
    const center = pointBounds.left - plotBounds.left + pointBounds.width / 2;
    const y = parseFloat(point.style.getPropertyValue('--top')) / 100 * plotBounds.height;
    tooltip.style.maxWidth = plotBounds.width + 'px';
    const left = Math.max(0, Math.min(plotBounds.width - tooltip.offsetWidth, center - tooltip.offsetWidth / 2));
    const above = y - tooltip.offsetHeight - 14;
    const top = above >= 0 ? above : Math.min(Math.max(0, plotBounds.height - tooltip.offsetHeight), y + 14);
    tooltip.style.left = (left + plotBounds.left - pointBounds.left) + 'px';
    tooltip.style.top = top + 'px';
}

for (const plot of document.querySelectorAll('[data-forecast-plot]')) {
    const points = [...plot.querySelectorAll('.h-point')];
    let active = null;
    let pointer = null;
    let focus = null;

    function select(point) {
        if (active) {
            active.classList.remove('hot');
            active.querySelector('.h-tip').hidden = true;
        }
        active = point;
        if (active) {
            active.classList.add('hot');
            active.querySelector('.h-tip').hidden = false;
            positionTooltip(plot, active);
        }
    }

    points.forEach((point,index) => {
        point.addEventListener('pointerenter', event => {
            if (event.pointerType === 'touch') return;
            pointer = point;
            select(point);
        });
        point.addEventListener('pointerleave', () => {
            pointer = null;
            select(focus);
        });
        point.addEventListener('focus', () => {
            focus = point;
            select(point);
        });
        point.addEventListener('blur', () => {
            focus = null;
            select(pointer);
        });
        point.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                pointer = null;
                focus = null;
                select(null);
                return;
            }
            const target = { ArrowLeft: index - 1, ArrowRight: index + 1, Home: 0, End: points.length - 1 }[event.key];
            if (!Number.isInteger(target)) return;
            event.preventDefault();
            points[Math.max(0,Math.min(points.length - 1,target))].focus();
        });
    });
    select(plot.querySelector('[data-chart-default]'));
    new ResizeObserver(() => {
        if (active) positionTooltip(plot, active);
    }).observe(plot);
}

for (const legend of document.querySelectorAll('[data-chart-legend]')) {
    const label = legend.querySelector('[data-legend-label]');
    const value = legend.querySelector('[data-legend-value]');
    const total = value.textContent;
    const caption = label.textContent;
    const sectors = new Map([...legend.querySelectorAll('[data-sector]')].map(sector => [sector.dataset.sector, sector]));
    const links = new Map([...legend.querySelectorAll('[data-category-id]')].map(link => [link.dataset.categoryId,link]));
    let pointer = null;
    let focus = null;
    let active = null;

    function select(link) {
        if (active) {
            active.classList.remove('over');
            sectors.get(active.dataset.categoryId)?.classList.remove('over');
        }
        active = link;
        if (active) {
            active.classList.add('over');
            sectors.get(active.dataset.categoryId)?.classList.add('over');
        }
        label.textContent = link ? link.querySelector('b').textContent : caption;
        value.textContent = link ? link.dataset.legendShare : total;
    }

    function bindPointer(target, link) {
        target.addEventListener('pointerenter', event => {
            if (event.pointerType === 'touch') return;
            pointer = link;
            select(link);
        });
        target.addEventListener('pointerleave', () => {
            pointer = null;
            select(focus);
        });
    }

    for (const [id, link] of links) {
        bindPointer(link, link);
        link.addEventListener('focus', () => {
            focus = link;
            select(link);
        });
        link.addEventListener('blur', () => {
            focus = null;
            select(pointer);
        });
        link.addEventListener('keydown', event => {
            if (event.key !== 'Escape') return;
            pointer = null;
            focus = null;
            select(null);
        });
        const sector = sectors.get(id);
        if (!sector) continue;
        bindPointer(sector, link);
        // El sector ofrece la misma acción que su enlace. El diálogo devuelve
        // el foco a ese enlace, que es el control accesible del teclado.
        sector.addEventListener('click', () => {
            link.focus({preventScroll:true});
            link.click();
        });
    }
}
