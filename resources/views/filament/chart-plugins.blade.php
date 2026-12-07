<script>
    // Shared Chart.js plugin: optional value labels on bars (enabled per chart through options.plugins.valueLabels).
    window.filamentChartJsGlobalPlugins = (window.filamentChartJsGlobalPlugins || []).concat([{
        id: 'fixedHeight',
        beforeInit(chart) {
            const h = chart.options.plugins && chart.options.plugins.fixedHeight;
            const box = chart.canvas && chart.canvas.parentNode;
            // Chart.js resolves unset plugin options to an empty object, so only accept a real string.
            if (typeof h === 'string' && box) { box.style.height = h; box.style.position = 'relative'; }
        },
    }, {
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
    // Page-level PDF export: captures the on-screen charts as images.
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