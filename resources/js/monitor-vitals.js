/* Solo la portada muestreada carga la biblioteca. Se envían el nombre y el valor, sin atribución. */
const sample = document.querySelector('meta[name="monitor-vitals"]');
if (sample && Math.random() * 100 < Number(sample.dataset.percent)) {
    const sent = new Set();

    function send({name, value}) {
        // Una observación por métrica y documento, sin registrar identidad o reintentar el envío.
        if (sent.has(name) || !Number.isFinite(value) || value < 0) return;
        sent.add(name);
        fetch(sample.content, {
            method: 'POST',
            credentials: 'same-origin',
            referrerPolicy: 'no-referrer',
            keepalive: true,
            headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': sample.dataset.token},
            body: JSON.stringify({metric: name, value}),
        }).catch(() => {});
    }

    import('web-vitals').then(({onLCP, onINP, onCLS}) => {
        onLCP(send);
        onINP(send);
        onCLS(send);
    }).catch(() => {});
}
