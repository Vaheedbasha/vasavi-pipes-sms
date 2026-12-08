@props([
    'type' => 'bar',            // bar | line | pie | doughnut
    'labels' => [],
    'datasets' => [],           // [['label' => 'Inward', 'data' => [..], 'color' => 1..8 (optional)]]
    'format' => 'number',       // number | integer | currency
    'height' => 'h-64',
    'horizontal' => false,
    'stacked' => false,
    'colors' => null,           // optional per-point colours: series numbers 1-8, theme tokens (success|warning|danger|accent|navy) or hex
    'links' => null,            // optional URL per bar / slice / point; clicking it opens that page
    'summary' => null,          // screen-reader description of what the chart shows
])
@php
    $hasData = collect($datasets)->contains(fn ($d) => collect($d['data'] ?? [])->contains(fn ($v) => (float) $v != 0.0));
    $config = [
        'type' => $type,
        'labels' => array_values($labels),
        'datasets' => collect($datasets)->map(fn ($d) => array_merge($d, ['data' => array_map(fn ($v) => $v === null ? null : (float) $v, array_values($d['data'] ?? []))]))->values()->all(),
        'format' => $format,
        'horizontal' => (bool) $horizontal,
        'stacked' => (bool) $stacked,
        'colors' => $colors,
        'links' => $links,
    ];
@endphp

@if ($hasData)
    {{-- wire:key on the data hash makes Livewire replace the element (and redraw) whenever the data changes. --}}
    <div wire:key="chart-{{ md5(json_encode($config)) }}" wire:ignore
         x-data="{ chart: null,
             draw() { if (this.chart || ! window.smsCharts) return; this.chart = window.smsCharts.mount(this.$refs.canvas, @js($config)); },
             destroy() { this.chart?.destroy(); } }"
         x-init="draw(); window.addEventListener('sms:charts-ready', () => draw(), { once: true })"
         {{ $attributes->class(['relative w-full', $height]) }}>
        <canvas x-ref="canvas" role="img" aria-label="{{ $summary ?? 'Chart' }}"></canvas>
    </div>
@else
    <div {{ $attributes->class(['flex w-full items-center justify-center rounded-md border border-dashed border-line text-sm text-muted', $height]) }}>
        No data for the selected filters.
    </div>
@endif
