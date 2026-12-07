@props(['title', 'description' => null])

{{-- One title, one-line purpose, and the page's actions. The primary action goes first/rightmost; secondary actions belong in a menu. --}}
<header {{ $attributes->class('mb-5 flex flex-wrap items-start justify-between gap-3') }}>
    <div class="min-w-0">
        <h1 class="text-xl font-semibold tracking-tight text-ink">{{ $title }}</h1>
        @if ($description)
            <p class="mt-0.5 text-sm text-muted">{{ $description }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex max-w-full flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</header>
