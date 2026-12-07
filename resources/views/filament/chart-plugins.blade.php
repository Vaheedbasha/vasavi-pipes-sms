<script>
    // Shared Chart.js plugin: optional value labels on bars (enabled per chart through options.plugins.valueLabels).
    window.filamentChartJsGlobalPlugins = (window.filamentChartJsGlobalPlugins || []).concat([{
        id: 'valueLabels',
        afterDatasetsDraw(chart) {
            const o = chart.options.plugins && chart.options.plugins.valueLabels;
            if (!o || !o.display) return;
            const dark = document.documentElement.classList.contains('dark');
            const ctx = chart.ctx;
            const fmt = (v) => o.currency
                ? '₹ ' + new Intl.NumberFormat('en-IN', { notation: 'compact', maximumFractionDigits: 1 }).format(v)
                : new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 }).format(v);
            ctx.save();
            ctx.font = '600 11px Inter, system-ui, sans-serif';
            ctx.fillStyle = dark ? '#e2e8f0' : '#1e293b';
            ctx.textBaseline = 'middle';
            chart.data.datasets.forEach((ds, i) => {
                const meta = chart.getDatasetMeta(i);
                if (meta.hidden) return;
                meta.data.forEach((el, idx) => {
                    const v = ds.data[idx];
                    const custom = ds.valueText && ds.valueText[idx];
                    if (!custom && (v === null || v === undefined || Number(v) === 0)) return;
                    const text = custom || fmt(v);
                    if (chart.options.indexAxis === 'y') {
                        ctx.textAlign = 'left';
                        ctx.fillText(text, el.x + 6, el.y);
                    } else {
                        ctx.textAlign = 'center';
                        ctx.fillText(text, el.x, el.y - 9);
                    }
                });
            });
            ctx.restore();
        },
    }]);
</script>

<script>
    // Chart export helpers: per-chart PNG button and the page-level PDF capture.
    (function () {
        const snapshot = (canvas) => {
            const out = document.createElement('canvas');
            out.width = canvas.width; out.height = canvas.height;
            const c = out.getContext('2d');
            c.fillStyle = document.documentElement.classList.contains('dark') ? '#0f172a' : '#ffffff';
            c.fillRect(0, 0, out.width, out.height);
            c.drawImage(canvas, 0, 0);
            return out.toDataURL('image/png');
        };
        const titleOf = (widget) => {
            const h = widget.querySelector('.fi-section-header-heading');
            return h ? h.textContent.trim() : '';
        };
        const charts = () => Array.from(document.querySelectorAll('.fi-wi-chart')).map((w) => ({ w, canvas: w.querySelector('canvas'), title: titleOf(w) })).filter((x) => x.canvas && x.title);

        const decorate = () => charts().forEach(({ w, canvas, title }) => {
            const header = w.querySelector('.fi-section-header');
            if (!header || header.querySelector('.sms-png')) return;
            const b = document.createElement('button');
            b.type = 'button'; b.className = 'sms-png'; b.title = 'Download this chart as PNG'; b.textContent = 'PNG';
            b.style.cssText = 'margin-left:auto;font-size:11px;font-weight:600;padding:2px 8px;border-radius:6px;border:1px solid rgba(100,116,139,.4);cursor:pointer';
            b.addEventListener('click', () => {
                const a = document.createElement('a');
                a.href = snapshot(canvas);
                a.download = title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') + '.png';
                a.click();
            });
            header.appendChild(b);
        });
        new MutationObserver(decorate).observe(document.documentElement, { childList: true, subtree: true });
        document.addEventListener('DOMContentLoaded', decorate);

        document.addEventListener('livewire:init', () => {
            Livewire.on('analytics-export-pdf', (e) => {
                const images = {};
                charts().forEach(({ canvas, title }) => { images[title] = snapshot(canvas); });
                const id = Array.isArray(e) ? e[0].id : e.id;
                Livewire.find(id).call('exportPdfWithImages', images);
            });
        });
    })();
</script>