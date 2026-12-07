@props(['label'])

<div {{ $attributes->class('min-w-0') }}>
    <dt class="text-xs font-medium uppercase tracking-wide text-muted">{{ $label }}</dt>
    <dd class="mt-0.5 break-words text-sm text-ink">{{ $slot->isEmpty() ? '—' : $slot }}</dd>
</div>
