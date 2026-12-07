@props(['tone' => 'primary'])

{{-- A text action inside a table row (dropdowns would clip inside the scrolling table container). --}}
<button type="button" {{ $attributes->class([
    'rounded px-1.5 py-1 text-xs font-medium hover:bg-surface-2',
    'text-primary-600' => $tone === 'primary',
    'text-danger' => $tone === 'danger',
    'text-success' => $tone === 'success',
    'text-muted' => $tone === 'muted',
]) }}>{{ $slot }}</button>
