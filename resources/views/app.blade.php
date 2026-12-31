<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link rel="icon" type="image/png" sizes="64x64" href="/favicon-64x64.png">
    <link rel="icon" type="image/png" sizes="128x128" href="/favicon-128x128.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/favicon-180x180.png">

    <title inertia>Laradar</title>
    <script>
        // The theme, before the first paint. resources/js/composables/theme.js takes over from here, and must agree.
        (() => {
            let choice = null;

            try {
                choice = window.localStorage.getItem('laradar-theme');
            } catch {
                // The browser refuses storage.
            }

            const isDark = choice === 'dark' || (choice !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.dataset.theme = isDark ? 'dark' : 'light';
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @inertiaHead
</head>
<body class="bg-page font-sans text-ink antialiased">
    @inertia
</body>
</html>
