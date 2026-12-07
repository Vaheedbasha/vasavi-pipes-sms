@props(['title', 'description' => null, 'icon' => 'inbox'])

{{-- An invitation, not an apology: name the space, explain it in one line, offer the next action. --}}
<div {{ $attributes->class('flex flex-col items-center px-6 py-10 text-center') }}>
    <div class="flex size-10 items-center justify-center rounded-full bg-surface-2 text-muted">
        <x-icon :name="$icon" class="size-5" />
    </div>
    <h3 class="mt-3 text-sm font-semibold text-ink">{{ $title }}</h3>
    @if ($description)
        <p class="mt-1 max-w-sm text-sm text-muted">{{ $description }}</p>
    @endif
    @if (trim((string) $slot) !== '')
        <div class="mt-4">{{ $slot }}</div>
    @endif
</div>
