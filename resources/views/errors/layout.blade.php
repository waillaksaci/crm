@php
    // An error page is shown when something else has already failed, so
    // nothing here may fail a second time. A missing front-end build must
    // not take the page down with it (the page then renders unstyled), and
    // neither may a session or database that cannot say who is signed in.
    try {
        $styles = app(\Illuminate\Foundation\Vite::class)(['resources/css/app.css']);
    } catch (\Throwable) {
        $styles = '';
    }

    try {
        $signedIn = auth()->check();
    } catch (\Throwable) {
        $signedIn = false;
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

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

        <title>@yield('code') · {{ config('app.name', 'Laravel') }}</title>

        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=schibsted-grotesk:400,500,600,700&display=swap" rel="stylesheet" />

        {!! $styles !!}
    </head>
    <body class="font-sans antialiased bg-canvas dark:bg-canvas-dark text-ink dark:text-ink-dark">
        <main class="min-h-screen flex flex-col items-center justify-center gap-6 px-6 text-center">
            <p class="inline-flex items-center gap-2 text-base font-semibold text-ink dark:text-ink-dark">
                <x-brand-mark />
                {{ __('CRM') }}
            </p>

            <h1 class="max-w-md text-base text-ink dark:text-ink-dark">@yield('message')</h1>

            @if ($signedIn)
                <a href="{{ route('dashboard') }}" class="text-sm font-medium text-primary-strong dark:text-primary-dark-strong underline hover:no-underline">
                    {{ __('Go to the dashboard') }}
                </a>
            @else
                <a href="{{ route('login') }}" class="text-sm font-medium text-primary-strong dark:text-primary-dark-strong underline hover:no-underline">
                    {{ __('Log in') }}
                </a>
            @endif
        </main>
    </body>
</html>
