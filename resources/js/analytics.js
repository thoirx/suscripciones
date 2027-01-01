/* El servidor calcula los céntimos. El control de rango solo cambia el caso visible. */
const slider = document.querySelector('#h-slide[data-savings]');
if (slider) {
    const scenarios = JSON.parse(slider.dataset.savings);
    const result = document.querySelector('#h-save');
    const rate = document.querySelector('#h-rate');
    const root = slider.closest('.nova-budget-analytics');

    // La preferencia vive en la URL de lectura, de modo que cambiar de gráfica no modifica los datos.
    slider.addEventListener('input', () => {
        const value = slider.value;
        const selected = scenarios[value];
        if (!selected) return;

        result.value = selected.display;
        result.dataset.minorValue = selected.minor;
        rate.textContent = value + '%';
        slider.setAttribute('aria-valuetext', rate.textContent);

        function scenarioUrl(href) {
            const url = new URL(href, location.href);
            url.searchParams.set('saving', value);
            return url;
        }

        history.replaceState(history.state, '', scenarioUrl(location.href));
        for (const link of root.querySelectorAll('a[data-scenario-link]')) {
            link.href = scenarioUrl(link.href);
        }
        for (const option of root.querySelectorAll('#h-currency option')) {
            option.value = scenarioUrl(option.value);
        }
        root.querySelector('[data-budget-form] input[name=saving]').value = value;

        // El selector de idioma vuelve al mismo estado aunque la solicitud inicial no llevara saving.
        for (const input of document.querySelectorAll('form input[name=return_route][value=analytics]')) {
            let field = input.form.elements.namedItem('return_filters[saving]');
            if (!field) {
                field = document.createElement('input');
                field.type = 'hidden';
                field.name = 'return_filters[saving]';
                input.form.append(field);
            }
            field.value = value;
        }
    });
}
