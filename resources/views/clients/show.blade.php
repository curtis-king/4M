@php
    $canFin = auth()->user()->can('view financial data');
    $typeBadges = [
        'assureur' => 'badge-info',
        'entreprise' => 'badge-patient',
        'particulier' => 'badge-neutral',
    ];
    $sfecIssues = \App\Support\SfecRecipient::clientIssues($client);
    $showAgentsTab = $client->type === 'entreprise' || $client->agents->count() > 0;
    $showSitesTab = $client->type === 'entreprise' || $client->sites->count() > 0;
    $showContractsTab = $client->type !== 'assureur' || $client->insuranceContracts->count() > 0;
@endphp
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <a href="{{ route('clients.index') }}" class="text-ink-400 hover:text-ink-900 transition" aria-label="Retour aux clients">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                </a>
                <div>
                    <h2 class="font-semibold text-xl text-gray-900 leading-tight">{{ $client->name }}</h2>
                    <div class="mt-0.5 flex flex-wrap items-center gap-2">
                        <span class="badge {{ $typeBadges[$client->type] ?? 'badge-neutral' }}">{{ $client->display_type }}</span>
                        @if ($sfecIssues)
                            <span class="badge badge-warning">Incomplet pour la facturation SFEC</span>
                        @endif
                        <span class="text-ink-400">·</span>
                        <span class="text-xs text-ink-600">{{ $client->phone }}</span>
                    </div>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($canFin && $balanceDue > 0.01)
                    <span class="badge badge-warning">Solde dû : {{ \App\Support\Ui::money($balanceDue) }} FCFA</span>
                @endif
                @can('view invoices')
                    @can('print invoice')
                    <a href="{{ route('invoices.report.index', ['recipient_id' => $client->id]) }}" class="btn btn-secondary">Relevé des prestations</a>
                    @endcan
                @endcan
                @can('edit client')
                <a href="{{ route('clients.edit', $client) }}" class="btn btn-secondary">Modifier</a>
                @endcan
                @if ($client->type !== 'assureur')
                    @can('create visit')
                    <a href="{{ route('visits.create', ['client_id' => $client->id]) }}" class="btn btn-primary">+ Nouvelle visite</a>
                    @endcan
                @endif
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <x-flash class="mb-4" />

            @if ($sfecIssues)
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-warning-soft px-4 py-3 text-sm text-warning">
                    <p><span class="font-medium">Facturation SFEC impossible :</span> {{ implode(', ', $sfecIssues) }}.</p>
                    @can('edit client')
                        <a href="{{ route('clients.edit', $client) }}" class="link">Compléter la fiche</a>
                    @endcan
                </div>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                {{-- Sidebar --}}
                <div class="lg:col-span-1">
                    <div class="bg-white shadow-card rounded-2xl p-5 space-y-5">
                        {{-- Coordonnées --}}
                        <div>
                            <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-3">Coordonnées</h3>
                            <dl class="space-y-2 text-sm">
                                <div class="flex justify-between">
                                    <dt class="text-gray-400">Téléphone</dt>
                                    <dd class="text-gray-900 font-medium">{{ $client->phone }}</dd>
                                </div>
                                @if ($client->email)
                                <div class="flex justify-between">
                                    <dt class="text-gray-400">Email</dt>
                                    <dd class="text-gray-900">{{ $client->email }}</dd>
                                </div>
                                @endif
                                @if ($client->city)
                                <div class="flex justify-between">
                                    <dt class="text-gray-400">Ville</dt>
                                    <dd class="text-gray-900">{{ $client->city }}</dd>
                                </div>
                                @endif
                                @if ($client->address)
                                <div>
                                    <dt class="text-gray-400">Adresse</dt>
                                    <dd class="text-gray-900 mt-0.5">{{ $client->address }}</dd>
                                </div>
                                @endif
                            </dl>
                        </div>

                        <div class="border-t border-gray-100"></div>

                        {{-- Entreprise --}}
                        @if ($client->company_name)
                        <div>
                            <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-3">Entreprise</h3>
                            <dl class="space-y-2 text-sm">
                                <div>
                                    <dt class="text-gray-400">Raison sociale</dt>
                                    <dd class="text-gray-900 font-medium mt-0.5">{{ $client->company_name }}</dd>
                                </div>
                                @if ($client->company_nif)
                                <div class="flex justify-between">
                                    <dt class="text-gray-400">NIF</dt>
                                    <dd class="text-gray-900">{{ $client->company_nif }}</dd>
                                </div>
                                @endif
                                @if ($client->company_rcs)
                                <div class="flex justify-between">
                                    <dt class="text-gray-400">RC</dt>
                                    <dd class="text-gray-900">{{ $client->company_rcs }}</dd>
                                </div>
                                @endif
                            </dl>
                        </div>
                        <div class="border-t border-gray-100"></div>
                        @endif

                        {{-- ID Fiscale --}}
                        <div>
                            <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-3">Identification fiscale</h3>
                            <dl class="space-y-2 text-sm">
                                <div class="flex justify-between">
                                    <dt class="text-gray-400">Destinataire</dt>
                                    <dd class="text-gray-900">{{ match($client->recipient_type) { 'business' => 'Entreprise', 'government' => 'Gouvernement', 'foreign' => 'Étranger', default => 'Particulier' } }}</dd>
                                </div>
                                @if ($client->niu)
                                <div class="flex justify-between">
                                    <dt class="text-gray-400">NIU</dt>
                                    <dd class="text-gray-900 font-mono text-xs">{{ $client->niu }}</dd>
                                </div>
                                @endif
                                @if ($client->rccm)
                                <div class="flex justify-between">
                                    <dt class="text-gray-400">RCCM</dt>
                                    <dd class="text-gray-900 font-mono text-xs">{{ $client->rccm }}</dd>
                                </div>
                                @endif
                                <div class="flex justify-between">
                                    <dt class="text-gray-400">TVA</dt>
                                    <dd class="{{ $client->is_taxable ? 'text-green-600' : 'text-gray-400' }}">{{ $client->is_taxable ? 'Oui' : 'Non' }}</dd>
                                </div>
                            </dl>
                        </div>

                        @if ($client->contact_name)
                        <div class="border-t border-gray-100"></div>
                        <div>
                            <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-3">Personne de contact</h3>
                            <dl class="space-y-2 text-sm">
                                <div class="flex justify-between">
                                    <dt class="text-gray-400">Nom</dt>
                                    <dd class="text-gray-900">{{ $client->contact_name }}</dd>
                                </div>
                                @if ($client->contact_phone)
                                <div class="flex justify-between">
                                    <dt class="text-gray-400">Téléphone</dt>
                                    <dd class="text-gray-900">{{ $client->contact_phone }}</dd>
                                </div>
                                @endif
                            </dl>
                        </div>
                        @endif

                        @if ($client->notes)
                        <div class="border-t border-gray-100"></div>
                        <div>
                            <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2">Notes</h3>
                            <p class="text-sm text-gray-600">{{ $client->notes }}</p>
                        </div>
                        @endif
                    </div>
                </div>

                {{-- Main --}}
                <div class="lg:col-span-2" x-data="{ tab: '{{ $visits ? 'visits' : 'invoices' }}' }">
                    {{-- Tabs --}}
                    <div role="tablist" aria-label="Sections du client" class="flex gap-6 overflow-x-auto border-b border-ink-100 mb-6">
                        @if ($visits)
                        <button type="button" role="tab" id="tab-visits" aria-controls="panel-visits"
                            :aria-selected="(tab === 'visits').toString()"
                            @click="tab = 'visits'"
                            :class="tab === 'visits' ? 'border-brand-500 text-ink-900' : 'border-transparent text-ink-600 hover:text-ink-900'"
                            class="pb-3 text-sm font-medium border-b-2 transition whitespace-nowrap">
                            Visites <span class="ml-1 text-xs text-ink-400">{{ $visits->total() }}</span>
                        </button>
                        @endif
                        <button type="button" role="tab" id="tab-invoices" aria-controls="panel-invoices"
                            :aria-selected="(tab === 'invoices').toString()"
                            @click="tab = 'invoices'"
                            :class="tab === 'invoices' ? 'border-brand-500 text-ink-900' : 'border-transparent text-ink-600 hover:text-ink-900'"
                            class="pb-3 text-sm font-medium border-b-2 transition whitespace-nowrap">
                            Factures <span class="ml-1 text-xs text-ink-400">{{ $client->invoices_count }}</span>
                        </button>
                        @if ($showAgentsTab)
                        <button type="button" role="tab" id="tab-agents" aria-controls="panel-agents"
                            :aria-selected="(tab === 'agents').toString()"
                            @click="tab = 'agents'"
                            :class="tab === 'agents' ? 'border-brand-500 text-ink-900' : 'border-transparent text-ink-600 hover:text-ink-900'"
                            class="pb-3 text-sm font-medium border-b-2 transition whitespace-nowrap">
                            Agents <span class="ml-1 text-xs text-ink-400">{{ $client->agents->count() }}</span>
                        </button>
                        @endif
                        @if ($showSitesTab)
                        <button type="button" role="tab" id="tab-sites" aria-controls="panel-sites"
                            :aria-selected="(tab === 'sites').toString()"
                            @click="tab = 'sites'"
                            :class="tab === 'sites' ? 'border-brand-500 text-ink-900' : 'border-transparent text-ink-600 hover:text-ink-900'"
                            class="pb-3 text-sm font-medium border-b-2 transition whitespace-nowrap">
                            Sites <span class="ml-1 text-xs text-ink-400">{{ $client->sites->count() }}</span>
                        </button>
                        @endif
                        @if ($showContractsTab)
                        <button type="button" role="tab" id="tab-contracts" aria-controls="panel-contracts"
                            :aria-selected="(tab === 'contracts').toString()"
                            @click="tab = 'contracts'"
                            :class="tab === 'contracts' ? 'border-brand-500 text-ink-900' : 'border-transparent text-ink-600 hover:text-ink-900'"
                            class="pb-3 text-sm font-medium border-b-2 transition whitespace-nowrap">
                            Contrats <span class="ml-1 text-xs text-ink-400">{{ $client->insuranceContracts->count() }}</span>
                        </button>
                        @endif
                    </div>

                    {{-- Visites --}}
                    @if ($visits)
                    <div role="tabpanel" id="panel-visits" aria-labelledby="tab-visits" x-show="tab === 'visits'" x-cloak>
                        @if ($visits->count())
                            <div class="overflow-hidden rounded-2xl bg-white shadow-card">
                                <table class="min-w-full divide-y divide-ink-100 text-sm">
                                    <thead class="bg-ink-25 text-left text-xs font-medium uppercase text-ink-600">
                                        <tr>
                                            <th class="px-4 py-3">Date</th>
                                            <th class="px-4 py-3">Patient(s)</th>
                                            @if ($canFin)<th class="px-4 py-3 text-right">Montant</th>@endif
                                            <th class="px-4 py-3">État</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-ink-100">
                                        @foreach ($visits as $visit)
                                            @php
                                                $billed = $visit->isBilled();
                                                $state = $visit->status !== 'realisee' ? $visit->status : ($billed ? 'facturee' : 'a_facturer');
                                            @endphp
                                            <tr class="hover:bg-ink-25">
                                                <td class="px-4 py-3 whitespace-nowrap">
                                                    <a href="{{ route('visits.show', $visit) }}" class="link font-medium">{{ $visit->visit_date->format('d/m/Y') }}</a>
                                                </td>
                                                <td class="px-4 py-3 text-ink-600">{{ $visit->assured_name }}</td>
                                                @if ($canFin)
                                                    <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ \App\Support\Ui::money($visit->total) }} FCFA</td>
                                                @endif
                                                <td class="px-4 py-3">
                                                    <x-ui.status :value="$state" />
                                                    @if ($visit->visitInvoice)
                                                        <a href="{{ route('invoices.show', $visit->visitInvoice) }}" class="link ml-1 text-xs">{{ $visit->visitInvoice->number }}</a>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="mt-4">{{ $visits->links() }}</div>
                        @else
                            <div class="rounded-2xl bg-white px-6 py-10 text-center text-sm text-ink-600 shadow-card">
                                Aucune visite pour ce client.
                                @can('create visit')
                                    <a href="{{ route('visits.create', ['client_id' => $client->id]) }}" class="link ml-1">Enregistrer une visite</a>
                                @endcan
                            </div>
                        @endif
                    </div>
                    @endif

                    {{-- Factures --}}
                    <div role="tabpanel" id="panel-invoices" aria-labelledby="tab-invoices" x-show="tab === 'invoices'" x-cloak>
                        @if ($invoices->count())
                        <div class="bg-white shadow-card rounded-2xl overflow-hidden">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-5 py-2.5 text-left text-xs font-medium text-gray-500 uppercase">N°</th>
                                        <th class="px-5 py-2.5 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                        <th class="px-5 py-2.5 text-left text-xs font-medium text-gray-500 uppercase">Statut</th>
                                        @if ($canFin)
                                            <th class="px-5 py-2.5 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                                            <th class="px-5 py-2.5 text-right text-xs font-medium text-gray-500 uppercase">Reste</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    @foreach ($invoices as $invoice)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-5 py-3">
                                            <a href="{{ route('invoices.show', $invoice) }}" class="font-medium text-gray-900 hover:text-blue-600">{{ $invoice->number }}</a>
                                        </td>
                                        <td class="px-5 py-3 text-gray-500">{{ $invoice->date->format('d/m/Y') }}</td>
                                        <td class="px-5 py-3">
                                            <span class="inline-flex px-2 py-0.5 rounded text-xs font-medium {{ $invoice->status_badge }}">{{ \App\Support\Ui::label($invoice->status) }}</span>
                                        </td>
                                        @if ($canFin)
                                        <td class="px-5 py-3 text-right font-medium text-gray-900">{{ number_format($invoice->total, 0, ',', ' ') }}</td>
                                        <td class="px-5 py-3 text-right {{ $invoice->amountDue > 0 ? 'text-red-600 font-medium' : 'text-gray-400' }}">
                                            {{ number_format($invoice->amountDue, 0, ',', ' ') }}
                                        </td>
                                    @endif
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="mt-4">{{ $invoices->withQueryString()->links() }}</div>
                        @else
                        <div class="text-center py-10">
                            <p class="text-sm text-gray-400">Aucune facture.</p>
                            @can('create invoice')
                            <a href="{{ route('invoices.create', ['client_id' => $client->id]) }}" class="text-sm text-primary-700 hover:text-primary-900 mt-2 inline-block">+ Créer une facture</a>
                            @endcan
                        </div>
                        @endif
                    </div>

                    {{-- Agents --}}
                    @if ($showAgentsTab)
                    <div role="tabpanel" id="panel-agents" aria-labelledby="tab-agents" x-show="tab === 'agents'" x-cloak>
                        <div class="bg-white shadow-card rounded-2xl p-5">
                            <div class="flex justify-between items-center mb-4">
                                <span class="text-sm font-medium text-gray-700">Agents / Employés</span>
                                @can('edit client')
                                <div x-data="{ open: false }" class="relative">
                                    <button @click="open = !open" class="text-sm text-gray-800 font-medium hover:text-gray-600">+ Ajouter</button>
                                    <div x-show="open" x-cloak class="absolute right-0 mt-2 w-80 bg-white border border-gray-200 rounded-lg shadow-lg p-4 z-10">
                                        <form method="POST" action="{{ route('clients.agents.store', $client) }}" class="space-y-3">
                                            @csrf
                                            <input type="text" name="name" placeholder="Nom *" required class="block w-full rounded-lg border-gray-300 text-sm">
                                            <input type="text" name="matricule" placeholder="Matricule" class="block w-full rounded-lg border-gray-300 text-sm">
                                            <input type="text" name="phone" placeholder="Téléphone" class="block w-full rounded-lg border-gray-300 text-sm">
                                            <div class="flex gap-2 pt-1">
                                                <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white text-sm px-3 py-1.5 rounded-lg">Ajouter</button>
                                                <button type="button" @click="open = false" class="text-sm text-gray-400 hover:text-gray-600 px-3 py-1.5">Annuler</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                                @endcan
                            </div>

                            @if ($client->agents->count())
                            <div class="relative mb-4">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 10a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                </div>
                                <input type="text" data-list-filter data-target="#agents-list"
                                    placeholder="Rechercher un employé (nom ou matricule)..."
                                    class="w-full pl-10 rounded-lg border-gray-300 shadow-sm text-sm">
                            </div>
                            <div id="agents-list" class="divide-y divide-gray-100">
                                @foreach ($client->agents as $agent)
                                <div class="flex items-center justify-between py-3 first:pt-0 last:pb-0"
                                    data-search="{{ mb_strtolower($agent->name . ' ' . ($agent->matricule ?? '') . ' ' . ($agent->phone ?? '')) }}">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900">{{ $agent->name }}</div>
                                        <div class="text-xs text-gray-400 mt-0.5">{{ $agent->matricule ?? '—' }}{{ $agent->phone ? ' · ' . $agent->phone : '' }}</div>
                                    </div>
                                    @can('edit client')
                                    <form method="POST" action="{{ route('clients.agents.destroy', [$client, $agent]) }}"
                                        data-confirm="{{ 'Supprimer l\'agent « '.$agent->name.' » ?' }}" data-confirm-action="Supprimer" data-confirm-tone="danger">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="text-xs text-gray-400 hover:text-red-500">Supprimer</button>
                                    </form>
                                    @endcan
                                </div>
                                @endforeach
                            </div>
                            <p id="agents-no-match" class="hidden text-sm text-gray-400 text-center py-6">Aucun employé ne correspond à la recherche.</p>
                            @else
                            <p class="text-sm text-gray-400 text-center py-6">Aucun agent.</p>
                            @endif
                        </div>
                    </div>

                    @endif

                    {{-- Sites --}}
                    @if ($showSitesTab)
                    <div role="tabpanel" id="panel-sites" aria-labelledby="tab-sites" x-show="tab === 'sites'" x-cloak>
                        <div class="bg-white shadow-card rounded-2xl p-5">
                            <div class="flex justify-between items-center mb-4">
                                <span class="text-sm font-medium text-gray-700">Sites / établissements</span>
                                @can('edit client')
                                <div x-data="{ open: false }" class="relative">
                                    <button @click="open = !open" class="text-sm text-gray-800 font-medium hover:text-gray-600">+ Ajouter</button>
                                    <div x-show="open" x-cloak @click.outside="open = false" class="absolute right-0 mt-2 w-80 bg-white border border-gray-200 rounded-lg shadow-lg p-4 z-10 text-left">
                                        <form method="POST" action="{{ route('clients.sites.store', $client) }}" class="space-y-3">
                                            @csrf
                                            <input type="text" name="name" placeholder="Nom du site *" required class="block w-full rounded-lg border-gray-300 text-sm">
                                            <input type="text" name="city" placeholder="Ville (facultatif)" class="block w-full rounded-lg border-gray-300 text-sm">
                                            <input type="number" min="0" name="sort_order" placeholder="Ordre (facultatif)" class="block w-full rounded-lg border-gray-300 text-sm">
                                            <div class="flex gap-2 pt-1">
                                                <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white text-sm px-3 py-1.5 rounded-lg">Ajouter</button>
                                                <button type="button" @click="open = false" class="text-sm text-gray-400 hover:text-gray-600 px-3 py-1.5">Annuler</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                                @endcan
                            </div>

                            @if ($client->sites->count())
                            <div class="divide-y divide-gray-100">
                                @foreach ($client->sites as $site)
                                <div x-data="{ editing: false }" class="py-3 first:pt-0 last:pb-0">
                                    <div x-show="!editing" class="flex items-center justify-between">
                                        <div>
                                            <div class="text-sm font-medium text-gray-900">{{ $site->name }}</div>
                                            <div class="text-xs text-gray-400 mt-0.5">{{ $site->city ?: '—' }}</div>
                                        </div>
                                        <div class="flex items-center gap-3">
                                            @can('edit client')
                                            <button type="button" @click="editing = true" class="text-xs text-gray-400 hover:text-gray-700">Modifier</button>
                                            <form method="POST" action="{{ route('clients.sites.destroy', [$client, $site]) }}"
                                                data-confirm="{{ 'Supprimer le site « '.$site->name.' » ?' }}" data-confirm-action="Supprimer" data-confirm-tone="danger">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="text-xs text-gray-400 hover:text-red-500">Supprimer</button>
                                            </form>
                                            @endcan
                                        </div>
                                    </div>
                                    <form x-show="editing" x-cloak method="POST" action="{{ route('clients.sites.update', [$client, $site]) }}" class="flex items-center gap-2">
                                        @csrf @method('PUT')
                                        <input type="text" name="name" value="{{ $site->name }}" required placeholder="Nom du site *" class="block w-full rounded-lg border-gray-300 text-sm">
                                        <input type="text" name="city" value="{{ $site->city }}" placeholder="Ville" class="block w-40 rounded-lg border-gray-300 text-sm">
                                        <button type="submit" class="text-xs text-primary-600 hover:text-primary-800 whitespace-nowrap">Enregistrer</button>
                                        <button type="button" @click="editing = false" class="text-xs text-gray-400 hover:text-gray-600 whitespace-nowrap">Annuler</button>
                                    </form>
                                </div>
                                @endforeach
                            </div>
                            @else
                            <p class="text-sm text-gray-400 text-center py-6">Aucun site. Une entreprise peut avoir plusieurs sites (sièges, usines, points de vente...).</p>
                            @endif
                        </div>
                    </div>

                    @endif

                    {{-- Contrats --}}
                    @if ($showContractsTab)
                    <div role="tabpanel" id="panel-contracts" aria-labelledby="tab-contracts" x-show="tab === 'contracts'" x-cloak>
                        <div class="bg-white shadow-card rounded-2xl p-5">
                            <div class="flex justify-between items-center mb-4">
                                <span class="text-sm font-medium text-gray-700">Contrats d'assurance</span>
                                @can('edit client')
                                <div x-data="{ open: false }" class="relative">
                                    <button @click="open = !open" class="text-sm text-gray-800 font-medium hover:text-gray-600">+ Ajouter</button>
                                    <div x-show="open" x-cloak @click.outside="open = false" class="absolute right-0 mt-2 w-80 bg-white border border-gray-200 rounded-lg shadow-lg p-4 z-10 text-left">
                                        <form method="POST" action="{{ route('clients.contracts.store', $client) }}" class="space-y-3">
                                            @csrf
                                            <select name="insurer_id" required class="block w-full rounded-lg border-gray-300 text-sm">
                                                <option value="">Assureur *</option>
                                                @foreach ($insurers as $insurer)
                                                    <option value="{{ $insurer->id }}">{{ $insurer->name }}</option>
                                                @endforeach
                                            </select>
                                            <input type="number" step="0.01" min="0" max="100" name="coverage_rate" placeholder="Taux de couverture (%) *" required class="block w-full rounded-lg border-gray-300 text-sm">
                                            <div class="grid grid-cols-2 gap-2">
                                                <input type="date" name="start_date" required class="block w-full rounded-lg border-gray-300 text-sm">
                                                <input type="date" name="end_date" class="block w-full rounded-lg border-gray-300 text-sm">
                                            </div>
                                            <label class="flex items-center gap-2 text-sm text-gray-600">
                                                <input type="checkbox" name="is_active" value="1" checked class="rounded border-gray-300">
                                                Contrat actif
                                            </label>
                                            <div class="flex gap-2 pt-1">
                                                <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white text-sm px-3 py-1.5 rounded-lg">Ajouter</button>
                                                <button type="button" @click="open = false" class="text-sm text-gray-400 hover:text-gray-600 px-3 py-1.5">Annuler</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                                @endcan
                            </div>

                            @if ($client->insuranceContracts->count())
                            <div class="relative mb-4">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 10a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                </div>
                                <input type="text" data-list-filter data-target="#contracts-list"
                                    placeholder="Rechercher un contrat (n° ou assureur)..."
                                    class="w-full pl-10 rounded-lg border-gray-300 shadow-sm text-sm">
                            </div>
                            <div id="contracts-list" class="divide-y divide-gray-100">
                                @foreach ($client->insuranceContracts as $contract)
                                <div class="flex items-center justify-between py-3 first:pt-0 last:pb-0" x-data="{ editOpen: false }"
                                    data-search="{{ mb_strtolower($contract->contract_number . ' ' . $contract->insurer->name) }}">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900">{{ $contract->contract_number }}</div>
                                        <div class="text-xs text-gray-400 mt-0.5">
                                            {{ $contract->insurer->name }} · {{ $contract->coverage_rate }}% couverture
                                            · depuis le {{ $contract->start_date->format('d/m/Y') }}
                                            @if ($contract->end_date) jusqu'au {{ $contract->end_date->format('d/m/Y') }} @endif
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-3 relative">
                                        <span class="text-xs px-2 py-0.5 rounded {{ $contract->is_active ? 'bg-green-50 text-green-600' : 'bg-red-50 text-red-600' }}">
                                            {{ $contract->is_active ? 'Actif' : 'Inactif' }}
                                        </span>
                                        @can('edit client')
                                        <button @click="editOpen = !editOpen" class="text-xs text-gray-400 hover:text-gray-700">Modifier</button>
                                        <form method="POST" action="{{ route('clients.contracts.destroy', [$client, $contract]) }}"
                                            data-confirm="{{ 'Supprimer le contrat « '.$contract->contract_number.' » ?' }}" data-confirm-action="Supprimer" data-confirm-tone="danger">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-xs text-gray-400 hover:text-red-500">Supprimer</button>
                                        </form>
                                        @endcan

                                        <div x-show="editOpen" x-cloak @click.outside="editOpen = false" class="absolute right-0 top-6 mt-2 w-80 bg-white border border-gray-200 rounded-lg shadow-lg p-4 z-10 text-left">
                                            <form method="POST" action="{{ route('clients.contracts.update', [$client, $contract]) }}" class="space-y-3">
                                                @csrf @method('PUT')
                                                <select name="insurer_id" required class="block w-full rounded-lg border-gray-300 text-sm">
                                                    @foreach ($insurers as $insurer)
                                                        <option value="{{ $insurer->id }}" @selected($insurer->id === $contract->insurer_id)>{{ $insurer->name }}</option>
                                                    @endforeach
                                                </select>
                                                <input type="number" step="0.01" min="0" max="100" name="coverage_rate" value="{{ $contract->coverage_rate }}" required class="block w-full rounded-lg border-gray-300 text-sm">
                                                <div class="grid grid-cols-2 gap-2">
                                                    <input type="date" name="start_date" value="{{ $contract->start_date->format('Y-m-d') }}" required class="block w-full rounded-lg border-gray-300 text-sm">
                                                    <input type="date" name="end_date" value="{{ optional($contract->end_date)->format('Y-m-d') }}" class="block w-full rounded-lg border-gray-300 text-sm">
                                                </div>
                                                <label class="flex items-center gap-2 text-sm text-gray-600">
                                                    <input type="checkbox" name="is_active" value="1" @checked($contract->is_active) class="rounded border-gray-300">
                                                    Contrat actif
                                                </label>
                                                <div class="flex gap-2 pt-1">
                                                    <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white text-sm px-3 py-1.5 rounded-lg">Enregistrer</button>
                                                    <button type="button" @click="editOpen = false" class="text-sm text-gray-400 hover:text-gray-600 px-3 py-1.5">Annuler</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                @endforeach
                            </div>
                            <p id="contracts-no-match" class="hidden text-sm text-gray-400 text-center py-6">Aucun contrat ne correspond à la recherche.</p>
                            @else
                            <p class="text-sm text-gray-400 text-center py-6">Aucun contrat d'assurance.</p>
                            @endif
                        </div>
                    </div>
                    @endif
                </div>
            </div>

            <div class="mt-6">
                <x-audit-timeline :subject="$client" />
            </div>
        </div>
    </div>

    <script>
        document.querySelectorAll('[data-list-filter]').forEach(input => {
            const target = input.dataset.target.replace('#', '');
            input.addEventListener('input', () => {
                let shown = 0;
                document.querySelectorAll('#' + target + ' [data-search]').forEach(el => {
                    const hit = !input.value || el.dataset.search.includes(input.value.toLowerCase());
                    el.style.display = hit ? '' : 'none';
                    if (hit) shown++;
                });
                const no = document.getElementById(target + '-no-match');
                if (no) no.classList.toggle('hidden', shown > 0);
            });
        });
    </script>
</x-app-layout>
