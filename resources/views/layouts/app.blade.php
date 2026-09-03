<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased text-ink">
        <div class="min-h-screen bg-canvas">
            @include('layouts.navigation')

            <div class="md:ps-60">
                <div class="mx-auto max-w-[1400px] px-8">

                    <!-- Page Heading -->
                    @isset($header)
                        <header class="pt-8 pb-5">
                            {{ $header }}
                        </header>
                    @endisset

                    <!-- Page Content -->
                    <main>
                        @if (session('success'))
                            <div class="mb-6 bg-badge-green/10 border border-badge-green/20 text-badge-green text-sm rounded-md px-4 py-3">
                                {{ session('success') }}
                            </div>
                        @endif

                        @if (session('error'))
                            <div class="mb-6 bg-badge-red/10 border border-badge-red/20 text-badge-red text-sm rounded-md px-4 py-3">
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
