@php $identity = \App\Models\CompanySetting::current(); @endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="form-draft-prefix" content="{{ config('form-drafts.local_key_prefix', '4m.form-draft') }}">
    <meta name="form-draft-url" content="{{ url('form-drafts') }}">

    <title>{{ $identity->app_name ?: config('app.name', '4M') }}</title>

    <link rel="icon" href="{{ $identity->logoUrl() }}" />
    <link rel="apple-touch-icon" href="{{ $identity->logoUrl() }}" />


    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('components.service-picker-scripts')
</head>

<body class="font-sans antialiased print:bg-white">
    <div class="flex h-screen overflow-hidden bg-ink-25 print:block print:h-auto print:overflow-visible print:bg-white"
        x-data="{
            sidebarOpen: false,
            collapsed: localStorage.getItem('4m.sidebar.collapsed') === '1',
            toggleCollapsed() {
                this.collapsed = !this.collapsed;
                localStorage.setItem('4m.sidebar.collapsed', this.collapsed ? '1' : '0');
            },
        }">
        @include('layouts.navigation')

        <div class="flex min-w-0 flex-1 flex-col overflow-hidden print:block print:overflow-visible">
            @include('layouts.topbar')

            <!-- Contenu de la page -->
            <main class="flex-1 overflow-y-auto print:overflow-visible" id="contenu">
                @isset($header)
                    <div class="px-4 pt-6 sm:px-6 lg:px-8">
                        <div class="mx-auto max-w-7xl page-header">
                            {{ $header }}
                        </div>
                    </div>
                @endisset

                {{ $slot }}
            </main>

            <footer class="print:hidden shrink-0 border-t border-ink-100 bg-white px-4 py-2">
                <div class="flex justify-center">
                    <x-site-signature />
                </div>
            </footer>
        </div>
    </div>

    <x-ui.confirm-host />

    @if (session()->has('draft_cleared'))
        <script>
            (function () {
                try {
                    const prefix = @json(config('form-drafts.local_key_prefix', '4m.form-draft'));
                    const userId = @json((string) auth()->id());
                    const formKey = @json(session('draft_cleared'));
                    localStorage.removeItem(prefix + '.' + userId + '.' + formKey);
                } catch (e) {
                    // Stockage local indisponible : rien à nettoyer.
                }
            })();
        </script>
    @endif
</body>

</html>
