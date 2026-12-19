@php
    $user = auth()->user();
    $currentRoute = request()->route()?->getName();
    $groups = \App\Support\Navigation::for($user, $currentRoute);
    $activeGroups = collect($groups)->filter(fn ($g) => collect($g['items'])->contains('active', true))->pluck('label')->all();
@endphp
<x-sms.document :title="$title ?? null">
    <x-sms.shell-script />
    <script>window.smsSearchUrl = @js(route('sms.search'));</script>
    <div class="flex h-dvh overflow-hidden"
         x-data="smsShell(@js($activeGroups), @js(\App\Support\Navigation::flat($user)))"
         x-on:keydown.window.ctrl.k.prevent="openPalette()"
         x-on:keydown.window.meta.k.prevent="openPalette()"
         x-on:keydown.escape.window="drawer = false">

        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded-md focus:bg-surface focus:px-3 focus:py-2 focus:text-sm focus:shadow-lg">Skip to content</a>

        <x-sms.sidebar :groups="$groups" />

        <div class="flex min-w-0 flex-1 flex-col">
            <x-sms.topbar :crumbs="$crumbs ?? []" :user="$user" />

            <main id="main" class="relative flex-1 overflow-y-auto" tabindex="-1">
                <div class="mx-auto w-full max-w-[1400px] p-4 sm:p-6">
                    {{ $slot }}
                </div>
            </main>
        </div>

        <x-sms.palette />
        <x-sms.unsaved-dialog />
    </div>
</x-sms.document>
