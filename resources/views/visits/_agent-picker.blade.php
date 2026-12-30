{{--
    Choix d'un seul employé (doc/corrections-30-12-2026.md, D1).
    Utilise l'état du formulaire parent : clientId, clientSearch, clientType,
    agents, selectedAgentIds et les méthodes de window.visitAgentPicker().
    $showGroupLink : lien vers la visite de groupe (création uniquement).
--}}
@php($showGroupLink = $showGroupLink ?? false)
<div>
    <div class="flex items-center justify-between gap-2">
        <label for="agent_search" class="block text-sm font-medium text-gray-700">Patient — employé de la société</label>
        @can('edit client')
            <button type="button" x-show="clientType === 'entreprise'" x-cloak
                @click="$dispatch('quick-agent-open', { clientId: clientId, clientName: clientSearch })"
                class="text-xs font-medium text-primary-700 hover:text-primary-900 underline">
                ＋ Employé
            </button>
        @endcan
    </div>

    <template x-if="selectedAgentIds.length">
        <input type="hidden" name="agent_ids[]" :value="selectedAgentIds[0]">
    </template>

    <div x-show="clientType === 'entreprise'" x-cloak class="relative mt-1" @click.outside="if (agentOpen) closeAgentList()">
        <input type="text" id="agent_search" autocomplete="off"
            x-model="agentSearch"
            @focus="agentOpen = true; $nextTick(() => $el.select())"
            @input="agentOpen = true"
            @keydown.enter.prevent="pickFirstAgent()"
            @keydown.escape="closeAgentList()"
            @keydown.tab="closeAgentList()"
            role="combobox" aria-autocomplete="list" :aria-expanded="agentOpen" aria-controls="agent_list"
            :placeholder="agents.length ? 'Rechercher un employé (nom ou matricule)…' : 'Aucun employé enregistré pour cette société'"
            class="block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm pr-10"
            :class="selectedAgentIds.length ? 'font-medium text-ink-900' : ''">
        <button type="button" x-show="selectedAgentIds.length" @click="clearAgent()"
            class="absolute inset-y-0 right-0 flex items-center pr-3 text-ink-400 hover:text-danger"
            aria-label="Retirer l'employé choisi">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>

        <div x-show="agentOpen" x-cloak id="agent_list" role="listbox"
            class="absolute z-50 mt-1 w-full overflow-auto rounded-lg border border-gray-200 bg-white shadow-lg max-h-64">
            <template x-for="a in agentMatches()" :key="a.id">
                <div role="option" @click="pickAgent(a)" :aria-selected="selectedAgentIds.includes(String(a.id))"
                    class="flex cursor-pointer items-center justify-between gap-3 border-b border-gray-100 px-4 py-2.5 last:border-0 hover:bg-primary-50"
                    :class="selectedAgentIds.includes(String(a.id)) ? 'bg-primary-50' : ''">
                    <span class="text-sm font-medium text-gray-900" x-text="a.name"></span>
                    <span x-show="a.matricule" class="text-xs text-ink-500" x-text="a.matricule"></span>
                </div>
            </template>
            <div x-show="agentHasMore()" class="px-4 py-2 text-xs text-ink-500">20 premiers résultats : précisez le nom ou le matricule.</div>
            <div x-show="!agentMatches().length" class="px-4 py-3 text-sm text-ink-500">
                <span x-text="agents.length ? 'Aucun employé ne correspond.' : 'Aucun employé enregistré.'"></span>
                @can('edit client')
                    <button type="button" class="link ml-1 font-medium"
                        @click="agentOpen = false; $dispatch('quick-agent-open', { clientId: clientId, clientName: clientSearch, name: agentQuery() })">
                        Ajouter un employé
                    </button>
                @endcan
            </div>
        </div>
    </div>

    @error('agent_ids')
        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
    @enderror

    <p x-show="clientType === 'entreprise'" x-cloak class="mt-1 text-xs text-ink-600">
        Facultatif. Une visite = un patient.
        @if ($showGroupLink)
            <a :href="'{{ route('visits.grouped.create') }}?client_id=' + encodeURIComponent(clientId)" class="link font-medium">Plusieurs employés ? Passer en visite de groupe</a>
        @endif
    </p>
    <p x-show="clientType !== 'entreprise'" class="mt-1 text-xs text-gray-400">
        <span x-text="clientId ? 'Patient particulier : aucun employé à choisir.' : 'Choisissez d\'abord le patient ou la société.'"></span>
    </p>
</div>
