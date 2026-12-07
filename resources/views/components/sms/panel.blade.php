@props(['title' => null, 'description' => null, 'flush' => false])

{{-- The standard content surface: hairline border, no shadow, 8px radius. `flush` removes body padding (tables, charts). --}}
<section {{ $attributes->class('rounded-lg border border-line bg-surface') }}>
    @if ($title || isset($actions))
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
            <div class="min-w-0">
                @if ($title)
                    <h2 class="text-sm font-semibold text-ink">{{ $title }}</h2>
                @endif
                @if ($description)
                    <p class="mt-0.5 text-xs text-muted">{{ $description }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="flex shrink-0 items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif
    <div @class(['p-4' => ! $flush])>{{ $slot }}</div>
</section>
