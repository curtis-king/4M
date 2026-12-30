<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-ink-900">Modifier la visite</h2>
                <p class="mt-0.5 text-sm text-ink-600">{{ $visit->assured_name }}@if ($visit->client && $visit->client->type === 'entreprise' && $visit->client->name !== $visit->assured_name) — {{ $visit->client->name }}@endif · {{ $visit->visit_date->format('d/m/Y') }}</p>
            </div>
            <a href="{{ route('visits.show', $visit) }}" class="btn btn-secondary btn-sm">Voir la fiche</a>
        </div>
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

    @php($billed = $visit->isBilled())
    <div class="py-6">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('visits.update', $visit) }}" x-data="visitForm()" @quick-agent-created.window="onAgentCreated($event.detail)" @include('components.form-draft-attrs', ['formKey' => $formKey, 'draftMeta' => $draftMeta]) class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                @csrf @method('PUT')
                <x-form-draft-banner class="lg:col-span-2" />

                <div class="min-w-0 space-y-6">
                    @if ($billed)
                        <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="status">
                            Cette visite est déjà facturée : elle ne peut plus être modifiée. Pour corriger la facture, passez par la fiche facture.
                        </div>
                    @endif
                    @if ($errors->any())
                        <div class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3" role="alert">
                            <ul class="list-inside list-disc space-y-1 text-sm text-red-600">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <section class="rounded-2xl bg-white p-5 shadow-card sm:p-6">
                        <h3 class="mb-4 flex items-center gap-2 text-base font-semibold text-ink-900">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-700">1</span>
                            Patient
                        </h3>
                        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                            <div>
                                <label for="client_search" class="block text-sm font-medium text-gray-700">Patient ou client *</label>
                                <div class="relative mt-1" x-data="{ open: false }" @click.away="open = false">
                                    <input type="text" id="client_search" autocomplete="off"
                                        x-model="clientSearch"
                                        @focus="open = true"
                                        @input="open = true"
                                        placeholder="Rechercher un patient, une société…"
                                        class="block w-full rounded-lg border-gray-300 pr-10 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <input type="hidden" name="client_id" :value="clientId">
                                    <button type="button" @click="open = !open" class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400" aria-label="Afficher la liste">
                                        <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                                    </button>
                                    <div x-show="open" x-cloak class="absolute z-50 mt-1 max-h-60 w-full overflow-auto rounded-lg border border-gray-200 bg-white shadow-lg">
                                        <template x-for="c in filteredClients" :key="c.id">
                                            <div @click="selectClient(c)" class="flex cursor-pointer items-center justify-between border-b border-gray-100 px-4 py-2.5 transition last:border-0 hover:bg-primary-50">
                                                <span class="text-sm font-medium text-gray-900" x-text="c.name"></span>
                                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium"
                                                    :class="c.type === 'entreprise' ? 'bg-info-soft text-info' : 'bg-ink-100 text-ink-600'"
                                                    x-text="c.display_type"></span>
                                            </div>
                                        </template>
                                        <div x-show="!filteredClients.length" class="px-4 py-3 text-sm text-gray-400">Aucun résultat.</div>
                                    </div>
                                </div>
                                @error('client_id')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="contract_id" class="block text-sm font-medium text-gray-700">Prise en charge</label>
                                <select name="insurance_contract_id" id="contract_id" x-model="selectedContractId"
                                    class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="">Sans assurance (le patient paie tout)</option>
                                    <template x-for="c in contracts" :key="c.id">
                                        <option :value="c.id" x-text="c.insurer + ' — ' + c.coverage_rate + '%'"></option>
                                    </template>
                                </select>
                                @error('insurance_contract_id')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                @include('visits._agent-picker')
                                @if ($visit->beneficiary_name)
                                    <p class="mt-1 text-xs text-ink-600">Patient enregistré hors liste : <span class="font-medium text-ink-900">{{ $visit->beneficiary_name }}</span></p>
                                @endif
                            </div>
                        </div>
                    </section>

                    <section class="rounded-2xl bg-white p-5 shadow-card sm:p-6">
                        <h3 class="mb-4 flex items-center gap-2 text-base font-semibold text-ink-900">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-700">2</span>
                            Examens
                        </h3>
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

                        <div x-show="isAlimentaire" x-transition class="mt-4 space-y-4 rounded-xl border border-ink-200 bg-ink-25 p-4">
                            <h4 class="text-sm font-semibold text-ink-900">Informations sur le produit</h4>
                            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                                <div>
                                    <label for="produit_alimentaire" class="block text-sm font-medium text-gray-700">Produit alimentaire</label>
                                    <input type="text" name="produit_alimentaire" id="produit_alimentaire" value="{{ old('produit_alimentaire', $visit->produit_alimentaire) }}" placeholder="Ex : Eau minérale, lait, viande…"
                                        class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                </div>
                                <div>
                                    <label for="numero_lot" class="block text-sm font-medium text-gray-700">Numéro de lot</label>
                                    <input type="text" name="numero_lot" id="numero_lot" value="{{ old('numero_lot', $visit->numero_lot) }}" placeholder="Ex : LOT-2026-045"
                                        class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                </div>
                                <div>
                                    <label for="origine_produit" class="block text-sm font-medium text-gray-700">Origine du produit</label>
                                    <input type="text" name="origine_produit" id="origine_produit" value="{{ old('origine_produit', $visit->origine_produit) }}" placeholder="Ex : Brasseur de Brazzaville"
                                        class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                </div>
                                <div>
                                    <label for="date_prelevement" class="block text-sm font-medium text-gray-700">Date de prélèvement</label>
                                    <input type="date" name="date_prelevement" id="date_prelevement" value="{{ old('date_prelevement', $visit->date_prelevement?->format('Y-m-d')) }}"
                                        class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                </div>
                                <div>
                                    <label for="type_controle" class="block text-sm font-medium text-gray-700">Type de contrôle</label>
                                    <select name="type_controle" id="type_controle" class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                        <option value="">— Sélectionner —</option>
                                        @foreach (['routine' => 'Routine', 'surveillance' => 'Surveillance', 'plainte' => 'Plainte', 'certification' => 'Certification'] as $val => $label)
                                            <option value="{{ $val }}" @selected(old('type_controle', $visit->type_controle) === $val)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label for="statut_resultat" class="block text-sm font-medium text-gray-700">Résultat global</label>
                                    <select name="statut_resultat" id="statut_resultat" class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                        <option value="">— Sélectionner —</option>
                                        @foreach (['en_attente' => 'En attente', 'conforme' => 'Conforme', 'non_conforme' => 'Non conforme'] as $val => $label)
                                            <option value="{{ $val }}" @selected(old('statut_resultat', $visit->statut_resultat) === $val)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="rounded-2xl bg-white p-5 shadow-card sm:p-6">
                        <h3 class="mb-4 flex items-center gap-2 text-base font-semibold text-ink-900">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-700">3</span>
                            Détails
                        </h3>
                        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                            <div>
                                <label for="visit_date" class="block text-sm font-medium text-gray-700">Date de la visite *</label>
                                <input type="date" name="visit_date" id="visit_date" value="{{ old('visit_date', $visit->visit_date->format('Y-m-d')) }}" required
                                    class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                @error('visit_date')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="status" class="block text-sm font-medium text-gray-700">Statut *</label>
                                <select name="status" id="status" required class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    @foreach (['planifiee' => 'Planifiée', 'realisee' => 'Réalisée', 'annulee' => 'Annulée', 'absent' => 'Absent'] as $val => $label)
                                        <option value="{{ $val }}" @selected(old('status', $visit->status) === $val)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="objet" class="block text-sm font-medium text-gray-700">Objet de la visite</label>
                                <input type="text" name="objet" id="objet" value="{{ old('objet', $visit->objet) }}" placeholder="Ex : Bilan annuel"
                                    class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                            </div>
                            <div>
                                <label for="discount_value" class="block text-sm font-medium text-gray-700">Remise globale (%)</label>
                                <input type="number" step="0.01" min="0" max="100" name="discount_value" id="discount_value" x-model.number="globalDiscount"
                                    class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                            </div>
                            <div class="md:col-span-2">
                                <label for="notes" class="block text-sm font-medium text-gray-700">Notes</label>
                                <textarea name="notes" id="notes" rows="2"
                                    class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">{{ old('notes', $visit->notes) }}</textarea>
                            </div>
                        </div>
                    </section>
                </div>

                <aside class="space-y-4 lg:sticky lg:top-20 lg:self-start">
                    <div class="rounded-2xl bg-white p-5 shadow-card">
                        <h3 class="overline mb-3">Résumé</h3>
                        <dl class="space-y-1.5 text-sm">
                            <div class="flex justify-between gap-3">
                                <dt class="text-ink-600">Sous-total</dt>
                                <dd class="tabular-nums" x-text="fmt(subtotal) + ' FCFA'"></dd>
                            </div>
                            <div class="flex justify-between gap-3 text-danger" x-show="globalDiscount > 0" x-cloak>
                                <dt>Remise</dt>
                                <dd class="tabular-nums" x-text="'− ' + fmt(globalDiscountAmount) + ' FCFA'"></dd>
                            </div>
                            <div class="flex justify-between gap-3 border-t border-ink-100 pt-2 text-base font-semibold text-ink-900">
                                <dt>Total</dt>
                                <dd class="tabular-nums" x-text="fmt(netTotal) + ' FCFA'"></dd>
                            </div>
                            <div class="flex justify-between gap-3 text-info" x-show="selectedContractId" x-cloak>
                                <dt>Part assurance (<span x-text="coverageRate"></span> %)</dt>
                                <dd class="tabular-nums" x-text="fmt(insurancePart) + ' FCFA'"></dd>
                            </div>
                            <div class="flex justify-between gap-3 font-semibold text-patient">
                                <dt>À payer par le patient</dt>
                                <dd class="tabular-nums" x-text="fmt(selectedContractId ? patientPart : netTotal) + ' FCFA'"></dd>
                            </div>
                        </dl>
                        <p class="mt-3 text-xs text-ink-500" x-text="rows.length + (rows.length > 1 ? ' examens' : ' examen')"></p>
                    </div>

                    <div class="space-y-2">
                        <button type="submit" class="btn btn-primary w-full justify-center" @disabled($billed)>Enregistrer les modifications</button>
                        <a href="{{ route('visits.show', $visit) }}" class="block py-1 text-center text-sm text-ink-600 hover:text-ink-900">Annuler</a>
                    </div>
                </aside>

                @include('components.service-picker-modal')
            </form>
        </div>
    </div>
    <x-quick-agent-modal />

    <script>
        function visitForm() {
            return {
                ...window.visitAgentPicker(),
                clientId: '{{ old('client_id', $visit->client_id) }}',
                clientType: @json($selectedClient?->type ?? ''),
                clientSearch: @json($selectedClient?->name ?? ''),
                selectedContractId: '{{ old('insurance_contract_id', $visit->insurance_contract_id) }}',
                selectedAgentIds: @json($editAgentIds),
                clients: @json($clientOptions),
                contracts: @json($visit->insurance_contract_id
                    ? [$visit->insuranceContract->load('insurer')]
                    : []).map(c => ({ id: c.id, insurer: c.insurer ? c.insurer.name : 'Assureur', coverage_rate: c.coverage_rate, is_active: c.is_active })),
                agents: @json($agents),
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
                            fields: f.readAll(this.$el, ['objet', 'visit_date', 'status', 'produit_alimentaire', 'numero_lot', 'origine_produit', 'date_prelevement', 'type_controle', 'statut_resultat', 'notes']),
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
                        f.writeAll(this.$el, payload.fields || {}, ['objet', 'visit_date', 'status', 'produit_alimentaire', 'numero_lot', 'origine_produit', 'date_prelevement', 'type_controle', 'statut_resultat', 'notes']);
                        if (this.clientId) {
                            try { await this.loadClientData(); } catch (e) {}
                        } else {
                            this.contracts = [];
                            this.agents = [];
                        }
                        this.selectedContractId = desiredContract && this.contracts.some(c => String(c.id) === desiredContract) ? desiredContract : '';
                        // Une visite = un patient : un ancien brouillon à plusieurs employés n'en garde qu'un.
                        this.selectedAgentIds = desiredAgents.filter(id => this.agents.some(a => String(a.id) === id)).slice(0, 1);
                        this.syncAgentLabel();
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
                    this.agentOpen = false;
                    this.clientType = '';
                    this.selectedAgentIds = [];
                    if (!this.clientId) {
                        this.coverageRate = 0;
                        return Promise.resolve();
                    }
                    const requestedId = String(this.clientId);
                    return fetch(`/invoices/api/client/${this.clientId}`).then(r => r.json()).then(d => {
                        if (String(this.clientId) !== requestedId) return;
                        this.agents = d.client.agents || [];
                        this.clientType = d.client.type || '';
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
                    this.selectedAgentIds = (this.selectedAgentIds || []).map(String).slice(0, 1);
                    this.syncAgentLabel();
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