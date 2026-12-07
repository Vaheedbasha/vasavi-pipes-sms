@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      x-data="tallstackui_darkTheme({ default: 'light' })"
      x-bind:class="{ 'dark': darkTheme }">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ? $title.' · ' : '' }}Vasavi Pipes SMS</title>
    {{-- Apply the saved theme before first paint so there is no light/dark flash. --}}
    <script>
        (function () {
            try {
                var t = localStorage.getItem('dark-theme');
                // Default is light until the dark palette is approved (docs/05 §3).
                var dark = t === 'dark' || t === 'true' || (t === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', dark);
                if (localStorage.getItem('sms-sidebar') === '1') document.documentElement.dataset.sidebar = 'collapsed';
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
</body>
</html>
