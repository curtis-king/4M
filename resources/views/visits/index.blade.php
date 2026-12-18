<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-900 leading-tight">Visites</h2>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('visits.calendar') }}" class="border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 py-2 rounded-lg transition">
                    Calendrier
                </a>
                @can('create visit')
                <a href="{{ route('visits.create') }}" class="bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium px-4 py-2 rounded-lg transition">
                    + Nouvelle visite
                </a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

            <x-flash class="mb-4" />

            <div class="bg-white shadow-card rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-gray-200 space-y-4">
                    @php
                        $today = now()->toDateString();
                        $chips = [
                            'Toutes' => [],
                            "Aujourd'hui" => ['date_from' => $today, 'date_to' => $today],
                            'À facturer' => ['billing' => 'a_facturer'],
                            'Planifiées' => ['status' => 'planifiee'],
                        ];
                        $current = array_filter(request()->only(['date_from', 'date_to', 'billing', 'status', 'search']));
                    @endphp
                    <nav aria-label="Filtres rapides" class="flex flex-wrap gap-2">
                        @foreach ($chips as $label => $params)
                            @php $active = $current == $params; @endphp
                            <a href="{{ route('visits.index', $params) }}"
                                @if ($active) aria-current="true" @endif
                                class="rounded-full px-3 py-1 text-sm font-medium transition {{ $active ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}">
                                {{ $label }}
                            </a>
                        @endforeach
                    </nav>
                    <form method="GET" class="flex flex-wrap gap-3">
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Rechercher un patient, une société, un objet…"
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
                        <input type="date" name="date_from" placeholder="Du jj/mm/aaaa" value="{{ request('date_from') }}" onchange="this.form.submit()" class="rounded-lg border-gray-300 shadow-sm text-sm">
                        <input type="date" name="date_to" placeholder="Au jj/mm/aaaa" value="{{ request('date_to') }}" onchange="this.form.submit()" class="rounded-lg border-gray-300 shadow-sm text-sm">
                        <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium px-4 py-2 rounded-lg">Filtrer</button>
                    </form>
                </div>

                <div class="overflow-x-auto lg:overflow-visible">
                    <table class="min-w-full divide-y divide-gray-200">
                        @php $canFin = auth()->user()->can('view financial data'); @endphp
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Client</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Patient(s)</th>
                                @if ($canFin)
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Montant</th>
                                @endif
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">État</th>
                                <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            @forelse ($visits as $visit)
                                @php
                                    $billedInvoice = $visit->visitInvoice ?? $visit->statementItems->first()?->invoice;
                                    $isBilled = $visit->isBilled();
                                    $isRealised = $visit->status === 'realisee';
                                    $canBillDirect = $isRealised && !$isBilled;
                                    $statusColors = [
                                        'planifiee' => 'bg-blue-100 text-blue-800',
                                        'realisee' => 'bg-green-100 text-green-800',
                                        'annulee' => 'bg-red-100 text-red-800',
                                        'absent' => 'bg-yellow-100 text-yellow-800',
                                    ];
                                @endphp
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900 font-medium">{{ $visit->visit_date->format('d/m/Y') }}</td>
                                    @php
                                        $patients = collect(explode(',', (string) $visit->assured_name))->map(fn ($n) => trim($n))->filter()->values();
                                    @endphp
                                    <td class="px-4 py-3 text-sm text-gray-600"><div class="max-w-[12rem] truncate" title="{{ $visit->client->name }}">{{ $visit->client->name }}</div></td>
                                    <td class="px-4 py-3 text-sm text-gray-600">
                                        <div class="max-w-[12rem] truncate" title="{{ $patients->implode(', ') }}">
                                            {{ $patients->first() ?? '—' }}@if ($patients->count() > 1)<span class="ml-1 text-xs font-medium text-gray-400">+{{ $patients->count() - 1 }}</span>@endif
                                        </div>
                                    </td>
                                    @if ($canFin)
                                        <td class="px-4 py-3 whitespace-nowrap text-right text-sm font-medium text-gray-900">
                                            {{ number_format($visit->total, 0, ',', ' ') }} FCFA
                                        </td>
                                    @endif
                                    <td class="px-4 py-3 whitespace-nowrap text-sm">
                                        @if (!$isRealised)
                                            <x-ui.status :value="$visit->status" />
                                        @elseif ($isBilled)
                                            <x-ui.status value="facturee" />
                                        @else
                                            <x-ui.status value="a_facturer" />
                                        @endif
                                        @if ($billedInvoice)
                                            <a href="{{ route('invoices.show', $billedInvoice) }}" class="mt-0.5 block text-xs font-medium text-primary-700 hover:text-primary-900">{{ $billedInvoice->number }}</a>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-right text-sm">
                                        @php
                                            $canEditRow = !$isBilled && auth()->user()->can('edit visit');
                                            $canDeleteRow = !$isBilled && auth()->user()->can('delete visit');
                                            $canPeriodicRow = auth()->user()->can('create invoice') && !$canBillDirect && $isRealised && $visit->visitInvoice && !$visit->isIncludedInActivePeriodic();
                                        @endphp
                                        <div class="flex items-center justify-end gap-2">
                                            @can('create invoice')
                                                @if ($canBillDirect)
                                                    <form method="POST" action="{{ route('visits.invoice', $visit) }}" class="inline" onsubmit="this.querySelector('button').disabled = true">
                                                        @csrf
                                                        <button type="submit" class="rounded-lg bg-primary-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-primary-700 disabled:opacity-50">Facturer</button>
                                                    </form>
                                                @endif
                                            @endcan
                                            <a href="{{ route('visits.show', $visit) }}" class="rounded-lg px-2 py-1.5 text-primary-700 hover:bg-blue-50 hover:text-primary-900">Voir</a>
                                            @if ($canEditRow || $canDeleteRow || $canPeriodicRow)
                                            <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                                                <button type="button" @click="open = !open" class="rounded-lg px-2 py-1.5 text-gray-500 hover:bg-gray-100 hover:text-gray-800" aria-label="Plus d'actions">
                                                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path d="M10 6a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm0 5.5a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm0 5.5a1.5 1.5 0 110-3 1.5 1.5 0 010 3z"/></svg>
                                                </button>
                                                <div x-show="open" x-cloak x-transition.opacity class="absolute right-0 z-20 mt-1 w-56 rounded-lg border border-gray-100 bg-white py-1 text-left shadow-lg">
                                                    @if ($canEditRow)
                                                        <a href="{{ route('visits.edit', $visit) }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Modifier</a>
                                                    @endif
                                                    @if ($canPeriodicRow)
                                                        <a href="{{ route('invoices.statement.create', array_filter([
                                                            'recipient_id' => $visit->insuranceContract?->insurer_id ?? $visit->client_id,
                                                            'month' => $visit->visit_date->format('Y-m'),
                                                            'visit_id' => $visit->id,
                                                        ])) }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Inclure dans une facture périodique</a>
                                                    @endif
                                                    @if ($canDeleteRow)
                                                        <form method="POST" action="{{ route('visits.destroy', $visit) }}"
                                                            data-confirm="{{ 'Supprimer la visite du '.$visit->visit_date->format('d/m/Y').' ?' }}" data-confirm-action="Supprimer" data-confirm-tone="danger">
                                                            @csrf @method('DELETE')
                                                            <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-red-600 hover:bg-red-50">Supprimer</button>
                                                        </form>
                                                    @endif
                                                </div>
                                            </div>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $canFin ? 6 : 5 }}" class="px-6 py-12 text-center text-gray-500">Aucune visite trouvée.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="px-4 py-3">{{ $visits->withQueryString()->links() }}</div>
            </div>
        </div>
    </div>
</x-app-layout>
