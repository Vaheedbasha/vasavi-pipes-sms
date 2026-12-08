// The one place Chart.js is configured. Pages never create charts themselves: they render <x-sms.chart>,
// which hands a plain config (type, labels, datasets, number format) to `window.smsCharts.mount()`.
// Colours come from the --sms-chart-* tokens in sms.css so charts follow the light and dark themes.
import Chart from 'chart.js/auto';

// While a PDF snapshot is drawn the light palette is forced, so exported charts are readable on white paper
// whichever theme the screen is in.
const LIGHT = {
    '--sms-ink': '#172b4d', '--sms-muted': '#5b6b86', '--sms-line': '#d9e1ee', '--sms-surface': '#ffffff',
    '--sms-navy': '#142b4a', '--sms-accent': '#f28c28', '--sms-success': '#15803d', '--sms-warning': '#b45309', '--sms-danger': '#b42318',
    '--sms-chart-1': '#1d4f91', '--sms-chart-2': '#f28c28', '--sms-chart-3': '#15803d', '--sms-chart-4': '#7c3aed',
    '--sms-chart-5': '#0e7490', '--sms-chart-6': '#b42318', '--sms-chart-7': '#a16207', '--sms-chart-8': '#64748b',
};
let override = null;
// Phones get tilted category labels and no value labels on columns; exported snapshots are always drawn wide.
let forceWide = false;
const isNarrow = () => !forceWide && window.matchMedia('(max-width: 639px)').matches;
const css = (name) => override?.[name] ?? getComputedStyle(document.documentElement).getPropertyValue(name).trim();
const palette = () => Array.from({ length: 8 }, (_, i) => css(`--sms-chart-${i + 1}`));

// Charts show every row the data has, so a series can need more than the eight theme colours: after the eighth the
// palette repeats, each round lightened (then darkened) so neighbouring slices stay distinguishable.
function mix(hex, other, t) {
    const m = /^#([0-9a-f]{6})$/i.exec(hex ?? '');
    if (!m) return hex;
    const a = parseInt(m[1], 16);
    const ch = (shift) => Math.round(((a >> shift) & 255) * (1 - t) + other * t);

    return '#' + [16, 8, 0].map((s) => ch(s).toString(16).padStart(2, '0')).join('');
}
const seriesColor = (colors, i) => {
    const base = colors[i % colors.length];
    const round = Math.floor(i / colors.length);

    return round === 0 ? base : round % 2 === 1 ? mix(base, 255, 0.4) : mix(base, 0, 0.3);
};

const formats = {
    number: (v) => Number(v).toLocaleString('en-IN', { maximumFractionDigits: 2 }),
    integer: (v) => Number(v).toLocaleString('en-IN', { maximumFractionDigits: 0 }),
    currency: (v) => '₹' + Number(v).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
    percent: (v) => Number(v).toLocaleString('en-IN', { maximumFractionDigits: 1 }) + '%',
};

// A colour may be a series number (1-8), a theme token (success, warning, danger, accent, navy) or a hex value.
const resolve = (c) => (typeof c === 'number' ? css(`--sms-chart-${c}`) : (c.startsWith('#') ? c : css(`--sms-${c}`) || c));

// Axis labels use a compact form (₹1.2L, 3.4K) so they never crowd the plot.
const compact = (format) => (v) => {
    const n = Number(v);
    const abs = Math.abs(n);
    const prefix = format === 'currency' ? '₹' : '';
    if (format === 'percent') return n.toLocaleString('en-IN', { maximumFractionDigits: 0 }) + '%';
    if (abs >= 1e7) return prefix + (n / 1e7).toFixed(abs >= 1e8 ? 0 : 1).replace(/\.0$/, '') + 'Cr';
    if (abs >= 1e5) return prefix + (n / 1e5).toFixed(abs >= 1e6 ? 0 : 1).replace(/\.0$/, '') + 'L';
    if (abs >= 1e3) return prefix + (n / 1e3).toFixed(abs >= 1e4 ? 0 : 1).replace(/\.0$/, '') + 'K';
    return prefix + n.toLocaleString('en-IN', { maximumFractionDigits: 2 });
};


// "#1d4f91" -> "rgba(29, 79, 145, 0.4)" so fills and fades can be drawn from the theme tokens.
function alpha(color, a) {
    const m = /^#([0-9a-f]{6})$/i.exec(color ?? '');
    if (!m) return color;
    const n = parseInt(m[1], 16);

    return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${a})`;
}

// Draws what a plain Chart.js chart leaves to the tooltip: the value at the end of each bar, the share on each
// pie slice and the total in the middle of a doughnut. Everything it reads lives in options.plugins.smsLabels so a
// theme switch only has to replace the options.
const FONT = 'Inter, ui-sans-serif, system-ui, sans-serif';
const smsLabels = {
    id: 'smsLabels',
    afterDatasetsDraw(chart) {
        const o = chart.options.plugins?.smsLabels;
        if (!o) return;
        const { ctx } = chart;
        ctx.save();
        ctx.font = '600 11px ' + FONT;

        if (o.round) {
            const meta = chart.getDatasetMeta(0);
            const data = chart.data.datasets[0].data.map((v) => Number(v) || 0);
            const total = data.reduce((a, b) => a + b, 0);
            if (total > 0) {
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillStyle = '#ffffff';
                meta.data.forEach((arc, i) => {
                    const share = (data[i] / total) * 100;
                    if (share < 6) return;
                    const pos = arc.tooltipPosition();
                    ctx.fillText(share.toFixed(share >= 10 ? 0 : 1) + '%', pos.x, pos.y);
                });
                if (o.center && meta.data[0]) {
                    const { x, y } = meta.data[0];
                    ctx.fillStyle = o.ink;
                    ctx.font = '700 22px ' + FONT;
                    ctx.fillText(compact(o.format)(total), x, y - 8);
                    ctx.fillStyle = o.muted;
                    ctx.font = '500 11px ' + FONT;
                    ctx.fillText(o.center, x, y + 12);
                }
            }
            ctx.restore();
            return;
        }

        const meta = chart.getDatasetMeta(0);
        if (!o.values || meta.type !== 'bar') { ctx.restore(); return; }
        const ds = chart.data.datasets[0];
        meta.data.forEach((bar, i) => {
            const v = Number(ds.data[i]);
            if (!Number.isFinite(v)) return;
            const text = v === 0 ? o.zeroText : compact(o.format)(v);
            if (!text) return;
            ctx.fillStyle = v === 0 ? o.danger : o.ink;
            if (o.horizontal) {
                ctx.textAlign = 'left';
                ctx.textBaseline = 'middle';
                ctx.fillText(text, bar.x + 6, bar.y);
            } else {
                ctx.textAlign = 'center';
                ctx.textBaseline = 'bottom';
                ctx.fillText(text, bar.x, bar.y - 4);
            }
        });
        ctx.restore();
    },
};

// Category axis labels are shortened so a long "Department → Machine" never squeezes the plot.
function categoryTicks(muted) {
    return {
        color: muted,
        callback(value) {
            const label = String(this.getLabelForValue(value));
            // Roughly a third of the chart width may go to labels; narrower charts get shorter names.
            const max = Math.max(8, Math.min(38, Math.floor((this.chart?.width ?? 600) / 20)));
            return label.length > max ? label.slice(0, max - 1) + '…' : label;
        },
    };
}

function scales(config, horizontal, line, muted) {
    const tilt = isNarrow() && config.labels.length <= 12;
    const valueAxis = { beginAtZero: true, stacked: !!config.stacked, ticks: { color: muted, callback: compact(config.format) } };
    const categoryAxis = { stacked: !!config.stacked, ticks: horizontal ? categoryTicks(muted) : tilt ? { color: muted, maxRotation: 60, minRotation: 60, autoSkip: false, callback(value) { const l = String(this.getLabelForValue(value)); return l.length > 11 ? l.slice(0, 10) + '…' : l; } } : { color: muted, maxRotation: 0, autoSkip: true } };

    return horizontal
        ? {
            x: { ...valueAxis, grid: { color: line }, border: { color: line } },
            y: { ...categoryAxis, grid: { display: false }, border: { color: line } },
        }
        : {
            x: { ...categoryAxis, grid: { display: false }, border: { color: line } },
            y: { ...valueAxis, grid: { color: line }, border: { display: false } },
        };
}

// A chart can carry one link per bar / slice / point (config.links); clicking it opens the page that holds those records.
function open(config, elements) {
    const url = elements.length ? config.links?.[elements[0].index] : null;
    if (!url) return;
    if (window.Livewire?.navigate) window.Livewire.navigate(url);
    else window.location.href = url;
}

function build(config) {
    const colors = palette();
    const ink = css('--sms-ink');
    const muted = css('--sms-muted');
    const line = css('--sms-line');
    const surface = css('--sms-surface');
    const round = config.type === 'pie' || config.type === 'doughnut';
    const fmt = formats[config.format] ?? formats.number;

    const single = config.datasets.length === 1;
    const datasets = config.datasets.map((d, i) => {
        const base = d.color ? css(`--sms-chart-${d.color}`) || d.color : colors[i % colors.length];
        const picked = (config.colors ?? d.colors)?.map(resolve);
        if (round) {
            return { ...d, data: d.data, backgroundColor: config.labels.map((_, k) => seriesColor(picked ?? colors, k)), borderColor: surface, borderWidth: 2, hoverOffset: 6 };
        }
        const isLine = (d.type ?? config.type) === 'line';
        const max = Math.max(...d.data.map((v) => Number(v) || 0));
        let fill = picked && !isLine ? picked : base;
        // A ranking drawn in one colour fades from the leader down, so the eye lands on the biggest bar first.
        if (!isLine && !picked && single && config.horizontal && config.labels.length > 3) {
            fill = config.labels.map((_, k) => alpha(base, 1 - (0.5 * k) / (config.labels.length - 1)));
        }
        return {
            ...d,
            backgroundColor: isLine
                ? (ctx) => {
                    const area = ctx.chart.chartArea;
                    if (!area) return alpha(base, 0.1);
                    const g = ctx.chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
                    g.addColorStop(0, alpha(base, single ? 0.28 : 0.14));
                    g.addColorStop(1, alpha(base, 0));

                    return g;
                }
                : fill,
            borderColor: base,
            borderWidth: isLine ? 2.5 : 0,
            borderRadius: isLine ? 0 : 4,
            borderSkipped: false,
            fill: isLine,
            pointRadius: isLine ? (single ? d.data.map((v) => (Number(v) === max && max > 0 ? 5 : 3)) : 3) : 0,
            pointBackgroundColor: isLine ? surface : undefined,
            pointBorderColor: isLine ? base : undefined,
            pointBorderWidth: isLine ? 2 : 0,
            pointHoverRadius: 6,
            tension: 0.3,
            spanGaps: true,
            maxBarThickness: config.horizontal ? 26 : 46,
            categoryPercentage: 0.8,
        };
    });

    const horizontal = !!config.horizontal;
    const cartesian = !round;
    const showValues = cartesian && single && config.type === 'bar' && config.labels.length <= (config.horizontal ? 60 : 12) && (config.horizontal || !isNarrow() || config.labels.length <= 5);
    const total = round ? config.datasets[0].data.reduce((x, y) => x + (Number(y) || 0), 0) : 0;

    return {
        type: config.type,
        data: { labels: config.labels, datasets },
        plugins: [smsLabels],
        options: {
            layout: { padding: { right: showValues && horizontal ? 64 : 4, top: showValues && !horizontal ? 18 : 4 } },
            responsive: true,
            maintainAspectRatio: false,
            indexAxis: horizontal ? 'y' : 'x',
            animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 350 },
            interaction: { mode: round ? 'nearest' : 'index', intersect: round },
            onClick: (_event, elements) => open(config, elements),
            onHover: (event, elements) => { if (config.links) event.native.target.style.cursor = elements.length && config.links[elements[0].index] ? 'pointer' : 'default'; },
            plugins: {
                smsLabels: {
                    ink, muted, danger: css('--sms-danger'), format: config.format, values: showValues, horizontal,
                    zeroText: config.format === 'percent' ? '0% · out' : null, round,
                    center: config.type === 'doughnut' ? (config.centerLabel ?? config.datasets[0].label ?? 'Total') : null,
                },
                legend: {
                    display: round || config.datasets.length > 1,
                    position: 'bottom',
                    labels: { color: ink, boxWidth: 12, boxHeight: 12, usePointStyle: false, font: { size: 12 } },
                },
                tooltip: {
                    backgroundColor: ink,
                    titleColor: surface,
                    bodyColor: surface,
                    padding: 10,
                    callbacks: {
                        label: (ctx) => {
                            const value = round ? ctx.parsed : (horizontal ? ctx.parsed.x : ctx.parsed.y);
                            const share = round && total > 0 ? `  (${((Number(value) / total) * 100).toFixed(1)}%)` : '';

                            return ` ${ctx.dataset.label ? ctx.dataset.label + ': ' : (round ? ctx.label + ': ' : '')}${fmt(value)}${share}`;
                        },
                        // Optional per-point detail line (e.g. "On hand: 12 Nos").
                        afterLabel: (ctx) => ctx.dataset.extra?.[ctx.dataIndex] ?? '',
                    },
                },
            },
            scales: cartesian ? scales(config, horizontal, line, muted) : undefined,
            cutout: config.type === 'doughnut' ? '64%' : undefined,
        },
    };
}

// Tall enough that a list of every item stays readable on paper.
function snapshotHeight(config) {
    const n = config.labels.length;
    if (config.horizontal) return Math.max(420, 90 + n * 26);
    if (config.type === 'pie' || config.type === 'doughnut') return Math.max(420, 300 + Math.ceil(n / 3) * 24);

    return 420;
}

/** A light-themed PNG of a chart, drawn off screen. */
function snapshot(config, width = 900, height = snapshotHeight(config)) {
    override = LIGHT;
    forceWide = true;
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const settings = build(config);
    override = null;
    forceWide = false;

    settings.options.responsive = false;
    settings.options.animation = false;
    settings.options.devicePixelRatio = 1;
    settings.plugins = [...(settings.plugins ?? []), { id: 'paper', beforeDraw(c) { c.ctx.save(); c.ctx.fillStyle = '#ffffff'; c.ctx.fillRect(0, 0, c.width, c.height); c.ctx.restore(); } }];

    const chart = new Chart(canvas, settings);
    const url = canvas.toDataURL('image/png');
    chart.destroy();

    return url;
}

window.smsCharts = {
    /** Light-theme PNGs of every chart on the page that carries data-chart-title: { title: dataUrl }. Used by the PDF export. */
    snapshots() {
        const out = {};
        document.querySelectorAll('[data-chart-title]').forEach((el) => {
            const config = el.querySelector('canvas')?.__smsConfig;
            if (config) out[el.dataset.chartTitle] = snapshot(config);
        });

        return out;
    },

    /** Draw a chart into a canvas and keep it in step with the theme. Returns an object with destroy(). */
    mount(canvas, config) {
        canvas.__smsConfig = config;
        const chart = new Chart(canvas, build(config));
        const observer = new MutationObserver(() => {
            const next = build(config);
            chart.options = next.options;
            chart.data.datasets.forEach((ds, i) => Object.assign(ds, next.data.datasets[i]));
            chart.update('none');
        });
        observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });

        return { destroy() { observer.disconnect(); chart.destroy(); } };
    },
};

window.dispatchEvent(new Event('sms:charts-ready'));
