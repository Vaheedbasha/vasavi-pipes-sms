@props(['label'])

<label class="flex items-center gap-1.5 text-xs text-muted">{{ $label }}
    <input type="date" {{ $attributes->class('h-9 w-36 rounded-md border-line bg-canvas py-0 text-sm text-ink focus:border-primary-600 focus:ring-primary-600') }}></label>
