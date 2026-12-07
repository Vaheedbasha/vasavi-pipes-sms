@props(['items' => []])

{{-- Each item is [label] or [label, url]; the last is the current page. Phones show only the current page. --}}
@php $last = count($items) - 1; @endphp

@if ($items)
    <nav aria-label="Breadcrumb" class="min-w-0">
        <ol class="flex min-w-0 items-center gap-1.5 text-sm">
            @foreach ($items as $i => $crumb)
                <li @class(['flex min-w-0 items-center gap-1.5', 'hidden sm:flex' => $i !== $last])>
                    @if ($i === $last)
                        <span class="truncate font-semibold text-ink" aria-current="page">{{ $crumb[0] }}</span>
                    @else
                        @if (isset($crumb[1]))
                            <a href="{{ $crumb[1] }}" wire:navigate class="truncate text-muted hover:text-ink">{{ $crumb[0] }}</a>
                        @else
                            <span class="truncate text-muted">{{ $crumb[0] }}</span>
                        @endif
                        <x-icon name="chevron-right" class="size-3 shrink-0 text-muted" />
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
