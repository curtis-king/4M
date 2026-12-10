@php
    $onVisits = request()->routeIs('visits.*');
    $onInvoices = request()->routeIs('invoices.*');
@endphp

<div class="mb-6 border-b border-gray-200">
    <nav class="-mb-px flex gap-6" aria-label="Facturation">
        @can('view visits')
            <a href="{{ route('visits.index') }}"
                class="whitespace-nowrap border-b-2 px-1 py-3 text-sm font-medium transition-colors {{ $onVisits ? 'border-primary-500 text-primary-600' : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700' }}">
                Prestations
            </a>
        @endcan

        @can('view invoices')
            <a href="{{ route('invoices.index') }}"
                class="whitespace-nowrap border-b-2 px-1 py-3 text-sm font-medium transition-colors {{ $onInvoices ? 'border-primary-500 text-primary-600' : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700' }}">
                Factures
            </a>
        @endcan
    </nav>
</div>
