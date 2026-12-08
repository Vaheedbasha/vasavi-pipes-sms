@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      x-data="tallstackui_darkTheme({ default: 'light' })"
      @auth x-init="$watch('darkTheme', (dark) => window.smsSaveTheme && window.smsSaveTheme(dark ? 'dark' : 'light'))" @endauth
      x-bind:class="{ 'dark': darkTheme }">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#142b4a">
    <link rel="manifest" href="{{ route('pwa.manifest') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Vasavi SMS">
    <title>{{ $title ? $title.' · ' : '' }}Vasavi Pipes SMS</title>
    {{-- Apply the saved theme before first paint so there is no light/dark flash. --}}
    <script>
        (function () {
            try {
                @auth
                // The account's saved choice wins, so the same theme follows the user to any browser.
                var saved = @json(auth()->user()->theme);
                if (saved) localStorage.setItem('dark-theme', saved);
                window.smsTheme = saved;
                window.smsSaveTheme = function (theme) {
                    if (theme === window.smsTheme) return;
                    window.smsTheme = theme;
                    fetch(@json(route('sms.theme')), {
                        method: 'POST', credentials: 'same-origin',
                        headers: {'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json', 'Content-Type': 'application/json'},
                        body: JSON.stringify({theme: theme}),
                    }).catch(function () {});
                };
                @endauth
                // Re-applied after every wire:navigate swap: Livewire replaces the <html> attributes with the new page's,
                // which would drop the `dark` class (and the collapsed-sidebar flag) while Alpine still believes it is set.
                window.smsApplyShellState = function () {
                    try {
                        var t = localStorage.getItem('dark-theme');
                        // Default is light until the dark palette is approved (docs/05 §3).
                        var dark = t === 'dark' || t === 'true' || (t === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                        document.documentElement.classList.toggle('dark', dark);
                        if (localStorage.getItem('sms-sidebar') === '1') document.documentElement.dataset.sidebar = 'collapsed';
                        else delete document.documentElement.dataset.sidebar;
                    } catch (e) {}
                };
                window.smsApplyShellState();
                if (!window.smsShellStateBound) {
                    window.smsShellStateBound = true;
                    document.addEventListener('livewire:navigated', window.smsApplyShellState);
                }
            } catch (e) {}
        })();
    </script>
    {{-- Library defaults first, then the Vasavi tokens so they win the cascade. --}}
    @tallStackUiStyle
    @vite(['resources/css/sms.css', 'resources/js/sms-charts.js'])
</head>
<body class="min-h-screen bg-canvas text-ink antialiased">
    {{ $slot }}

    <x-toast />
    <x-dialog />
    @livewireScripts
    @tallStackUiScript
    {{-- TallStackUI renders some icon-only buttons without an accessible name; name them here (and again after every
         navigation or Livewire re-render) so screen readers announce what they do. --}}
    <script>
        (function () {
            var names = {
                'button[role="switch"]': 'Dark mode',
                'button[dusk="tallstackui_form_password_reveal"]': 'Show or hide password',
                'button[dusk="tallstackui_form_password_generate"]': 'Generate a password',
            };
            var queued = false;
            function label() {
                queued = false;
                Object.keys(names).forEach(function (sel) {
                    document.querySelectorAll(sel + ':not([aria-label])').forEach(function (el) { el.setAttribute('aria-label', names[sel]); });
                });
            }
            function schedule() { if (!queued) { queued = true; requestAnimationFrame(label); } }
            document.addEventListener('DOMContentLoaded', function () {
                label();
                new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true });
            });
            document.addEventListener('livewire:navigated', schedule);
        })();
    </script>
    {{-- Installable app support. The worker only caches public static files and an offline notice, never signed-in data (public/sw.js). --}}
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register(@json(asset('sw.js'))).catch(function () {});
            });
        }
    </script>
</body>
</html>
