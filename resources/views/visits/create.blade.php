<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-900 leading-tight">Nouvelle visite</h2>
            <x-visit-mode current="individuelle" />
        </div>
    </x-slot>

    @php
        $defaultExamRow = [[
            'service_id' => '', 'designation_mode' => 'service', 'description' => '',
            'quantity' => '1', 'unit_price' => '', 'discount_type' => 'pourcentage', 'discount_value' => '0',
            'resultat_valeur' => '', 'unite_mesure' => '', 'valeur_limite' => '', 'est_conforme' => '',
        ]];
        $oldAgentIds = array_values(array_map('strval', old('agent_ids', []) ?: []));
        $prefillClientId = old('client_id', request()->integer('client_id') ?: null);
        $selectedClient = $clients->firstWhere('id', $prefillClientId);
        $clientOptions = $clients->map(fn ($c) => [
            'id' => (string) $c->id,
            'name' => $c->name,
            'type' => $c->type,
            'display_type' => $c->display_type,
        ])->all();
    @endphp

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('visits.store') }}" x-data="visitForm()" @quick-client-created.window="onClientCreated($event.detail)" @quick-contract-created.window="onContractCreated($event.detail)" @include('components.form-draft-attrs', ['formKey' => $formKey, 'draftMeta' => $draftMeta]) class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    @csrf
                    <x-form-draft-banner class="lg:col-span-2" />
                <div class="min-w-0 space-y-6">
                    @if ($errors->any())
                        <div class="rounded-2xl bg-red-50 border border-red-200 px-4 py-3">
                            <ul class="list-disc list-inside text-sm text-red-600 space-y-1">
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
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <label for="client_id" class="block text-sm font-medium text-gray-700">Patient ou client *</label>
                                @can('create client')
                                    <button type="button"
                                        @click="$dispatch('quick-client-open', { scope: 'visit' })"
                                        class="text-xs font-medium text-primary-700 hover:text-primary-900 underline">
                                        ＋ Nouveau client
                                    </button>
                                @endcan
                            </div>
                            <div class="relative mt-1" x-data="{ open: false }" @click.away="open = false">
                                <input type="text"
                                    x-model="clientSearch"
                                    @focus="open = true"
                                    @input="open = true"
                                    placeholder="Rechercher un patient, une société…"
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
                            @error('client_id')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <label for="contract_id" class="block text-sm font-medium text-gray-700">Prise en charge</label>
                                @can('edit client')
                                    <button type="button" x-show="clientId" @click="$dispatch('quick-contract-open', { clientId: clientId, clientName: clientSearch, scope: 'visit' })"
                                        class="text-xs font-medium text-primary-700 hover:text-primary-900 underline">
                                        ＋ Nouveau contrat
                                    </button>
                                @endcan
                            </div>
                            <select name="insurance_contract_id" id="contract_id" x-model="selectedContractId"
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                <option value="">Sans assurance (le patient paie tout)</option>
                                <template x-for="c in contracts" :key="c.id">
                                    <option :value="c.id" x-text="c.insurer + ' — ' + c.coverage_rate + '%'"></option>
                                </template>
                            </select>
                            <p class="mt-1 text-xs text-success" x-show="coverage" x-cloak>
                                ✓ Prise en charge détectée : <span x-text="coverage ? coverage.insurer + ' ' + coverage.coverage_rate + ' %' : ''"></span>
                            </p>
                            @error('insurance_contract_id')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Patient(s) — employés de la société</label>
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
                                            :class="selectedAgentIds.includes(String(a.id)) ? 'border-blue-300 bg-blue-50 text-blue-700' : 'text-gray-700'">
                                            <input type="checkbox" name="agent_ids[]" :value="String(a.id)" x-model="selectedAgentIds"
                                                class="rounded border-gray-300 text-blue-600 focus:ring-primary-500">
                                            <span x-text="a.name + (a.matricule ? ' (' + a.matricule + ')' : '')"></span>
                                        </label>
                                    </template>
                                    <span x-show="selectedAgentIds.length > 1"
                                        class="inline-flex items-center text-xs text-gray-400">
                                        <strong class="mr-1" x-text="selectedAgentIds.length"></strong> employé(s) sélectionné(s)
                                    </span>
                                </div>
                                <p x-show="!filteredAgents.length && agentSearch" class="text-xs text-gray-400">
                                    Aucun employé ne correspond à la recherche.
                                </p>
                            </div>
                            <p x-show="!agents.length" class="mt-1 text-xs text-gray-400">
                                <span x-text="clientId ? 'Patient particulier : aucun employé à choisir.' : 'Choisissez d\'abord le patient ou la société.'"></span>
                            </p>
                        </div>
                        <div>
                            <label for="beneficiary_name" class="block text-sm font-medium text-gray-700">Patient hors liste</label>
                            <input type="text" name="beneficiary_name" id="beneficiary_name" value="{{ old('beneficiary_name') }}"
                                placeholder="Nom du patient s'il n'est pas dans la liste…"
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            <p class="mt-1 text-xs text-gray-400">Facultatif — uniquement si la personne n'est pas dans la liste des employés.</p>
                        </div>

                    </section>
                    <section class="rounded-2xl bg-white p-5 shadow-card sm:p-6">
                        <h3 class="mb-4 flex items-center gap-2 text-base font-semibold text-ink-900">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-700">2</span>
                            Examens
                        </h3>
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
                                <input type="text" name="produit_alimentaire" id="produit_alimentaire" value="{{ old('produit_alimentaire') }}"
                                    placeholder="Ex : Eau minérale, lait, viande..."
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                            <div>
                                <label for="numero_lot" class="block text-sm font-medium text-gray-700">Numéro de lot</label>
                                <input type="text" name="numero_lot" id="numero_lot" value="{{ old('numero_lot') }}" placeholder="Ex : LOT-2026-045"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                            <div>
                                <label for="origine_produit" class="block text-sm font-medium text-gray-700">Origine du produit</label>
                                <input type="text" name="origine_produit" id="origine_produit" value="{{ old('origine_produit') }}" placeholder="Ex : Brasseur de Brazzaville"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                            <div>
                                <label for="date_prelevement" class="block text-sm font-medium text-gray-700">Date de prélèvement</label>
                                <input type="date" name="date_prelevement" id="date_prelevement" value="{{ old('date_prelevement') }}"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                            <div>
                                <label for="type_controle" class="block text-sm font-medium text-gray-700">Type de contrôle</label>
                                <select name="type_controle" id="type_controle"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                    <option value="">— Sélectionner —</option>
                                    <option value="routine" {{ old('type_controle') === 'routine' ? 'selected' : '' }}>Routine</option>
                                    <option value="surveillance" {{ old('type_controle') === 'surveillance' ? 'selected' : '' }}>Surveillance</option>
                                    <option value="plainte" {{ old('type_controle') === 'plainte' ? 'selected' : '' }}>Plainte</option>
                                    <option value="certification" {{ old('type_controle') === 'certification' ? 'selected' : '' }}>Certification</option>
                                </select>
                            </div>
                            <div>
                                <label for="statut_resultat" class="block text-sm font-medium text-gray-700">Résultat global</label>
                                <select name="statut_resultat" id="statut_resultat"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                    <option value="">— Sélectionner —</option>
                                    <option value="en_attente" {{ old('statut_resultat') === 'en_attente' ? 'selected' : '' }}>En attente</option>
                                    <option value="conforme" {{ old('statut_resultat') === 'conforme' ? 'selected' : '' }}>Conforme</option>
                                    <option value="non_conforme" {{ old('statut_resultat') === 'non_conforme' ? 'selected' : '' }}>Non conforme</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    </section>
                    <section class="rounded-2xl bg-white shadow-card" x-data="{ open: true }">
                        <button type="button" @click="open = !open" class="flex w-full items-center justify-between gap-3 p-5 text-left sm:px-6" :aria-expanded="open">
                            <span class="flex items-center gap-2 text-base font-semibold text-ink-900">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-700">3</span>
                                Détails
                            </span>
                            <span class="text-sm text-ink-600" x-show="!open">
                                <span x-text="status === 'realisee' ? 'Réalisée' : (status === 'planifiee' ? 'Planifiée' : (status === 'absent' ? 'Absent' : 'Annulée'))"></span>
                                · date, objet, remise, notes
                            </span>
                            <svg class="h-5 w-5 shrink-0 text-ink-400 transition" :class="open && 'rotate-180'" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                        </button>
                        <div x-show="open" x-cloak class="grid grid-cols-1 gap-5 border-t border-ink-100 p-5 sm:px-6 md:grid-cols-2">
                        <div>
                            <label for="objet" class="block text-sm font-medium text-gray-700">Objet de la visite</label>
                            <input type="text" name="objet" id="objet" value="{{ old('objet') }}" placeholder="Ex : Bilan annuel"
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                        </div>
                        <div>
                            <label for="visit_date" class="block text-sm font-medium text-gray-700">Date de la visite *</label>
                            <input type="date" name="visit_date" id="visit_date" value="{{ old('visit_date', now()->format('Y-m-d')) }}" required
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            @error('visit_date')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="status" class="block text-sm font-medium text-gray-700">Statut *</label>
                            <select name="status" id="status" required x-model="status"
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                <option value="planifiee" {{ old('status') === 'planifiee' ? 'selected' : '' }}>Planifiée</option>
                                <option value="realisee" {{ old('status', 'realisee') === 'realisee' ? 'selected' : '' }}>Réalisée</option>
                                <option value="annulee" {{ old('status') === 'annulee' ? 'selected' : '' }}>Annulée</option>
                                <option value="absent" {{ old('status') === 'absent' ? 'selected' : '' }}>Absent</option>
                            </select>
                            @error('status')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    
                        <div>
                            <label for="discount_value" class="block text-sm font-medium text-gray-700">Remise globale (%)</label>
                            <input type="number" step="0.01" min="0" max="100" name="discount_value" id="discount_value"
                                x-model.number="globalDiscount"
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                        </div>
                        <div>
                            <label for="notes" class="block text-sm font-medium text-gray-700">Notes</label>
                            <textarea name="notes" id="notes" rows="2"
                                class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">{{ old('notes') }}</textarea>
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
                            <div class="flex justify-between gap-3 text-info" x-show="coverage" x-cloak>
                                <dt>Part assurance (<span x-text="coverageRate"></span> %)</dt>
                                <dd class="tabular-nums" x-text="fmt(insurancePart) + ' FCFA'"></dd>
                            </div>
                            <div class="flex justify-between gap-3 font-semibold text-patient">
                                <dt>À payer par le patient</dt>
                                <dd class="tabular-nums" x-text="fmt(patientPart) + ' FCFA'"></dd>
                            </div>
                        </dl>
                    </div>

                    @can('create invoice')
                    <div class="rounded-2xl bg-white p-5 shadow-card" x-show="status === 'realisee'" x-cloak>
                        <h3 class="overline mb-3">@can('manage payments') Encaissement @else Facturation @endcan</h3>
                        @can('manage payments')
                        <fieldset>
                            <legend class="text-sm font-medium text-ink-600">Règlement du ticket modérateur</legend>
                            <div class="mt-1.5 grid grid-cols-1 gap-2 text-sm">
                                <label class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 transition"
                                    :class="paymentTiming === 'maintenant' ? 'border-brand-500 bg-brand-50 text-brand-800' : 'border-ink-200 text-ink-600 hover:bg-ink-25'">
                                    <input type="radio" name="payment_timing" value="maintenant" x-model="paymentTiming" @change="selectPaymentTiming('maintenant')" class="text-brand-600 focus:ring-brand-500">
                                    Encaisser maintenant
                                </label>
                                <label class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 transition"
                                    :class="paymentTiming === 'plus_tard' ? 'border-brand-500 bg-brand-50 text-brand-800' : 'border-ink-200 text-ink-600 hover:bg-ink-25'">
                                    <input type="radio" name="payment_timing" value="plus_tard" x-model="paymentTiming" @change="selectPaymentTiming('plus_tard')" class="text-brand-600 focus:ring-brand-500">
                                    Paiement différé (à encaisser plus tard)
                                </label>
                            </div>
                        </fieldset>
                        <div x-show="paymentTiming === 'maintenant'" class="mt-3" x-cloak>
                            <label for="payment_amount" class="block text-sm font-medium text-ink-600">Montant reçu</label>
                            <div class="relative mt-1">
                                <input type="text" inputmode="decimal" name="payment_amount" id="payment_amount" x-model="paymentAmount"
                                    @input="paymentTouched = true"
                                    class="block w-full rounded-lg border-gray-300 pr-14 text-right text-sm tabular-nums shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-xs text-ink-400">FCFA</span>
                            </div>
                            <p class="mt-1 text-xs text-ink-600" x-show="!paymentTouched || Number(paymentAmount) !== Math.round(patientPart)">
                                Part patient : <button type="button" class="link" @click="paymentAmount = String(Math.round(patientPart)); paymentTouched = false" x-text="fmt(Math.round(patientPart)) + ' FCFA'"></button>
                            </p>
                            <fieldset class="mt-3">
                                <legend class="text-sm font-medium text-ink-600">Mode de paiement</legend>
                                <div class="mt-1.5 grid grid-cols-2 gap-2 text-sm">
                                    @foreach (['especes' => 'Espèces', 'mobile_money' => 'Mobile Money', 'carte' => 'Carte', 'virement' => 'Virement', 'cheque' => 'Chèque'] as $code => $label)
                                        <label class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 transition"
                                            :class="paymentMethod === '{{ $code }}' ? 'border-brand-500 bg-brand-50 text-brand-800' : 'border-ink-200 text-ink-600 hover:bg-ink-25'">
                                            <input type="radio" name="payment_method" value="{{ $code }}" x-model="paymentMethod" class="text-brand-600 focus:ring-brand-500">
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        </div>
                        <div x-show="paymentTiming === 'plus_tard'" class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900" x-cloak>
                            La prestation est validée et facturée sans encaissement. Le ticket modérateur de
                            <strong x-text="fmt(Math.round(patientPart)) + ' FCFA'"></strong>
                            reste à régler : il sera signalé <strong>« Impayé »</strong> sur la facture assureur,
                            puis <strong>« Payé »</strong> dès son enregistrement depuis la fiche facture.
                        </div>
                        @else
                        <input type="hidden" name="payment_amount" value="0">
                        <input type="hidden" name="payment_timing" value="plus_tard">
                        <p class="text-sm text-ink-600">La facture sera émise ; l'encaissement se fera à la comptabilité.</p>
                        @endcan
                        <label class="mt-3 flex items-center gap-2 text-sm text-ink-600">
                            <input type="hidden" name="print_invoice" value="0">
                            <input type="checkbox" name="print_invoice" value="1" {{ old('print_invoice', '1') ? 'checked' : '' }} class="rounded border-ink-200 text-brand-600 focus:ring-brand-500">
                            Imprimer la facture du patient
                        </label>
                    </div>
                    @endcan

                    <div class="space-y-2">
                        @can('create invoice')
                        <button type="submit" name="after_save" value="encaisser" x-show="status === 'realisee' && paymentTiming === 'maintenant'" class="btn btn-primary w-full justify-center" x-cloak>
                            <span x-text="Number(paymentAmount) > 0 ? 'Enregistrer et encaisser' : 'Enregistrer et facturer'"></span>
                        </button>
                        <button type="submit" name="after_save" value="encaisser" x-show="status === 'realisee' && paymentTiming === 'plus_tard'" class="btn btn-primary w-full justify-center" x-cloak>
                            Valider la prestation — paiement différé
                        </button>
                        @endcan
                        @can('create invoice')
                        <button type="submit" name="after_save" value="enregistrer" class="btn w-full justify-center"
                            :class="status === 'realisee' ? 'btn-secondary' : 'btn-primary'">
                            <span x-text="status === 'realisee' ? 'Enregistrer sans facturer' : 'Enregistrer la visite'"></span>
                        </button>
                        @else
                        <button type="submit" name="after_save" value="enregistrer" class="btn btn-primary w-full justify-center">Enregistrer la visite</button>
                        @endcan
                        <a href="{{ route('visits.index') }}" class="block py-1 text-center text-sm text-ink-600 hover:text-ink-900">Annuler</a>
                    </div>
                </aside>

                    @include('components.service-picker-modal')
                </form>
        </div>
    </div>

    @can('create client')
        <x-quick-client-modal :types="['entreprise', 'particulier']" title="Nouveau client" />
    @endcan
    @can('edit client')
        <x-quick-contract-modal :insurers="$insurers" />
    @endcan

    <script>
        function visitForm() {
            return {
                clientId: '{{ $selectedClient?->id }}',
                clientSearch: @json($selectedClient?->name ?? ''),
                selectedContractId: '{{ old('insurance_contract_id') }}',
                selectedAgentIds: @json($oldAgentIds),
                clients: @json($clientOptions),
                contracts: [],
                agents: [],
                agentSearch: '',
                rows: @json(old('exam_items', $defaultExamRow)),
                globalDiscount: @json((float)(old('discount_value', 0))),
                isAlimentaire: @json((bool) (old('produit_alimentaire') || old('numero_lot') || old('origine_produit') || old('date_prelevement') || old('type_controle') || old('statut_resultat'))),
                coverageRate: 0,
                status: @json(old('status', 'realisee')),
                paymentAmount: @json((string) old('payment_amount', auth()->user()->can('manage payments') ? '' : '0')),
                paymentTouched: @json(old('payment_amount') !== null),
                paymentMethod: @json(old('payment_method', 'especes')),
                paymentTiming: @json(old('payment_timing', 'maintenant')),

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
                            status: f.str(this.status),
                            paymentAmount: f.str(this.paymentAmount),
                            paymentTouched: !!this.paymentTouched,
                            paymentMethod: f.str(this.paymentMethod),
                            paymentTiming: f.str(this.paymentTiming),
                            fields: f.readAll(this.$el, ['beneficiary_name', 'objet', 'visit_date', 'produit_alimentaire', 'numero_lot', 'origine_produit', 'date_prelevement', 'type_controle', 'statut_resultat', 'notes', 'print_invoice']),
                        };
                    },
                    async apply(payload) {
                        const f = window.formDraftFields;
                        const rowTemplate = { service_id: '', service_search: '', designation_mode: 'service', description: '', quantity: '1', unit_price: '', discount_type: 'pourcentage', discount_value: '0', resultat_valeur: '', unite_mesure: '', valeur_limite: '', est_conforme: '' };
                        const allowedStatus = ['planifiee', 'realisee', 'annulee', 'absent'];
                        const allowedMethods = ['especes', 'mobile_money', 'carte', 'virement', 'cheque'];
                        this.clientId = f.str(payload.clientId);
                        this.clientSearch = f.str(payload.clientSearch);
                        const desiredContract = f.str(payload.selectedContractId);
                        const desiredAgents = Array.isArray(payload.selectedAgentIds) ? payload.selectedAgentIds.map(String) : [];
                        this.rows = f.normalizeItems(payload.rows, rowTemplate);
                        if (!this.rows.length) this.rows = [{ ...rowTemplate }];
                        this.globalDiscount = f.num(payload.globalDiscount, 0);
                        this.isAlimentaire = !!payload.isAlimentaire;
                        this.status = allowedStatus.includes(payload.status) ? payload.status : 'realisee';
                        this.paymentAmount = f.str(payload.paymentAmount);
                        this.paymentTouched = !!payload.paymentTouched;
                        this.paymentMethod = allowedMethods.includes(payload.paymentMethod) ? payload.paymentMethod : 'especes';
                        this.paymentTiming = payload.paymentTiming === 'plus_tard' ? 'plus_tard' : 'maintenant';
                        if (this.paymentTiming === 'plus_tard') {
                            this.paymentAmount = '0';
                        }
                        this.agentSearch = '';
                        f.writeAll(this.$el, payload.fields || {}, ['beneficiary_name', 'objet', 'visit_date', 'produit_alimentaire', 'numero_lot', 'origine_produit', 'date_prelevement', 'type_controle', 'statut_resultat', 'notes', 'print_invoice']);
                        if (this.clientId) {
                            try { await this.loadClientData(); } catch (e) {}
                        } else {
                            this.contracts = [];
                            this.agents = [];
                        }
                        this.selectedContractId = desiredContract && this.contracts.some(c => String(c.id) === desiredContract) ? desiredContract : '';
                        this.selectedAgentIds = desiredAgents.filter(id => this.agents.some(a => String(a.id) === id));
                    },
                }),

                selectPaymentTiming(timing) {
                    this.paymentTiming = timing;
                    if (timing === 'plus_tard') {
                        this.paymentAmount = '0';
                        this.paymentTouched = true;
                    } else if (!this.paymentTouched || Number(this.paymentAmount) <= 0) {
                        this.paymentAmount = String(Math.round(this.patientPart));
                        this.paymentTouched = false;
                    }
                },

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

                onClientCreated(client) {
                    if (!client || !client.id) return;
                    if (client.scope && client.scope !== 'visit') return;

                    const option = {
                        id: String(client.id),
                        name: client.name,
                        type: client.type,
                        display_type: client.display_type || 'Client',
                    };
                    if (!this.clients.some(c => String(c.id) === option.id)) {
                        this.clients.push(option);
                    }
                    this.selectClient(option);
                },

                onContractCreated(detail) {
                    if (!detail || !detail.contract) return;
                    if (detail.scope && detail.scope !== 'visit') return;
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
                    this.coverageRate = parseFloat(contract.coverage_rate) || 0;
                },

                loadClientData() {
                    this.contracts = [];
                    this.agents = [];
                    this.agentSearch = '';
                    this.selectedAgentIds = [];
                    this.selectedContractId = '';
                    if (!this.clientId) {
                        this.coverageRate = 0;
                        return Promise.resolve();
                    }
                    const requestedId = String(this.clientId);
                    return fetch(`/invoices/api/client/${this.clientId}`).then(r => r.json()).then(d => {
                        if (String(this.clientId) !== requestedId) return;
                        this.agents = d.client.agents || [];
                        const serverContracts = (d.client.insurance_contracts || [])
                            .filter(c => c.is_active)
                            .map(c => ({
                                id: c.id,
                                insurer: c.insurer ? c.insurer.name : 'Assureur',
                                coverage_rate: c.coverage_rate,
                                is_active: c.is_active,
                            }));
                        this.contracts.forEach(c => {
                            if (!serverContracts.some(m => String(m.id) === String(c.id))) serverContracts.push(c);
                        });
                        this.contracts = serverContracts;
                        if (this.selectedContractId && this.contracts.some(c => String(c.id) === String(this.selectedContractId))) {
                            // Conserve le contrat créé entre-temps depuis la modale rapide.
                        } else if (this.contracts.length) {
                            const active = d.active_contract;
                            this.selectedContractId = active ? String(active.id) : '';
                        }
                        this.coverageRate = this.coverage ? parseFloat(this.coverage.coverage_rate) || 0 : 0;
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
                    if (this.clientId) this.loadClientData();
                    this.$watch('selectedContractId', () => {
                        this.coverageRate = this.coverage ? parseFloat(this.coverage.coverage_rate) : 0;
                    });
                    // Le montant reçu suit la part patient tant qu'on ne l'a pas saisi à la main.
                    @can('manage payments')
                    this.$watch('patientPart', (v) => {
                        if (!this.paymentTouched) this.paymentAmount = String(Math.round(v));
                    });
                    @endcan
                    @can('manage payments')
                    if (!this.paymentTouched) this.paymentAmount = String(Math.round(this.patientPart));
                    @endcan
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