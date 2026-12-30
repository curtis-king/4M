{{-- Champ de sélection de service : barre de recherche + résultats instantanés.
     Paramètres : itemVar (ex. 'row'), itemIndex (ex. 'i'), serviceName (nom du champ caché). --}}
@php
    $itemVar = $itemVar ?? 'item';
    $itemIndex = $itemIndex ?? 'index';
    $serviceName = $serviceName ?? null;
@endphp
<div class="relative" data-service-picker
    @click.outside="if ({{ $itemVar }}.service_picker_open) { {{ $itemVar }}.service_picker_open = false; {{ $itemVar }}.service_search = ''; }">
    <label class="block text-xs font-medium text-gray-500 mb-1">Examen</label>

    {{-- Examen choisi : affiché dans le champ lui-même (doc/corrections-30-12-2026.md, D4).
         Un clic rouvre la recherche pour le remplacer ; la croix le retire. --}}
    <div x-show="{{ $itemVar }}.service_id && !{{ $itemVar }}.service_picker_open"
        class="mb-1 flex w-full items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 shadow-sm">
        <button type="button"
            @click="{{ $itemVar }}.service_search = ''; {{ $itemVar }}.service_picker_open = true; $nextTick(() => $el.closest('[data-service-picker]').querySelector('[data-service-search]').focus())"
            class="flex min-w-0 flex-1 items-center justify-between gap-3 text-left"
            :title="'Remplacer « ' + serviceLabelFor({{ $itemVar }}) + ' »'">
            <span class="truncate text-sm font-medium text-ink-900" x-text="serviceLabelFor({{ $itemVar }})"></span>
            <span class="shrink-0 text-xs text-ink-500" x-text="servicePriceLabel(selectedServiceFor({{ $itemVar }})) + ' FCFA'"></span>
        </button>
        <button type="button" @click="clearService({{ $itemIndex }})"
            class="shrink-0 text-ink-400 hover:text-danger" aria-label="Retirer l'examen">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>

    <div class="relative" x-show="!{{ $itemVar }}.service_id || {{ $itemVar }}.service_picker_open">
        <input type="text" data-service-search x-model="{{ $itemVar }}.service_search"
            :placeholder="{{ $itemVar }}.service_id ? 'Remplacer par… (nom ou code)' : 'Rechercher un examen (nom ou code)…'"
            @focus="{{ $itemVar }}.service_picker_open = true"
            @input="{{ $itemVar }}.service_picker_open = true"
            @keydown.enter.prevent="selectServiceFromSearch({{ $itemIndex }})"
            @keydown.escape="{{ $itemVar }}.service_picker_open = false; {{ $itemVar }}.service_search = ''"
            class="mb-1 w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 pr-8">
        <button type="button" x-show="{{ $itemVar }}.service_search"
            @click="{{ $itemVar }}.service_search = ''; {{ $itemVar }}.service_picker_open = true"
            class="absolute right-2 top-1/2 -translate-y-1/2 mb-1 text-xs text-gray-400 hover:text-gray-700"
            title="Effacer la recherche">✕</button>
    </div>

    @if ($serviceName)
        <input type="hidden" :name="{!! $serviceName !!}" :value="{{ $itemVar }}.service_id">
    @endif

    {{-- Résultats instantanés --}}
    <div x-show="{{ $itemVar }}.service_picker_open"
        class="absolute left-0 right-0 top-full z-40 mt-1 max-h-56 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg">
        <template x-for="s in serviceSearchResults({{ $itemVar }})" :key="s.id">
            <button type="button" @click="chooseService({{ $itemIndex }}, s)"
                class="w-full px-2 py-2 text-left hover:bg-blue-50 border-b border-gray-100 last:border-0">
                <div class="flex items-center justify-between gap-2">
                    <span class="truncate text-[11px] font-medium text-gray-800"
                        x-text="(s.code ? s.code + ' — ' : '') + s.name"></span>
                    <span class="shrink-0 text-[10px] text-gray-500"
                        x-text="servicePriceLabel(s) + ' FCFA'"></span>
                </div>
                <div class="text-[10px] text-gray-400" x-text="s.category_name || 'Autres prestations'"></div>
            </button>
        </template>

        <p x-show="serviceSearchResults({{ $itemVar }}).length === 0"
            class="px-2 py-3 text-center text-[11px] text-gray-400">Aucun service trouvé</p>

        <button type="button" @click="clearService({{ $itemIndex }})"
            class="w-full border-t border-gray-100 px-2 py-2 text-left text-[11px] text-gray-500 hover:bg-gray-50">
            — Personnalisé (sans service)
        </button>
    </div>

    @can('manage services')
    <div class="mt-1 flex items-center gap-2" x-show="{{ $itemVar }}.service_id">
        <button type="button" @click="openServiceEditor({{ $itemIndex }})"
            class="text-[11px] font-medium text-primary-700 hover:text-primary-900 underline">
            <span x-text="String(serviceDoneId) === String({{ $itemVar }}.service_id) ? '✓ Modifié' : '✎ Modifier'">✎ Modifier</span>
        </button>
        <button type="button" @click="openServiceTab({{ $itemIndex }})"
            class="text-[11px] font-medium text-gray-500 hover:text-gray-800 underline">↗ Nouvel onglet</button>
    </div>
    @endcan
</div>
