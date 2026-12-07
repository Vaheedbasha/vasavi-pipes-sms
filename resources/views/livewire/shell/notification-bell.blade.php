<div class="relative" x-data="{ open: false }" x-on:keydown.escape.window="open = false" wire:poll.60s>
    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-haspopup="true"
            class="relative flex size-9 items-center justify-center rounded-md text-muted hover:bg-surface-2 hover:text-ink focus-visible:outline-2 focus-visible:outline-primary-600"
            aria-label="Notifications{{ $unread ? ', '.$unread.' unread' : '' }}">
        <x-icon name="bell" />
        @if ($unread)
            <span class="absolute right-0.5 top-0.5 flex min-w-4 items-center justify-center rounded-full bg-accent px-1 text-[10px] font-semibold leading-4 text-navy" aria-hidden="true">{{ $unread > 9 ? '9+' : $unread }}</span>
        @endif
    </button>

    <div x-show="open" x-cloak x-transition.opacity x-on:click.outside="open = false"
         class="fixed inset-x-2 top-14 z-40 rounded-lg border border-line bg-surface shadow-lg sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:w-80">
        <div class="flex items-center justify-between border-b border-line px-3 py-2">
            <span class="text-sm font-semibold">Notifications</span>
            @if ($unread)
                <button type="button" wire:click="markAllRead" class="text-xs text-primary-600 hover:underline">Mark all as read</button>
            @endif
        </div>

        <ul class="max-h-80 divide-y divide-line overflow-y-auto">
            @forelse ($items as $n)
                <li>
                    <button type="button" wire:click="open('{{ $n['id'] }}')" class="block w-full px-3 py-2.5 text-left hover:bg-surface-2">
                        <span class="block text-sm font-medium">{{ $n['title'] }}</span>
                        @if ($n['body'])
                            <span class="mt-0.5 block text-xs text-muted">{{ $n['body'] }}</span>
                        @endif
                        <span class="mt-1 block text-[11px] text-muted">{{ $n['when'] }}</span>
                    </button>
                </li>
            @empty
                <li class="px-3 py-8 text-center text-sm text-muted">You're all caught up.</li>
            @endforelse
        </ul>
    </div>
</div>
