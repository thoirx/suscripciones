for (const select of document.querySelectorAll('[data-horizon]')) {
  select.addEventListener('change', () => location.assign(select.value));
}

function drawGraph(plot) {
  if (!plot.clientWidth) return;
  const buttons = [...plot.querySelectorAll('.hit')];
  const {mode: chartMode, currency} = plot.dataset;
  const factor = currency === 'JPY' ? 1 : 100;
  const format = new Intl.NumberFormat(document.documentElement.lang, {style:'currency', currency, maximumFractionDigits:0});
  const horizon = buttons.length;
  const series = buttons.map(button => ({value:Number(button.dataset.value), month:button.dataset.month})),
    W = plot.clientWidth,
    H = plot.clientHeight,
    L = 42,
    R = W - 20,
    U = 14,
    B = H - 29,
    maxV = Math.max(1000, ...series.map((p) => p.value)),
    unit = maxV > 40000 ? 5000 : maxV > 8000 ? 1000 : 500,
    step = Math.ceil(maxV / (4 * unit)) * unit,
    scale = 4 * step,
    dist = (R - L) / (horizon - (chartMode === 'line' ? 1 : 0)),
    pt = series.map(({ value }, i) => [
      L + dist * (i + (chartMode === 'line' ? 0 : 0.5)),
      B - ((B - U) * value) / scale,
    ]);
  let grid = Array.from({ length: 5 }, (_, i) => {
    let y = U + (i * (B - U)) / 4;
    return `<text x="0" y="${y + 4}">${format.format(((4 - i) * step) / factor)}</text><path d="M${L} ${y}H${R}" stroke="#2b3546" stroke-dasharray="3 5"/>`;
  }).join('');
  let path = pt
    .map(([x, y], i) =>
      i ? `C${x - dist * 0.52} ${pt[i - 1][1]},${x - dist * 0.48} ${y},${x} ${y}` : 'M' + x + ' ' + y,
    )
    .join(' ');
  let graph =
    chartMode === 'line'
      ? `<path d="${path} L ${R} ${B} L${L} ${B} Z" fill="url(#area-${currency})"/><path class="trace" d="${path}" fill="none" stroke="#43e3bc" stroke-width="2.8" stroke-linecap="round"/>`
      : '';
  let labels = pt
    .map(
      ([x, y], i) =>
        `${chartMode === 'bars' ? `<rect x="${x - dist * 0.29}" y="${y}" width="${dist * 0.58}" height="${B - y}" rx="5" fill="url(#bar-${currency})"/>` : `<circle cx="${x}" cy="${y}" fill="#101e29" stroke="#53ecca" r="4" stroke-width="2.5"/>`}${horizon === 12 && W < 500 && i % 2 ? '' : `<text x="${x}" y="${H - 4}" text-anchor="middle">${series[i].month}</text>`}`,
    )
    .join('');
  plot.querySelector('svg')?.remove();
  plot.insertAdjacentHTML('afterbegin',
    `<svg width="${W}" height="${H}" aria-hidden="true"><defs><linearGradient id="area-${currency}" x2="0" y2="1"><stop stop-color="#20eab5" stop-opacity=".32"/><stop offset="1" stop-color="#20eab5" stop-opacity=".008"/></linearGradient><linearGradient id="bar-${currency}" x2="0" y2="1"><stop stop-color="#68f7d1"/><stop offset="1" stop-color="#208f83"/></linearGradient></defs>${grid}${graph}${labels}</svg>`);
  buttons.forEach((button, i) => {
    const [x,y] = pt[i];
    button.style.left = x+'px';
    button.style.width = Math.min(dist,42)+'px';
    button.style.setProperty('--y',y+'px');
    button.firstElementChild.style.left = Math.max(46-x, Math.min(W-x-52,0))+'px';
  });
}

for (const plot of document.querySelectorAll('.plot[data-mode]')) {
  new ResizeObserver(() => drawGraph(plot)).observe(plot);
}
