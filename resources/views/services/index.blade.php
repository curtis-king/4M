<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-900 leading-tight">Catalogue d'examens</h2>
            <a href="{{ route('services.create') }}" class="bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium px-4 py-2 rounded-lg transition">
                + Nouvel examen
            </a>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <x-flash class="mb-4" />

            <div class="bg-white shadow-card rounded-2xl overflow-hidden">
                <div class="border-b border-gray-200 px-6 pt-4 flex flex-wrap gap-2">
                    <a href="{{ route('services.index', request()->except(['group', 'category_id'])) }}"
                        class="px-4 py-2 rounded-lg text-sm font-medium transition {{ $group === null ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                        Toutes
                    </a>
                    <a href="{{ route('services.index', array_merge(request()->except(['group', 'category_id']), ['group' => 'medical'])) }}"
                        class="px-4 py-2 rounded-lg text-sm font-medium transition {{ $group === 'medical' ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                        Analyses médicales
                    </a>
                    <a href="{{ route('services.index', array_merge(request()->except(['group', 'category_id']), ['group' => 'alimentaire'])) }}"
                        class="px-4 py-2 rounded-lg text-sm font-medium transition {{ $group === 'alimentaire' ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                        Contrôle alimentaire
                    </a>

                    
                </div>

                <div class="p-6 border-b border-gray-200">
                    <form method="GET" class="flex gap-3">
                        @if ($group)
                            <input type="hidden" name="group" value="{{ $group }}">
                        @endif
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Rechercher un examen..."
                            class="flex-1 rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                        <select name="category_id" onchange="this.form.submit()" class="rounded-lg border-gray-300 shadow-sm text-sm">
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
                        <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium px-4 py-2 rounded-lg">Filtrer</button>
                    </form>
                </div>

                @php $expandAll = request()->filled('search') || request()->filled('category_id') || $categories->count() === 1; @endphp
                @forelse ($categories as $cat)
                    @php $catServices = $grouped->get($cat->id, collect()); @endphp
                    @if ($catServices->isEmpty())
                        @continue
                    @endif
                    <div class="{{ ! $loop->first ? 'border-t border-gray-200' : '' }}" x-data="{ open: @js($expandAll) }">
                        <button type="button" @click="open = !open" :aria-expanded="open.toString()"
                            class="w-full text-left px-6 py-3 flex items-center justify-between gap-4 {{ $cat->is_alimentaire ? 'bg-emerald-50 border-b border-emerald-100 hover:bg-emerald-100/60' : 'bg-blue-50 border-b border-blue-100 hover:bg-blue-100/60' }}">
                            <div>
                                <h3 class="font-semibold text-sm {{ $cat->is_alimentaire ? 'text-emerald-800' : 'text-blue-800' }}">{{ $cat->name }}</h3>
                                @if ($cat->description)
                                    <p class="text-xs text-gray-500 mt-0.5">{{ $cat->description }}</p>
                                @endif
                            </div>
                            <span class="flex shrink-0 items-center gap-2 text-xs text-gray-500">
                                {{ $catServices->count() }} {{ $catServices->count() > 1 ? 'examens' : 'examen' }}
                                <svg class="h-4 w-4 transition-transform" :class="open && 'rotate-180'" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                            </span>
                        </button>
                        <div class="overflow-x-auto" x-show="open" x-cloak>
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nom</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Code</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Code SFEC</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Prix (FCFA)</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Comptant</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Crédit</th>
                                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Statut</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                        
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    @foreach ($catServices as $service)
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-6 py-4 whitespace-nowrap font-medium text-gray-900 text-sm">{{ $service->name }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">{{ $service->code ?? '—' }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">{{ $service->classification_code ?? '—' }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-right font-medium text-gray-900">{{ number_format($service->price, 0, ',', ' ') }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-right font-medium text-gray-900">{{ number_format($service->comptant, 0, ',', ' ') }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-right font-medium text-gray-900">{{ number_format($service->credit, 0, ',', ' ') }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                                @if ($service->is_active)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Actif</span>
                                                @else
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">Inactif</span>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm space-x-2">
                                                <a href="{{ route('services.edit', $service) }}" class="text-primary-700 hover:text-primary-900">Modifier</a>
                                                <form method="POST" action="{{ route('services.destroy', $service) }}" class="inline"
                                                    data-confirm="{{ 'Supprimer le service « '.$service->name.' » ?' }}" data-confirm-action="Supprimer" data-confirm-tone="danger">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="text-red-600 hover:text-red-900">Supprimer</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @empty
                    <div class="px-6 py-12 text-center text-gray-500">Aucun service trouvé.</div>
                @endforelse
            </div>

            @if ($group === 'alimentaire')
                <div class="mt-6 bg-white shadow-card rounded-2xl overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-200">
                        <h3 class="font-semibold text-gray-800">Prestations de contrôle alimentaire récentes</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Client</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Produit</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Lot</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Résultat</th>
                                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Total</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                @forelse ($visits as $visit)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-3 whitespace-nowrap text-sm text-gray-600">{{ $visit->visit_date->format('d/m/Y') }}</td>
                                        <td class="px-6 py-3 whitespace-nowrap text-sm font-medium text-gray-900">{{ $visit->client->name }}</td>
                                        <td class="px-6 py-3 whitespace-nowrap text-sm text-gray-600">{{ $visit->produit_alimentaire }}</td>
                                        <td class="px-6 py-3 whitespace-nowrap text-sm text-gray-600">{{ $visit->numero_lot ?? '—' }}</td>
                                        <td class="px-6 py-3 whitespace-nowrap text-sm capitalize text-gray-600">{{ $visit->type_controle ?? '—' }}</td>
                                        <td class="px-6 py-3 whitespace-nowrap text-center">
                                            @if ($visit->statut_resultat === 'conforme')
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Conforme</span>
                                            @elseif ($visit->statut_resultat === 'non_conforme')
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">Non conforme</span>
                                            @else
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">En attente</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-3 whitespace-nowrap text-sm text-right font-medium text-gray-900">{{ number_format($visit->total, 0, ',', ' ') }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-6 py-12 text-center text-gray-500">Aucune prestation de contrôle alimentaire enregistrée.</td>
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