<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-900 leading-tight">Modifier la visite du {{ $visit->visit_date->format('d/m/Y') }}</h2>
    </x-slot>

    @php
        $editRows = $visit->examLines->map(fn ($l) => [
            'service_id' => (string) $l->service_id,
            'designation_mode' => $l->service_id ? 'service' : 'libre',
            'description' => $l->designation,
            'quantity' => (string) ($l->quantity ?: 1),
            'unit_price' => (string) ($l->unit_price ?? $l->service?->price ?? 0),
            'discount_type' => $l->discount_type,
            'discount_value' => (string) $l->discount_value,
            'resultat_valeur' => $l->resultat_valeur ?? '',
            'unite_mesure' => $l->unite_mesure ?? '',
            'valeur_limite' => $l->valeur_limite ?? '',
            'est_conforme' => $l->est_conforme === null ? '' : (string) ($l->est_conforme ? 1 : 0),
        ])->all();
        $editAgentIds = array_values(array_map('strval', old('agent_ids', $visit->agents->pluck('id')->all()) ?: []));
        $selectedClient = $clients->firstWhere('id', $visit->client_id);
        $clientOptions = $clients->map(fn ($c) => [
            'id' => (string) $c->id,
            'name' => $c->name,
            'type' => $c->type,
            'display_type' => $c->display_type,
        ])->all();
    @endphp

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-card rounded-2xl overflow-hidden">
                <form method="POST" action="{{ route('visits.update', $visit) }}" x-data="visitForm()" @include('components.form-draft-attrs', ['formKey' => $formKey, 'draftMeta' => $draftMeta]) class="p-6 space-y-6">
                    @csrf @method('PUT')
                    <x-form-draft-banner />
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div>
                            <label for="client_id" class="block text-sm font-medium text-gray-700">Patient ou client *</label>
                            <div class="relative mt-1" x-data="{ open: false }" @click.away="open = false">
                                <input type="text"
                                    x-model="clientSearch"
                                    @focus="open = true"
                                    @input="open = true"
                                    placeholder="Rechercher une société / un assuré..."
                                    class="block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm pr-10">
                                <input type="hidden" name="client_id" :value="clientId">
                                <button type="button" @click="open = !open"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400">
                                    <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                                </button>
                                <div x-show="open" x-cloak
                                    class="absolute z-50 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-60 overflow-auto">
                                    <template x-for="c in filteredClients" :key="c.id">
                                        <div @click="selectClient(c)"
                                            class="flex items-center justify-between px-4 py-2.5 hover:bg-blue-50 cursor-pointer border-b border-gray-100 last:border-0 transition">
                                            <span class="text-sm font-medium text-gray-900" x-text="c.name"></span>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                                :class="c.type === 'entreprise' ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-600'"
                                                x-text="c.display_type"></span>
                                        </div>
                                    </template>
                                    <div x-show="!filteredClients.length" class="px-4 py-3 text-sm text-gray-400">Aucun résultat.</div>
                                </div>
                            </div>
                        </div>
                        <div>
                            <label for="contract_id" class="block text-sm font-medium text-gray-700">Prise en charge</label>
                            <select name="insurance_contract_id" id="contract_id" x-model="selectedContractId"
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                <option value="">— Sans assurance —</option>
                                <template x-for="c in contracts" :key="c.id">
                                    <option :value="c.id" x-text="c.insurer + ' — ' + c.coverage_rate + '%'"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Patient — employé de la société</label>
                            @error('agent_ids')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                            <div x-show="agents.length" class="mt-1 space-y-2">
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 10a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                    </div>
                                    <input type="text" x-model="agentSearch"
                                        placeholder="Rechercher un employé (nom ou matricule)..."
                                        class="w-full pl-10 rounded-lg border-gray-300 shadow-sm text-sm">
                                </div>
                                <div x-show="filteredAgents.length" class="flex flex-wrap gap-2">
                                    <template x-for="a in filteredAgents" :key="a.id">
                                        <label class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 px-3 py-1.5 text-sm cursor-pointer hover:bg-gray-50 transition"
                                            :class="selectedAgentIds.includes(String(a.id)) ? 'border-primary-300 bg-primary-50 text-primary-700' : 'text-gray-700'">
                                            <input type="radio" name="agent_ids[]" :value="String(a.id)"
                                                :checked="selectedAgentIds.includes(String(a.id))"
                                                @change="selectedAgentIds = [String(a.id)]"
                                                class="border-gray-300 text-primary-600 focus:ring-primary-500">
                                            <span x-text="a.name + (a.matricule ? ' (' + a.matricule + ')' : '')"></span>
                                        </label>
                                    </template>
                                    <button type="button" x-show="selectedAgentIds.length" @click="selectedAgentIds = []"
                                        class="inline-flex items-center text-xs text-ink-600 underline hover:text-ink-900">Aucun employé</button>
                                </div>
                                <p x-show="!filteredAgents.length && agentSearch" class="text-xs text-gray-400">
                                    Aucun employé ne correspond à la recherche.
                                </p>
                            </div>
                            <p x-show="!agents.length" class="mt-1 text-xs text-gray-400">
                                Aucun employé pour ce client — sélectionnez une société qui en possède.
                            </p>
                        </div>
                        <div>
                            <label for="beneficiary_name" class="block text-sm font-medium text-gray-700">Patient hors liste</label>
                            <input type="text" name="beneficiary_name" id="beneficiary_name" value="{{ old('beneficiary_name', $visit->beneficiary_name) }}"
                                placeholder="Nom si absent du référentiel..."
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            <p class="mt-1 text-xs text-gray-400">Facultatif — à renseigner uniquement si la personne n'existe pas dans la liste.</p>
                        </div>
                        <div>
                            <label for="objet" class="block text-sm font-medium text-gray-700">Objet de la visite</label>
                            <input type="text" name="objet" id="objet" value="{{ old('objet', $visit->objet) }}" placeholder="Ex : Bilan annuel"
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                        </div>
                        <div>
                            <label for="visit_date" class="block text-sm font-medium text-gray-700">Date de la visite *</label>
                            <input type="date" name="visit_date" value="{{ old('visit_date', $visit->visit_date->format('Y-m-d')) }}" required
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                        </div>
                        <div>
                            <label for="status" class="block text-sm font-medium text-gray-700">Statut *</label>
                            <select name="status" required
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                @foreach (['planifiee' => 'Planifiée', 'realisee' => 'Réalisée', 'annulee' => 'Annulée', 'absent' => 'Absent'] as $val => $label)
                                    <option value="{{ $val }}" {{ old('status', $visit->status) === $val ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    {{-- Lignes d'examens --}}
                    <div>
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                            <p class="text-xs text-gray-500">Sélectionnez les examens dans le catalogue ou saisissez un libellé libre.</p>
                            <label class="inline-flex cursor-pointer items-start gap-2 rounded-xl border border-emerald-100 bg-emerald-50/50 px-3 py-2 text-sm text-emerald-800">
                                <input type="checkbox" x-model="isAlimentaire"
                                    class="mt-0.5 rounded border-gray-300 text-emerald-600 focus:ring-primary-500">
                                <span>
                                    <span class="block font-medium">Contrôle alimentaire</span>
                                    <span class="block text-xs text-emerald-700">Active les informations produit et les champs de résultat par examen.</span>
                                </span>
                            </label>
                        </div>
                        @include('visits._exam-lines')
                    </div>

                    {{-- Contrôle alimentaire --}}
                    <div x-show="isAlimentaire" x-transition class="bg-emerald-50/50 border border-emerald-100 rounded-xl p-4 space-y-4">
                        <div class="flex items-center gap-2">
                            <h3 class="text-sm font-semibold text-emerald-800">Informations sur le produit</h3>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label for="produit_alimentaire" class="block text-sm font-medium text-gray-700">Produit alimentaire</label>
                                <input type="text" name="produit_alimentaire" id="produit_alimentaire" value="{{ old('produit_alimentaire', $visit->produit_alimentaire) }}"
                                    placeholder="Ex : Eau minérale, lait, viande..."
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                            <div>
                                <label for="numero_lot" class="block text-sm font-medium text-gray-700">Numéro de lot</label>
                                <input type="text" name="numero_lot" id="numero_lot" value="{{ old('numero_lot', $visit->numero_lot) }}" placeholder="Ex : LOT-2026-045"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                            <div>
                                <label for="origine_produit" class="block text-sm font-medium text-gray-700">Origine du produit</label>
                                <input type="text" name="origine_produit" id="origine_produit" value="{{ old('origine_produit', $visit->origine_produit) }}" placeholder="Ex : Brasseur de Brazzaville"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                            <div>
                                <label for="date_prelevement" class="block text-sm font-medium text-gray-700">Date de prélèvement</label>
                                <input type="date" name="date_prelevement" id="date_prelevement" value="{{ old('date_prelevement', $visit->date_prelevement?->format('Y-m-d')) }}"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                            <div>
                                <label for="type_controle" class="block text-sm font-medium text-gray-700">Type de contrôle</label>
                                <select name="type_controle" id="type_controle"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                    <option value="">— Sélectionner —</option>
                                    <option value="routine" {{ old('type_controle', $visit->type_controle) === 'routine' ? 'selected' : '' }}>Routine</option>
                                    <option value="surveillance" {{ old('type_controle', $visit->type_controle) === 'surveillance' ? 'selected' : '' }}>Surveillance</option>
                                    <option value="plainte" {{ old('type_controle', $visit->type_controle) === 'plainte' ? 'selected' : '' }}>Plainte</option>
                                    <option value="certification" {{ old('type_controle', $visit->type_controle) === 'certification' ? 'selected' : '' }}>Certification</option>
                                </select>
                            </div>
                            <div>
                                <label for="statut_resultat" class="block text-sm font-medium text-gray-700">Résultat global</label>
                                <select name="statut_resultat" id="statut_resultat"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                    <option value="">— Sélectionner —</option>
                                    <option value="en_attente" {{ old('statut_resultat', $visit->statut_resultat) === 'en_attente' ? 'selected' : '' }}>En attente</option>
                                    <option value="conforme" {{ old('statut_resultat', $visit->statut_resultat) === 'conforme' ? 'selected' : '' }}>Conforme</option>
                                    <option value="non_conforme" {{ old('statut_resultat', $visit->statut_resultat) === 'non_conforme' ? 'selected' : '' }}>Non conforme</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div>
                            <label for="discount_value" class="block text-sm font-medium text-gray-700">Remise globale (%)</label>
                            <input type="number" step="0.01" min="0" max="100" name="discount_value" id="discount_value"
                                x-model.number="globalDiscount"
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                        </div>
                        <div>
                            <label for="notes" class="block text-sm font-medium text-gray-700">Notes</label>
                            <textarea name="notes" rows="2"
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">{{ old('notes', $visit->notes) }}</textarea>
                        </div>
                    </div>

                    {{-- Totaux --}}
                    <div class="flex justify-end">
                        <div class="w-72 space-y-1 text-sm">
                            <div class="flex justify-between">
                                <span class="text-gray-500">Sous-total :</span>
                                <span class="font-medium" x-text="fmt(subtotal) + ' FCFA'"></span>
                            </div>
                            <div class="flex justify-between" x-show="globalDiscount > 0">
                                <span class="text-red-600">Remise :</span>
                                <span class="text-red-600 font-medium" x-text="'- ' + fmt(globalDiscountAmount) + ' FCFA'"></span>
                            </div>
                            <div class="flex justify-between border-t border-gray-300 pt-1">
                                <span class="font-semibold">Total :</span>
                                <span class="font-bold text-lg" x-text="fmt(netTotal) + ' FCFA'"></span>
                            </div>
                            <div class="flex justify-between text-blue-600" x-show="selectedContractId">
                                <span>Part assurance (<span x-text="coverageRate"></span>%) :</span>
                                <span class="font-medium" x-text="fmt(insurancePart) + ' FCFA'"></span>
                            </div>
                            <div class="flex justify-between text-orange-600" x-show="selectedContractId">
                                <span>Ticket modérateur :</span>
                                <span class="font-bold" x-text="fmt(patientPart) + ' FCFA'"></span>
                            </div>
                        </div>
                    </div>

                    @if ($errors->any())
                        <div class="rounded-lg bg-red-50 border border-red-200 px-4 py-3">
                            <ul class="list-disc list-inside text-sm text-red-600 space-y-1">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="flex items-center justify-end gap-3 pt-4">
                        <a href="{{ route('visits.show', $visit) }}" class="text-sm text-gray-600 hover:text-gray-900">Annuler</a>
                        <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium px-4 py-2 rounded-lg">Mettre à jour</button>
                    </div>

                    @include('components.service-picker-modal')
                </form>
            </div>
        </div>
    </div>

    <script>
        function visitForm() {
            return {
                clientId: '{{ old('client_id', $visit->client_id) }}',
                clientSearch: @json($selectedClient?->name ?? ''),
                selectedContractId: '{{ old('insurance_contract_id', $visit->insurance_contract_id) }}',
                selectedAgentIds: @json($editAgentIds),
                clients: @json($clientOptions),
                contracts: @json($visit->insurance_contract_id
                    ? [$visit->insuranceContract->load('insurer')]
                    : []).map(c => ({ id: c.id, insurer: c.insurer ? c.insurer.name : 'Assureur', coverage_rate: c.coverage_rate, is_active: c.is_active })),
                agents: @json($agents),
                agentSearch: '',
                rows: @json(old('exam_items', $editRows)),
                globalDiscount: @json((float) old('discount_value', $visit->discount_value)),
                isAlimentaire: @json(old('produit_alimentaire') || old('numero_lot') || old('origine_produit') || old('date_prelevement') || old('type_controle') || old('statut_resultat') || $visit->is_controle_alimentaire),
                coverageRate: 0,

                ...servicePickerMixin(
                    @json($serviceOptions),
                    '{{ route('services.options') }}',
                    '{{ route('services.quick-update', '__ID__') }}',
                    '{{ route('services.edit', '__ID__') }}',
                    '{{ csrf_token() }}',
                    { collection: 'rows' }
                ),
                ...autoDraft({
                    formKey: @json($formKey),
                    collect() {
                        const f = window.formDraftFields;
                        return {
                            clientId: f.str(this.clientId),
                            clientSearch: f.str(this.clientSearch),
                            selectedContractId: f.str(this.selectedContractId),
                            selectedAgentIds: (Array.isArray(this.selectedAgentIds) ? this.selectedAgentIds : []).map(String),
                            rows: f.clone(this.rows || []),
                            globalDiscount: f.num(this.globalDiscount, 0),
                            isAlimentaire: !!this.isAlimentaire,
                            fields: f.readAll(this.$el, ['beneficiary_name', 'objet', 'visit_date', 'status', 'produit_alimentaire', 'numero_lot', 'origine_produit', 'date_prelevement', 'type_controle', 'statut_resultat', 'notes']),
                        };
                    },
                    async apply(payload) {
                        const f = window.formDraftFields;
                        const rowTemplate = { service_id: '', service_search: '', designation_mode: 'service', description: '', quantity: '1', unit_price: '', discount_type: 'pourcentage', discount_value: '0', resultat_valeur: '', unite_mesure: '', valeur_limite: '', est_conforme: '' };
                        this.clientId = f.str(payload.clientId);
                        this.clientSearch = f.str(payload.clientSearch);
                        const desiredContract = f.str(payload.selectedContractId);
                        const desiredAgents = Array.isArray(payload.selectedAgentIds) ? payload.selectedAgentIds.map(String) : [];
                        this.rows = f.normalizeItems(payload.rows, rowTemplate);
                        if (!this.rows.length) this.rows = [{ ...rowTemplate }];
                        this.globalDiscount = f.num(payload.globalDiscount, 0);
                        this.isAlimentaire = !!payload.isAlimentaire;
                        this.agentSearch = '';
                        f.writeAll(this.$el, payload.fields || {}, ['beneficiary_name', 'objet', 'visit_date', 'status', 'produit_alimentaire', 'numero_lot', 'origine_produit', 'date_prelevement', 'type_controle', 'statut_resultat', 'notes']);
                        if (this.clientId) {
                            try { await this.loadClientData(); } catch (e) {}
                        } else {
                            this.contracts = [];
                            this.agents = [];
                        }
                        this.selectedContractId = desiredContract && this.contracts.some(c => String(c.id) === desiredContract) ? desiredContract : '';
                        // Une visite = un patient : un ancien brouillon à plusieurs employés n'en garde qu'un.
                        this.selectedAgentIds = desiredAgents.filter(id => this.agents.some(a => String(a.id) === id)).slice(0, 1);
                    },
                }),

                get coverage() {
                    return this.contracts.find(c => String(c.id) === String(this.selectedContractId)) || null;
                },

                get filteredClients() {
                    const q = (this.clientSearch || '').toLowerCase().trim();
                    if (!q) return this.clients;
                    return this.clients.filter(c =>
                        c.name.toLowerCase().includes(q) || (c.display_type || '').toLowerCase().includes(q)
                    );
                },

                get filteredAgents() {
                    const q = (this.agentSearch || '').toLowerCase().trim();
                    if (!q) return this.agents;
                    return this.agents.filter(a =>
                        (a.name || '').toLowerCase().includes(q) || (a.matricule || '').toLowerCase().includes(q)
                    );
                },

                servicesFor(row) {
                    const q = ((row && row.service_search) || '').toLowerCase().trim();
                    const selectedId = row ? String(row.service_id || '') : '';
                    return this.serviceOptions.filter(s => {
                        const isSelected = selectedId && String(s.id) === selectedId;
                        if (isSelected) return true;
                        if (q && !(s.name.toLowerCase().includes(q) || (s.code || '').toLowerCase().includes(q))) return false;
                        return true;
                    });
                },

                serviceGroupsFor(row) {
                    return this.servicesFor(row).reduce((acc, s) => {
                        (acc[s.category_name] = acc[s.category_name] || []).push(s);
                        return acc;
                    }, {});
                },

                selectClient(c) {
                    this.clientId = c.id;
                    this.clientSearch = c.name;
                    this.loadClientData();
                },

                priceOf(id) {
                    const s = this.serviceOptions.find(s => String(s.id) === String(id));
                    return s ? s.price : 0;
                },

                onServiceChange(index) {
                    const row = this.rows[index];
                    if (!row) return;
                    row.designation_mode = 'service';
                    row.unit_price = this.priceOf(row.service_id);
                    const service = this.selectedServiceFor(row);
                    if (service) {
                        row.description = service.name;
                        if (service.is_alimentaire) this.isAlimentaire = true;
                    }
                },

                setRowMode(index, mode) {
                    const row = this.rows[index];
                    if (!row) return;
                    row.designation_mode = mode;
                    if (mode === 'libre') {
                        const currentService = this.selectedServiceFor(row);
                        if (currentService && row.description === currentService.name) row.description = '';
                        row.service_id = '';
                        row.service_search = '';
                        row.service_picker_open = false;
                    } else {
                        const service = this.selectedServiceFor(row);
                        if (service) row.description = service.name;
                    }
                },

                // Le bouton « Personnalisé (sans service) » du sélecteur bascule en désignation libre.
                clearService(index) {
                    this.setRowMode(index, 'libre');
                },

                lineTotal(row) {
                    return (parseFloat(row.quantity) || 0) * (parseFloat(row.unit_price) || 0);
                },
                lineDiscount(row) {
                    const pct = parseFloat(row.discount_value) || 0;
                    return this.lineTotal(row) * pct / 100;
                },
                lineNet(row) {
                    return Math.max(0, this.lineTotal(row) - this.lineDiscount(row));
                },

                get subtotal() {
                    return this.rows.reduce((sum, row) => sum + this.lineNet(row), 0);
                },
                get globalDiscountAmount() {
                    return this.subtotal * (parseFloat(this.globalDiscount) || 0) / 100;
                },
                get netTotal() {
                    return Math.max(0, this.subtotal - this.globalDiscountAmount);
                },
                get insurancePart() {
                    return this.netTotal * (this.coverage ? parseFloat(this.coverage.coverage_rate) : 0) / 100;
                },
                get patientPart() {
                    return this.netTotal - this.insurancePart;
                },

                fmt(n) {
                    return n.toLocaleString('fr-FR', { maximumFractionDigits: 2 });
                },

                addRow() {
                    this.rows.push({ service_id: '', service_search: '', designation_mode: 'service', description: '',
                        quantity: '1', unit_price: '', discount_type: 'pourcentage', discount_value: '0',
                        resultat_valeur: '', unite_mesure: '', valeur_limite: '', est_conforme: '' });
                },

                loadClientData() {
                    this.contracts = [];
                    this.agents = [];
                    this.agentSearch = '';
                    this.selectedAgentIds = [];
                    if (!this.clientId) {
                        this.coverageRate = 0;
                        return Promise.resolve();
                    }
                    const requestedId = String(this.clientId);
                    return fetch(`/invoices/api/client/${this.clientId}`).then(r => r.json()).then(d => {
                        if (String(this.clientId) !== requestedId) return;
                        this.agents = d.client.agents || [];
                        const activeContracts = (d.client.insurance_contracts || []).filter(c => c.is_active);
                        this.contracts = activeContracts.map(c => ({
                            id: c.id,
                            insurer: c.insurer ? c.insurer.name : 'Assureur',
                            coverage_rate: c.coverage_rate,
                            is_active: c.is_active,
                        }));
                        if (this.contracts.length && !this.contracts.find(c => String(c.id) === String(this.selectedContractId))) {
                            const active = d.active_contract;
                            this.selectedContractId = active ? String(active.id) : '';
                        }
                    });
                },

                init() {
                    this.initServicePicker();
                    this.rows = (this.rows || []).map(r => ({
                        service_search: '', designation_mode: 'service', description: '', ...r,
                    }));
                    if (this.rows.some(r => r.service_id && this.serviceOptions.some(s => String(s.id) === String(r.service_id) && s.is_alimentaire))) {
                        this.isAlimentaire = true;
                    }
                    this.coverageRate = this.coverage ? parseFloat(this.coverage.coverage_rate) : 0;
                    this.$watch('selectedContractId', () => {
                        this.coverageRate = this.coverage ? parseFloat(this.coverage.coverage_rate) : 0;
                    });
                    this.$watch('clientSearch', (v) => {
                        if (v === '') {
                            this.clientId = '';
                            this.loadClientData();
                        }
                    });
                    this.initAutoDraft();
                }
            }
        }
    </script>
</x-app-layout>