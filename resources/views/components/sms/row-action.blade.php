@props(['tone' => 'primary', 'button' => false])

@php
    $classes = [
        'inline-block rounded px-1.5 py-1 text-xs font-medium hover:bg-surface-2' => ! $button,
        'inline-flex items-center rounded-md border border-line bg-surface px-3 py-1.5 text-sm font-medium hover:bg-surface-2' => $button,
        'text-primary-600' => $tone === 'primary',
        'text-danger' => $tone === 'danger',
        'text-success' => $tone === 'success',
        'text-muted' => $tone === 'muted',
    ];
@endphp

{{-- A text action inside a table row (dropdowns would clip inside the scrolling table container). A link when it has an href. --}}
@if ($attributes->has('href'))
    <a {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="button" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
