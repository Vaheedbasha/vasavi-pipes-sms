@props(['crumbs' => [], 'user'])

@php
    $initials = collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
@endphp

<header class="flex h-14 shrink-0 items-center gap-2 border-b border-line bg-surface px-2 sm:px-4">
    <button type="button" x-on:click="toggleMenu()" class="flex size-9 shrink-0 items-center justify-center rounded-md text-muted hover:bg-surface-2 hover:text-ink focus-visible:outline-2 focus-visible:outline-primary-600 lg:hidden" aria-label="Toggle menu">
        <x-icon name="bars-3" />
    </button>

    <x-sms.breadcrumbs :items="$crumbs" />

    <div class="ml-auto flex items-center gap-1 sm:gap-2">
        <button type="button" x-on:click="openPalette()" class="hidden h-9 w-56 items-center gap-2 rounded-md border border-line bg-canvas px-2.5 text-left text-sm text-muted hover:border-primary-600/50 md:flex lg:w-64">
            <x-icon name="magnifying-glass" sm />
            <span class="flex-1 truncate">Search or jump to…</span>
            <kbd class="rounded border border-line bg-surface px-1.5 text-[11px] text-muted">Ctrl K</kbd>
        </button>
        <button type="button" x-on:click="openPalette()" class="flex size-9 items-center justify-center rounded-md text-muted hover:bg-surface-2 hover:text-ink md:hidden" aria-label="Search and jump to a page">
            <x-icon name="magnifying-glass" />
        </button>

        <div class="flex size-9 items-center justify-center" x-init="$nextTick(() => $el.querySelector('button[role=switch]')?.setAttribute('aria-label', 'Dark mode'))"><x-theme-switch simple only-icons sm /></div>

        <livewire:shell.notification-bell />

        <div class="relative" x-data="{ open: false }" x-on:keydown.escape.window="open = false">
            <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-haspopup="true"
                    class="flex h-9 items-center gap-2 rounded-md pl-1 pr-1 hover:bg-surface-2 sm:pr-2 focus-visible:outline-2 focus-visible:outline-primary-600">
                <span class="flex size-8 items-center justify-center rounded-full bg-primary-700 text-xs font-semibold text-white">{{ $initials }}</span>
                <span class="hidden text-left leading-tight md:block">
                    <span class="block max-w-32 truncate text-[13px] font-medium">{{ $user->name }}</span>
                    <span class="block text-[11px] text-muted">{{ $user->role->label() }}</span>
                </span>
                <span class="sr-only">Account menu</span>
            </button>

            <div x-show="open" x-cloak x-transition.opacity x-on:click.outside="open = false"
                 class="absolute right-0 top-full z-40 mt-2 w-60 rounded-lg border border-line bg-surface py-1 shadow-lg">
                <div class="border-b border-line px-3 py-2">
                    <div class="truncate text-sm font-medium">{{ $user->name }}</div>
                    <div class="truncate text-xs text-muted">{{ $user->email }}</div>
                    <div class="mt-1 text-xs text-muted">{{ $user->role->label() }}</div>
                </div>
                <a href="{{ route('sms.password') }}" wire:navigate class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-surface-2">
                    <x-icon name="key" class="size-4 shrink-0 text-muted" /> Change password
                </a>
                <form method="POST" action="{{ route('sms.logout') }}">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-surface-2">
                        <x-icon name="arrow-right-start-on-rectangle" class="size-4 shrink-0 text-muted" /> Sign out
                    </button>
                </form>
            </div>
        </div>
    </div>
</header>
