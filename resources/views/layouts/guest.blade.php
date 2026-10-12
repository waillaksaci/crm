<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        {{-- Runs before paint so the page never renders in the wrong theme. --}}
        <script>
            (function () {
                try {
                    var stored = localStorage.getItem('theme');
                    var dark = stored
                        ? stored === 'dark'
                        : window.matchMedia('(prefers-color-scheme: dark)').matches;
                    document.documentElement.classList.toggle('dark', dark);
                } catch (e) {
                    // Private mode or blocked storage: fall back to light.
                }
            })();
        </script>


        <title>{{ config('app.name', 'Laravel') }}</title>

        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=schibsted-grotesk:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans bg-canvas dark:bg-canvas-dark text-ink dark:text-ink-dark antialiased">
        <div class="min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0 bg-canvas dark:bg-canvas-dark">
            <div>
                <a href="/" class="inline-flex items-center gap-2 text-base font-semibold text-ink dark:text-ink-dark">
                    <x-brand-mark />
                    {{ __('CRM') }}
                </a>
            </div>

            <div class="w-full sm:max-w-md mt-6 px-6 py-4 bg-surface dark:bg-surface-dark border border-line dark:border-line-dark shadow-soft dark:shadow-none overflow-hidden sm:rounded-md">
                {{ $slot }}
            </div>

            @isset($footer)
                <div class="w-full sm:max-w-md mt-4 text-center">
                    {{ $footer }}
                </div>
            @endisset
        </div>
    </body>
</html>
