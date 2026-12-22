@php $canFin = auth()->user()->can('view financial data'); @endphp
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold text-xl text-gray-900 leading-tight">
                    Visite de groupe — {{ $client->name }}
                </h2>
                <p class="text-sm text-gray-500 mt-0.5">
                    {{ $visits->count() }} employé{{ $visits->count() > 1 ? 's' : '' }}
                    · du {{ $visits->first()->visit_date->format('d/m/Y') }}
                    au {{ $visits->last()->visit_date->format('d/m/Y') }}
                    @if ($contract && $contract->insurer)
                        · Assurance {{ $contract->insurer->name }} ({{ rtrim(rtrim(number_format($contract->coverage_rate, 2, ',', ' '), '0'), ',') }} %)
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('visits.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Retour aux prestations</a>
                @can('create invoice')
                    @if ($billableCount > 0)
                        <form method="POST" action="{{ route('visits.batch.invoice', $batch) }}">
                            @csrf
                            <button type="submit"
                                class="bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium px-4 py-2 rounded-lg transition">
                                Facturer toutes les prestations réalisées ({{ $billableCount }})
                            </button>
                        </form>
                    @endif
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-6xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-flash />

            @if ($canFin)
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="bg-white shadow-card rounded-2xl px-5 py-4">
                        <div class="text-xs font-medium uppercase text-gray-500">Montant du lot</div>
                        <div class="mt-1 text-2xl font-bold text-gray-900">{{ number_format($total, 0, ',', ' ') }} FCFA</div>
                    </div>
                    <div class="bg-white shadow-card rounded-2xl px-5 py-4">
                        <div class="text-xs font-medium uppercase text-gray-500">Prestations à facturer</div>
                        <div class="mt-1 text-2xl font-bold text-amber-700">{{ $billableCount }}</div>
                    </div>
                </div>
            @endif

            @if ($billableCount === 0)
                <div class="bg-green-50 border border-green-200 rounded-2xl px-5 py-3 text-sm text-green-800">
                    Toutes les prestations réalisées de ce lot sont facturées.
                </div>
            @endif

            <div class="bg-white shadow-card rounded-2xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Employé / Assuré</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Statut</th>
                                @if ($canFin)
                                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Montant</th>
                                @endif
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Facturation</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Facture</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            @foreach ($visits as $visit)
                                @php
                                    $visitInvoice = $visit->visitInvoice;
                                    $billedInvoice = $visitInvoice ?? $visit->statementItems->first()?->invoice;
                                    $periodicInvoice = $visitInvoice?->periodicInclusion?->periodicInvoice;
                                    $isBilled = $visit->isBilled();
                                    $isRealised = $visit->status === 'realisee';
                                    $isFreeName = $visit->agents->isEmpty() && ! $visit->agent && $visit->beneficiary_name;
                                    $statusColors = [
                                        'planifiee' => 'bg-blue-100 text-blue-800',
                                        'realisee' => 'bg-green-100 text-green-800',
                                        'annulee' => 'bg-red-100 text-red-800',
                                        'absent' => 'bg-yellow-100 text-yellow-800',
                                    ];
                                    $statusLabels = [
                                        'planifiee' => 'Planifiée',
                                        'realisee' => 'Réalisée',
                                        'annulee' => 'Annulée',
                                        'absent' => 'Absent',
                                    ];
                                @endphp
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 font-medium">
                                        {{ $visit->visit_date->format('d/m/Y') }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-normal text-sm text-gray-700">
                                        {{ $visit->assured_name }}
                                        @if ($isFreeName)
                                            <span class="ml-1 inline-flex items-center rounded-full bg-gray-100 text-gray-600 text-xs font-medium px-2 py-0.5">non référencé</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $statusColors[$visit->status] ?? 'bg-gray-100 text-gray-800' }}">
                                            {{ $statusLabels[$visit->status] ?? \App\Support\Ui::label($visit->status) }}
                                        </span>
                                    </td>
                                    @if ($canFin)
                                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium text-gray-900">
                                            {{ number_format($visit->total, 0, ',', ' ') }} FCFA
                                        </td>
                                    @endif
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if (! $isRealised)
                                            <span class="text-sm text-gray-400">—</span>
                                        @elseif ($isBilled)
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Facturée</span>
                                            @if ($periodicInvoice && $periodicInvoice->status !== 'annulee')
                                                <div class="mt-1 text-xs text-gray-500">
                                                    Incluse dans la facture périodique
                                                    <a href="{{ route('invoices.show', $periodicInvoice) }}" class="text-primary-700 hover:underline">{{ $periodicInvoice->number }}</a>
                                                </div>
                                            @endif
                                        @else
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800">À facturer</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm">
                                        @if ($billedInvoice)
                                            <a href="{{ route('invoices.show', $billedInvoice) }}" class="text-primary-700 hover:text-primary-900 font-medium">{{ $billedInvoice->number }}</a>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm">
                                        <a href="{{ route('visits.show', $visit) }}" class="text-primary-700 hover:text-primary-900">Voir</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            @if (count($periodicInvoiceIds) > 0 && $periodicRecipientId)
                <div class="bg-indigo-50 border border-indigo-200 rounded-2xl px-5 py-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div class="text-sm font-semibold text-indigo-900">Facturation périodique</div>
                        <p class="text-xs text-indigo-800 mt-0.5">
                            {{ count($periodicInvoiceIds) }} facture{{ count($periodicInvoiceIds) > 1 ? 's' : '' }} de visite de ce lot
                            {{ count($periodicInvoiceIds) > 1 ? 'peuvent' : 'peut' }} être regroupée{{ count($periodicInvoiceIds) > 1 ? 's' : '' }}
                            dans une facture périodique pour {{ $periodicRecipientName }}.
                        </p>
                    </div>
                    <a href="{{ route('invoices.statement.create', [
                        'recipient_id' => $periodicRecipientId,
                        'start_date' => $periodicStart,
                        'end_date' => $periodicEnd,
                        'visit_invoice_ids' => $periodicInvoiceIds,
                    ]) }}"
                        class="bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium px-4 py-2 rounded-lg transition">
                        Créer la facture périodique du lot
                    </a>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
