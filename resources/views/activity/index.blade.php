<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold text-xl text-gray-900 leading-tight">Journal d'activité</h2>
                <p class="mt-1 text-sm text-gray-500">Connexions, créations, modifications et suppressions enregistrées.</p>
            </div>
            <a href="{{ route('dashboard') }}" class="text-sm text-gray-500 hover:text-gray-700">Retour au tableau de bord</a>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-flash />

            <div class="bg-white shadow-card rounded-2xl p-6">
                <form method="GET" action="{{ route('activity.index') }}" class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label for="from" class="block text-xs font-medium text-gray-500">Du</label>
                        <input type="date" id="from" name="from" value="{{ $filters['from'] ?? '' }}"
                            class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm text-sm">
                    </div>
                    <div>
                        <label for="to" class="block text-xs font-medium text-gray-500">Au</label>
                        <input type="date" id="to" name="to" value="{{ $filters['to'] ?? '' }}"
                            class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm text-sm">
                    </div>
                    <div>
                        <label for="causer_id" class="block text-xs font-medium text-gray-500">Auteur</label>
                        <select id="causer_id" name="causer_id" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm text-sm">
                            <option value="">Tous</option>
                            @foreach ($causers as $causer)
                                <option value="{{ $causer->id }}" @selected((string) ($filters['causer_id'] ?? '') === (string) $causer->id)>{{ $causer->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="type" class="block text-xs font-medium text-gray-500">Entité</label>
                        <select id="type" name="type" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm text-sm">
                            <option value="">Toutes</option>
                            @foreach ($types as $typeClass => $typeLabel)
                                <option value="{{ $typeClass }}" @selected(($filters['type'] ?? '') === $typeClass)>{{ $typeLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="event" class="block text-xs font-medium text-gray-500">Action</label>
                        <select id="event" name="event" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm text-sm">
                            <option value="">Toutes</option>
                            @foreach ($events as $eventName)
                                <option value="{{ $eventName }}" @selected(($filters['event'] ?? '') === $eventName)>{{ \App\Support\AuditFormatter::eventLabel($eventName) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="search" class="block text-xs font-medium text-gray-500">Recherche</label>
                        <input type="text" id="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Libellé, auteur..."
                            class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm text-sm">
                    </div>
                    @if (! empty($filters['entity_id']))
                        <input type="hidden" name="entity_id" value="{{ $filters['entity_id'] }}">
                    @endif
                    <div class="flex items-center gap-3 md:col-span-2">
                        <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium px-4 py-2 rounded-lg">Filtrer</button>
                        <a href="{{ route('activity.index') }}" class="text-sm text-gray-500 hover:text-gray-700">Réinitialiser</a>
                        @if (! empty($filters['entity_id']))
                            <span class="inline-flex items-center rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-600">
                                Fiche n° {{ $filters['entity_id'] }}
                            </span>
                        @endif
                    </div>
                </form>
            </div>

            <div class="bg-white shadow-card rounded-2xl overflow-hidden">
                @if ($logs->isEmpty())
                    <div class="px-6 py-16 text-center">
                        <p class="text-sm text-gray-500">Aucune activité ne correspond à ces critères.</p>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Auteur</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Action</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Entité</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Détail</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @foreach ($logs as $log)
                                    @php
                                        $rows = \App\Support\AuditFormatter::rows($log->changes);
                                        $summary = \App\Support\AuditFormatter::summary($log->changes);
                                        $url = \App\Support\AuditCatalog::urlFor($log);
                                        $entityUrlWithFilter = $log->auditable_type && $log->auditable_id
                                            ? route('activity.index', ['type' => $log->auditable_type, 'entity_id' => $log->auditable_id])
                                            : null;
                                    @endphp
                                    <tr class="align-top hover:bg-gray-50">
                                        <td class="px-4 py-3 text-sm text-gray-600 whitespace-nowrap">
                                            {{ $log->created_at?->format('d/m/Y H:i') ?? '—' }}
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-900 whitespace-nowrap">
                                            {{ $log->causer_name ?? 'Système' }}
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ \App\Support\AuditFormatter::eventBadgeClasses($log->event) }}">
                                                {{ \App\Support\AuditFormatter::eventLabel($log->event) }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-sm">
                                            <div class="text-xs text-gray-400">{{ \App\Support\AuditCatalog::singular($log->auditable_type) }}</div>
                                            @if ($log->auditable_label)
                                                @if ($url)
                                                    <a href="{{ $url }}" class="font-medium text-primary-700 hover:underline">{{ $log->auditable_label }}</a>
                                                @else
                                                    <span class="font-medium text-gray-900">{{ $log->auditable_label }}</span>
                                                @endif
                                            @else
                                                <span class="text-gray-500">—</span>
                                            @endif
                                            @if ($entityUrlWithFilter)
                                                <div class="mt-0.5">
                                                    <a href="{{ $entityUrlWithFilter }}" class="text-xs text-gray-400 hover:text-primary-700">Historique de la fiche</a>
                                                </div>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-600">
                                            @if ($rows === [])
                                                <span class="text-gray-400">—</span>
                                            @else
                                                @if ($summary)
                                                    <p>{{ $summary }}</p>
                                                @endif
                                                <details class="mt-1">
                                                    <summary class="cursor-pointer text-xs font-medium text-primary-700 hover:underline">Voir le détail</summary>
                                                    <div class="mt-2 overflow-x-auto rounded-lg border border-gray-200">
                                                        <table class="min-w-full divide-y divide-gray-200 text-xs">
                                                            <thead class="bg-gray-50">
                                                                <tr>
                                                                    <th class="px-3 py-2 text-left font-medium text-gray-500">Champ</th>
                                                                    <th class="px-3 py-2 text-left font-medium text-gray-500">Avant</th>
                                                                    <th class="px-3 py-2 text-left font-medium text-gray-500">Après</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody class="divide-y divide-gray-100">
                                                                @foreach ($rows as $row)
                                                                    @if ($row['value'] !== null)
                                                                        <tr>
                                                                            <td class="px-3 py-2 font-medium text-gray-700">{{ $row['label'] }}</td>
                                                                            <td class="px-3 py-2 text-gray-600" colspan="2">{{ $row['value'] }}</td>
                                                                        </tr>
                                                                    @else
                                                                        <tr>
                                                                            <td class="px-3 py-2 font-medium text-gray-700">{{ $row['label'] }}</td>
                                                                            <td class="px-3 py-2 text-gray-600">{{ $row['old'] }}</td>
                                                                            <td class="px-3 py-2 text-gray-900">{{ $row['new'] }}</td>
                                                                        </tr>
                                                                    @endif
                                                                @endforeach
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </details>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="px-4 py-3 border-t border-gray-100">
                        {{ $logs->withQueryString()->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
