@props(['groups'])

{{-- Mobile: slide-over drawer, opened from the top bar. Desktop: persistent rail that collapses to icons (state kept in
     localStorage); its menu button sits in the top-left corner so it does not move when the rail collapses. --}}
<div x-show="drawer" x-cloak x-transition.opacity class="fixed inset-0 z-30 bg-black/50 lg:hidden" x-on:click="drawer = false" aria-hidden="true"></div>

<aside class="sms-sidebar fixed inset-y-0 left-0 z-40 flex w-64 shrink-0 -translate-x-full flex-col bg-[var(--sms-navy)] text-slate-300 transition-transform duration-200 lg:static lg:z-auto lg:w-60 lg:translate-x-0 lg:transition-none"
       x-bind:class="{ 'translate-x-0': drawer, '-translate-x-full': ! drawer }"
       aria-label="Sidebar">

    <div class="flex h-14 shrink-0 items-center gap-2.5 border-b border-white/10 px-3.5">
        <button type="button" x-on:click="toggleMenu()" class="hidden size-9 shrink-0 items-center justify-center rounded-md text-slate-300 hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-white lg:flex" aria-label="Toggle menu">
            <x-icon name="bars-3" />
        </button>
        <div class="sb-logo flex size-8 shrink-0 items-center justify-center rounded-md bg-primary-700 text-xs font-semibold text-white">VP</div>
        <span class="sb-label truncate text-sm font-semibold text-white">Vasavi SMS</span>
        <button type="button" class="ml-auto flex size-9 items-center justify-center rounded-md text-slate-300 hover:bg-white/10 lg:hidden" x-on:click="drawer = false" aria-label="Close menu">
            <x-icon name="x-mark" />
        </button>
    </div>

    <nav class="flex-1 space-y-1 overflow-y-auto px-2 py-3" aria-label="Main">
        @foreach ($groups as $group)
            @if (count($group['items']) === 1)
                @php $item = $group['items'][0]; @endphp
                <a href="{{ $item['url'] }}" wire:navigate
                   x-on:click="drawer = false"
                   @if ($item['active']) aria-current="page" @endif
                   title="{{ $group['label'] === $item['label'] ? $item['label'] : $group['label'] }}"
                   @class(['sb-item flex h-9 items-center gap-3 rounded-md border-l-2 px-2.5 text-sm', 'border-accent bg-white/10 font-medium text-white' => $item['active'], 'border-transparent hover:bg-white/5 hover:text-white' => ! $item['active']])>
                    <x-icon :name="$item['icon']" class="size-[18px] shrink-0" />
                    <span class="sb-label truncate">{{ $group['label'] }}</span>
                </a>
            @else
                <div>
                    <button type="button" class="sb-group flex min-h-9 w-full py-1 items-center gap-3 rounded-md px-2.5 text-left text-sm font-medium text-slate-200 hover:bg-white/5 hover:text-white"
                            x-on:click="toggleGroup(@js($group['label']))"
                            x-bind:aria-expanded="isOpen(@js($group['label']))"
                            title="{{ $group['label'] }}">
                        <x-icon :name="$group['icon']" class="size-[18px] shrink-0" />
                        <span class="sb-label flex-1 leading-tight">{{ $group['label'] }}</span>
                        <x-icon name="chevron-down" class="sb-label size-4 shrink-0 transition-transform" x-bind:class="{ 'rotate-180': isOpen({{ \Illuminate\Support\Js::from($group['label']) }}) }" />
                    </button>

                    <ul class="sb-items mt-0.5 space-y-0.5" x-show="isOpen(@js($group['label']))" x-cloak>
                        @foreach ($group['items'] as $item)
                            <li>
                                <a href="{{ $item['url'] }}" wire:navigate
                                   x-on:click="drawer = false"
                                   @if ($item['active']) aria-current="page" @endif
                                   @class(['flex h-8 items-center gap-3 rounded-md border-l-2 pl-9 pr-2.5 text-[13px]', 'border-accent bg-white/10 font-medium text-white' => $item['active'], 'border-transparent hover:bg-white/5 hover:text-white' => ! $item['active']])>
                                    <span class="truncate">{{ $item['label'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        @endforeach
    </nav>
</aside>
