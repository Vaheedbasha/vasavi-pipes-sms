@props(['label', 'value', 'hint' => null, 'tone' => null])

{{-- A single headline number. Tone (success|warning|danger) adds an icon-free text colour on the hint only; the value stays ink. --}}
<div {{ $attributes->class('rounded-lg border border-line bg-surface px-4 py-3') }}>
    <div class="text-xs font-medium text-muted">{{ $label }}</div>
    <div class="tnum mt-1 text-2xl font-semibold tracking-tight text-ink">{{ $value }}</div>
    @if ($hint)
        <div @class([
            'mt-0.5 text-xs',
            'text-muted' => ! $tone,
            'text-success' => $tone === 'success',
            'text-warning' => $tone === 'warning',
            'text-danger' => $tone === 'danger',
        ])>{{ $hint }}</div>
    @endif
</div>
