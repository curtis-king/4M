<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-900 leading-tight">Factures</h2>
            <div class="flex flex-wrap items-center gap-2">
                @can('export financial data')
                <a href="{{ route('finance.exports') }}" class="btn btn-secondary">
                    Export Sage
                </a>
                @endcan
                @can('print invoice')
                <a href="{{ route('invoices.report.index') }}" class="btn btn-secondary">
                    Relevé des prestations
                </a>
                @endcan
                @can('create invoice')
                <a href="{{ route('invoices.create') }}" class="btn btn-primary" title="Facture sans visite (client de passage, produit…)">
                    + Nouvelle facture
                </a>
                <a href="{{ route('invoices.to-bill') }}" class="btn btn-secondary">
                    À facturer
                </a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            <x-flash class="mb-4" />

            @if (request()->filled('ids'))
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-primary-100 bg-primary-50 px-4 py-3 text-sm text-ink-900">
                    <span>Affichage limité aux factures créées par l'action groupée.</span>
                    <a href="{{ route('invoices.index') }}" class="link font-medium">Afficher toutes les factures</a>
                </div>
            @endif

            @php
                $canFin = auth()->user()->can('view financial data');
                $nbCertifiees = \App\Models\Invoice::where('sfec_certified', true)->count();
                $nbMensuelles = \App\Models\Invoice::periodic()->count();
                $nbControle = \App\Models\Invoice::where('invoice_type', 'controle_alimentaire')->count();
                $nbRetard = \App\Models\Invoice::overdue()->count();
                $nbAvoirs = \App\Models\Invoice::where('document_type', 'credit_note')->count();
                $nbTotal = \App\Models\Invoice::count();
                $tabKeys = ['certified', 'statement', 'controle_alimentaire', 'overdue', 'credit_notes'];
                $tabs = [
                    ['Toutes', [], $nbTotal],
                    ['En retard', ['overdue' => 1], $nbRetard],
                    ['Assureurs / entreprises', ['statement' => 1], $nbMensuelles],
                    ['Certifiées SFEC', ['certified' => 1], $nbCertifiees],
                    ['Contrôle alimentaire', ['controle_alimentaire' => 1], $nbControle],
                    ['Avoirs', ['credit_notes' => 1], $nbAvoirs],
                ];
                $currentTab = array_filter(request()->only(array_merge($tabKeys, ['status'])));
            @endphp

            {{-- KPI cards --}}
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 {{ $canFin ? 'lg:grid-cols-4' : 'lg:grid-cols-2' }}">
                <div class="rounded-2xl bg-white p-6 shadow-card">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary-50 text-primary-600">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-4.5-9h18a1.5 1.5 0 011.5 1.5v9a1.5 1.5 0 01-1.5 1.5h-18a1.5 1.5 0 01-1.5-1.5v-9a1.5 1.5 0 011.5-1.5z" />
                        </svg>
                    </div>
                    <div class="mt-4 text-2xl font-bold text-gray-900">
                        @if ($canFin)
                            {{ number_format($totalFacture, 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">FCFA</span>
                        @else
                            {{ $nbFacturesFiltrees }}
                        @endif
                    </div>
                    <div class="mt-1 text-sm text-gray-500">{{ $canFin ? 'Total facturé' : 'Factures (filtre)' }}</div>
                    @if ($canFin)
                        <div class="mt-1 text-xs text-gray-400">{{ $nbFacturesFiltrees }} facture(s)</div>
                    @endif
                </div>

                @if ($canFin)
                <div class="rounded-2xl bg-white p-6 shadow-card">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
                        </svg>
                    </div>
                    <div class="mt-4 text-2xl font-bold text-gray-900">{{ number_format($totalEncaisse, 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">FCFA</span></div>
                    <div class="mt-1 text-sm text-gray-500">Encaissé</div>
                </div>

                <div class="rounded-2xl bg-white p-6 shadow-card">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z" />
                        </svg>
                    </div>
                    <div class="mt-4 text-2xl font-bold text-gray-900">{{ number_format($totalRestant, 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">FCFA</span></div>
                    <div class="mt-1 text-sm text-gray-500">Reste à recouvrer</div>
                </div>
                @endif

                <div class="rounded-2xl bg-white p-6 shadow-card">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-teal-50 text-teal-600">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
                        </svg>
                    </div>
                    <div class="mt-4 text-2xl font-bold text-gray-900">{{ $nbCertifiees }}</div>
                    <div class="mt-1 text-sm text-gray-500">Certifiées SFEC</div>
                    <div class="mt-1 text-xs text-gray-400">sur {{ $nbTotal }} facture(s) au total</div>
                </div>
            </div>

            <x-bulk.scope :bulk="$bulk" :page-ids="$invoices->pluck('id')->all()" class="bg-white shadow-card rounded-2xl overflow-hidden">
                <nav aria-label="Catégories de factures" class="flex flex-wrap items-center gap-2 border-b border-gray-200 px-6 pt-6 pb-4">
                    @foreach ($tabs as [$label, $params, $count])
                        @php $active = $currentTab == $params; @endphp
                        <a href="{{ route('invoices.index', array_merge(request()->only(['search', 'date_from', 'date_to', 'client_id']), $params)) }}"
                            @if ($active) aria-current="true" @endif
                            class="rounded-full px-3 py-1 text-sm font-medium transition {{ $active ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }} {{ $label === 'En retard' && $count > 0 && ! $active ? 'text-danger' : '' }}">
                            {{ $label }} <span class="ml-0.5 text-xs opacity-75">{{ $count }}</span>
                        </a>
                    @endforeach
                </nav>
                <div class="p-6 border-b border-gray-200">
                    <form method="GET" class="flex flex-wrap gap-3">
                            @if (request()->boolean('certified'))
                                <input type="hidden" name="certified" value="1">
                            @endif
                            @if (request()->boolean('statement'))
                                <input type="hidden" name="statement" value="1">
                            @endif
                            @if (request()->boolean('controle_alimentaire'))
                                <input type="hidden" name="controle_alimentaire" value="1">
                            @endif
                            @if (request()->boolean('credit_notes'))
                                <input type="hidden" name="credit_notes" value="1">
                            @endif
                            @if (request()->boolean('overdue'))
                                <input type="hidden" name="overdue" value="1">
                            @endif
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="N° facture, bon, client..."
                            class="flex-1 min-w-[200px] rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                        <select name="status" class="rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            <option value="">Tous les statuts</option>
                            <option value="brouillon" {{ request('status') === 'brouillon' ? 'selected' : '' }}>Brouillon</option>
                            <option value="envoyee" {{ request('status') === 'envoyee' ? 'selected' : '' }}>Envoyée</option>
                            <option value="payee" {{ request('status') === 'payee' ? 'selected' : '' }}>Payée</option>
                            <option value="partiel" {{ request('status') === 'partiel' ? 'selected' : '' }}>Partiel</option>
                            <option value="annulee" {{ request('status') === 'annulee' ? 'selected' : '' }}>Annulée</option>
                        </select>
                        <input type="date" name="date_from" placeholder="Du jj/mm/aaaa" value="{{ request('date_from') }}" class="rounded-lg border-gray-300 shadow-sm text-sm" title="Date début">
                        <input type="date" name="date_to" placeholder="Au jj/mm/aaaa" value="{{ request('date_to') }}" class="rounded-lg border-gray-300 shadow-sm text-sm" title="Date fin">
                        <button type="submit" class="btn btn-primary">Filtrer</button>
                        @if (request()->hasAny(['search', 'status', 'date_from', 'date_to']))
                            @php
                                $resetParams = [];
                                if (request()->boolean('certified')) $resetParams['certified'] = 1;
                                if (request()->boolean('controle_alimentaire')) $resetParams['controle_alimentaire'] = 1;
                                if (request()->boolean('statement')) $resetParams['statement'] = 1;
                                if (request()->boolean('overdue')) $resetParams['overdue'] = 1;
                                if (request()->boolean('credit_notes')) $resetParams['credit_notes'] = 1;
                            @endphp
                            <a href="{{ route('invoices.index', $resetParams) }}"
                                class="text-sm text-gray-600 hover:text-gray-900 px-3 py-2">Réinitialiser</a>
                        @endif
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                @if ($bulk['actions'])
                                    <th class="w-10 py-3 pl-4 pr-0 text-left"><x-bulk.check-all /></th>
                                @endif
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">N° Facture</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Client</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Statut</th>
                                @if ($canFin)
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Total TTC</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Payé</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Reste</th>
                                @endif  
                                <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse ($invoices as $invoice)
                                <tr class="hover:bg-gray-50/60 transition" @if ($bulk['actions']) :class="isSelected({{ $invoice->id }}) && 'bg-primary-50'" @endif>
                                    @if ($bulk['actions'])
                                        <td class="py-3 pl-4 pr-0"><x-bulk.check :id="$invoice->id" :label="'la facture '.$invoice->number" /></td>
                                    @endif
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <a href="{{ route('invoices.show', $invoice) }}" class="text-primary-600 hover:text-primary-700 font-medium text-sm">
                                            {{ $invoice->number }}
                                        </a>
                                        <div class="mt-0.5 flex flex-wrap gap-1">
                                            @if ($invoice->sfec_certified)
                                                <span class="inline-flex items-center gap-1 text-xs text-emerald-600" title="Certifiée SFEC">
                                                    <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                                                    SFEC
                                                </span>
                                            @endif
                                            @if ($invoice->isCreditNote())
                                                <span class="text-xs font-medium text-info">Avoir</span>
                                            @elseif ($invoice->is_statement)
                                                <span class="text-xs text-purple-600">Mensuelle</span>
                                            @endif
                                            @if ($invoice->is_controle_alimentaire)
                                                <span class="text-xs text-emerald-600">Contrôle Alim.</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600">
                                        {{ $invoice->recipient_name }}
                                        @unless ($invoice->client)
                                            <span class="text-xs text-gray-400">(passage)</span>
                                        @endunless
                                        @if ($invoice->agent)
                                            <div class="text-xs text-gray-400">{{ $invoice->agent->name }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600">{{ $invoice->date->format('d/m/Y') }}
                                        @if ($invoice->is_statement && $invoice->statement_start_date)
                                            <div class="text-xs text-gray-400">
                                                {{ $invoice->statement_start_date->format('d/m/y') }} — {{ $invoice->statement_end_date?->format('d/m/y') }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <x-ui.status :value="$invoice->status" />
                                    </td>
                                    @if ($canFin)
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-right font-medium text-gray-900">
                                            {{ number_format($invoice->total, 0, ',', ' ') }} FCFA
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-right text-emerald-600">
                                            {{ number_format($invoice->paid_amount, 0, ',', ' ') }}
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap text-sm text-right {{ $invoice->amountDue > 0 ? 'text-rose-600' : 'text-gray-400' }}">
                                            {{ number_format(max(0, $invoice->amountDue), 0, ',', ' ') }}
                                        </td>
                                    @endif
                                    <td class="px-4 py-3 whitespace-nowrap text-right">
                                        @include('invoices._actions-menu', ['invoice' => $invoice, 'context' => 'row'])
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ ($canFin ? 8 : 5) + ($bulk['actions'] ? 1 : 0) }}" class="px-6 py-16 text-center">
                                        <p class="text-sm text-gray-500">Aucune facture trouvée.</p>
                                        @can('create invoice')
                                        <a href="{{ route('invoices.create') }}" class="inline-block mt-3 text-sm text-primary-600 hover:text-primary-800 font-medium">+ Créer une facture</a>
                                        @endcan
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="px-6 py-4 border-t border-gray-100 {{ $bulk['actions'] ? 'pb-20' : '' }}">
                    {{ $invoices->withQueryString()->links() }}
                </div>
            </x-bulk.scope>
        </div>
    </div>
</x-app-layout>
