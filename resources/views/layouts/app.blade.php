<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', '4M') }}</title>

    <link rel="icon" type="image/png" href="{{ asset('img/logo.png') }}" />
    <link rel="apple-touch-icon" href="{{ asset('img/logo.png') }}" />

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet" />

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('components.service-picker-scripts')
</head>

<body class="font-sans antialiased">
    <div class="flex h-screen overflow-hidden bg-gray-50" x-data="{ sidebarOpen: false, sidebarHover: false }">
        @include('layouts.navigation')

        <div class="flex min-w-0 flex-1 flex-col overflow-hidden">
            @include('layouts.topbar')

            <!-- Page Content -->
            <main class="flex-1 overflow-y-auto">
                {{ $slot }}
            </main>

            <footer class="shrink-0 border-t border-gray-200 bg-white px-4 py-2">
                <div class="flex justify-center">
                    <x-site-signature />
                </div>
            </footer>
        </div>
    </div>
</body>

</html>
