/**
 * Cortex PST — SVG charts (tanpa Chart.js, selalu render di browser).
 */

const PALETTE = {
    blue:   '#003087',
    green:  '#22c55e',
    slate:  '#94a3b8',
    red:    '#ef4444',
    grid:   '#e2eaf8',
    text:   '#64748b',
};

function el(tag, attrs = {}, children = []) {
    const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
    Object.entries(attrs).forEach(([k, v]) => {
        if (k === 'text') node.textContent = v;
        else node.setAttribute(k, v);
    });
    children.forEach(c => node.appendChild(c));
    return node;
}

function resolveContainer(target) {
    if (!target) return null;
    if (typeof target === 'string') {
        const el = document.getElementById(target);
        if (!el) console.warn(`[cortex-charts] Container #${target} not found in DOM`);
        return el;
    }
    return target;
}

function clear(target) {
    const node = resolveContainer(target);
    if (node) node.innerHTML = '';
    return node;
}

function maxVal(values) {
    const m = Math.max(...values.map(v => Number(v) || 0), 0);
    return m > 0 ? m : 1;
}

/** Bar chart vertikal */
function barChart(target, { labels = [], values = [], color = PALETTE.blue, height = 208 } = {}) {
    const container = clear(target);
    if (!container) {
        console.warn(`[cortex-charts] barChart: container #${target} not found`);
        return;
    }
    if (!labels.length || !values.length) {
        console.warn(`[cortex-charts] barChart: empty data (labels=${labels.length}, values=${values.length})`);
        return;
    }

    const W = 640;
    const H = height;
    const pad = { t: 12, r: 12, b: 60, l: 44 };
    const plotW = W - pad.l - pad.r;
    const plotH = H - pad.t - pad.b;
    const max = maxVal(values);
    const n = values.length;
    const gap = Math.min(12, plotW / n * 0.2);
    const barW = (plotW - gap * (n + 1)) / n;

    const svg = el('svg', {
        viewBox: `0 0 ${W} ${H}`,
        class: 'cortex-chart-svg',
        preserveAspectRatio: 'xMidYMid meet',
        role: 'img',
        'aria-label': 'Grafik batang',
    });

    for (let i = 0; i <= 4; i++) {
        const y = pad.t + (plotH * i) / 4;
        const val = Math.round(max * (1 - i / 4));
        svg.appendChild(el('line', {
            x1: pad.l, y1: y, x2: W - pad.r, y2: y,
            stroke: PALETTE.grid, 'stroke-width': '1',
        }));
        svg.appendChild(el('text', {
            x: pad.l - 6, y: y + 4, fill: PALETTE.text,
            'text-anchor': 'end', 'font-size': '10', text: String(val),
        }));
    }

    values.forEach((v, i) => {
        const num = Number(v) || 0;
        const bh = (num / max) * plotH;
        const x = pad.l + gap + i * (barW + gap);
        const y = pad.t + plotH - bh;
        svg.appendChild(el('rect', {
            x, y, width: barW, height: Math.max(bh, num > 0 ? 2 : 0),
            fill: color, rx: '4', opacity: num > 0 ? '1' : '0.25',
        }));
        const label = String(labels[i] ?? '');
        const labelText = el('text', {
            x: x + barW / 2, y: H - 8, fill: PALETTE.text,
            'text-anchor': 'end', 'font-size': '9', 
            transform: `rotate(-45 ${x + barW / 2} ${H - 8})`,
            text: label.length > 12 ? label.slice(0, 10) + '…' : label,
        });
        svg.appendChild(labelText);
    });

    container.appendChild(svg);
}

/** Line chart multi-seri */
function lineChart(target, { labels = [], series = [], height = 224 } = {}) {
    const container = clear(target);
    if (!container) {
        console.warn(`[cortex-charts] lineChart: container #${target} not found`);
        return;
    }
    if (!labels.length || !series.length) {
        console.warn(`[cortex-charts] lineChart: empty data (labels=${labels.length}, series=${series.length})`);
        return;
    }

    const W = 640;
    const H = height;
    const pad = { t: 16, r: 16, b: 36, l: 44 };
    const plotW = W - pad.l - pad.r;
    const plotH = H - pad.t - pad.b;
    const allVals = series.flatMap(s => s.values || []);
    const max = maxVal(allVals);
    const n = labels.length;

    const svg = el('svg', {
        viewBox: `0 0 ${W} ${H}`,
        class: 'cortex-chart-svg',
        preserveAspectRatio: 'xMidYMid meet',
        role: 'img',
        'aria-label': 'Grafik garis',
    });

    for (let i = 0; i <= 4; i++) {
        const y = pad.t + (plotH * i) / 4;
        svg.appendChild(el('line', {
            x1: pad.l, y1: y, x2: W - pad.r, y2: y,
            stroke: PALETTE.grid, 'stroke-width': '1',
        }));
    }

    const xAt = i => pad.l + (n <= 1 ? plotW / 2 : (plotW * i) / (n - 1));
    const yAt = v => pad.t + plotH - ((Number(v) || 0) / max) * plotH;

    series.forEach(s => {
        const pts = (s.values || []).map((v, i) => `${xAt(i)},${yAt(v)}`).join(' ');
        if (pts) {
            svg.appendChild(el('polyline', {
                points: pts, fill: 'none', stroke: s.color || PALETTE.blue,
                'stroke-width': '2.5', 'stroke-linecap': 'round', 'stroke-linejoin': 'round',
            }));
        }
        (s.values || []).forEach((v, i) => {
            svg.appendChild(el('circle', {
                cx: xAt(i), cy: yAt(v), r: '3.5', fill: s.color || PALETTE.blue,
            }));
        });
    });

    labels.forEach((label, i) => {
        if (n > 12 && i % Math.ceil(n / 8) !== 0 && i !== n - 1) return;
        svg.appendChild(el('text', {
            x: xAt(i), y: H - 10, fill: PALETTE.text,
            'text-anchor': 'middle', 'font-size': '10', text: String(label),
        }));
    });

    let lx = pad.l;
    series.forEach(s => {
        svg.appendChild(el('rect', { x: lx, y: 4, width: 10, height: 10, fill: s.color || PALETTE.blue, rx: '2' }));
        svg.appendChild(el('text', {
            x: lx + 14, y: 13, fill: PALETTE.text, 'font-size': '10', text: s.name || '',
        }));
        lx += 80;
    });

    container.appendChild(svg);
}

/** Doughnut / pie chart */
function doughnutChart(target, { segments = [], height = 176 } = {}) {
    const container = clear(target);
    if (!container) {
        console.warn(`[cortex-charts] doughnutChart: container #${target} not found`);
        return;
    }

    const total = segments.reduce((s, x) => s + (Number(x.value) || 0), 0);
    if (total <= 0) {
        console.warn(`[cortex-charts] doughnutChart: total=0, nothing to render`);
        return;
    }

    const size = Math.min(height, 200);
    const cx = size / 2;
    const cy = size / 2;
    const r = size * 0.38;
    const ir = r * 0.58;

    const svg = el('svg', {
        viewBox: `0 0 ${size} ${size}`,
        class: 'cortex-chart-svg cortex-chart-doughnut',
        preserveAspectRatio: 'xMidYMid meet',
        role: 'img',
        'aria-label': 'Grafik donat',
    });

    let angle = -Math.PI / 2;
    segments.forEach(seg => {
        const val = Number(seg.value) || 0;
        if (val <= 0) return;
        const sweep = (val / total) * Math.PI * 2;
        const x1 = cx + r * Math.cos(angle);
        const y1 = cy + r * Math.sin(angle);
        const x2 = cx + r * Math.cos(angle + sweep);
        const y2 = cy + r * Math.sin(angle + sweep);
        const ix1 = cx + ir * Math.cos(angle + sweep);
        const iy1 = cy + ir * Math.sin(angle + sweep);
        const ix2 = cx + ir * Math.cos(angle);
        const iy2 = cy + ir * Math.sin(angle);
        const large = sweep > Math.PI ? 1 : 0;
        const d = [
            `M ${x1} ${y1}`,
            `A ${r} ${r} 0 ${large} 1 ${x2} ${y2}`,
            `L ${ix1} ${iy1}`,
            `A ${ir} ${ir} 0 ${large} 0 ${ix2} ${iy2}`,
            'Z',
        ].join(' ');
        svg.appendChild(el('path', { d, fill: seg.color || PALETTE.blue }));
        angle += sweep;
    });

    container.appendChild(svg);
}

function destroy(target) {
    clear(target);
}

export const cortexCharts = { barChart, lineChart, doughnutChart, destroy };
