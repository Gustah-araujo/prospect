@php
    // Theme: explicit preferences are applied server-side (no flash of the
    // wrong theme); `system` is resolved by the inline script below.
    $themePreference = auth()->user()?->theme ?? \App\Enums\Theme::System->value;
    $themeClass = $themePreference === \App\Enums\Theme::Dark->value ? 'dark' : '';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ $themeClass }}" data-theme-preference="{{ $themePreference }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light dark">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <script>
            // Resolve the `system` preference before first paint (no FOUC).
            (function () {
                var root = document.documentElement;
                var preference = root.getAttribute('data-theme-preference') || 'system';

                if (preference === 'system') {
                    root.classList.toggle('dark', window.matchMedia('(prefers-color-scheme: dark)').matches);
                }

                root.style.colorScheme = root.classList.contains('dark') ? 'dark' : 'light';
            })();
        </script>

        <title inertia>{{ config('app.name', 'Prospect') }}</title>

        @routes
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
