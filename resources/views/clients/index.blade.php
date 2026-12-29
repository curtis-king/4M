<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-900 leading-tight">Patients &amp; clients</h2>
            @can('create client')
            <a href="{{ route('clients.create') }}" class="btn btn-primary">
                + Nouveau client
            </a>
            @endcan
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <x-flash class="mb-4" />

            @php
                $total = \App\Models\Client::count();
                $nbAssureurs = \App\Models\Client::where('type', 'assureur')->count();
                $nbEntreprises = \App\Models\Client::where('type', 'entreprise')->count();
                $nbParticuliers = \App\Models\Client::where('type', 'particulier')->count();
            @endphp

            <x-bulk.scope :bulk="$bulk" :page-ids="$clients->pluck('id')->all()" class="bg-white shadow-card rounded-2xl overflow-hidden">
                @if (request('type') === 'assureur')
                    @can('manage insurers')
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-info/20 bg-info-soft px-6 py-3 text-sm">
                            <span class="text-ink-600">Assurés, prises en charge et chiffres de chaque assureur :</span>
                            <a href="{{ route('assureurs.index') }}" class="link font-medium">Gérer les assureurs →</a>
                        </div>
                    @endcan
                @endif

                {{-- Filtres par type --}}
                <nav aria-label="Types de clients" class="flex flex-wrap items-center gap-2 border-b border-ink-100 px-6 pt-6 pb-4">
                    @foreach (['' => ['Tous', $total], 'particulier' => ['Particuliers', $nbParticuliers], 'entreprise' => ['Entreprises', $nbEntreprises], 'assureur' => ['Assureurs', $nbAssureurs]] as $typeKey => [$typeLabel, $typeCount])
                        @php $active = (string) request('type', '') === (string) $typeKey; @endphp
                        <a href="{{ route('clients.index', array_filter(['type' => $typeKey ?: null, 'search' => request('search'), 'sfec' => request('sfec')])) }}"
                            @if ($active) aria-current="page" @endif
                            class="rounded-full px-3 py-1 text-sm font-medium transition {{ $active ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}">
                            {{ $typeLabel }} <span class="ml-0.5 text-xs opacity-75">{{ $typeCount }}</span>
                        </a>
                    @endforeach
                    @if ($incompleteCount > 0 || request('sfec') === 'incomplet')
                        @php $sfecActive = request('sfec') === 'incomplet'; @endphp
                        <a href="{{ route('clients.index', array_filter(['type' => request('type'), 'search' => request('search'), 'sfec' => $sfecActive ? null : 'incomplet'])) }}"
                            @if ($sfecActive) aria-current="true" title="Retirer ce filtre" @endif
                            class="rounded-full px-3 py-1 text-sm font-medium transition {{ $sfecActive ? 'bg-brand-600 text-white' : 'bg-warning-soft text-warning hover:bg-ink-200' }}">
                            Incomplets pour la facturation SFEC <span class="ml-0.5 text-xs opacity-75">{{ $incompleteCount }}</span>
                        </a>
                    @endif
                </nav>

                {{-- Recherche --}}
                <div class="p-6 border-b border-ink-100">
                    <form method="GET" class="flex flex-wrap items-center gap-3">
                        @if (request('type'))
                            <input type="hidden" name="type" value="{{ request('type') }}">
                        @endif
                        @if (request('sfec') === 'incomplet')
                            <input type="hidden" name="sfec" value="incomplet">
                        @endif
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Nom, téléphone, e-mail…"
                            class="flex-1 min-w-[220px] rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                        <button type="submit" class="btn btn-primary">Rechercher</button>
                        @if (request()->filled('search'))
                            <a href="{{ route('clients.index', array_filter(['type' => request('type'), 'sfec' => request('sfec')])) }}" class="btn btn-ghost">Réinitialiser</a>
                        @endif
                    </form>
                </div>

                {{-- Table --}}
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-ink-100">
                        <thead class="bg-ink-25">
                            <tr>
                                @if ($bulk['actions'])
                                    <th class="w-10 py-3 pl-4 pr-0 text-left"><x-bulk.check-all /></th>
                                @endif
                                <th class="px-6 py-3 text-left text-xs font-medium text-ink-600 uppercase">Client</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-ink-600 uppercase">Type</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-ink-600 uppercase">Contact</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-ink-600 uppercase">Identification fiscale</th>
                                <th class="px-6 py-3 text-center text-xs font-medium text-ink-600 uppercase">Factures</th>
                                <th class="relative px-6 py-3 text-right text-xs font-medium text-ink-600 uppercase"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100">
                            @php
                                $typeBadges = [
                                    'assureur' => 'badge-info',
                                    'entreprise' => 'badge-patient',
                                    'particulier' => 'badge-neutral',
                                ];
                            @endphp
                            @forelse ($clients as $client)
                                <tr class="hover:bg-ink-25 transition" @if ($bulk['actions']) :class="isSelected({{ $client->id }}) && '!bg-primary-50'" @endif>
                                    @if ($bulk['actions'])
                                        <td class="py-3 pl-4 pr-0"><x-bulk.check :id="$client->id" :label="$client->name" /></td>
                                    @endif
                                    <td class="px-6 py-3">
                                        <a href="{{ route('clients.show', $client) }}" class="text-sm font-medium text-ink-900 hover:text-brand-700">{{ $client->name }}</a>
                                        @if (in_array($client->type, ['assureur', 'entreprise']))
                                            <div class="mt-0.5 text-xs text-ink-600">{{ $client->insurance_contracts_count }} {{ $client->insurance_contracts_count > 1 ? 'couvertures' : 'couverture' }}</div>
                                        @endif
                                    </td>
                                    <td class="px-6 py-3 whitespace-nowrap">
                                        <span class="badge {{ $typeBadges[$client->type] ?? 'badge-neutral' }}">{{ $client->display_type }}</span>
                                        @if ($sfecIssues = \App\Support\SfecRecipient::clientIssues($client))
                                            <span class="badge badge-warning mt-1 block w-fit" title="{{ ucfirst(implode(', ', $sfecIssues)) }}">Incomplet pour la facturation SFEC</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-3 text-sm text-ink-600">
                                        <div>{{ $client->phone }}</div>
                                        @if ($client->email)<div class="text-xs text-ink-400">{{ $client->email }}</div>@endif
                                    </td>
                                    <td class="px-6 py-3 text-xs text-ink-600">
                                        @if ($client->niu)<div>{{ $client->niu }}</div>@endif
                                        @if ($client->rccm)<div>{{ $client->rccm }}</div>@endif
                                        @if (!$client->niu && !$client->rccm)<span class="text-ink-400">—</span>@endif
                                    </td>
                                    <td class="px-6 py-3 text-center text-sm text-ink-600">{{ $client->invoices_count }}</td>
                                    <td class="px-6 py-3 text-right text-sm">
                                        @can('edit client')
                                        <a href="{{ route('clients.edit', $client) }}" class="link mr-3">Modifier</a>
                                        @endcan
                                        @can('delete client')
                                        <form method="POST" action="{{ route('clients.destroy', $client) }}" class="inline"
                                            data-confirm="{{ 'Supprimer définitivement le client « '.$client->name.' » ?' }}" data-confirm-action="Supprimer" data-confirm-tone="danger">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-danger hover:underline">Supprimer</button>
                                        </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ (6) + ($bulk['actions'] ? 1 : 0) }}" class="px-6 py-16 text-center">
                                        <p class="text-sm text-ink-600">Aucun client trouvé.</p>
                                        @can('create client')
                                        <a href="{{ route('clients.create') }}" class="link mt-3 inline-block">+ Créer un client</a>
                                        @endcan
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="{{ $bulk['actions'] ? 'pb-20' : '' }} px-6 py-3 border-t border-ink-100">
                    {{ $clients->withQueryString()->links() }}
                </div>
            </x-bulk.scope>
        </div>
    </div>
</x-app-layout>
