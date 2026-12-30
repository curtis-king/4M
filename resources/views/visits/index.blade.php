<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-900 leading-tight">Visites</h2>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('visits.calendar') }}" class="btn btn-secondary">
                    Calendrier
                </a>
                @can('create visit')
                <a href="{{ route('visits.create') }}" class="btn btn-primary">
                    + Nouvelle visite
                </a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

            <x-flash class="mb-4" />

            <x-bulk.scope :bulk="$bulk" :page-ids="$visits->pluck('id')->all()" class="bg-white shadow-card rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-ink-100">
                    <form method="GET" class="flex flex-wrap gap-3">
                        @if (request()->filled('client_id'))
                            <input type="hidden" name="client_id" value="{{ request('client_id') }}">
                        @endif
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Rechercher un patient, une société, un objet…"
                            class="flex-1 min-w-[220px] rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                        <select name="status" class="rounded-lg border-gray-300 shadow-sm text-sm">
                            <option value="">Tous les statuts</option>
                            <option value="planifiee" {{ request('status') === 'planifiee' ? 'selected' : '' }}>Planifiée</option>
                            <option value="realisee" {{ request('status') === 'realisee' ? 'selected' : '' }}>Réalisée</option>
                            <option value="annulee" {{ request('status') === 'annulee' ? 'selected' : '' }}>Annulée</option>
                            <option value="absent" {{ request('status') === 'absent' ? 'selected' : '' }}>Absent</option>
                        </select>
                        <select name="billing" class="rounded-lg border-gray-300 shadow-sm text-sm">
                            <option value="">Toutes les facturations</option>
                            <option value="a_facturer" {{ request('billing') === 'a_facturer' ? 'selected' : '' }}>À facturer</option>
                            <option value="facturee" {{ request('billing') === 'facturee' ? 'selected' : '' }}>Facturées</option>
                        </select>
                        <input type="date" name="date_from" placeholder="Du jj/mm/aaaa" value="{{ request('date_from') }}" class="rounded-lg border-gray-300 shadow-sm text-sm" title="Date début">
                        <input type="date" name="date_to" placeholder="Au jj/mm/aaaa" value="{{ request('date_to') }}" class="rounded-lg border-gray-300 shadow-sm text-sm" title="Date fin">
                        <button type="submit" class="btn btn-primary">Filtrer</button>
                        @if (request()->hasAny(['search', 'status', 'billing', 'date_from', 'date_to']))
                            <a href="{{ route('visits.index', request()->filled('client_id') ? ['client_id' => request('client_id')] : []) }}"
                                class="btn btn-ghost">Réinitialiser</a>
                        @endif
                    </form>
                </div>

                <div class="overflow-x-auto lg:overflow-visible">
                    <table class="min-w-full divide-y divide-ink-100">
                        @php $canFin = auth()->user()->can('view financial data'); @endphp
                        <thead class="bg-ink-25">
                            <tr>
                                @if ($bulk['actions'])
                                    <th class="w-10 py-3 pl-4 pr-0 text-left"><x-bulk.check-all /></th>
                                @endif
                                <th class="px-4 py-3 text-left text-xs font-medium text-ink-600 uppercase">Date</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-ink-600 uppercase">Client</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-ink-600 uppercase">Patient(s)</th>
                                @if ($canFin)
                                    <th class="px-4 py-3 text-right text-xs font-medium text-ink-600 uppercase">Montant</th>
                                @endif
                                <th class="px-4 py-3 text-left text-xs font-medium text-ink-600 uppercase">État</th>
                                <th class="px-4 py-3 text-right text-xs font-medium text-ink-600 uppercase">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-ink-100">
                            @forelse ($visits as $visit)
                                @php
                                    $billedInvoice = $visit->visitInvoice ?? $visit->statementItems->first()?->invoice;
                                    $isBilled = $visit->isBilled();
                                    $isRealised = $visit->status === 'realisee';
                                    $canBillDirect = $isRealised && !$isBilled;
                                @endphp
                                <tr class="hover:bg-ink-25" @if ($bulk['actions']) :class="isSelected({{ $visit->id }}) && 'bg-primary-50'" @endif>
                                    @if ($bulk['actions'])
                                        <td class="py-3 pl-4 pr-0"><x-bulk.check :id="$visit->id" :label="'la visite du '.$visit->visit_date->format('d/m/Y')" /></td>
                                    @endif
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
                                            <a href="{{ route('invoices.show', $billedInvoice) }}" class="link mt-0.5 block text-xs">{{ $billedInvoice->number }}</a>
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
                                                        <button type="submit" class="btn btn-primary btn-sm">Facturer</button>
                                                    </form>
                                                @endif
                                            @endcan
                                            <a href="{{ route('visits.show', $visit) }}" class="link text-sm">Voir</a>
                                            @if ($canEditRow || $canDeleteRow || $canPeriodicRow)
                                            <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                                                <button type="button" @click="open = !open" class="rounded-lg px-2 py-1.5 text-ink-400 hover:bg-ink-200 hover:text-ink-900" aria-label="Plus d'actions">
                                                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path d="M10 6a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm0 5.5a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm0 5.5a1.5 1.5 0 110-3 1.5 1.5 0 010 3z"/></svg>
                                                </button>
                                                <div x-show="open" x-cloak x-transition.opacity class="absolute right-0 z-20 mt-1 w-56 rounded-lg border border-ink-100 bg-white py-1 text-left shadow-card">
                                                    @if ($canEditRow)
                                                        <a href="{{ route('visits.edit', $visit) }}" class="block px-4 py-2 text-sm text-ink-600 hover:bg-ink-25">Modifier</a>
                                                    @endif
                                                    @if ($canPeriodicRow)
                                                        <a href="{{ route('invoices.statement.create', array_filter([
                                                            'recipient_id' => $visit->insuranceContract?->insurer_id ?? $visit->client_id,
                                                            'month' => $visit->visit_date->format('Y-m'),
                                                            'visit_id' => $visit->id,
                                                        ])) }}" class="block px-4 py-2 text-sm text-ink-600 hover:bg-ink-25">Inclure dans une facture périodique</a>
                                                    @endif
                                                    @if ($canDeleteRow)
                                                        <form method="POST" action="{{ route('visits.destroy', $visit) }}"
                                                            data-confirm="{{ 'Supprimer la visite du '.$visit->visit_date->format('d/m/Y').' ?' }}" data-confirm-action="Supprimer" data-confirm-tone="danger">
                                                            @csrf @method('DELETE')
                                                            <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-danger hover:bg-danger-soft">Supprimer</button>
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
                                    <td colspan="{{ ($canFin ? 6 : 5) + ($bulk['actions'] ? 1 : 0) }}" class="px-6 py-12 text-center text-sm text-ink-600">Aucune visite trouvée.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-ink-100 px-4 py-3 {{ $bulk['actions'] ? 'pb-20' : '' }}">{{ $visits->withQueryString()->links() }}</div>
            </x-bulk.scope>
        </div>
    </div>
</x-app-layout>
