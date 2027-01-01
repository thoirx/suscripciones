/* Nota de aprendizaje. Cambia la lectura de la órbita con datos de ejemplo y
   filtra las fuentes que Laravel ya determinó que pertenecen a versiones visibles. */
const orbit = document.querySelector('[data-public-orbit]');
if (orbit) {
    const planets = [...orbit.querySelectorAll('[data-pub-orbit]')];
    const fields = [...orbit.querySelector('.pub-readout').children];
    const total = fields.map(field => field.textContent);
    let active = null;

    function show(planet) {
        const labels = planet ? [planet.dataset.name, planet.dataset.amount, planet.dataset.when] : total;
        fields.forEach((field, index) => {
            if (field.textContent !== labels[index]) field.textContent = labels[index];
        });
    }

    function choose(planet) {
        active = planet;
        for (const button of planets) button.setAttribute('aria-pressed', String(button === active));
        show(active);
    }

    for (const planet of planets) {
        planet.addEventListener('focus', () => show(planet));
        planet.addEventListener('blur', () => show(active));
        planet.addEventListener('pointerenter', () => show(planet));
        planet.addEventListener('pointerleave', () => show(active));
        planet.addEventListener('click', () => choose(planet === active ? null : planet));
    }
    orbit.addEventListener('keydown', event => {
        if (event.key === 'Escape') choose(null);
    });
}

const search = document.getElementById('pub-find');
if (search) {
    const rows = [...document.querySelectorAll('[data-public-source]')];
    const total = document.getElementById('pub-count');
    const more = document.getElementById('pub-more');
    const empty = document.querySelector('[data-public-empty]');
    const pageSize = 24;
    let limit = pageSize;
    const fold = value => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

    function render() {
        const query = fold(search.value.trim());
        const hits = rows.filter(row => fold(row.dataset.name).includes(query));
        const visible = new Set(hits.slice(0, limit));
        for (const row of rows) row.hidden = !visible.has(row);
        total.textContent = total.dataset.template.replace(':shown', String(visible.size)).replace(':total', String(hits.length));
        more.hidden = limit >= hits.length;
        empty.hidden = hits.length > 0;
        return hits;
    }

    search.addEventListener('input', () => {
        limit = pageSize;
        render();
    });
    more.addEventListener('click', () => {
        const start = limit;
        limit += pageSize;
        render()[start]?.focus();
    });
    render();
}
