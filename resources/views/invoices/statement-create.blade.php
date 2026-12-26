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

            @if ($generatedInvoices->isNotEmpty())
                <section class="rounded-2xl bg-white p-6 shadow-card" aria-labelledby="generated-title">
                    <h3 id="generated-title" class="text-sm font-semibold text-gray-800">Factures créées</h3>
                    <ul class="mt-3 divide-y divide-gray-100 text-sm">
                        @foreach ($generatedInvoices as $generated)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                                <div class="min-w-0">
                                    <a href="{{ route('invoices.show', $generated) }}" class="link font-medium">{{ $generated->number }}</a>
                                    <span class="text-ink-600">· {{ $generated->items->pluck('company_name')->unique()->take(2)->implode(', ') }} — {{ $generated->items->pluck('assured_name')->unique()->take(3)->implode(', ') }}{{ $generated->items->pluck('assured_name')->unique()->count() > 3 ? '…' : '' }}</span>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="whitespace-nowrap font-medium">{{ number_format((float) $generated->total, 0, ',', ' ') }} FCFA</span>
                                    @can('print invoice')
                                        <a href="{{ route('invoices.print', $generated) }}" target="_blank" rel="noopener" class="link">Imprimer</a>
                                    @endcan
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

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
                <x-period-shortcuts start="start_date" end="end_date" class="mt-4" />
                @can('print invoice')
                    <p class="mt-3 text-xs text-gray-500">
                        Besoin d'un relevé sur des prestations de services déjà facturées ?
                        <a :href="reportUrl()" href="{{ route('invoices.report.index') }}" class="link">Relevé des prestations</a>
                    </p>
                @endcan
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

                    {{-- Filtres : sans choix, tout est affiché --}}
                    <template x-if="items.length && recipientType !== 'particulier'">
                        <div class="space-y-4 rounded-2xl bg-white p-6 shadow-card">
                            <template x-if="recipientType === 'assureur'">
                                <fieldset>
                                    <legend class="text-sm font-medium text-gray-700">Entreprises et clients assurés <span class="text-xs font-normal text-gray-400">— aucun choix : tous</span></legend>
                                    <div class="mt-2 flex max-h-40 flex-wrap gap-2 overflow-y-auto">
                                        <template x-for="option in companyOptions" :key="option.key">
                                            <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-1.5 text-sm" :class="companyFilter.includes(option.key) ? 'border-brand-600 bg-brand-50' : 'border-gray-200'">
                                                <input type="checkbox" :value="option.key" x-model="companyFilter" @change="pruneBeneficiaries()" data-filter="company" class="rounded border-gray-300">
                                                <span x-text="option.label"></span>
                                                <span class="text-xs text-gray-500" x-text="option.count + ' · ' + fmt(option.amount)"></span>
                                            </label>
                                        </template>
                                    </div>
                                </fieldset>
                            </template>
                            <fieldset>
                                <legend class="text-sm font-medium text-gray-700"><span x-text="recipientType === 'assureur' ? 'Assurés' : 'Employés'"></span> <span class="text-xs font-normal text-gray-400">— aucun choix : tous</span></legend>
                                <input type="text" x-show="beneficiaryOptions.length > 8" x-model="beneficiarySearch" placeholder="Rechercher un nom…" aria-label="Rechercher un nom dans le filtre"
                                    @keydown.enter.prevent class="mt-2 w-full rounded-lg border-gray-300 text-sm shadow-sm sm:w-72">
                                <div class="mt-2 flex max-h-40 flex-wrap gap-2 overflow-y-auto">
                                    <template x-for="option in shownBeneficiaryOptions" :key="option.key">
                                        <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-1.5 text-sm" :class="beneficiaryFilter.includes(option.key) ? 'border-brand-600 bg-brand-50' : 'border-gray-200'">
                                            <input type="checkbox" :value="option.key" x-model="beneficiaryFilter" data-filter="beneficiary" class="rounded border-gray-300">
                                            <span x-text="option.label"></span>
                                            <span class="text-xs text-gray-500" x-text="option.count + ' · ' + fmt(option.amount)"></span>
                                        </label>
                                    </template>
                                </div>
                            </fieldset>
                        </div>
                    </template>

                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 10a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </div>
                        <input type="text" x-model="search" @keydown.enter.prevent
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
                                    <span class="ml-2 text-xs text-gray-500" x-text="filteredItems.length + ' affichée(s) sur ' + items.length + ' · ' + count + ' cochée(s)'" role="status"></span>
                                </div>
                                <label class="inline-flex items-center gap-1.5 text-xs text-gray-600">
                                    <input type="checkbox" :checked="allSelected" @change="toggleAll()" class="rounded border-gray-300">
                                    Tout sélectionner
                                </label>
                            </div>
                            <p x-show="hiddenCount > 0" class="border-b border-amber-200 bg-warning-soft px-6 py-2 text-xs text-warning">
                                <span x-text="hiddenCount"></span> facture(s) cochée(s) masquée(s) par les filtres ou la recherche : elles ne seront pas facturées.
                            </p>
                            <p x-show="!filteredItems.length" class="px-6 py-6 text-center text-sm text-gray-500">Aucune facture ne correspond aux filtres.</p>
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
                                                    <template x-if="v.collective"><span class="badge badge-warning" title="Le montant ne peut pas être réparti entre les employés">Visite collective, reprise en entier</span></template>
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
                                <input type="text" name="preauthorization_code" id="preauthorization_code" :disabled="groups.length > 1"
                                    placeholder="Ex. numéro de facture transmis par le client"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                            <div>
                                <label for="preauthorization_total" class="block text-sm font-medium text-gray-700">Prix total (P.T)</label>
                                <input type="number" step="0.01" min="0" name="preauthorization_total" id="preauthorization_total" :disabled="groups.length > 1"
                                    placeholder="Ex. 150000"
                                    class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            </div>
                        </div>
                    </div>

                    {{-- Regroupement --}}
                    <template x-if="recipientType !== 'particulier'">
                        <fieldset class="rounded-2xl bg-white p-6 shadow-card">
                            <legend class="float-left text-sm font-semibold text-gray-700">Regroupement</legend>
                            <div class="clear-both flex flex-wrap gap-x-6 gap-y-2 pt-3 text-sm text-gray-700">
                                <label class="inline-flex items-center gap-2"><input type="radio" name="group_by" value="none" x-model="groupBy" class="border-gray-300"> Une seule facture</label>
                                <template x-if="recipientType === 'assureur'">
                                    <label class="inline-flex items-center gap-2"><input type="radio" name="group_by" value="company" x-model="groupBy" class="border-gray-300"> Une facture par entreprise</label>
                                </template>
                                <label class="inline-flex items-center gap-2"><input type="radio" name="group_by" value="beneficiary" x-model="groupBy" class="border-gray-300"> <span x-text="recipientType === 'assureur' ? 'Une facture par assuré' : 'Une facture par employé'"></span></label>
                            </div>
                            <template x-if="groups.length > 1">
                                <div class="mt-4 text-sm">
                                    <p class="font-medium text-gray-800"><span x-text="groups.length"></span> factures seront créées, toutes adressées à <span x-text="recipientName"></span> :</p>
                                    <ul class="mt-2 max-h-48 divide-y divide-gray-100 overflow-y-auto">
                                        <template x-for="group in groups" :key="group.key">
                                            <li class="flex justify-between gap-3 py-1.5" data-group>
                                                <span><span x-text="group.label"></span> <span class="text-xs text-gray-500" x-text="group.count + ' visite(s)'"></span></span>
                                                <span class="whitespace-nowrap" x-text="fmt(group.net) + ' FCFA'"></span>
                                            </li>
                                        </template>
                                    </ul>
                                    <p class="mt-2 text-xs text-gray-500">Le code et le montant de pré-autorisation ne valent que pour une seule facture : ils sont désactivés.</p>
                                </div>
                            </template>
                        </fieldset>
                    </template>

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
                                        <span x-text="groups.length > 1 ? 'Générer ' + groups.length + ' factures' : 'Générer la facture'"></span>
                                        (<span x-text="count"></span> visite(s))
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
                recipients: @js($clients->mapWithKeys(fn ($client) => [$client->id => ['type' => $client->type, 'name' => $client->name]])),
                recipientId: @json((string) ($selectedRecipientId ?? '')),
                startDate: @json($selectedStart),
                endDate: @json($selectedEnd),
                items: [],
                search: '',
                companyFilter: [],
                beneficiaryFilter: [],
                beneficiarySearch: '',
                groupBy: 'none',
                request: 0,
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
                    this.recipients[client.id] = { type: client.type, name: client.name };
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

                get recipientType() {
                    return this.recipients[this.recipientId]?.type || '';
                },
                get recipientName() {
                    return this.recipients[this.recipientId]?.name || '';
                },

                // Choix d'un filtre, avec le nombre de visites et le montant concernés.
                options(items, choices) {
                    const options = {};
                    for (const item of items) {
                        for (const [key, label] of Object.entries(choices(item))) {
                            options[key] ??= { key, label, count: 0, amount: 0 };
                            options[key].count++;
                            options[key].amount += item.included_amount || 0;
                        }
                    }
                    return Object.values(options).sort((a, b) => a.label.localeCompare(b.label, 'fr'));
                },
                get companyItems() {
                    return this.companyFilter.length
                        ? this.items.filter(v => this.companyFilter.includes(String(v.company_id)))
                        : this.items;
                },
                get companyOptions() {
                    return this.options(this.items, v => ({ [v.company_id]: v.client_name }));
                },
                get beneficiaryOptions() {
                    return this.options(this.companyItems, v => v.beneficiary_options);
                },
                get shownBeneficiaryOptions() {
                    const q = this.beneficiarySearch.toLowerCase().trim();
                    return this.beneficiaryOptions.filter(o => !q || o.label.toLowerCase().includes(q) || this.beneficiaryFilter.includes(o.key));
                },
                // Un assuré choisi disparaît du filtre si son entreprise n'est plus retenue.
                pruneBeneficiaries() {
                    const keys = this.beneficiaryOptions.map(o => o.key);
                    this.beneficiaryFilter = this.beneficiaryFilter.filter(key => keys.includes(key));
                },

                get filteredItems() {
                    const q = (this.search || '').toLowerCase().trim();
                    return this.companyItems
                        .filter(v => !this.beneficiaryFilter.length
                            || Object.keys(v.beneficiary_options).some(key => this.beneficiaryFilter.includes(key)))
                        .filter(v => !q || [v.number, v.assured_name, v.client_name, v.objet]
                            .some(field => (field || '').toLowerCase().includes(q)));
                },
                get allSelected() {
                    return this.filteredItems.length > 0 && this.filteredItems.every(v => this.selectedIds.includes(v.id));
                },
                // Seules les factures cochées ET affichées sont facturées : ce sont
                // aussi les seules lignes présentes dans le formulaire.
                selectedItems() {
                    return this.filteredItems.filter(v => this.selectedIds.includes(v.id));
                },
                get hiddenCount() {
                    return this.selectedIds.length - this.count;
                },
                get groups() {
                    const groups = {};
                    for (const item of this.selectedItems()) {
                        const [key, label] = {
                            company: [item.company_id, item.client_name],
                            beneficiary: [item.beneficiary_key, item.beneficiary_label],
                        }[this.groupBy] || ['all', ''];
                        groups[key] ??= { key, label, count: 0, base: 0 };
                        groups[key].count++;
                        groups[key].base += item.included_amount || 0;
                    }
                    return Object.values(groups).map(group => ({ ...group, net: this.net(group.base) }));
                },
                net(base) {
                    const discount = Math.round(base * (parseFloat(this.discountValue) || 0)) / 100;
                    return Math.max(0, base - discount);
                },
                reportUrl() {
                    const params = new URLSearchParams({ recipient_id: this.recipientId, start_date: this.startDate, end_date: this.endDate });
                    this.companyFilter.forEach(id => params.append('companies[]', id));
                    this.beneficiaryFilter.forEach(key => params.append('beneficiaries[]', key));
                    return '{{ route('invoices.report.index') }}?' + params.toString();
                },
                get complet() {
                    return this.selectedItems().reduce((s, v) => s + (v.total || 0), 0);
                },
                get base() {
                    return this.selectedItems().reduce((s, v) => s + (v.included_amount || 0), 0);
                },
                get count() {
                    return this.selectedItems().length;
                },
                get netToPay() {
                    return this.groups.reduce((sum, group) => sum + group.net, 0);
                },
                get discountAmount() {
                    return this.base - this.netToPay;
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
                    const visible = this.filteredItems.map(v => v.id);
                    this.selectedIds = this.allSelected
                        ? this.selectedIds.filter(id => !visible.includes(id))
                        : [...new Set([...this.selectedIds, ...visible])];
                },

                fmt(n) {
                    return n.toLocaleString('fr-FR', { maximumFractionDigits: 0 });
                },

                fmtRate(n) {
                    return Number(n || 0).toLocaleString('fr-FR', { maximumFractionDigits: 2 });
                },

                loadOptions() {
                    // Autre destinataire ou autre période : la sélection repart de zéro.
                    this.selectedIds = [];
                    this.companyFilter = [];
                    this.beneficiaryFilter = [];
                    this.beneficiarySearch = '';
                    this.search = '';
                    this.groupBy = 'none';
                    const request = ++this.request;

                    if (!this.recipientId || !this.startDate || !this.endDate) {
                        this.items = [];
                        this.loading = false;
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
                            // Réponse d'une demande remplacée entre-temps.
                            if (request !== this.request) return;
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
                        .catch(() => {
                            if (request !== this.request) return;
                            this.items = [];
                            this.loading = false;
                        });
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
