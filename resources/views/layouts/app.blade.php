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
    <body class="font-sans antialiased bg-canvas dark:bg-canvas-dark text-ink dark:text-ink-dark">
        <div class="min-h-screen bg-canvas dark:bg-canvas-dark">
            @include('layouts.navigation')

            <div class="md:ps-60">
                <div class="mx-auto max-w-[1400px] px-8">

                    <!-- Title and account controls, one row -->
                    <div class="mb-5">
                        @include('layouts.header')
                    </div>

                    <!-- Page Content -->
                    <main>
                        @if (session('success'))
                            <div class="mb-6 bg-badge-success-tint dark:bg-badge-dark-success-tint border border-badge-success-text/20 dark:border-badge-dark-success-text/30 text-badge-success-text dark:text-badge-dark-success-text text-sm rounded-md px-4 py-3">
                                {{ session('success') }}
                            </div>
                        @endif

                        @if (session('error'))
                            <div class="mb-6 bg-error/10 dark:bg-error-dark/15 border border-error/20 dark:border-error-dark/30 text-error dark:text-error-dark text-sm rounded-md px-4 py-3">
                                {{ session('error') }}
                            </div>
                        @endif

                        {{ $slot }}
                    </main>

                </div>
            </div>
        </div>
    </body>
</html>
