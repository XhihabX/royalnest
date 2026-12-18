<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <!-- PWA & Mobile Web App Meta -->
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="Royal Nest">
        <meta name="theme-color" content="#f4efe6">
        <link rel="manifest" href="/manifest.json">
        <link rel="apple-touch-icon" href="/icons/icon-192.png">
        <script>
            (function () {
                try {
                    var allowed = ['warm-paper', 'soft-neutral', 'soft-charcoal'];
                    var saved = localStorage.getItem('royalnest_theme');
                    var theme = allowed.indexOf(saved) !== -1 ? saved : 'warm-paper';
                    document.documentElement.setAttribute('data-theme', theme);
                    if (theme === 'soft-charcoal') {
                        document.documentElement.classList.add('dark');
                    }
                    var colors = { 'warm-paper': '#f4efe6', 'soft-neutral': '#f3f4f6', 'soft-charcoal': '#141517' };
                    var meta = document.querySelector('meta[name="theme-color"]');
                    if (meta && colors[theme]) meta.setAttribute('content', colors[theme]);
                } catch (e) {}
            })();
        </script>

        <title inertia>{{ config('app.name', 'Royal Nest Restaurant ERP') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/js/app.js'])
        @inertiaHead
        <script>
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', () => {
                    navigator.serviceWorker.register('/sw.js')
                        .then((reg) => console.log('Royal Nest SW registered:', reg.scope))
                        .catch((err) => console.warn('Royal Nest SW registration failed:', err));
                });
            }
        </script>
    </head>
    <body class="font-sans antialiased bg-gray-50 text-gray-900 dark:bg-gray-950 dark:text-gray-100">
        @inertia
    </body>
</html>

