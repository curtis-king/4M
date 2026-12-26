<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-900 leading-tight">Modifier la facture {{ $invoice->number }}</h2>
    </x-slot>

    @php
        $clientOptions = $clients->map(fn ($c) => [
            'id' => (string) $c->id,
            'name' => $c->name,
            'type' => $c->type,
            'display_type' => $c->display_type,
        ])->all();

        $selectedClientId = (string) old('client_id', $invoice->client_id ?? '');
        $selectedClient = $selectedClientId !== ''
            ? $clients->firstWhere('id', (int) $selectedClientId)?->load(['insuranceContracts.insurer', 'agents', 'sites'])
            : null;
    @endphp

    <div class="py-6">
        <div class="max-w-6xl mx-auto sm:px-6 lg:px-8">
            <x-flash class="mb-4" />

            <form method="POST" action="{{ route('invoices.update', $invoice) }}" x-data="invoiceForm()" @include('components.form-draft-attrs', ['formKey' => $formKey, 'draftMeta' => $draftMeta]) class="space-y-6">
                @csrf @method('PUT')
                <x-form-draft-banner />

                <div class="bg-white shadow-card rounded-2xl p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Informations générales</h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div>
                            <div class="flex items-center justify-between">
                                <label for="client_id" class="block text-sm font-medium text-gray-700">
                                    Client <span x-show="!isWalkIn">*</span>
                                </label>
                                <button type="button"
                                    @click="isWalkIn = !isWalkIn; selectedClientId = ''; clientSearch = ''; agents = []; contracts = []; selectedContractId = '';"
                                    class="text-xs font-medium text-primary-700 hover:text-primary-900">
                                    <span x-text="isWalkIn ? '← Client enregistré' : 'Client de passage →'"></span>
                                </button>
                            </div>
                            <div x-show="!isWalkIn" class="relative mt-1" x-data="{ open: false }" @click.away="open = false">
                                <input type="text"
                                    x-model="clientSearch"
                                    @focus="open = true"
                                    @input="open = true"
                                    placeholder="Rechercher une société / un assuré..."
                                    class="block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm pr-10">
                                <input type="hidden" name="client_id" :value="selectedClientId">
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
                            <input type="text" x-show="isWalkIn" x-cloak name="walk_in_name" x-model="walkInName"
                                placeholder="Nom du client de passage"
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                        </div>
                        <div>
                            <label for="agent_id" class="block text-sm font-medium text-gray-700">Agent / Employé</label>
                            <select name="agent_id" id="agent_id" class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                <option value="">— Aucun —</option>
                                @foreach ($selectedClient?->agents ?? [] as $agent)
                                    <option value="{{ $agent->id }}" {{ old('agent_id', $invoice->agent_id) == $agent->id ? 'selected' : '' }}>
                                        {{ $agent->name }}{{ $agent->matricule ? ' ('.$agent->matricule.')' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="recipient_type" class="block text-sm font-medium text-gray-700">Type destinataire SFEC *</label>
                            <select name="recipient_type" id="recipient_type" required
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                <option value="individual" {{ old('recipient_type', $invoice->recipient_type) === 'individual' ? 'selected' : '' }}>Particulier</option>
                                <option value="business" {{ old('recipient_type', $invoice->recipient_type) === 'business' ? 'selected' : '' }}>Entreprise</option>
                                <option value="government" {{ old('recipient_type', $invoice->recipient_type) === 'government' ? 'selected' : '' }}>Gouvernement</option>
                                <option value="foreign" {{ old('recipient_type', $invoice->recipient_type) === 'foreign' ? 'selected' : '' }}>Étranger</option>
                            </select>
                        </div>
                        <div>
                            <label for="date" class="block text-sm font-medium text-gray-700">Date facture *</label>
                            <input type="date" name="date" id="date" value="{{ old('date', $invoice->date->format('Y-m-d')) }}" required
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                        </div>
                        <div>
                            <label for="due_date" class="block text-sm font-medium text-gray-700">Date échéance *</label>
                            <input type="date" name="due_date" id="due_date" value="{{ old('due_date', $invoice->due_date->format('Y-m-d')) }}" required
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                        </div>
                        <div>
                            <label for="currency" class="block text-sm font-medium text-gray-700">Devise *</label>
                            <select name="currency" id="currency" required
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                <option value="XAF" {{ old('currency', $invoice->currency) === 'XAF' ? 'selected' : '' }}>FCFA (XAF)</option>
                                <option value="USD" {{ old('currency', $invoice->currency) === 'USD' ? 'selected' : '' }}>USD</option>
                            </select>
                        </div>
                        <div>
                            <label for="payment_status" class="block text-sm font-medium text-gray-700">Statut de paiement *</label>
                            <select name="payment_status" id="payment_status" required
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                @php $ps = old('payment_status', $invoice->payment_status); @endphp
                                <option value="a_credit" {{ $ps === 'a_credit' ? 'selected' : '' }}>À crédit</option>
                                <option value="acompte" {{ $ps === 'acompte' ? 'selected' : '' }}>Acompte</option>
                                <option value="payee" {{ $ps === 'payee' ? 'selected' : '' }}>Payée</option>
                            </select>
                        </div>
                    </div>

                    {{-- Type de facture --}}
                    <div class="mt-6 border-t border-gray-200 pt-4">
                        <h4 class="text-sm font-semibold text-gray-700 mb-3">Type de facture</h4>
                        <div class="flex flex-wrap gap-6">
                            <label class="inline-flex items-center gap-2 text-sm cursor-pointer">
                                <input type="radio" name="invoice_type" value="standard" x-model="invoiceType"
                                    class="rounded-full border-gray-300 text-blue-600 focus:ring-primary-500">
                                <span class="text-gray-700 font-medium">Analyses médicales</span>
                                <span class="text-xs text-gray-400">Facture ordinaire</span>
                            </label>
                            <label class="inline-flex items-center gap-2 text-sm cursor-pointer">
                                <input type="radio" name="invoice_type" value="controle_alimentaire" x-model="invoiceType"
                                    class="rounded-full border-gray-300 text-emerald-600 focus:ring-primary-500">
                                <span class="text-gray-700 font-medium">Contrôle Alimentaire</span>
                                <span class="text-xs text-gray-400">Analyses microbiologiques, chimiques, physiques et nutritionnelles</span>
                            </label>
                        </div>
                    </div>

                    <div class="mt-6 border-t border-gray-200 pt-4">
                        <div class="flex items-baseline justify-between gap-4 mb-3">
                            <h4 class="text-sm font-semibold text-gray-700">Objet et informations de prélèvement</h4>
                            <span class="text-xs text-gray-400">Reprises dans l'en-tête de la facture</span>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div>
                                <label for="subject" class="block text-sm font-medium text-gray-700">Objet</label>
                                <input type="text" name="subject" id="subject" value="{{ old('subject', $invoice->subject) }}"
                                    placeholder="Ex. Analyse microbiologique"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                            <div>
                                <label for="sample_nature" class="block text-sm font-medium text-gray-700">Nature des échantillons</label>
                                <input type="text" name="sample_nature" id="sample_nature" value="{{ old('sample_nature', $invoice->sample_nature) }}"
                                    placeholder="Ex. Eau, aliment, surface..."
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                            <div>
                                <label for="company_site" class="block text-sm font-medium text-gray-700">Site de l'entreprise</label>
                                <input type="text" name="company_site" id="company_site" value="{{ old('company_site', $invoice->company_site) }}"
                                    placeholder="Ex. Usine Bonabéri, siège... (facultatif)"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                        </div>
                    </div>

                    <div x-show="contracts.length > 0" x-cloak class="mt-6 border-t border-gray-200 pt-6">
                        <h4 class="text-sm font-semibold text-gray-700 mb-3">Contrat d'assurance</h4>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div>
                                <label for="insurance_contract_id" class="block text-sm font-medium text-gray-700">Contrat</label>
                                <select name="insurance_contract_id" id="insurance_contract_id" x-model="selectedContractId"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                    <option value="">— Sans assurance —</option>
                                    <template x-for="c in contracts" :key="c.id">
                                        <option :value="c.id" x-text="c.insurer.name + ' — ' + c.coverage_rate + '%'"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Couverture</label>
                                <div class="mt-2 text-sm text-gray-600" x-text="selectedContract ? selectedContract.coverage_rate + '%' : ''"></div>
                            </div>
                            <div>
                                <label for="pec_number" class="block text-sm font-medium text-gray-700">N° PEC</label>
                                <input type="text" name="pec_number" value="{{ old('pec_number', $invoice->pec_number) }}"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bg-white shadow-card rounded-2xl p-6">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-semibold text-gray-800">Lignes de facture</h3>
                        <button type="button" @click="addItem()" class="bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium px-3 py-1.5 rounded-lg transition">
                            + Ajouter une ligne
                        </button>
                    </div>

                    <div class="flex flex-wrap gap-2 mb-4">
                        <template x-for="f in [{ key: 'tous', label: 'Toutes', cls: 'bg-primary-600 text-white' }, { key: 'medical', label: 'Analyses médicales', cls: 'bg-primary-600 text-white' }, { key: 'alimentaire', label: 'Contrôle alimentaire', cls: 'bg-primary-600 text-white' }]" :key="f.key">
                            <button type="button" @click="catFilter = f.key"
                                :class="catFilter === f.key ? f.cls : 'bg-gray-100 text-gray-600 hover:bg-gray-200'"
                                class="text-xs font-medium px-3 py-1.5 rounded-full transition"
                                x-text="f.label"></button>
                        </template>
                    </div>

                    <div class="space-y-3">
                        <template x-for="(item, index) in items" :key="index">
                            <div class="border border-gray-200 rounded-lg p-4 relative">
                                <button type="button" @click="removeItem(index)" x-show="items.length > 1"
                                    class="absolute top-2 right-2 text-red-500 hover:text-red-700 text-xs">✕</button>
                                <div class="grid grid-cols-12 gap-3">
                                    <div class="col-span-12 md:col-span-3">
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Mode de désignation</label>
                                        <div class="flex gap-1 mb-2">
                                            <button type="button" @click="setItemMode(index, 'service')"
                                                :class="item.designation_mode === 'service' ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'"
                                                class="rounded-md px-2 py-1 text-xs">Service du catalogue</button>
                                            <button type="button" @click="setItemMode(index, 'libre')"
                                                :class="item.designation_mode === 'libre' ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'"
                                                class="rounded-md px-2 py-1 text-xs">Désignation libre</button>
                                        </div>
                                        <div x-show="item.designation_mode === 'service'">
                                            @include('components.service-picker-field', ['itemIndex' => 'index'])
                                        </div>
                                        <p x-show="item.designation_mode === 'libre'" class="text-xs text-gray-500">
                                            Saisissez un libellé ou un numéro de ticket.
                                        </p>
                                    </div>
                                    <div class="col-span-12 md:col-span-3">
                                        <label class="block text-xs font-medium text-gray-500 mb-1"
                                            x-text="item.designation_mode === 'libre' ? 'Désignation / numéro de ticket *' : 'Désignation *'"></label>
                                        <input type="text" x-model="item.description" required
                                            :placeholder="item.designation_mode === 'libre' ? 'Ex. Ticket 12345' : 'Description de la prestation'"
                                            class="w-full rounded-lg border-gray-300 shadow-sm text-sm">
                                    </div>
                                    <div class="col-span-6 md:col-span-1">
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Type</label>
                                        <select x-model="item.type" class="w-full rounded-lg border-gray-300 shadow-sm text-sm">
                                            <option value="analyse">Analyse</option>
                                            <option value="consultation">Consultation</option>
                                            <option value="prelevement">Prélèvement</option>
                                            <option value="frais">Frais</option>
                                        </select>
                                    </div>
                                    <div class="col-span-3 md:col-span-1">
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Qté</label>
                                        <input type="number" x-model.number="item.quantity" min="0.01" step="0.01" @input="calcLine(index)" class="w-full rounded-lg border-gray-300 shadow-sm text-sm text-right">
                                    </div>
                                    <div class="col-span-3 md:col-span-2">
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Prix unit.</label>
                                        <input type="number" x-model.number="item.unit_price" min="0" step="0.01" @input="calcLine(index)" class="w-full rounded-lg border-gray-300 shadow-sm text-sm text-right">
                                    </div>
                                    <div class="col-span-3 md:col-span-1">
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Remise</label>
                                        <select x-model="item.discount_type" @change="calcLine(index)" class="w-full rounded-lg border-gray-300 shadow-sm text-sm">
                                            <option value="aucun">—</option>
                                            <option value="pourcentage">%</option>
                                            <option value="montant">Montant</option>
                                        </select>
                                    </div>
                                    <div class="col-span-3 md:col-span-1">
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Val.</label>
                                        <input type="number" x-model.number="item.discount_value" min="0" step="0.01"
                                            :max="item.discount_type === 'pourcentage' ? 100 : null"
                                            @input="calcLine(index)" class="w-full rounded-lg border-gray-300 shadow-sm text-sm text-right">
                                    </div>
                                    <div class="col-span-12 md:col-span-2 flex items-end">
                                        <div class="text-sm font-medium text-gray-900" x-text="formatNumber(item.net_amount) + ' FCFA'"></div>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                    <input type="hidden" name="items" :value="JSON.stringify(items)">
                </div>

                <div class="bg-white shadow-card rounded-2xl p-6">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Remise globale</label>
                            <div class="flex gap-2">
                                <select x-model="discount_type" class="rounded-lg border-gray-300 shadow-sm text-sm">
                                    <option value="aucun">Aucune</option>
                                    <option value="pourcentage">%</option>
                                    <option value="montant">Montant</option>
                                </select>
                                <input type="number" x-model.number="discount_value" min="0" step="0.01"
                                    :max="discount_type === 'pourcentage' ? 100 : null"
                                    :disabled="discount_type === 'aucun'" class="w-32 rounded-lg border-gray-300 shadow-sm text-sm text-right">
                            </div>
                            <input type="hidden" name="discount_type" :value="discount_type">
                            <input type="hidden" name="discount_value" :value="discount_value">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Taux TVA</label>
                            <select name="tax_rate" x-model.number="tax_rate" class="rounded-lg border-gray-300 shadow-sm text-sm">
                                <option value="0">0%</option>
                                <option value="5">5%</option>
                                <option value="18">18%</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Notes</label>
                            <textarea name="notes" rows="2" class="w-full rounded-lg border-gray-300 shadow-sm text-sm">{{ old('notes', $invoice->notes) }}</textarea>
                        </div>
                    </div>
                    <div class="mt-4 flex justify-end">
                        <div class="w-72 space-y-1 text-sm">
                            <div class="flex justify-between">
                                <span class="text-gray-500">Sous-total :</span>
                                <span class="font-medium" x-text="formatNumber(subtotal) + ' FCFA'"></span>
                            </div>
                            <div class="flex justify-between" x-show="discountAmount > 0">
                                <span class="text-red-600">Remise :</span>
                                <span class="font-medium" x-text="'- ' + formatNumber(discountAmount) + ' FCFA'"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">TVA (<span x-text="tax_rate"></span>%) :</span>
                                <span class="font-medium" x-text="formatNumber(taxAmount) + ' FCFA'"></span>
                            </div>
                            <div class="flex justify-between border-t border-gray-300 pt-1">
                                <span class="font-bold">Total TTC :</span>
                                <span class="font-bold text-lg" x-text="formatNumber(total) + ' FCFA'"></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3">
                    <a href="{{ route('invoices.show', $invoice) }}" class="text-sm text-gray-600 hover:text-gray-900">Annuler</a>
                    <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium px-4 py-2 rounded-lg">Mettre à jour</button>
                </div>
            @include('components.service-picker-modal')
            </form>
        </div>
    </div>

    <script>
        function invoiceForm() {
            return {
                selectedClientId: @json($selectedClientId),
                clientSearch: @json($selectedClient?->name ?? ''),
                clients: @json($clientOptions),
                isWalkIn: {{ $selectedClientId ? 'false' : 'true' }},
                walkInName: @json(old('walk_in_name', $invoice->walk_in_name)),
                agents: @json($selectedClient->agents ?? []),
                contracts: @json($selectedClient?->insuranceContracts ?? []),
                selectedContractId: '{{ old('insurance_contract_id', $invoice->insurance_contract_id) }}',
                invoiceType: '{{ old('invoice_type', $invoice->invoice_type ?? 'standard') }}',
                ...servicePickerMixin(
                    @json($serviceOptions),
                    '{{ route('services.options') }}',
                    '{{ route('services.quick-update', '__ID__') }}',
                    '{{ route('services.edit', '__ID__') }}',
                    '{{ csrf_token() }}'
                ),
                catFilter: 'tous',
                items: @json(old('items', $invoice->items)),
                discount_type: '{{ old('discount_type', $invoice->discount_type) }}',
                discount_value: {{ old('discount_value', $invoice->discount_value) }},
                tax_rate: {{ old('tax_rate', $invoice->tax_rate) }},
                ...autoDraft({
                    formKey: @json($formKey),
                    collect() {
                        const f = window.formDraftFields;
                        return {
                            selectedClientId: f.str(this.selectedClientId),
                            clientSearch: f.str(this.clientSearch),
                            isWalkIn: !!this.isWalkIn,
                            walkInName: f.str(this.walkInName),
                            invoiceType: f.str(this.invoiceType),
                            selectedContractId: f.str(this.selectedContractId),
                            catFilter: f.str(this.catFilter),
                            items: f.clone(this.items || []),
                            discount_type: f.str(this.discount_type),
                            discount_value: f.num(this.discount_value, 0),
                            tax_rate: f.num(this.tax_rate, 0),
                            fields: f.readAll(this.$el, ['agent_id', 'recipient_type', 'date', 'due_date', 'currency', 'payment_status', 'subject', 'sample_nature', 'company_site', 'pec_number', 'notes']),
                        };
                    },
                    async apply(payload) {
                        const f = window.formDraftFields;
                        const itemTemplate = { service_id: '', service_search: '', designation_mode: 'service', item_type: 'service', description: '', type: 'analyse', quantity: 1, unit_price: 0, discount_type: 'aucun', discount_value: 0, net_amount: 0, source_visit_id: undefined };
                        this.selectedClientId = f.str(payload.selectedClientId);
                        const client = this.clients.find(c => String(c.id) === String(this.selectedClientId));
                        this.clientSearch = f.str(payload.clientSearch) || (client ? client.name : '');
                        this.isWalkIn = !!payload.isWalkIn;
                        this.walkInName = f.str(payload.walkInName);
                        this.invoiceType = ['standard', 'controle_alimentaire'].includes(payload.invoiceType) ? payload.invoiceType : 'standard';
                        this.catFilter = ['tous', 'medical', 'alimentaire'].includes(payload.catFilter) ? payload.catFilter : 'tous';
                        this.items = f.normalizeItems(payload.items, itemTemplate);
                        if (!this.items.length) this.items = [{ ...itemTemplate, source_visit_id: undefined }];
                        this.items.forEach((item, index) => {
                            if (!['analyse', 'consultation', 'prelevement', 'frais'].includes(item.type)) item.type = 'analyse';
                            if (!['aucun', 'pourcentage', 'montant'].includes(item.discount_type)) item.discount_type = 'aucun';
                            if (!['service', 'libre'].includes(item.designation_mode)) item.designation_mode = item.service_id ? 'service' : 'libre';
                            this.calcLine(index);
                        });
                        this.discount_type = ['aucun', 'pourcentage', 'montant'].includes(payload.discount_type) ? payload.discount_type : 'aucun';
                        this.discount_value = f.num(payload.discount_value, 0);
                        this.tax_rate = f.num(payload.tax_rate, 18);
                        const fieldsData = payload.fields || {};
                        f.writeAll(this.$el, fieldsData, ['recipient_type', 'date', 'due_date', 'currency', 'payment_status', 'subject', 'sample_nature', 'company_site', 'pec_number', 'notes']);
                        const desiredContract = f.str(payload.selectedContractId);
                        if (this.selectedClientId) {
                            try { await this.loadClientData(); } catch (e) {}
                        } else {
                            this.agents = [];
                            this.contracts = [];
                        }
                        this.selectedContractId = desiredContract && this.contracts.some(c => String(c.id) === desiredContract) ? desiredContract : '';
                        await this.$nextTick();
                        const desiredAgent = f.str(fieldsData.agent_id);
                        f.write(this.$el, 'agent_id', desiredAgent && f.hasOption(this.$el, 'agent_id', desiredAgent) ? desiredAgent : '');
                    },
                }),

                get selectedContract() { return this.contracts.find(c => c.id == this.selectedContractId) || null; },

                get filteredClients() {
                    const q = (this.clientSearch || '').toLowerCase().trim();
                    if (!q) return this.clients;
                    return this.clients.filter(c =>
                        c.name.toLowerCase().includes(q) || (c.display_type || '').toLowerCase().includes(q)
                    );
                },
                servicesFor(item) {
                    const q = ((item && item.service_search) || '').toLowerCase().trim();
                    const selectedId = item ? String(item.service_id || '') : '';
                    return this.serviceOptions.filter(s => {
                        const isSelected = selectedId && String(s.id) === selectedId;
                        if (isSelected) return true;
                        if (this.catFilter === 'medical' && s.is_alimentaire) return false;
                        if (this.catFilter === 'alimentaire' && !s.is_alimentaire) return false;
                        if (q && !(s.name.toLowerCase().includes(q) || (s.code || '').toLowerCase().includes(q))) return false;
                        return true;
                    });
                },

                serviceGroupsFor(item) {
                    return this.servicesFor(item).reduce((acc, s) => {
                        (acc[s.category_name] = acc[s.category_name] || []).push(s);
                        return acc;
                    }, {});
                },
                selectClient(c) {
                    this.selectedClientId = c.id;
                    this.clientSearch = c.name;
                    this.loadClientData();
                },
                get subtotal() { return this.items.reduce((s, i) => s + (parseFloat(i.net_amount) || 0), 0); },
                get discountAmount() {
                    if (this.discount_type === 'pourcentage') return this.subtotal * (this.discount_value / 100);
                    if (this.discount_type === 'montant') return this.discount_value;
                    return 0;
                },
                get taxAmount() { return (this.subtotal - this.discountAmount) * (this.tax_rate / 100); },
                get total() { return this.subtotal - this.discountAmount + this.taxAmount; },

                addItem() { this.items.push({ service_id: '', service_search: '', designation_mode: 'service', description: '', type: 'analyse', quantity: 1, unit_price: 0, discount_type: 'aucun', discount_value: 0, net_amount: 0 }); },
                removeItem(i) { this.items.splice(i, 1); },
                setItemMode(i, mode) {
                    const item = this.items[i];
                    item.designation_mode = mode;
                    item.item_type = 'service';
                    if (mode === 'libre') this.clearService(i);
                },
                onServiceChange(i) {
                    const item = this.items[i];
                    const s = this.serviceOptions.find(s => String(s.id) === String(item.service_id));
                    if (s) {
                        item.designation_mode = 'service';
                        item.item_type = 'service';
                        item.description = s.name;
                        item.unit_price = s.price;
                        item.type = 'analyse';
                        if (s.is_alimentaire) this.invoiceType = 'controle_alimentaire';
                    }
                    this.calcLine(i);
                },
                calcLine(i) {
                    const item = this.items[i];
                    const lt = (item.quantity || 0) * (item.unit_price || 0);
                    let d = 0;
                    if (item.discount_type === 'pourcentage') d = lt * (item.discount_value / 100);
                    if (item.discount_type === 'montant') d = item.discount_value;
                    item.net_amount = lt - d;
                },
                loadClientData() {
                    if (!this.selectedClientId) { this.agents = []; this.contracts = []; this.selectedContractId = ''; return Promise.resolve(); }
                    const requestedId = String(this.selectedClientId);
                    return fetch(`/invoices/api/client/${this.selectedClientId}`)
                        .then(r => { if (!r.ok) throw new Error('Client introuvable'); return r.json(); })
                        .then(d => {
                            if (String(this.selectedClientId) !== requestedId) return;
                            this.agents = d.client.agents || [];
                            this.contracts = d.client.insurance_contracts || [];
                            this.selectedContractId = d.active_contract ? String(d.active_contract.id) : '';
                        })
                        .catch(() => {
                            if (String(this.selectedClientId) !== requestedId) return;
                            this.selectedClientId = '';
                            this.clientSearch = '';
                            this.agents = [];
                            this.contracts = [];
                            this.selectedContractId = '';
                        });
                },
                formatNumber(n) { return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(n || 0); },
                init() {
                    this.items = (this.items || []).map(i => ({
                        ...i,
                        service_search: i.service_search || '',
                        designation_mode: i.designation_mode || (i.service_id ? 'service' : 'libre'),
                    }));
                    this.initServicePicker();
                    this.initAutoDraft();
                },
            }
        }
    </script>
</x-app-layout>
