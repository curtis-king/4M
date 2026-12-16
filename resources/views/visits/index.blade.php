<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-900 leading-tight">Prestations de services</h2>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('visits.calendar') }}" class="bg-gray-600 hover:bg-gray-700 text-white text-sm font-medium px-4 py-2 rounded-lg transition">
                    Calendrier
                </a>
                @can('create visit')
                <a href="{{ route('visits.grouped.create') }}" class="bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-medium px-4 py-2 rounded-lg transition">
                    + Prestation groupée
                </a>
                <a href="{{ route('visits.create') }}" class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium px-4 py-2 rounded-lg transition">
                    + Nouvelle prestation
                </a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <x-billing-tabs />

            <x-flash class="mb-4" />

            <div class="bg-white shadow-card rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-gray-200">
                    <form method="GET" class="flex flex-wrap gap-3">
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Rechercher entreprise, agent, objet..."
                            class="flex-1 min-w-[220px] rounded-lg border-gray-300 shadow-sm text-sm">
                        <select name="status" onchange="this.form.submit()" class="rounded-lg border-gray-300 shadow-sm text-sm">
                            <option value="">Tous les statuts</option>
                            <option value="planifiee" {{ request('status') === 'planifiee' ? 'selected' : '' }}>Planifiée</option>
                            <option value="realisee" {{ request('status') === 'realisee' ? 'selected' : '' }}>Réalisée</option>
                            <option value="annulee" {{ request('status') === 'annulee' ? 'selected' : '' }}>Annulée</option>
                            <option value="absent" {{ request('status') === 'absent' ? 'selected' : '' }}>Absent</option>
                        </select>
                        <select name="billing" onchange="this.form.submit()" class="rounded-lg border-gray-300 shadow-sm text-sm">
                            <option value="">Toutes les facturations</option>
                            <option value="a_facturer" {{ request('billing') === 'a_facturer' ? 'selected' : '' }}>À facturer</option>
                            <option value="facturee" {{ request('billing') === 'facturee' ? 'selected' : '' }}>Facturées</option>
                        </select>
                        <input type="date" name="date_from" value="{{ request('date_from') }}" onchange="this.form.submit()" class="rounded-lg border-gray-300 shadow-sm text-sm">
                        <input type="date" name="date_to" value="{{ request('date_to') }}" onchange="this.form.submit()" class="rounded-lg border-gray-300 shadow-sm text-sm">
                        <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium px-4 py-2 rounded-lg">Filtrer</button>
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        @php $canFin = auth()->user()->can('view financial data'); @endphp
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Entreprise</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Agent / Assuré</th>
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
                            @forelse ($visits as $visit)
                                @php
                                    $billedInvoice = $visit->statementItems->first()?->invoice;
                                    $isBilled = $visit->isBilled();
                                    $isRealised = $visit->status === 'realisee';
                                    $canBillDirect = $isRealised && !$isBilled && !$visit->insurance_contract_id;
                                    $canBillMonthly = $isRealised && !$isBilled && $visit->insurance_contract_id;
                                    $statusColors = [
                                        'planifiee' => 'bg-blue-100 text-blue-800',
                                        'realisee' => 'bg-green-100 text-green-800',
                                        'annulee' => 'bg-red-100 text-red-800',
                                        'absent' => 'bg-yellow-100 text-yellow-800',
                                    ];
                                @endphp
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 font-medium">{{ $visit->visit_date->format('d/m/Y') }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">{{ $visit->client->name }}</td>
                                    <td class="px-6 py-4 whitespace-normal text-sm text-gray-600">{{ $visit->assured_name }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $statusColors[$visit->status] ?? 'bg-gray-100 text-gray-800' }}">
                                            {{ ucfirst($visit->status) }}
                                        </span>
                                    </td>
                                    @if ($canFin)
                                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium text-gray-900">
                                            {{ number_format($visit->total, 0, ',', ' ') }} FCFA
                                        </td>
                                    @endif
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if (!$isRealised)
                                            <span class="text-sm text-gray-400">—</span>
                                        @elseif ($isBilled)
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Facturée</span>
                                        @else
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800">À facturer</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm">
                                        @if ($billedInvoice)
                                            <a href="{{ route('invoices.show', $billedInvoice) }}" class="text-blue-600 hover:text-blue-900 font-medium">{{ $billedInvoice->number }}</a>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm">
                                        <div class="flex items-center justify-end gap-3">
                                            <a href="{{ route('visits.show', $visit) }}" class="text-blue-600 hover:text-blue-900">Voir</a>

                                            @if (!$isBilled)
                                                @can('edit visit')
                                                <a href="{{ route('visits.edit', $visit) }}" class="text-indigo-600 hover:text-indigo-900">Modifier</a>
                                                @endcan
                                            @endif

                                            @can('create invoice')
                                                @if ($canBillDirect)
                                                    <form method="POST" action="{{ route('visits.invoice', $visit) }}" class="inline">
                                                        @csrf
                                                        <button type="submit" class="font-semibold text-emerald-700 hover:text-emerald-900">Facturer</button>
                                                    </form>
                                                @elseif ($canBillMonthly)
                                                    <a href="{{ route('invoices.statement.create', [
                                                        'insurer_id' => $visit->insuranceContract?->insurer_id,
                                                        'company_id' => $visit->client_id,
                                                        'month' => $visit->visit_date->format('Y-m'),
                                                        'visit_id' => $visit->id,
                                                    ]) }}" class="text-indigo-600 hover:text-indigo-900">Facturer en mensuel</a>
                                                @endif
                                            @endcan

                                            @if (!$isBilled)
                                                @can('delete visit')
                                                <form method="POST" action="{{ route('visits.destroy', $visit) }}" class="inline"
                                                    onsubmit="return confirm(@js('Supprimer la prestation du '.$visit->visit_date->format('d/m/Y').' ?'))">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="text-red-600 hover:text-red-900">Supprimer</button>
                                                </form>
                                                @endcan
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $canFin ? 8 : 7 }}" class="px-6 py-12 text-center text-gray-500">Aucune prestation trouvée.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="px-6 py-4">{{ $visits->withQueryString()->links() }}</div>
            </div>
        </div>
    </div>
</x-app-layout>
