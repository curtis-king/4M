<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-900 leading-tight">Catalogue d'examens</h2>
            <a href="{{ route('services.create') }}" class="btn btn-primary">
                + Nouvel examen
            </a>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <x-flash class="mb-4" />

            <x-bulk.scope :bulk="$bulk" :page-ids="$services->pluck('id')->all()" class="bg-white shadow-card rounded-2xl overflow-hidden">
                <nav aria-label="Groupes d'examens" class="flex flex-wrap gap-2 border-b border-ink-100 px-6 pt-6 pb-4">
                    <a href="{{ route('services.index', request()->except(['group', 'category_id'])) }}"
                        @if ($group === null) aria-current="page" @endif
                        class="rounded-full px-3 py-1 text-sm font-medium transition {{ $group === null ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}">
                        Toutes
                    </a>
                    <a href="{{ route('services.index', array_merge(request()->except(['group', 'category_id']), ['group' => 'medical'])) }}"
                        @if ($group === 'medical') aria-current="page" @endif
                        class="rounded-full px-3 py-1 text-sm font-medium transition {{ $group === 'medical' ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}">
                        Analyses médicales
                    </a>
                    <a href="{{ route('services.index', array_merge(request()->except(['group', 'category_id']), ['group' => 'alimentaire'])) }}"
                        @if ($group === 'alimentaire') aria-current="page" @endif
                        class="rounded-full px-3 py-1 text-sm font-medium transition {{ $group === 'alimentaire' ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}">
                        Contrôle alimentaire
                    </a>
                </nav>

                <div class="p-6 border-b border-ink-100">
                    <form method="GET" class="flex flex-wrap gap-3">
                        @if ($group)
                            <input type="hidden" name="group" value="{{ $group }}">
                        @endif
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Rechercher un examen..."
                            class="flex-1 min-w-[220px] rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                        <select name="category_id" class="rounded-lg border-gray-300 shadow-sm text-sm">
                            <option value="">Toutes les catégories</option>
                            @php $medicalCats = $allCategories->filter(fn ($c) => ! $c->is_alimentaire); @endphp
                            @php $alimCats = $allCategories->filter(fn ($c) => $c->is_alimentaire); @endphp
                            @if ($medicalCats->isNotEmpty())
                                <optgroup label="Analyses médicales">
                                    @foreach ($medicalCats as $cat)
                                        <option value="{{ $cat->id }}" {{ request('category_id') == $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                            @if ($alimCats->isNotEmpty())
                                <optgroup label="Contrôle alimentaire">
                                    @foreach ($alimCats as $cat)
                                        <option value="{{ $cat->id }}" {{ request('category_id') == $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </select>
                        <button type="submit" class="btn btn-primary">Filtrer</button>
                        @if (request()->filled('search') || request()->filled('category_id'))
                            <a href="{{ route('services.index', $group ? ['group' => $group] : []) }}" class="btn btn-ghost">Réinitialiser</a>
                        @endif
                    </form>
                </div>

                @php $expandAll = request()->filled('search') || request()->filled('category_id') || $categories->count() === 1; @endphp
                @forelse ($categories as $cat)
                    @php $catServices = $grouped->get($cat->id, collect()); @endphp
                    @if ($catServices->isEmpty())
                        @continue
                    @endif
                    <div class="{{ ! $loop->first ? 'border-t border-ink-100' : '' }}" x-data="{ open: @js($expandAll) }">
                        <div class="flex items-stretch bg-ink-25 border-b border-ink-100">
                        @if ($bulk['actions'])
                            <label class="flex items-center pl-4 pr-1"><x-bulk.check-group :ids="$catServices->pluck('id')->all()" :label="'la famille '.$cat->name" /></label>
                        @endif
                        <button type="button" @click="open = !open" :aria-expanded="open.toString()"
                            class="w-full text-left px-6 py-3 flex items-center justify-between gap-4 hover:bg-ink-200">
                            <div>
                                <h3 class="flex items-center gap-2 font-semibold text-sm text-ink-900">
                                    {{ $cat->name }}
                                    @if ($cat->is_alimentaire)
                                        <span class="badge badge-warning">Contrôle alimentaire</span>
                                    @endif
                                </h3>
                                @if ($cat->description)
                                    <p class="text-xs text-ink-600 mt-0.5">{{ $cat->description }}</p>
                                @endif
                            </div>
                            <span class="flex shrink-0 items-center gap-2 text-xs text-ink-600">
                                {{ $catServices->count() }} {{ $catServices->count() > 1 ? 'examens' : 'examen' }}
                                <svg class="h-4 w-4 transition-transform" :class="open && 'rotate-180'" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                            </span>
                        </button>
                        </div>
                        <div class="overflow-x-auto" x-show="open" x-cloak>
                            <table class="min-w-full divide-y divide-ink-100">
                                <thead class="bg-ink-25">
                                    <tr>
                                        @if ($bulk['actions'])
                                            <th class="w-10 py-3 pl-4 pr-0"></th>
                                        @endif
                                        <th class="px-6 py-3 text-left text-xs font-medium text-ink-600 uppercase tracking-wider">Nom</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-ink-600 uppercase tracking-wider">Code</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-ink-600 uppercase tracking-wider">Code SFEC</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-ink-600 uppercase tracking-wider">Prix (FCFA)</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-ink-600 uppercase tracking-wider">Comptant</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-ink-600 uppercase tracking-wider">Crédit</th>
                                        <th class="px-6 py-3 text-center text-xs font-medium text-ink-600 uppercase tracking-wider">Statut</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-ink-600 uppercase tracking-wider">Dernière modification</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-ink-600 uppercase tracking-wider">Actions</th>
                                        
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-ink-100">
                                    @foreach ($catServices as $service)
                                        <tr class="hover:bg-ink-25" @if ($bulk['actions']) :class="isSelected({{ $service->id }}) && '!bg-primary-50'" @endif>
                                            @if ($bulk['actions'])
                                                <td class="py-4 pl-4 pr-0"><x-bulk.check :id="$service->id" :label="$service->name" /></td>
                                            @endif
                                            <td class="px-6 py-4 whitespace-nowrap font-medium text-gray-900 text-sm">{{ $service->name }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">{{ $service->code ?? '—' }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">{{ $service->classification_code ?? '—' }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-right font-medium text-gray-900">{{ number_format($service->price, 0, ',', ' ') }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-right font-medium text-gray-900">{{ number_format($service->comptant, 0, ',', ' ') }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-right font-medium text-gray-900">{{ number_format($service->credit, 0, ',', ' ') }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                                <span class="badge {{ $service->is_active ? 'badge-success' : 'badge-neutral' }}">{{ $service->is_active ? 'Actif' : 'Inactif' }}</span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-xs text-gray-600">
                                                @php $audit = $lastAudits[$service->id] ?? null; @endphp
                                                @if ($audit)
                                                    {{ $audit->event === 'created' ? 'Créé' : 'Modifié' }} le {{ $audit->created_at?->format('d/m/Y H:i') }}<br>
                                                    <span class="text-gray-400">par {{ $audit->causer_name ?? 'Système' }}</span>
                                                @else
                                                    —
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm space-x-2">
                                                <a href="{{ route('services.edit', $service) }}" class="link">Modifier</a>
                                                <form method="POST" action="{{ route('services.destroy', $service) }}" class="inline"
                                                    data-confirm="{{ 'Supprimer le service « '.$service->name.' » ?' }}" data-confirm-action="Supprimer" data-confirm-tone="danger">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="text-danger hover:underline">Supprimer</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @empty
                    <div class="px-6 py-12 text-center text-sm text-ink-600">Aucun service trouvé.</div>
                @endforelse
                @if ($bulk['actions'])
                    <div class="h-16"></div>
                @endif
            </x-bulk.scope>

            @if ($group === 'alimentaire')
                <div class="mt-6 bg-white shadow-card rounded-2xl overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-200">
                        <h3 class="font-semibold text-ink-900">Prestations de contrôle alimentaire récentes</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-ink-100">
                            <thead class="bg-ink-25">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-ink-600 uppercase tracking-wider">Date</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-ink-600 uppercase tracking-wider">Client</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-ink-600 uppercase tracking-wider">Produit</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-ink-600 uppercase tracking-wider">Lot</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-ink-600 uppercase tracking-wider">Type</th>
                                    <th class="px-6 py-3 text-center text-xs font-medium text-ink-600 uppercase tracking-wider">Résultat</th>
                                    <th class="px-6 py-3 text-right text-xs font-medium text-ink-600 uppercase tracking-wider">Total</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-ink-100">
                                @forelse ($visits as $visit)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-3 whitespace-nowrap text-sm text-gray-600">{{ $visit->visit_date->format('d/m/Y') }}</td>
                                        <td class="px-6 py-3 whitespace-nowrap text-sm font-medium text-gray-900">{{ $visit->client->name }}</td>
                                        <td class="px-6 py-3 whitespace-nowrap text-sm text-gray-600">{{ $visit->produit_alimentaire }}</td>
                                        <td class="px-6 py-3 whitespace-nowrap text-sm text-gray-600">{{ $visit->numero_lot ?? '—' }}</td>
                                        <td class="px-6 py-3 whitespace-nowrap text-sm capitalize text-gray-600">{{ $visit->type_controle ?? '—' }}</td>
                                        <td class="px-6 py-3 whitespace-nowrap text-center">
                                            <x-ui.status :value="$visit->statut_resultat ?: 'en_attente'" />
                                        </td>
                                        <td class="px-6 py-3 whitespace-nowrap text-sm text-right font-medium text-gray-900">{{ number_format($visit->total, 0, ',', ' ') }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-6 py-12 text-center text-sm text-ink-600">Aucune prestation de contrôle alimentaire enregistrée.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>