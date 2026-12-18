@php
    $canQuickCreateClient = auth()->user()->can('create client') || auth()->user()->can('manage insurers');
    $quickClientTypes = auth()->user()->can('create client')
        ? ['assureur', 'entreprise', 'particulier']
        : ['assureur'];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold text-xl text-gray-900 leading-tight">Facture assureur / entreprise</h2>
                <p class="text-sm text-gray-500 mt-0.5">Regroupement de factures de visite sur une période libre — assureur, entreprise ou particulier</p>
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6" x-data="statementWizard()" @quick-client-created.window="onClientCreated($event.detail)">
            <x-flash />

            <div class="bg-white shadow-card rounded-2xl p-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 items-end">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <label for="recipient_id" class="block text-sm font-medium text-gray-700">Destinataire *</label>
                            @if ($canQuickCreateClient)
                                <button type="button"
                                    @click="$dispatch('quick-client-open', { type: '{{ $quickClientTypes[0] }}', scope: 'statement' })"
                                    class="text-xs font-medium text-primary-700 hover:text-primary-900 underline">
                                    ＋ Nouveau destinataire
                                </button>
                            @endif
                        </div>
                        <select id="recipient_id" x-model="recipientId" x-on:change="applyDefaultDiscount(); loadOptions()"
                            class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            <option value="">— Sélectionner un destinataire —</option>
                            @php
                                $recipientGroups = [
                                    'assureur' => ['label' => 'Assureurs', 'clients' => $clients->where('type', 'assureur')],
                                    'entreprise' => ['label' => 'Entreprises', 'clients' => $clients->where('type', 'entreprise')],
                                    'particulier' => ['label' => 'Particuliers', 'clients' => $clients->where('type', 'particulier')],
                                ];
                            @endphp
                            @foreach ($recipientGroups as $groupKey => $group)
                                @if ($group['clients']->isNotEmpty())
                                    <optgroup label="{{ $group['label'] }}" data-recipient-type="{{ $groupKey }}">
                                        @foreach ($group['clients'] as $client)
                                            <option value="{{ $client->id }}" {{ (int) ($selectedRecipientId ?? 0) === (int) $client->id ? 'selected' : '' }}>
                                                {{ $client->name }}
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </select>
                        <p x-show="notice" x-text="notice" x-cloak class="mt-1 text-xs text-green-600"></p>
                        <p class="text-xs text-gray-400 mt-1">
                            Assureur : part assurance des visites assurées. Entreprise / particulier : part patient des visites non assurées.
                        </p>
                    </div>
                    <div>
                        <label for="start_date" class="block text-sm font-medium text-gray-700">Du *</label>
                        <input type="date" id="start_date" x-model="startDate" x-on:change="loadOptions()"
                            class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                    </div>
                    <div>
                        <label for="end_date" class="block text-sm font-medium text-gray-700">Au *</label>
                        <input type="date" id="end_date" x-model="endDate" x-on:change="loadOptions()"
                            class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                    </div>
                </div>
                <p class="text-xs text-gray-500 mt-3">
                    Certification SFEC : une facture périodique d'assureur ou d'entreprise peut être certifiée ; pour les visites assurées, la facture de visite (net = part patient) et la facture périodique de l'assureur (net = part assureur) sont toutes deux certifiables. Les factures de visite des particuliers non assurés sont certifiées directement et ne doivent pas être regroupées pour être certifiées.
                </p>
            </div>

            <template x-if="loading">
                <div class="bg-white shadow-card rounded-2xl px-5 py-8 text-center text-sm text-gray-400">Chargement…</div>
            </template>

            <template x-if="recipientId && !loading">
                <form method="POST" action="{{ route('invoices.statement.store') }}" class="space-y-6">
                    @csrf
                    <input type="hidden" name="recipient_id" :value="recipientId">
                    <input type="hidden" name="start_date" :value="startDate">
                    <input type="hidden" name="end_date" :value="endDate">

                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 10a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </div>
                        <input type="text" x-model="search"
                            placeholder="Rechercher une facture, un assuré, un client..."
                            class="w-full pl-10 rounded-lg border-gray-300 shadow-sm text-sm">
                    </div>

                    <template x-if="!items.length">
                        <div class="bg-white shadow-card rounded-2xl px-5 py-8 text-center text-sm text-gray-500">
                            Aucune facture de visite éligible pour ce destinataire sur la période sélectionnée.
                        </div>
                    </template>

                    <template x-if="items.length">
                        <div class="bg-white shadow-card rounded-2xl overflow-hidden">
                            <div class="px-6 py-4 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2 bg-gray-50">
                                <div>
                                    <span class="text-sm font-semibold text-gray-800">Factures de visite</span>
                                    <span class="ml-2 text-xs text-gray-500" x-text="items.length + ' facture(s) éligible(s)'"></span>
                                </div>
                                <label class="inline-flex items-center gap-1.5 text-xs text-gray-600">
                                    <input type="checkbox" :checked="allSelected" @change="toggleAll()" class="rounded border-gray-300">
                                    Tout sélectionner
                                </label>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200 text-sm">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-6 py-2 text-left text-xs font-medium text-gray-500 uppercase w-8"></th>
                                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Facture</th>
                                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Date / Assuré</th>
                                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Objet / prestation</th>
                                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Montant complet</th>
                                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Remise prise en charge</th>
                                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Net inclus</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-200">
                                        <template x-for="v in filteredItems" :key="v.id">
                                            <tr :class="isSelected(v.id) ? 'bg-blue-50' : 'hover:bg-gray-50'">
                                                <td class="px-6 py-2">
                                                    <input type="checkbox" name="visit_invoice_ids[]" :value="v.id" :checked="isSelected(v.id)" @change="toggle(v)"
                                                        class="rounded border-gray-300 text-blue-600 focus:ring-primary-500">
                                                </td>
                                                <td class="px-4 py-2 whitespace-nowrap">
                                                    <a :href="'{{ url('/invoices') }}/' + v.id" class="font-medium text-primary-700 hover:underline" x-text="v.number"></a>
                                                </td>
                                                <td class="px-4 py-2 whitespace-nowrap">
                                                    <div class="text-gray-700" x-text="v.visit_date"></div>
                                                    <div class="text-xs text-gray-400" x-text="v.assured_name"></div>
                                                </td>
                                                <td class="px-4 py-2">
                                                    <div class="font-medium text-gray-900" x-text="v.objet"></div>
                                                    <div class="text-xs text-gray-400" x-text="v.client_name"></div>
                                                </td>
                                                <td class="px-4 py-2 text-right text-gray-600 whitespace-nowrap" x-text="fmt(v.total) + ' FCFA'"></td>
                                                <td class="px-4 py-2 text-right text-blue-700 whitespace-nowrap">
                                                    <template x-if="v.coverage_discount_amount > 0">
                                                        <div>
                                                            <span x-text="'-' + fmt(v.coverage_discount_amount) + ' FCFA'"></span>
                                                            <div class="text-xs text-gray-400" x-text="fmtRate(v.coverage_discount_rate) + '%'"></div>
                                                        </div>
                                                    </template>
                                                    <template x-if="!(v.coverage_discount_amount > 0)">
                                                        <span class="text-gray-400">—</span>
                                                    </template>
                                                </td>
                                                <td class="px-4 py-2 text-right font-medium text-blue-700 whitespace-nowrap" x-text="fmt(v.included_amount) + ' FCFA'"></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </template>

                    {{-- Désignation de la mission (facultatif) --}}
                    <div class="bg-white shadow-card rounded-2xl p-6">
                        <div class="flex items-baseline justify-between gap-4 mb-3">
                            <h4 class="text-sm font-semibold text-gray-700">Désignation de la mission (facultatif)</h4>
                            <span class="text-xs text-gray-400">Repris dans l'en-tête de la facture</span>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div>
                                <label for="subject" class="block text-sm font-medium text-gray-700">Objet</label>
                                <input type="text" name="subject" id="subject" placeholder="Ex. Contrôle périodique des eaux de production"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                            <div>
                                <label for="sample_nature" class="block text-sm font-medium text-gray-700">Nature des échantillons</label>
                                <input type="text" name="sample_nature" id="sample_nature" placeholder="Ex. Eau, aliment, surface..."
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                            <div>
                                <label for="company_site" class="block text-sm font-medium text-gray-700">Site de l'entreprise</label>
                                <select x-model="companySiteMode" id="company_site"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                    <option value="">— Aucun / sélectionner —</option>
                                    @foreach ($entrepriseSites as $entreprise)
                                        <optgroup label="{{ $entreprise->name }}">
                                            @foreach ($entreprise->sites as $site)
                                                <option value="{{ $site->name }}">{{ $site->name }}@if($site->city) · {{ $site->city }} @endif</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                    <option value="__autre__">Autre (saisie libre)…</option>
                                </select>
                                <input type="text" x-show="companySiteMode === '__autre__'" x-model="companySiteOther"
                                    placeholder="Ex. Usine Bonabéri, siège..."
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                <input type="hidden" name="company_site" :value="companySiteValue">
                                @if ($entrepriseSites->isEmpty())
                                    <p class="mt-1 text-xs text-gray-400">Aucun site référencé. Ajoutez-en depuis la fiche entreprise.</p>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Facture (nomenclature du client) --}}
                    <div class="bg-white shadow-card rounded-2xl p-6">
                        <div class="flex items-baseline justify-between gap-4 mb-3">
                            <h4 class="text-sm font-semibold text-gray-700">Facture</h4>
                            <span class="text-xs text-gray-400">Nomenclature propre au client · code de pré-autorisation</span>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label for="preauthorization_code" class="block text-sm font-medium text-gray-700">Code de pré-autorisation</label>
                                <input type="text" name="preauthorization_code" id="preauthorization_code"
                                    placeholder="Ex. numéro de facture transmis par le client"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                            <div>
                                <label for="preauthorization_total" class="block text-sm font-medium text-gray-700">Prix total (P.T)</label>
                                <input type="number" step="0.01" min="0" name="preauthorization_total" id="preauthorization_total"
                                    placeholder="Ex. 150000"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                        </div>
                    </div>

                    {{-- Options & totaux --}}
                    <div class="bg-white shadow-card rounded-2xl p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label for="discount_value" class="block text-sm font-medium text-gray-700">
                                    Remise négociée (%)
                                    <template x-if="defaultDiscount > 0">
                                        <span class="ml-1 text-xs text-gray-400">(préconfigurée : <span x-text="defaultDiscount"></span>%)</span>
                                    </template>
                                </label>
                                <input type="number" step="0.01" min="0" max="100" name="discount_value" id="discount_value"
                                    x-model.number="discountValue"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                <p class="text-xs text-gray-400 mt-1">Remise libre. Saisissez 0 pour n'accorder aucune remise.</p>
                            </div>
                            <div class="flex justify-end items-end">
                                <div class="w-full space-y-1 text-sm">
                                    <div class="flex justify-between">
                                        <span class="text-gray-500">Montant complet (factures retenues) :</span>
                                        <span class="font-medium" x-text="fmt(complet) + ' FCFA'"></span>
                                    </div>
                                    <div class="flex justify-between text-blue-600">
                                        <span>Montant inclus (base) :</span>
                                        <span class="font-medium" x-text="fmt(base) + ' FCFA'"></span>
                                    </div>
                                    <div class="flex justify-between text-red-600" x-show="discountValue > 0">
                                        <span>Remise (<span x-text="discountValue"></span>%) :</span>
                                        <span class="font-medium" x-text="'- ' + fmt(discountAmount) + ' FCFA'"></span>
                                    </div>
                                    <div class="flex justify-between border-t border-gray-300 pt-1">
                                        <span class="font-semibold">Net à payer :</span>
                                        <span class="font-bold text-lg" x-text="fmt(netToPay) + ' FCFA'"></span>
                                    </div>
                                    <p class="text-xs text-gray-400 mt-1" x-show="!count">Aucune facture sélectionnée.</p>
                                    <button type="submit" :disabled="!count"
                                        :class="count ? 'bg-primary-600 hover:bg-primary-700' : 'bg-gray-300 cursor-not-allowed'"
                                        class="w-full mt-2 text-white text-sm font-medium px-4 py-2.5 rounded-lg transition">
                                        Générer la facture (<span x-text="count"></span> facture(s))
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </template>
        </div>
    </div>

    <script>
        function statementWizard() {
            return {
                recipientDiscounts: @json($recipientDiscounts),
                recipientId: @json((string) ($selectedRecipientId ?? '')),
                startDate: @json($selectedStart),
                endDate: @json($selectedEnd),
                items: [],
                search: '',
                selectedIds: [],
                discountValue: 0,
                defaultDiscount: 0,
                loading: false,
                notice: '',
                companySiteMode: '',
                companySiteOther: '',
                selectedVisitInvoiceId: @json($selectedVisitInvoiceId ?? null),
                selectedVisitInvoiceIds: @json($selectedVisitInvoiceIds ?? []),

                onClientCreated(client) {
                    if (!client || !client.id) return;
                    if (client.scope && client.scope !== 'statement') return;

                    this.recipientDiscounts[client.id] = parseFloat(client.discount_rate || 0);
                    this.addRecipientOption(client);
                    this.recipientId = String(client.id);
                    this.applyDefaultDiscount();
                    this.selectedIds = [];
                    this.notice = client.name + ' créé et sélectionné.';
                    this.loadOptions();
                },

                addRecipientOption(client) {
                    const select = document.getElementById('recipient_id');
                    if (!select) return;
                    const labels = {
                        assureur: 'Assureurs',
                        entreprise: 'Entreprises',
                        particulier: 'Particuliers',
                    };
                    let group = select.querySelector('optgroup[data-recipient-type="' + client.type + '"]');
                    if (!group) {
                        group = document.createElement('optgroup');
                        group.label = labels[client.type] || 'Autres';
                        group.dataset.recipientType = client.type;
                        select.appendChild(group);
                    }
                    if (!group.querySelector('option[value="' + client.id + '"]')) {
                        const option = document.createElement('option');
                        option.value = String(client.id);
                        option.textContent = client.name;
                        group.appendChild(option);
                    }
                    select.value = String(client.id);
                },

                get companySiteValue() {
                    if (this.companySiteMode === '__autre__') return this.companySiteOther;
                    return this.companySiteMode;
                },

                applyDefaultDiscount() {
                    const rate = parseFloat(this.recipientDiscounts[this.recipientId] || 0);
                    this.defaultDiscount = rate;
                    this.discountValue = rate;
                },

                get filteredItems() {
                    const q = (this.search || '').toLowerCase().trim();
                    if (!q) return this.items;
                    return this.items.filter(v =>
                        [v.number, v.assured_name, v.client_name, v.objet]
                            .some(field => (field || '').toLowerCase().includes(q))
                    );
                },
                get allSelected() {
                    return this.items.length > 0 && this.items.every(v => this.selectedIds.includes(v.id));
                },
                selectedItems() {
                    return this.items.filter(v => this.selectedIds.includes(v.id));
                },
                get complet() {
                    return this.selectedItems().reduce((s, v) => s + (v.total || 0), 0);
                },
                get base() {
                    return this.selectedItems().reduce((s, v) => s + (v.included_amount || 0), 0);
                },
                get count() {
                    return this.selectedIds.length;
                },
                get discountAmount() {
                    return this.base * ((parseFloat(this.discountValue) || 0) / 100);
                },
                get netToPay() {
                    return Math.max(0, this.base - this.discountAmount);
                },

                isSelected(id) {
                    return this.selectedIds.includes(id);
                },
                toggle(item) {
                    const i = this.selectedIds.indexOf(item.id);
                    if (i >= 0) this.selectedIds.splice(i, 1);
                    else this.selectedIds.push(item.id);
                },
                toggleAll() {
                    if (this.allSelected) {
                        this.selectedIds = [];
                    } else {
                        this.selectedIds = this.items.map(v => v.id);
                    }
                },

                fmt(n) {
                    return n.toLocaleString('fr-FR', { maximumFractionDigits: 0 });
                },

                fmtRate(n) {
                    return Number(n || 0).toLocaleString('fr-FR', { maximumFractionDigits: 2 });
                },

                loadOptions() {
                    if (!this.recipientId || !this.startDate || !this.endDate) {
                        this.items = [];
                        this.selectedIds = [];
                        return;
                    }
                    this.loading = true;
                    const params = new URLSearchParams({
                        recipient_id: this.recipientId,
                        start_date: this.startDate,
                        end_date: this.endDate,
                    });
                    fetch(`{{ route('invoices.statement.options') }}?${params.toString()}`, {
                        headers: { Accept: 'application/json' },
                    })
                        .then(r => {
                            if (r.status === 401 || r.status === 419) {
                                window.location.href = '{{ route('login') }}';
                                throw new Error('session-expired');
                            }
                            if (!r.ok) throw new Error('options');
                            return r.json();
                        })
                        .then(d => {
                            this.items = d.items || [];
                            this.loading = false;

                            if (this.selectedVisitInvoiceId) {
                                const exists = this.items.some(v => Number(v.id) === Number(this.selectedVisitInvoiceId));
                                if (exists) this.selectedIds = [Number(this.selectedVisitInvoiceId)];
                                this.selectedVisitInvoiceId = null;
                            }

                            if (Array.isArray(this.selectedVisitInvoiceIds) && this.selectedVisitInvoiceIds.length) {
                                const availableIds = this.items.map(v => Number(v.id));
                                const requestedIds = this.selectedVisitInvoiceIds
                                    .map(id => Number(id))
                                    .filter(id => availableIds.includes(id));
                                if (requestedIds.length) {
                                    this.selectedIds = Array.from(new Set(requestedIds));
                                }
                                this.selectedVisitInvoiceIds = [];
                            }
                        })
                        .catch(() => { this.loading = false; });
                },

                init() {
                    this.applyDefaultDiscount();
                    if (this.recipientId) {
                        this.loadOptions();
                    }
                }
            }
        }
    </script>

    @if ($canQuickCreateClient)
        <x-quick-client-modal :types="$quickClientTypes" title="Nouveau destinataire" />
    @endif
</x-app-layout>
