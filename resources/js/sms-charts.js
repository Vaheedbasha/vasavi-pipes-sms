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
const css = (name) => override?.[name] ?? getComputedStyle(document.documentElement).getPropertyValue(name).trim();
const palette = () => Array.from({ length: 8 }, (_, i) => css(`--sms-chart-${i + 1}`));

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

// Category axis labels are shortened so a long "Department → Machine" never squeezes the plot.
function categoryTicks(muted) {
    return {
        color: muted,
        callback(value) {
            const label = String(this.getLabelForValue(value));
            // Roughly a third of the chart width may go to labels; narrower charts get shorter names.
            const max = Math.max(10, Math.min(26, Math.floor((this.chart?.width ?? 600) / 22)));
            return label.length > max ? label.slice(0, max - 1) + '…' : label;
        },
    };
}

function scales(config, horizontal, line, muted) {
    const valueAxis = { beginAtZero: true, stacked: !!config.stacked, ticks: { color: muted, callback: compact(config.format) } };
    const categoryAxis = { stacked: !!config.stacked, ticks: horizontal ? categoryTicks(muted) : { color: muted, maxRotation: 0, autoSkip: true } };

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

function build(config) {
    const colors = palette();
    const ink = css('--sms-ink');
    const muted = css('--sms-muted');
    const line = css('--sms-line');
    const surface = css('--sms-surface');
    const round = config.type === 'pie' || config.type === 'doughnut';
    const fmt = formats[config.format] ?? formats.number;

    const datasets = config.datasets.map((d, i) => {
        const base = d.color ? css(`--sms-chart-${d.color}`) || d.color : colors[i % colors.length];
        const picked = (config.colors ?? d.colors)?.map(resolve);
        if (round) {
            return { ...d, data: d.data, backgroundColor: config.labels.map((_, k) => (picked ?? colors)[k % (picked ?? colors).length]), borderColor: surface, borderWidth: 2 };
        }
        const isLine = (d.type ?? config.type) === 'line';
        return {
            ...d,
            backgroundColor: picked && !isLine ? picked : base,
            borderColor: base,
            borderWidth: isLine ? 2.5 : 0,
            borderRadius: isLine ? 0 : 3,
            pointRadius: isLine ? 3 : 0,
            pointHoverRadius: 5,
            tension: 0.25,
            spanGaps: true,
            maxBarThickness: 40,
        };
    });

    const horizontal = !!config.horizontal;
    const cartesian = !round;

    return {
        type: config.type,
        data: { labels: config.labels, datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            indexAxis: horizontal ? 'y' : 'x',
            animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 350 },
            interaction: { mode: round ? 'nearest' : 'index', intersect: round },
            plugins: {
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
                            return ` ${ctx.dataset.label ? ctx.dataset.label + ': ' : (round ? ctx.label + ': ' : '')}${fmt(value)}`;
                        },
                        // Optional per-point detail line (e.g. "On hand: 12 Nos").
                        afterLabel: (ctx) => ctx.dataset.extra?.[ctx.dataIndex] ?? '',
                    },
                },
            },
            scales: cartesian ? scales(config, horizontal, line, muted) : undefined,
            cutout: config.type === 'doughnut' ? '62%' : undefined,
        },
    };
}

/** A light-themed PNG of a chart, drawn off screen. */
function snapshot(config, width = 900, height = 420) {
    override = LIGHT;
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const settings = build(config);
    override = null;

    settings.options.responsive = false;
    settings.options.animation = false;
    settings.options.devicePixelRatio = 1;
    settings.plugins = [{ id: 'paper', beforeDraw(c) { c.ctx.save(); c.ctx.fillStyle = '#ffffff'; c.ctx.fillRect(0, 0, c.width, c.height); c.ctx.restore(); } }];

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
