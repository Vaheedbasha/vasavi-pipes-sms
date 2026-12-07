@props(['label'])

<select aria-label="{{ $label }}" {{ $attributes->class('h-9 rounded-md border-line bg-canvas py-0 pl-3 pr-8 text-sm text-ink focus:border-primary-600 focus:ring-primary-600') }}>{{ $slot }}</select>
