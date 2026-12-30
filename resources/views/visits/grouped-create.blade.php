<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold text-xl text-gray-900 leading-tight">Nouvelle visite de groupe</h2>
                <p class="text-xs text-gray-500 mt-0.5">Campagne d'une entreprise : une visite et ses examens par employé.</p>
            </div>
            <x-visit-mode current="groupe" />
        </div>
    </x-slot>

    @php
        $defaultDate = old('default_date', now()->format('Y-m-d'));
        $selectedClient = $clients->firstWhere('id', old('client_id', request('client_id')));
        $clientOptions = $clients->map(fn ($c) => [
            'id' => (string) $c->id,
            'name' => $c->name,
            'display_type' => $c->display_type,
        ])->all();

        $defaultEntry = [
            'agent_id' => '',
            'beneficiary_name' => '',
            'visit_date' => $defaultDate,
            'status' => 'realisee',
            'objet' => '',
            'notes' => '',
            'discount_value' => '0',
            'patient_paid' => '0',
            'produit_alimentaire' => '',
            'numero_lot' => '',
            'origine_produit' => '',
            'date_prelevement' => '',
            'type_controle' => '',
            'statut_resultat' => '',
            'exam_items' => [[
                'designation_mode' => 'service',
                'service_id' => '',
                'description' => '',
                'quantity' => '1',
                'unit_price' => '',
                'discount_type' => 'pourcentage',
                'discount_value' => '0',
            ]],
        ];

        $initialEntries = old('assureds');
        if (!is_array($initialEntries) || !$initialEntries) {
            $initialEntries = [$defaultEntry];
        }
    @endphp

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-card rounded-2xl overflow-hidden">
                <form method="POST" action="{{ route('visits.grouped.store') }}" x-data="groupedVisitForm()" @quick-client-created.window="onClientCreated($event.detail)" @quick-contract-created.window="onContractCreated($event.detail)" @include('components.form-draft-attrs', ['formKey' => $formKey, 'draftMeta' => $draftMeta]) class="p-6 space-y-6">
                    @csrf
                    <x-form-draft-banner />

                    @if ($errors->any())
                        <div class="rounded-lg bg-red-50 border border-red-200 px-4 py-3">
                            <p class="text-sm font-medium text-red-700">Veuillez corriger les erreurs suivantes :</p>
                            <ul class="mt-1 list-disc list-inside text-sm text-red-600 space-y-1">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- En-tête commun du lot --}}
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <label for="client_id" class="block text-sm font-medium text-gray-700">Société *</label>
                                @can('create client')
                                    <button type="button"
                                        @click="$dispatch('quick-client-open', { type: 'entreprise', scope: 'grouped' })"
                                        class="text-xs font-medium text-primary-700 hover:text-primary-900 underline">
                                        ＋ Nouvelle société
                                    </button>
                                @endcan
                            </div>
                            <div class="relative mt-1" x-data="{ open: false }" @click.away="open = false">
                                <input type="text"
                                    x-model="clientSearch"
                                    @focus="open = true"
                                    @input="open = true"
                                    placeholder="Rechercher une société..."
                                    autocomplete="off"
                                    class="block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm pr-10">
                                <input type="hidden" name="client_id" :value="clientId">
                                <button type="button" @click="open = !open"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400">
                                    <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                                </button>
                                <div x-show="open" x-cloak
                                    class="absolute z-50 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-60 overflow-auto">
                                    <template x-for="c in filteredClients" :key="c.id">
                                        <div @click="selectClient(c); open = false"
                                            class="flex items-center justify-between px-4 py-2.5 hover:bg-blue-50 cursor-pointer border-b border-gray-100 last:border-0 transition">
                                            <span class="text-sm font-medium text-gray-900" x-text="c.name"></span>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800" x-text="c.display_type"></span>
                                        </div>
                                    </template>
                                    <div x-show="!filteredClients.length" class="px-4 py-3 text-sm text-gray-400">Aucune société trouvée.</div>
                                </div>
                            </div>
                            <p class="mt-1 text-xs text-gray-400">Seules les sociétés (entreprises) peuvent recevoir une prestation groupée.</p>
                        </div>
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <label for="contract_id" class="block text-sm font-medium text-gray-700">Prise en charge</label>
                                @can('edit client')
                                    <button type="button" x-show="clientId" @click="$dispatch('quick-contract-open', { clientId: clientId, clientName: clientSearch, scope: 'grouped' })"
                                        class="text-xs font-medium text-primary-700 hover:text-primary-900 underline">
                                        ＋ Nouveau contrat
                                    </button>
                                @endcan
                            </div>
                            <select name="insurance_contract_id" id="contract_id" x-model="selectedContractId"
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                <option value="">— Sans assurance —</option>
                                <template x-for="c in contracts" :key="c.id">
                                    <option :value="c.id" x-text="c.insurer + ' — ' + c.coverage_rate + '%'"></option>
                                </template>
                            </select>
                            <p class="mt-1 text-xs text-gray-400">Appliqué à chaque visite du lot.</p>
                        </div>
                        <div>
                            <label for="default_date" class="block text-sm font-medium text-gray-700">Date par défaut</label>
                            <input type="date" name="default_date" id="default_date" x-model="defaultDate"
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            <button type="button" @click="applyDefaultDateToAll()"
                                class="mt-2 text-xs font-medium text-primary-700 hover:text-primary-900 underline">
                                Appliquer cette date à tous les employés
                            </button>
                        </div>
                    </div>

                    <div class="border-t border-gray-100 pt-4">
                        <h3 class="text-base font-semibold text-gray-900">Agents / employés de la prestation</h3>
                        <p class="text-xs text-gray-500">Chaque carte crée une visite distincte pour un agent/employé, avec sa propre date et ses propres prestations.</p>
                    </div>

                    <div class="space-y-6">
                        <template x-for="(entry, ei) in entries" :key="entry._key">
                            <div class="border border-gray-200 rounded-2xl bg-gray-50 p-5 space-y-4">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div class="flex items-center gap-2">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-800" x-text="ei + 1"></span>
                                        <h4 class="text-sm font-semibold text-gray-900" x-text="entryLabel(entry)"></h4>
                                    </div>
                                    <button type="button" x-show="entries.length > 1" @click="removeEntry(ei)"
                                        class="text-xs text-red-600 hover:text-red-900 underline">
                                        Retirer cet agent/employé
                                    </button>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600 mb-1">Agent / employé *</label>
                                        <select x-model="entry.agentMode" @change="onAgentModeChange(entry)"
                                            class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                            <option value="">— Choisir un employé —</option>
                                            <template x-for="a in companyAgents" :key="a.id">
                                                <option :value="String(a.id)" x-text="a.name + (a.matricule ? ' (' + a.matricule + ')' : '')"></option>
                                            </template>
                                            <option value="free">Nom libre (hors référentiel)</option>
                                        </select>
                                        <input type="hidden" :name="'assureds[' + ei + '][agent_id]'" :value="entry.agentMode !== 'free' ? entry.agentMode : ''">
                                        <div x-show="entry.agentMode === 'free'" class="mt-2">
                                            <input type="text" x-model="entry.beneficiary_name" :disabled="entry.agentMode !== 'free'"
                                                :name="'assureds[' + ei + '][beneficiary_name]'"
                                                placeholder="Nom de l'employé..."
                                                class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                        </div>
                                        <p x-show="clientId && !companyAgents.length" class="mt-1 text-[11px] text-gray-400">
                                            Aucun agent/employé référencé pour cette société — utilisez « Nom libre ».
                                        </p>
                                        @can('edit client')
                                        <button type="button" x-show="clientId" @click="entry.newAgentOpen = !entry.newAgentOpen"
                                            class="mt-2 text-xs font-medium text-primary-700 hover:text-primary-900 underline">
                                            + Créer un agent de la société
                                        </button>
                                        @endcan
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600 mb-1">Date de la prestation *</label>
                                        <input type="date" x-model="entry.visit_date" :name="'assureds[' + ei + '][visit_date]'" required
                                            class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600 mb-1">Statut *</label>
                                        <select x-model="entry.status" :name="'assureds[' + ei + '][status]'" required
                                            class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                            <option value="realisee">Réalisée</option>
                                            <option value="planifiee">Planifiée</option>
                                            <option value="annulee">Annulée</option>
                                            <option value="absent">Absent</option>
                                        </select>
                                    </div>
                                </div>

                                @can('edit client')
                                <div x-show="clientId && entry.newAgentOpen" x-cloak class="rounded-xl border border-blue-200 bg-blue-50 p-4 space-y-3">
                                    <div class="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <p class="text-xs font-semibold text-blue-900">Nouvel agent pour <span x-text="clientSearch || 'la société sélectionnée'"></span></p>
                                            <p class="text-[11px] text-blue-800">L’agent est créé dans cette société puis sélectionné sur cette carte, sans perdre la saisie en cours.</p>
                                        </div>
                                        <button type="button" @click="closeNewAgent(entry)" class="text-xs text-gray-500 hover:text-gray-700 underline">Fermer</button>
                                    </div>
                                    <div class="space-y-3" @keydown.enter.prevent="createAgent(entry)">
                                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                            <div>
                                                <label class="block text-xs font-medium text-gray-600 mb-1">Nom de l'agent *</label>
                                                <input type="text" x-model="entry.newAgent.name" :disabled="entry.savingAgent"
                                                    placeholder="Ex : MOKO Jean"
                                                    class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                            </div>
                                            <div>
                                                <label class="block text-xs font-medium text-gray-600 mb-1">Matricule</label>
                                                <input type="text" x-model="entry.newAgent.matricule" :disabled="entry.savingAgent"
                                                    placeholder="Ex : MOKO-004"
                                                    class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                            </div>
                                            <div>
                                                <label class="block text-xs font-medium text-gray-600 mb-1">Téléphone</label>
                                                <input type="text" x-model="entry.newAgent.phone" :disabled="entry.savingAgent"
                                                    placeholder="Ex : +242 06 000 0000"
                                                    class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                            </div>
                                        </div>
                                        <p x-show="entry.newAgentError" x-text="entry.newAgentError" class="text-xs text-red-600"></p>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <button type="button" @click="createAgent(entry)" :disabled="entry.savingAgent"
                                                class="bg-primary-600 hover:bg-primary-700 text-white text-xs font-medium px-3 py-1.5 rounded-lg">
                                                <span x-text="entry.savingAgent ? 'Ajout...' : 'Ajouter et sélectionner'"></span>
                                            </button>
                                            <button type="button" @click="closeNewAgent(entry)" :disabled="entry.savingAgent"
                                                class="text-xs text-gray-600 hover:text-gray-900 px-3 py-1.5">Annuler</button>
                                        </div>
                                    </div>
                                </div>
                                @endcan

                                {{-- Prestations de cet employé --}}
                                <div>
                                    <div class="flex items-center justify-between mb-2">
                                        <label class="block text-xs font-medium text-gray-700">Prestations / examens de cet employé</label>
                                        <button type="button" @click="addExamRow(entry)"
                                            class="inline-flex items-center gap-1 bg-primary-50 text-primary-700 hover:bg-primary-100 text-xs font-medium px-3 py-1.5 rounded-lg transition">
                                            + Ajouter une ligne
                                        </button>
                                    </div>
                                    <div class="overflow-visible border border-gray-200 rounded-lg bg-white">
                                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                                            <thead class="bg-gray-50">
                                                <tr>
                                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Prestation</th>
                                                    <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase w-20">Qté</th>
                                                    <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase w-28">Prix unit.</th>
                                                    <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase w-24">Remise %</th>
                                                    <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase w-28">Net</th>
                                                    <th class="px-3 py-2 w-10"></th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-gray-200">
                                                <template x-for="(row, ri) in entry.exam_items" :key="ri">
                                                    <tr>
                                                        <td class="px-3 py-2 align-top">
                                                            <template x-if="row.designation_mode === 'service'">
                                                                <div class="relative" @click.outside="row.service_picker_open = false">
                                                                    <input type="text" x-model="row.service_search"
                                                                        @focus="row.service_picker_open = true"
                                                                        @input="row.service_picker_open = true"
                                                                        @keydown.enter.prevent="selectServiceFromResults(ei, ri)"
                                                                        @keydown.escape="row.service_picker_open = false; row.service_search = ''"
                                                                        placeholder="Rechercher un service (nom ou code)..."
                                                                        autocomplete="off"
                                                                        class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                                                    <input type="hidden" :name="'assureds[' + ei + '][exam_items][' + ri + '][service_id]'" :value="row.service_id">
                                                                    <input type="hidden" :name="'assureds[' + ei + '][exam_items][' + ri + '][description]'" :value="row.description">
                                                                    <input type="hidden" :name="'assureds[' + ei + '][exam_items][' + ri + '][designation_mode]'" value="service">
                                                                    <div x-show="row.service_id" class="mt-1 rounded-lg border border-blue-200 bg-blue-50 px-2 py-1 text-[11px] text-blue-800 flex items-center justify-between gap-2">
                                                                        <span class="truncate" x-text="selectedServiceFor(row)?.name || row.description"></span>
                                                                        <button type="button" @click="clearSelectedService(ei, ri)" class="shrink-0 text-primary-700 hover:text-primary-900" title="Changer de service">✕</button>
                                                                    </div>
                                                                    @can('manage services')
                                                                    <div x-show="row.service_id" class="mt-1 flex items-center gap-2">
                                                                        <button type="button" @click="openServiceEditor(pickerIndex(ei, ri))"
                                                                            class="text-[11px] font-medium text-primary-700 hover:text-primary-900 underline">
                                                                            <span x-text="String(serviceDoneId) === String(row.service_id) ? '✓ Modifié' : '✎ Modifier'">✎ Modifier</span>
                                                                        </button>
                                                                        <button type="button" @click="openServiceTab(pickerIndex(ei, ri))"
                                                                            class="text-[11px] font-medium text-gray-500 hover:text-gray-800 underline">↗ Nouvel onglet</button>
                                                                    </div>
                                                                    @endcan
                                                                    <div x-show="row.service_picker_open" x-cloak
                                                                        class="absolute left-0 right-0 top-full z-40 mt-1 max-h-56 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg">
                                                                        <template x-for="s in serviceResultsFor(row)" :key="s.id">
                                                                            <button type="button" @click="selectService(ei, ri, s)"
                                                                                class="w-full px-3 py-2 text-left hover:bg-blue-50 border-b border-gray-100 last:border-0">
                                                                                <div class="flex items-center justify-between gap-2">
                                                                                    <span class="truncate text-xs font-medium text-gray-800" x-text="(s.code ? s.code + ' — ' : '') + s.name"></span>
                                                                                    <span class="shrink-0 text-[10px] text-gray-500" x-text="fmt(s.price) + ' FCFA'"></span>
                                                                                </div>
                                                                                <div class="text-[10px] text-gray-400" x-text="s.category_name || 'Autres prestations'"></div>
                                                                            </button>
                                                                        </template>
                                                                        <p x-show="serviceResultsFor(row).length === 0" class="px-3 py-3 text-center text-[11px] text-gray-400">Aucun service trouvé</p>
                                                                        <button type="button" @click="setRowMode(ei, ri, 'libre')"
                                                                            class="w-full border-t border-gray-100 px-3 py-2 text-left text-[11px] text-gray-500 hover:bg-gray-50">
                                                                            — Saisir un libellé libre
                                                                        </button>
                                                                    </div>
                                                                </div>
                                                            </template>
                                                            <template x-if="row.designation_mode === 'libre'">
                                                                <div class="space-y-1">
                                                                    <input type="text" x-model="row.description"
                                                                        :name="'assureds[' + ei + '][exam_items][' + ri + '][description]'"
                                                                        placeholder="Désignation libre / n° de ticket *"
                                                                        class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                                                    <input type="hidden" :name="'assureds[' + ei + '][exam_items][' + ri + '][designation_mode]'" value="libre">
                                                                    <button type="button" @click="setRowMode(ei, ri, 'service')"
                                                                        class="text-[11px] font-medium text-primary-700 hover:text-primary-900 underline">
                                                                        Choisir un service
                                                                    </button>
                                                                </div>
                                                            </template>
                                                        </td>
                                                        <td class="px-3 py-2 align-top">
                                                            <input type="number" step="0.01" min="0.01" x-model.number="row.quantity"
                                                                :name="'assureds[' + ei + '][exam_items][' + ri + '][quantity]'"
                                                                class="w-full text-right rounded-lg border-gray-300 shadow-sm text-sm">
                                                        </td>
                                                        <td class="px-3 py-2 align-top">
                                                            <input type="number" step="0.01" min="0" x-model.number="row.unit_price"
                                                                :name="'assureds[' + ei + '][exam_items][' + ri + '][unit_price]'"
                                                                class="w-full text-right rounded-lg border-gray-300 shadow-sm text-sm">
                                                        </td>
                                                        <td class="px-3 py-2 align-top">
                                                            <input type="number" step="0.01" min="0" max="100" x-model.number="row.discount_value"
                                                                :name="'assureds[' + ei + '][exam_items][' + ri + '][discount_value]'"
                                                                class="w-full text-right rounded-lg border-gray-300 shadow-sm text-sm">
                                                            <input type="hidden" :name="'assureds[' + ei + '][exam_items][' + ri + '][discount_type]'" value="pourcentage">
                                                        </td>
                                                        <td class="px-3 py-2 align-top text-right font-medium text-gray-900 text-sm" x-text="fmt(lineNet(row))"></td>
                                                        <td class="px-3 py-2 align-top text-right">
                                                            <button type="button" @click="removeExamRow(entry, ri)" class="text-red-400 hover:text-red-600 text-xs" title="Supprimer la ligne">✕</button>
                                                        </td>
                                                    </tr>
                                                </template>
                                                <tr x-show="!entry.exam_items.length">
                                                    <td colspan="6" class="px-3 py-6 text-center text-gray-400 text-sm">Aucune prestation ajoutée.</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                {{-- Contrôle alimentaire propre à cet employé --}}
                                <div class="rounded-xl border border-emerald-100 bg-emerald-50/50 p-4 space-y-3">
                                    <label class="inline-flex cursor-pointer items-start gap-2 text-xs font-medium text-emerald-800">
                                        <input type="checkbox" x-model="entry.is_alimentaire"
                                            class="mt-0.5 rounded border-gray-300 text-emerald-600 focus:ring-primary-500">
                                        <span>
                                            <span class="block font-semibold">Contrôle alimentaire pour cet employé</span>
                                            <span class="block font-normal text-emerald-700">Active les informations produit et les champs de résultat.</span>
                                        </span>
                                    </label>
                                    <div x-show="entry.is_alimentaire" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                        <div>
                                            <label class="block text-xs font-medium text-gray-600 mb-1">Produit alimentaire</label>
                                            <input type="text" x-model="entry.produit_alimentaire" :disabled="!entry.is_alimentaire"
                                                :name="'assureds[' + ei + '][produit_alimentaire]'" placeholder="Ex : Eau minérale, lait, viande..."
                                                class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-600 mb-1">Numéro de lot</label>
                                            <input type="text" x-model="entry.numero_lot" :disabled="!entry.is_alimentaire"
                                                :name="'assureds[' + ei + '][numero_lot]'" placeholder="Ex : LOT-2026-045"
                                                class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-600 mb-1">Origine du produit</label>
                                            <input type="text" x-model="entry.origine_produit" :disabled="!entry.is_alimentaire"
                                                :name="'assureds[' + ei + '][origine_produit]'" placeholder="Ex : Brasseur de Brazzaville"
                                                class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-600 mb-1">Date de prélèvement</label>
                                            <input type="date" x-model="entry.date_prelevement" :disabled="!entry.is_alimentaire"
                                                :name="'assureds[' + ei + '][date_prelevement]'"
                                                class="w-full rounded-lg border-gray-300 shadow-sm text-sm">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-600 mb-1">Type de contrôle</label>
                                            <select x-model="entry.type_controle" :disabled="!entry.is_alimentaire"
                                                :name="'assureds[' + ei + '][type_controle]'"
                                                class="w-full rounded-lg border-gray-300 shadow-sm text-sm">
                                                <option value="">— Sélectionner —</option>
                                                <option value="routine">Routine</option>
                                                <option value="surveillance">Surveillance</option>
                                                <option value="plainte">Plainte</option>
                                                <option value="certification">Certification</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-gray-600 mb-1">Résultat global</label>
                                            <select x-model="entry.statut_resultat" :disabled="!entry.is_alimentaire"
                                                :name="'assureds[' + ei + '][statut_resultat]'"
                                                class="w-full rounded-lg border-gray-300 shadow-sm text-sm">
                                                <option value="">— Sélectionner —</option>
                                                <option value="en_attente">En attente</option>
                                                <option value="conforme">Conforme</option>
                                                <option value="non_conforme">Non conforme</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                {{-- Options propres à cet employé --}}
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600 mb-1">Objet de la prestation</label>
                                        <input type="text" x-model="entry.objet" :name="'assureds[' + ei + '][objet]'" placeholder="Ex : Bilan annuel"
                                            class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600 mb-1">Remise globale (%)</label>
                                        <input type="number" step="0.01" min="0" max="100" x-model.number="entry.discount_value"
                                            :name="'assureds[' + ei + '][discount_value]'"
                                            class="w-full rounded-lg border-gray-300 shadow-sm text-sm">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">Notes</label>
                                    <input type="text" x-model="entry.notes" :name="'assureds[' + ei + '][notes]'" placeholder="Notes internes (facultatif)"
                                        class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                </div>

                                {{-- Totaux de la carte --}}
                                <div class="flex flex-wrap items-end justify-between gap-3 border-t border-gray-200 pt-3">
                                    <p class="text-xs text-gray-500">Totaux calculés pour cet employé.</p>
                                    <div class="w-72 space-y-1 text-sm">
                                        <div class="flex justify-between">
                                            <span class="text-gray-500">Sous-total :</span>
                                            <span class="font-medium" x-text="fmt(entrySubtotal(entry)) + ' FCFA'"></span>
                                        </div>
                                        <div class="flex justify-between" x-show="entryDiscount(entry) > 0">
                                            <span class="text-red-600">Remise :</span>
                                            <span class="text-red-600 font-medium" x-text="'- ' + fmt(entryDiscount(entry)) + ' FCFA'"></span>
                                        </div>
                                        <div class="flex justify-between border-t border-gray-300 pt-1">
                                            <span class="font-semibold">Total :</span>
                                            <span class="font-bold text-lg" x-text="fmt(entryTotal(entry)) + ' FCFA'"></span>
                                        </div>
                                        <div class="flex justify-between text-blue-600" x-show="selectedContractId">
                                            <span>Part assurance (<span x-text="coverageRate()"></span>%) :</span>
                                            <span class="font-medium" x-text="fmt(entryInsurance(entry)) + ' FCFA'"></span>
                                        </div>
                                        <div class="flex justify-between text-orange-600" x-show="selectedContractId">
                                            <span>Ticket modérateur :</span>
                                            <span class="font-bold" x-text="fmt(entryPatient(entry)) + ' FCFA'"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" @click="addEntry()"
                                class="inline-flex items-center gap-1 bg-primary-50 text-primary-700 hover:bg-primary-100 text-xs font-medium px-3 py-1.5 rounded-lg transition">
                                + Ajouter un agent/employé
                            </button>
                            <button type="button" x-show="entries.length > 1" @click="applyFirstEntryPrestations()"
                                class="inline-flex items-center gap-1 rounded-lg bg-gray-100 px-3 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-200">
                                Appliquer les prestations du 1er employé à tous
                            </button>
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <div class="w-72 space-y-1 text-sm">
                            <div class="flex justify-between border-t border-gray-300 pt-1">
                                <span class="font-semibold">Total du lot (<span x-text="entries.length"></span> employé(s)) :</span>
                                <span class="font-bold text-lg" x-text="fmt(lotTotal) + ' FCFA'"></span>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-4">
                        <a href="{{ route('visits.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Annuler</a>
                        <button type="submit" class="btn btn-primary">
                            Enregistrer la visite de groupe
                        </button>
                    </div>

                    {{-- Entrée dans la fenêtre enregistre le service, jamais la visite. --}}
                    <div @keydown.enter="if ($event.target.tagName === 'INPUT') { $event.preventDefault(); saveServiceEditor(); }">
                        @include('components.service-picker-modal')
                    </div>
                </form>
            </div>
        </div>
    </div>

    @can('create client')
        <x-quick-client-modal :types="['entreprise']" title="Nouvelle société" />
    @endcan
    @can('edit client')
        <x-quick-contract-modal :insurers="$insurers" />
    @endcan

    <script>
        function groupedVisitForm() {
            const rawEntries = @json($initialEntries);
            const initialRawEntries = Array.isArray(rawEntries) ? rawEntries : Object.values(rawEntries || {});
            const defaultDate = @json($defaultDate);
            const initialClientId = @json((string) old('client_id', request('client_id', '')));
            const initialContractId = @json((string) old('insurance_contract_id', ''));
            const initialClientSearch = @json($selectedClient?->name ?? '');
            const clientOptions = @json($clientOptions);
            const serviceOptions = @json($serviceOptions);
            const clientsApiUrl = @json(route('invoices.api.client', ['client' => '__ID__']));
            const agentsApiUrl = @json(route('visits.grouped.agents.store'));

            let nextKey = 1;

            function emptyRow() {
                return {
                    service_id: '',
                    service_search: '',
                    service_picker_open: false,
                    designation_mode: 'service',
                    description: '',
                    quantity: '1',
                    unit_price: '',
                    discount_type: 'pourcentage',
                    discount_value: '0',
                };
            }

            function normalizeRow(raw) {
                raw = raw || {};
                const hasService = raw.service_id !== undefined && raw.service_id !== null && String(raw.service_id) !== '';
                return {
                    ...emptyRow(),
                    service_id: hasService ? String(raw.service_id) : '',
                    designation_mode: raw.designation_mode || (hasService ? 'service' : 'libre'),
                    description: raw.description || '',
                    quantity: raw.quantity ?? '1',
                    unit_price: raw.unit_price ?? '',
                    discount_type: 'pourcentage',
                    discount_value: raw.discount_value ?? '0',
                };
            }

            function normalizeEntry(raw) {
                raw = raw || {};
                const rawItems = raw.exam_items && Object.keys(raw.exam_items).length
                    ? Object.values(raw.exam_items)
                    : [emptyRow()];
                const rawAgent = raw.agent_id !== undefined && raw.agent_id !== null ? String(raw.agent_id) : '';
                const hasFreeName = (raw.beneficiary_name || '').trim() !== '';
                return {
                    _key: nextKey++,
                    agentMode: rawAgent !== '' ? rawAgent : (hasFreeName ? 'free' : ''),
                    beneficiary_name: raw.beneficiary_name || '',
                    visit_date: raw.visit_date || defaultDate,
                    status: raw.status || 'realisee',
                    objet: raw.objet || '',
                    notes: raw.notes || '',
                    discount_value: raw.discount_value ?? '0',
                    patient_paid: raw.patient_paid ?? '0',
                    is_alimentaire: !!(raw.produit_alimentaire || raw.numero_lot || raw.origine_produit || raw.date_prelevement || raw.type_controle || raw.statut_resultat
                        || rawItems.some(item => item.service_id && serviceOptions.some(s => String(s.id) === String(item.service_id) && s.is_alimentaire))),
                    produit_alimentaire: raw.produit_alimentaire || '',
                    numero_lot: raw.numero_lot || '',
                    origine_produit: raw.origine_produit || '',
                    date_prelevement: raw.date_prelevement || '',
                    type_controle: raw.type_controle || '',
                    statut_resultat: raw.statut_resultat || '',
                    newAgentOpen: false,
                    newAgent: { name: '', matricule: '', phone: '' },
                    newAgentError: '',
                    savingAgent: false,
                    exam_items: rawItems.map(normalizeRow),
                };
            }

            return {
                clientId: initialClientId,
                clientSearch: initialClientSearch,
                selectedContractId: initialContractId,
                defaultDate: defaultDate,
                clients: clientOptions,
                contracts: [],
                companyAgents: [],
                entries: initialRawEntries.map(normalizeEntry),
                ...servicePickerMixin(
                    serviceOptions,
                    @json(route('services.options')),
                    @json(route('services.quick-update', ['service' => '__ID__'])),
                    @json(route('services.edit', ['service' => '__ID__'])),
                    @json(csrf_token()),
                    { keepManualPrice: true }
                ),
                // Le code partagé attend une seule liste : les lignes de tous les employés à la suite.
                pickerItems() {
                    return this.entries.flatMap(entry => entry.exam_items || []);
                },
                pickerIndex(entryIndex, rowIndex) {
                    return this.entries.slice(0, entryIndex).reduce((n, entry) => n + (entry.exam_items || []).length, 0) + rowIndex;
                },
                clientsApiUrl: clientsApiUrl,
                agentsApiUrl: agentsApiUrl,
                ...autoDraft({
                    formKey: @json($formKey),
                    collect() {
                        const f = window.formDraftFields;
                        return {
                            clientId: f.str(this.clientId),
                            clientSearch: f.str(this.clientSearch),
                            selectedContractId: f.str(this.selectedContractId),
                            defaultDate: f.str(this.defaultDate),
                            entries: (Array.isArray(this.entries) ? this.entries : []).map(entry => ({
                                agentMode: f.str(entry.agentMode),
                                beneficiary_name: f.str(entry.beneficiary_name),
                                visit_date: f.str(entry.visit_date),
                                status: f.str(entry.status),
                                objet: f.str(entry.objet),
                                notes: f.str(entry.notes),
                                discount_value: f.str(entry.discount_value),
                                patient_paid: f.str(entry.patient_paid),
                                is_alimentaire: !!entry.is_alimentaire,
                                produit_alimentaire: f.str(entry.produit_alimentaire),
                                numero_lot: f.str(entry.numero_lot),
                                origine_produit: f.str(entry.origine_produit),
                                date_prelevement: f.str(entry.date_prelevement),
                                type_controle: f.str(entry.type_controle),
                                statut_resultat: f.str(entry.statut_resultat),
                                exam_items: (Array.isArray(entry.exam_items) ? entry.exam_items : []).map(row => ({
                                    service_id: f.str(row.service_id),
                                    service_search: f.str(row.service_search),
                                    designation_mode: f.str(row.designation_mode || 'service'),
                                    description: f.str(row.description),
                                    quantity: f.str(row.quantity ?? '1'),
                                    unit_price: f.str(row.unit_price),
                                    discount_type: f.str(row.discount_type || 'pourcentage'),
                                    discount_value: f.str(row.discount_value ?? '0'),
                                })),
                            })),
                        };
                    },
                    async apply(payload) {
                        const f = window.formDraftFields;
                        const rowTemplate = { service_id: '', service_search: '', designation_mode: 'service', description: '', quantity: '1', unit_price: '', discount_type: 'pourcentage', discount_value: '0' };
                        const allowedStatus = ['realisee', 'planifiee', 'annulee', 'absent'];
                        this.clientId = f.str(payload.clientId);
                        const clientOption = this.clients.find(c => String(c.id) === String(this.clientId));
                        this.clientSearch = f.str(payload.clientSearch) || (clientOption ? clientOption.name : '');
                        this.selectedContractId = f.str(payload.selectedContractId);
                        this.defaultDate = f.str(payload.defaultDate) || defaultDate;
                        const rawEntries = Array.isArray(payload.entries) ? payload.entries : [];
                        const mapped = rawEntries.filter(f.isPlainObject).map(entry => {
                            const raw = {
                                agent_id: entry.agentMode === 'free' ? '' : f.str(entry.agentMode),
                                beneficiary_name: f.str(entry.beneficiary_name),
                                visit_date: f.str(entry.visit_date) || this.defaultDate,
                                status: allowedStatus.includes(entry.status) ? entry.status : 'realisee',
                                objet: f.str(entry.objet),
                                notes: f.str(entry.notes),
                                discount_value: f.str(entry.discount_value ?? '0'),
                                patient_paid: f.str(entry.patient_paid ?? '0'),
                                produit_alimentaire: f.str(entry.produit_alimentaire),
                                numero_lot: f.str(entry.numero_lot),
                                origine_produit: f.str(entry.origine_produit),
                                date_prelevement: f.str(entry.date_prelevement),
                                type_controle: f.str(entry.type_controle),
                                statut_resultat: f.str(entry.statut_resultat),
                                exam_items: f.normalizeItems(entry.exam_items, rowTemplate),
                            };
                            const normalized = normalizeEntry(raw);
                            if (entry.agentMode === 'free') normalized.agentMode = 'free';
                            if (typeof entry.is_alimentaire === 'boolean') normalized.is_alimentaire = entry.is_alimentaire;
                            return normalized;
                        });
                        this.entries = mapped.length ? mapped : [this.makeEntry()];
                        if (this.clientId) {
                            try { await this.loadClientData(); } catch (e) {}
                        } else {
                            this.contracts = [];
                            this.companyAgents = [];
                        }
                        const desiredContract = f.str(payload.selectedContractId);
                        this.selectedContractId = desiredContract && this.contracts.some(c => String(c.id) === desiredContract) ? desiredContract : '';
                        this.entries.forEach(entry => {
                            if (entry.agentMode && entry.agentMode !== 'free' && !this.companyAgents.some(a => String(a.id) === String(entry.agentMode))) {
                                entry.agentMode = '';
                            }
                        });
                    },
                }),

                get filteredClients() {
                    const q = (this.clientSearch || '').toLowerCase().trim();
                    if (!q) return this.clients;
                    return this.clients.filter(c =>
                        c.name.toLowerCase().includes(q) || (c.display_type || '').toLowerCase().includes(q)
                    );
                },

                get coverage() {
                    return this.contracts.find(c => String(c.id) === String(this.selectedContractId)) || null;
                },

                coverageRate() {
                    return this.coverage ? (parseFloat(this.coverage.coverage_rate) || 0) : 0;
                },

                entryLabel(entry) {
                    if (entry.agentMode === 'free') return entry.beneficiary_name || 'Nom libre';
                    const agent = this.companyAgents.find(a => String(a.id) === String(entry.agentMode));
                    if (agent) return agent.name + (agent.matricule ? ' (' + agent.matricule + ')' : '');
                    return 'Nouvel employé';
                },

                makeEntry() {
                    return normalizeEntry({
                        visit_date: this.defaultDate,
                        status: 'realisee',
                        exam_items: [emptyRow()],
                    });
                },

                addEntry() {
                    this.entries.push(this.makeEntry());
                },

                applyFirstEntryPrestations() {
                    const source = this.entries[0];
                    if (!source || this.entries.length < 2) return;
                    const sourceRows = JSON.parse(JSON.stringify(source.exam_items || []));
                    this.entries.slice(1).forEach(entry => {
                        entry.exam_items = sourceRows.map(row => ({
                            ...row,
                            service_search: '',
                            service_picker_open: false,
                        }));
                        entry.discount_value = source.discount_value;
                    });
                },

                removeEntry(index) {
                    if (this.entries.length > 1) this.entries.splice(index, 1);
                },

                applyDefaultDateToAll() {
                    this.entries.forEach(entry => { entry.visit_date = this.defaultDate; });
                },

                onAgentModeChange(entry) {
                    if (entry.agentMode !== 'free') entry.beneficiary_name = '';
                },

                closeNewAgent(entry) {
                    if (entry.savingAgent) return;
                    entry.newAgentOpen = false;
                    entry.newAgentError = '';
                },

                async createAgent(entry) {
                    if (entry.savingAgent) return;
                    entry.newAgentError = '';
                    if (!this.clientId) {
                        entry.newAgentError = 'Sélectionnez d’abord une société.';
                        return;
                    }
                    const name = (entry.newAgent.name || '').trim();
                    if (!name) {
                        entry.newAgentError = 'Le nom de l’agent est obligatoire.';
                        return;
                    }
                    const requestedClientId = this.clientId;
                    entry.savingAgent = true;
                    try {
                        const response = await fetch(this.agentsApiUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                            },
                            body: JSON.stringify({
                                client_id: this.clientId,
                                name: name,
                                matricule: (entry.newAgent.matricule || '').trim() || null,
                                phone: (entry.newAgent.phone || '').trim() || null,
                            }),
                        });
                        const data = await response.json().catch(() => ({}));
                        if (!response.ok) {
                            if (response.status === 422 && data.errors) {
                                const first = Object.values(data.errors)[0];
                                entry.newAgentError = Array.isArray(first) ? first[0] : 'Champs invalides.';
                            } else {
                                entry.newAgentError = data.message || 'Impossible de créer l’agent.';
                            }
                            return;
                        }
                        if (String(this.clientId) !== String(requestedClientId)) return;
                        const agent = data.agent;
                        if (!agent) {
                            entry.newAgentError = 'Réponse inattendue du serveur.';
                            return;
                        }
                        this.companyAgents.push(agent);
                        entry.agentMode = String(agent.id);
                        entry.beneficiary_name = '';
                        entry.newAgent = { name: '', matricule: '', phone: '' };
                        entry.newAgentOpen = false;
                    } catch (e) {
                        entry.newAgentError = 'Impossible de joindre le serveur.';
                    } finally {
                        entry.savingAgent = false;
                    }
                },

                addExamRow(entry) {
                    entry.exam_items.push(emptyRow());
                },

                removeExamRow(entry, index) {
                    entry.exam_items.splice(index, 1);
                },

                selectedServiceFor(row) {
                    if (!row || !row.service_id) return null;
                    return this.serviceOptions.find(s => String(s.id) === String(row.service_id)) || null;
                },

                serviceResultsFor(row) {
                    const q = ((row && row.service_search) || '').toLowerCase().trim();
                    if (!q) return this.serviceOptions;
                    return this.serviceOptions.filter(s =>
                        (s.name || '').toLowerCase().includes(q) || (s.code || '').toLowerCase().includes(q)
                    );
                },

                selectService(entryIndex, rowIndex, service) {
                    const entry = this.entries[entryIndex];
                    const row = entry && entry.exam_items[rowIndex];
                    if (!row || !service) return;
                    row.service_id = String(service.id);
                    row.designation_mode = 'service';
                    row.description = service.name || '';
                    row.unit_price = Number(service.price) || 0;
                    row.service_search = '';
                    row.service_picker_open = false;
                    if (service.is_alimentaire) entry.is_alimentaire = true;
                },

                selectServiceFromResults(entryIndex, rowIndex) {
                    const row = this.entries[entryIndex] && this.entries[entryIndex].exam_items[rowIndex];
                    if (!row) return;
                    const results = this.serviceResultsFor(row);
                    if (results.length) this.selectService(entryIndex, rowIndex, results[0]);
                },

                clearSelectedService(entryIndex, rowIndex) {
                    const row = this.entries[entryIndex] && this.entries[entryIndex].exam_items[rowIndex];
                    if (!row) return;
                    row.service_id = '';
                    row.description = '';
                    row.unit_price = '';
                    row.service_search = '';
                    row.service_picker_open = true;
                },

                setRowMode(entryIndex, rowIndex, mode) {
                    const row = this.entries[entryIndex] && this.entries[entryIndex].exam_items[rowIndex];
                    if (!row) return;
                    row.designation_mode = mode === 'libre' ? 'libre' : 'service';
                    row.service_picker_open = false;
                    row.service_search = '';
                    if (row.designation_mode === 'libre') {
                        row.service_id = '';
                        row.description = '';
                        row.unit_price = '';
                    } else {
                        row.description = '';
                    }
                },

                lineTotal(row) {
                    return (parseFloat(row.quantity) || 0) * (parseFloat(row.unit_price) || 0);
                },

                lineNet(row) {
                    const total = this.lineTotal(row);
                    const pct = parseFloat(row.discount_value) || 0;
                    return Math.max(0, total - total * pct / 100);
                },

                entrySubtotal(entry) {
                    return (entry.exam_items || []).reduce((sum, row) => sum + this.lineNet(row), 0);
                },

                entryDiscount(entry) {
                    return this.entrySubtotal(entry) * (parseFloat(entry.discount_value) || 0) / 100;
                },

                entryTotal(entry) {
                    return Math.max(0, this.entrySubtotal(entry) - this.entryDiscount(entry));
                },

                entryInsurance(entry) {
                    if (!this.selectedContractId) return 0;
                    return this.entryTotal(entry) * this.coverageRate() / 100;
                },

                entryPatient(entry) {
                    return this.entryTotal(entry) - this.entryInsurance(entry);
                },

                get lotTotal() {
                    return this.entries.reduce((sum, entry) => sum + this.entryTotal(entry), 0);
                },

                fmt(n) {
                    return (Number(n) || 0).toLocaleString('fr-FR', { maximumFractionDigits: 2 });
                },

                selectClient(c) {
                    if (String(this.clientId) === String(c.id)) return;
                    this.clientId = String(c.id);
                    this.clientSearch = c.name;
                    this.selectedContractId = '';
                    this.contracts = [];
                    this.companyAgents = [];
                    this.entries = [this.makeEntry()];
                    this.loadClientData();
                },

                onClientCreated(client) {
                    if (!client || !client.id) return;
                    if (client.scope && client.scope !== 'grouped') return;
                    if (client.type !== 'entreprise') return;

                    const option = {
                        id: String(client.id),
                        name: client.name,
                        type: client.type,
                        display_type: client.display_type || 'Entreprise',
                    };
                    if (!this.clients.some(c => String(c.id) === option.id)) {
                        this.clients.push(option);
                    }
                    this.selectClient(option);
                },

                onContractCreated(detail) {
                    if (!detail || !detail.contract) return;
                    if (detail.scope && detail.scope !== 'grouped') return;
                    if (String(detail.clientId) !== String(this.clientId)) return;

                    const contract = detail.contract;
                    if (!this.contracts.some(c => String(c.id) === String(contract.id))) {
                        this.contracts.push({
                            id: String(contract.id),
                            insurer: contract.insurer || 'Assureur',
                            coverage_rate: contract.coverage_rate,
                            is_active: contract.is_active,
                        });
                    }
                    this.selectedContractId = String(contract.id);
                },

                loadClientData() {
                    const requestedId = this.clientId;
                    if (!requestedId) {
                        this.contracts = [];
                        this.companyAgents = [];
                        return Promise.resolve();
                    }
                    const url = this.clientsApiUrl.replace('__ID__', encodeURIComponent(requestedId));
                    return fetch(url, { headers: { Accept: 'application/json' } })
                        .then(r => {
                            if (!r.ok) throw new Error('load');
                            return r.json();
                        })
                        .then(d => {
                            if (String(this.clientId) !== String(requestedId)) return;
                            const loadedAgents = (d.client && d.client.agents) || [];
                            const mergedAgents = loadedAgents.slice();
                            this.companyAgents.forEach(a => {
                                if (!mergedAgents.some(m => String(m.id) === String(a.id))) mergedAgents.push(a);
                            });
                            this.companyAgents = mergedAgents;
                            const activeContracts = ((d.client && d.client.insurance_contracts) || []).filter(c => c.is_active);
                            const serverContracts = activeContracts.map(c => ({
                                id: String(c.id),
                                insurer: c.insurer ? c.insurer.name : 'Assureur',
                                coverage_rate: c.coverage_rate,
                                is_active: c.is_active,
                            }));
                            this.contracts.forEach(c => {
                                if (!serverContracts.some(m => String(m.id) === String(c.id))) serverContracts.push(c);
                            });
                            this.contracts = serverContracts;
                            if (!this.selectedContractId || !this.contracts.some(c => String(c.id) === String(this.selectedContractId))) {
                                const active = d.active_contract;
                                this.selectedContractId = active ? String(active.id) : '';
                            }
                        })
                        .catch(() => {
                            if (String(this.clientId) !== String(requestedId)) return;
                            this.contracts = [];
                        });
                },

                init() {
                    if (this.clientId) this.loadClientData();
                    this.$watch('clientSearch', (v) => {
                        if (v === '' && this.clientId !== '') {
                            this.clientId = '';
                            this.selectedContractId = '';
                            this.contracts = [];
                            this.companyAgents = [];
                            this.entries = [this.makeEntry()];
                        }
                    });
                    this.initServicePicker();
                    this.initAutoDraft();
                },
            };
        }
    </script>
</x-app-layout>
