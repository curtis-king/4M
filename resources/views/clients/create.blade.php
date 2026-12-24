@php
    $initialType = old('type', $selectedType ?? 'particulier');
    if (! in_array($initialType, ['particulier', 'entreprise', 'assureur'], true)) {
        $initialType = 'particulier';
    }
    $initialRecipientType = old(
        'recipient_type',
        in_array($initialType, ['entreprise', 'assureur'], true) ? 'business' : 'individual'
    );
    $initialCovered = old('link_type') === 'assureur' && $initialType !== 'assureur';
    $showFiscalByDefault = $initialType !== 'particulier'
        || old('recipient_type') !== null
        || old('niu') !== null
        || old('rccm') !== null
        || old('company_name') !== null
        || old('company_nif') !== null
        || old('company_rcs') !== null;
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('clients.index') }}" class="text-ink-400 hover:text-ink-900 transition" aria-label="Retour aux clients">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                </svg>
            </a>
            <div>
                <h2 class="font-semibold text-xl text-ink-900 leading-tight">Nouveau client</h2>
                <p class="text-xs text-ink-600 mt-0.5">Les champs marqués d'un <span class="text-danger">*</span> sont obligatoires.</p>
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            @if ($errors->any())
                <div class="mb-4 bg-danger-soft border border-danger/20 text-danger px-4 py-3 rounded-lg text-sm" role="alert">
                    <ul class="list-disc list-inside">
                        @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('clients.store') }}" x-data="clientForm()" @input="syncValues()" @change="syncValues()"
                @submit="if (submitting) { $event.preventDefault(); return; } submitting = true" @include('components.form-draft-attrs', ['formKey' => $formKey, 'draftMeta' => $draftMeta]) class="space-y-5">
                @csrf
                <x-form-draft-banner />

                {{-- 1. Type de client --}}
                <section class="bg-white shadow-card rounded-2xl p-6">
                    <div class="flex items-center gap-3 mb-4">
                        <span class="inline-flex items-center justify-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700">1</span>
                        <h3 class="text-sm font-semibold text-ink-900">Type de client</h3>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4" role="radiogroup" aria-label="Type de client">
                        <label for="type-particulier"
                            class="relative flex cursor-pointer rounded-xl border bg-white p-4 transition hover:border-gray-300"
                            @focusin="focusedType = 'particulier'" @focusout="focusedType = ''"
                            :class="(clientType === 'particulier' ? 'border-brand-500 bg-brand-50' : 'border-ink-200') + (focusedType === 'particulier' ? ' ring-2 ring-primary-600' : '')">
                            <input type="radio" id="type-particulier" name="type" value="particulier"
                                x-model="clientType" @change="onTypeChange()" class="sr-only">
                            <span class="flex flex-col">
                                <span class="text-sm font-semibold" :class="clientType === 'particulier' ? 'text-brand-700' : 'text-ink-900'">Particulier</span>
                                <span class="mt-1 text-xs text-ink-600">Patient pris en charge à titre personnel.</span>
                            </span>
                        </label>

                        <label for="type-entreprise"
                            class="relative flex cursor-pointer rounded-xl border bg-white p-4 transition hover:border-gray-300"
                            @focusin="focusedType = 'entreprise'" @focusout="focusedType = ''"
                            :class="(clientType === 'entreprise' ? 'border-brand-500 bg-brand-50' : 'border-ink-200') + (focusedType === 'entreprise' ? ' ring-2 ring-primary-600' : '')">
                            <input type="radio" id="type-entreprise" name="type" value="entreprise"
                                x-model="clientType" @change="onTypeChange()" class="sr-only">
                            <span class="flex flex-col">
                                <span class="text-sm font-semibold" :class="clientType === 'entreprise' ? 'text-brand-700' : 'text-ink-900'">Entreprise</span>
                                <span class="mt-1 text-xs text-ink-600">Société, ONG ou administration ; peut recevoir des visites groupées et une facturation périodique.</span>
                            </span>
                        </label>

                        <label for="type-assureur"
                            class="relative flex cursor-pointer rounded-xl border bg-white p-4 transition hover:border-gray-300"
                            @focusin="focusedType = 'assureur'" @focusout="focusedType = ''"
                            :class="(clientType === 'assureur' ? 'border-brand-500 bg-brand-50' : 'border-ink-200') + (focusedType === 'assureur' ? ' ring-2 ring-primary-600' : '')">
                            <input type="radio" id="type-assureur" name="type" value="assureur"
                                x-model="clientType" @change="onTypeChange()" class="sr-only">
                            <span class="flex flex-col">
                                <span class="text-sm font-semibold" :class="clientType === 'assureur' ? 'text-brand-700' : 'text-ink-900'">Assureur</span>
                                <span class="mt-1 text-xs text-ink-600">Organisme qui prend en charge une partie des examens.</span>
                            </span>
                        </label>
                    </div>
                    @error('type')
                        <p class="mt-2 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </section>

                {{-- 2. Identité --}}
                <section class="bg-white shadow-card rounded-2xl p-6">
                    <div class="flex items-center gap-3 mb-4">
                        <span class="inline-flex items-center justify-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700">2</span>
                        <h3 class="text-sm font-semibold text-ink-900">Identité</h3>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label for="name" class="block text-sm font-medium text-gray-700 mb-1">
                                <span x-text="['entreprise', 'assureur'].includes(clientType) ? 'Raison sociale' : 'Nom complet'"></span>
                                <span class="text-danger">*</span>
                            </label>
                            <input type="text" id="name" name="name" value="{{ old('name') }}" required
                                :placeholder="['entreprise', 'assureur'].includes(clientType) ? 'SARL ...' : 'Kabongo Pierre'"
                                aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}"
                                @error('name') aria-describedby="name-error" @enderror
                                class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('name') border-red-400 @enderror">
                            @error('name')
                                <p id="name-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">Téléphone <span x-cloak x-show="isRequired('phone')" class="text-danger">*</span></label>
                            <input type="tel" id="phone" name="phone" :required="isRequired('phone')" value="{{ old('phone') }}" inputmode="tel"
                                pattern="[0-9+ ]{8,20}" placeholder="+242 06 777 00 11"
                                aria-invalid="{{ $errors->has('phone') ? 'true' : 'false' }}"
                                aria-describedby="phone-help @error('phone') phone-error @enderror"
                                class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('phone') border-red-400 @enderror">
                            <p id="phone-help" class="mt-1 text-xs text-ink-400">Format : +242 06 777 00 11</p>
                            @error('phone')
                                <p id="phone-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email <span x-cloak x-show="isRequired('email')" class="text-danger">*</span></label>
                            <input type="email" id="email" name="email" :required="isRequired('email')" value="{{ old('email') }}"
                                placeholder="nom@exemple.com"
                                aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
                                @error('email') aria-describedby="email-error" @enderror
                                class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('email') border-red-400 @enderror">
                            @error('email')
                                <p id="email-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </section>

                {{-- 3. Coordonnées --}}
                <section class="bg-white shadow-card rounded-2xl p-6">
                    <div class="flex items-center gap-3 mb-4">
                        <span class="inline-flex items-center justify-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700">3</span>
                        <h3 class="text-sm font-semibold text-ink-900">Coordonnées</h3>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="city" class="block text-sm font-medium text-gray-700 mb-1">Ville <span x-cloak x-show="isRequired('city')" class="text-danger">*</span></label>
                            <select name="city" :required="isRequired('city')" id="city"
                                aria-invalid="{{ $errors->has('city') ? 'true' : 'false' }}"
                                @error('city') aria-describedby="city-error" @enderror
                                class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('city') border-red-400 @enderror">
                                <option value="">—</option>
                                @foreach (\App\Support\ClientFields::CITIES as $c)
                                    <option value="{{ $c }}" {{ old('city') === $c ? 'selected' : '' }}>{{ $c }}</option>
                                @endforeach
                            </select>
                            @error('city')
                                <p id="city-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="address" class="block text-sm font-medium text-gray-700 mb-1">Adresse <span x-cloak x-show="isRequired('address')" class="text-danger">*</span></label>
                            <input type="text" id="address" name="address" :required="isRequired('address')" value="{{ old('address') }}" placeholder="Quartier, avenue..."
                                aria-invalid="{{ $errors->has('address') ? 'true' : 'false' }}"
                                @error('address') aria-describedby="address-error" @enderror
                                class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('address') border-red-400 @enderror">
                            @error('address')
                                <p id="address-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </section>

                {{-- 4. Personne de contact --}}
                <section x-show="clientType !== 'particulier'" x-cloak class="bg-white shadow-card rounded-2xl p-6">
                    <div class="flex items-center gap-3 mb-4">
                        <span class="inline-flex items-center justify-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700" x-text="step('contact')">4</span>
                        <h3 class="text-sm font-semibold text-ink-900">Personne de contact</h3>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="contact_name" class="block text-sm font-medium text-gray-700 mb-1">Nom <span x-cloak x-show="isRequired('contact_name')" class="text-danger">*</span></label>
                            <input type="text" id="contact_name" name="contact_name" :required="isRequired('contact_name')" value="{{ old('contact_name') }}"
                                aria-invalid="{{ $errors->has('contact_name') ? 'true' : 'false' }}"
                                @error('contact_name') aria-describedby="contact-name-error" @enderror
                                class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('contact_name') border-red-400 @enderror">
                            @error('contact_name')
                                <p id="contact-name-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="contact_phone" class="block text-sm font-medium text-gray-700 mb-1">Téléphone <span x-cloak x-show="isRequired('contact_phone')" class="text-danger">*</span></label>
                            <input type="tel" id="contact_phone" name="contact_phone" :required="isRequired('contact_phone')" inputmode="tel" pattern="[0-9+ ]{8,20}"
                                value="{{ old('contact_phone') }}" placeholder="+242 06 777 00 11"
                                aria-invalid="{{ $errors->has('contact_phone') ? 'true' : 'false' }}"
                                @error('contact_phone') aria-describedby="contact-phone-error" @enderror
                                class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('contact_phone') border-red-400 @enderror">
                            @error('contact_phone')
                                <p id="contact-phone-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </section>

                {{-- 5. Assurance et prise en charge --}}
                <section x-show="clientType !== 'assureur'" x-cloak class="bg-white shadow-card rounded-2xl p-6">
                    <div class="flex items-center justify-between gap-3 mb-4">
                        <div class="flex items-center gap-3">
                            <span class="inline-flex items-center justify-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700" x-text="step('assurance')">5</span>
                            <h3 class="text-sm font-semibold text-ink-900">Assurance et prise en charge</h3>
                        </div>
                        <span class="badge badge-neutral">Facultatif</span>
                    </div>

                    <label for="covered"
                        class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition"
                        :class="covered ? 'border-brand-500 bg-brand-50' : 'border-ink-200 bg-white'">
                        <input type="checkbox" id="covered" x-model="covered" value="1"
                            class="mt-0.5 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                        <span>
                            <span class="block text-sm font-medium text-gray-900">Ce client est pris en charge par un assureur</span>
                            <span class="mt-0.5 block text-xs text-ink-600" x-show="!covered">Aucune assurance — le client règle la totalité.</span>
                            <span class="mt-0.5 block text-xs text-ink-600" x-show="covered">Un contrat d'assurance actif sera créé à partir d'aujourd'hui.</span>
                        </span>
                    </label>

                    <input type="hidden" name="link_type" :value="covered ? 'assureur' : ''">

                    <div x-show="covered" x-cloak class="mt-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="assureur_id" class="block text-sm font-medium text-gray-700 mb-1">Assureur <span class="text-danger">*</span></label>
                                <select name="assureur_id" id="assureur_id" :required="covered" :disabled="!covered"
                                    aria-invalid="{{ $errors->has('assureur_id') ? 'true' : 'false' }}"
                                    @error('assureur_id') aria-describedby="assureur-id-error" @enderror
                                    class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('assureur_id') border-red-400 @enderror">
                                    <option value="">—</option>
                                    @foreach ($assureurs as $assureur)
                                        <option value="{{ $assureur->id }}" @selected(old('assureur_id') == $assureur->id)>{{ $assureur->name }}</option>
                                    @endforeach
                                </select>
                                @error('assureur_id')
                                    <p id="assureur-id-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="coverage_rate" class="block text-sm font-medium text-gray-700 mb-1">Taux de couverture <span class="text-danger">*</span></label>
                                <div class="relative">
                                    <input type="text" inputmode="decimal" name="coverage_rate" id="coverage_rate"
                                        value="{{ old('coverage_rate') }}" placeholder="Ex : 80" :required="covered" :disabled="!covered"
                                        aria-invalid="{{ $errors->has('coverage_rate') ? 'true' : 'false' }}"
                                        aria-describedby="coverage-rate-error coverage-rate-help"
                                        class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 pr-8 @error('coverage_rate') border-red-400 @enderror">
                                    <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-sm text-ink-400">%</span>
                                </div>
                                @error('coverage_rate')
                                    <p id="coverage-rate-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                        <p id="coverage-rate-help" class="mt-3 text-xs text-ink-600">La part assurance s'appliquera automatiquement aux visites et factures de ce client. Le contrat pourra être modifié depuis la fiche client.</p>
                    </div>
                    @error('link_type')
                        <p class="mt-2 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </section>

                {{-- 6. Informations légales et fiscales --}}
                <section class="bg-white shadow-card rounded-2xl p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <div class="flex items-center gap-3">
                            <span class="inline-flex items-center justify-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700" x-text="step('fiscal')">6</span>
                            <h3 class="text-sm font-semibold text-ink-900">Informations légales et fiscales</h3>
                        </div>
                        <button type="button" x-show="clientType === 'particulier' && !isRequired('niu')" x-cloak @click="showFiscal = !showFiscal"
                            class="link text-xs"
                            x-text="showFiscal ? 'Masquer les informations fiscales' : 'Ajouter des informations fiscales (facultatif)'"></button>
                        <span x-show="clientType !== 'particulier'" x-cloak class="badge badge-neutral">Facturation</span>
                    </div>

                    <div x-show="clientType !== 'particulier' || showFiscal || isRequired('niu')" x-cloak>
                        <div x-show="clientType === 'entreprise'" x-cloak class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
                            <div>
                                <label for="company_name" class="block text-sm font-medium text-gray-700 mb-1">Nom commercial / enseigne <span x-cloak x-show="isRequired('company_name')" class="text-danger">*</span></label>
                                <input type="text" id="company_name" name="company_name" :required="isRequired('company_name')" value="{{ old('company_name') }}"
                                    aria-invalid="{{ $errors->has('company_name') ? 'true' : 'false' }}"
                                    aria-describedby="company-name-help @error('company_name') company-name-error @enderror"
                                    class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('company_name') border-red-400 @enderror">
                                <p id="company-name-help" class="mt-1 text-xs text-ink-400">Utilisé sur les documents si différent de la raison sociale.</p>
                                @error('company_name')
                                    <p id="company-name-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="company_nif" class="block text-sm font-medium text-gray-700 mb-1">NIF <span x-cloak x-show="isRequired('company_nif')" class="text-danger">*</span></label>
                                <input type="text" id="company_nif" name="company_nif" :required="isRequired('company_nif')" value="{{ old('company_nif') }}"
                                    aria-invalid="{{ $errors->has('company_nif') ? 'true' : 'false' }}"
                                    @error('company_nif') aria-describedby="company-nif-error" @enderror
                                    class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('company_nif') border-red-400 @enderror">
                                @error('company_nif')
                                    <p id="company-nif-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="company_rcs" class="block text-sm font-medium text-gray-700 mb-1">RC <span x-cloak x-show="isRequired('company_rcs')" class="text-danger">*</span></label>
                                <input type="text" id="company_rcs" name="company_rcs" :required="isRequired('company_rcs')" value="{{ old('company_rcs') }}"
                                    aria-invalid="{{ $errors->has('company_rcs') ? 'true' : 'false' }}"
                                    @error('company_rcs') aria-describedby="company-rcs-error" @enderror
                                    class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('company_rcs') border-red-400 @enderror">
                                @error('company_rcs')
                                    <p id="company-rcs-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="recipient_type" class="block text-sm font-medium text-gray-700 mb-1">Type de destinataire <span class="text-danger">*</span></label>
                                <select name="recipient_type" id="recipient_type" x-model="recipientType" required
                                    aria-invalid="{{ $errors->has('recipient_type') ? 'true' : 'false' }}"
                                    @error('recipient_type') aria-describedby="recipient-type-error" @enderror
                                    class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('recipient_type') border-red-400 @enderror">
                                    <option value="individual">Particulier</option>
                                    <option value="business">Entreprise</option>
                                    <option value="government">Gouvernement</option>
                                    <option value="foreign">Étranger</option>
                                </select>
                                @error('recipient_type')
                                    <p id="recipient-type-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="niu" class="block text-sm font-medium text-gray-700 mb-1">NIU <span x-cloak x-show="isRequired('niu')" class="text-danger">*</span></label>
                                <input type="text" id="niu" name="niu" :required="isRequired('niu')" value="{{ old('niu') }}"
                                    maxlength="17" pattern="[MP][A-Za-z0-9]{15,16}" inputmode="text"
                                    oninput="this.value = this.value.toUpperCase().replace(/[^A-Z0-9]/g, '')"
                                    placeholder="M1234567890123456"
                                    aria-invalid="{{ $errors->has('niu') ? 'true' : 'false' }}"
                                    @error('niu') aria-describedby="niu-error" @enderror
                                    class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('niu') border-red-400 @enderror">
                                @error('niu')
                                    <p id="niu-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="rccm" class="block text-sm font-medium text-gray-700 mb-1">RCCM <span x-cloak x-show="isRequired('rccm')" class="text-danger">*</span></label>
                                <input type="text" id="rccm" name="rccm" :required="isRequired('rccm')" value="{{ old('rccm') }}"
                                    aria-invalid="{{ $errors->has('rccm') ? 'true' : 'false' }}"
                                    @error('rccm') aria-describedby="rccm-error" @enderror
                                    class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('rccm') border-red-400 @enderror">
                                @error('rccm')
                                    <p id="rccm-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                            <div class="flex items-end pb-1">
                                <input type="hidden" name="is_taxable" value="0">
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="is_taxable" value="1" {{ old('is_taxable', '1') ? 'checked' : '' }}
                                        class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 w-4 h-4">
                                    <span class="text-sm text-gray-700">Assujetti TVA</span>
                                </label>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- 7. Notes --}}
                <section class="bg-white shadow-card rounded-2xl p-6">
                    <div class="flex items-center gap-3 mb-4">
                        <span class="inline-flex items-center justify-center rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700" x-text="step('notes')">7</span>
                        <h3 class="text-sm font-semibold text-ink-900">Notes</h3>
                    </div>
                    <label for="notes" class="block text-sm font-medium text-gray-700 mb-1">Notes internes</label>
                    <textarea name="notes" id="notes" rows="3"
                        aria-invalid="{{ $errors->has('notes') ? 'true' : 'false' }}"
                        @error('notes') aria-describedby="notes-error" @enderror
                        class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500 @error('notes') border-red-400 @enderror">{{ old('notes') }}</textarea>
                    @error('notes')
                        <p id="notes-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </section>

                <x-client-sfec-notice />

                {{-- Actions --}}
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white px-4 py-3 shadow-card">
                    <a href="{{ route('clients.index') }}" class="btn btn-secondary">Annuler</a>
                    <button type="submit" class="btn btn-primary"
                        x-bind:aria-disabled="submitting ? 'true' : 'false'"
                        x-bind:class="submitting && 'opacity-60 pointer-events-none'">
                        <span x-text="submitting ? 'Création…' : 'Créer le client'">Créer le client</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <x-client-rules-script />
    <script>
        function clientForm() {
            return {
                clientType: @js($initialType),
                recipientType: @js($initialRecipientType),
                covered: @js($initialCovered),
                showFiscal: @js($showFiscalByDefault),
                focusedType: '',
                submitting: false,
                values: {},
                ...autoDraft({
                    formKey: @json($formKey),
                    collect() {
                        const f = window.formDraftFields;
                        return {
                            clientType: f.str(this.clientType),
                            recipientType: f.str(this.recipientType),
                            covered: !!this.covered,
                            showFiscal: !!this.showFiscal,
                            fields: f.readAll(this.$el, ['name', 'phone', 'email', 'city', 'address', 'contact_name', 'contact_phone', 'assureur_id', 'coverage_rate', 'company_name', 'company_nif', 'company_rcs', 'niu', 'rccm', 'is_taxable', 'notes']),
                        };
                    },
                    apply(payload) {
                        const f = window.formDraftFields;
                        const types = ['particulier', 'entreprise', 'assureur'];
                        const recipients = ['individual', 'business', 'government', 'foreign'];
                        this.clientType = types.includes(payload.clientType) ? payload.clientType : 'particulier';
                        this.recipientType = recipients.includes(payload.recipientType)
                            ? payload.recipientType
                            : (['entreprise', 'assureur'].includes(this.clientType) ? 'business' : 'individual');
                        this.covered = !!payload.covered;
                        this.showFiscal = !!payload.showFiscal;
                        f.writeAll(this.$el, payload.fields || {}, ['name', 'phone', 'email', 'city', 'address', 'contact_name', 'contact_phone', 'assureur_id', 'coverage_rate', 'company_name', 'company_nif', 'company_rcs', 'niu', 'rccm', 'is_taxable', 'notes']);
                        this.$nextTick(() => this.syncValues());
                    },
                }),

                init() {
                    this.initAutoDraft();
                    this.syncValues();
                },

                onTypeChange() {
                    if (this.clientType === 'assureur') {
                        this.covered = false;
                    }
                    this.recipientType = ['entreprise', 'assureur'].includes(this.clientType) ? 'business' : 'individual';
                },

                isRequired(field) {
                    return ClientRules.isRequired(this.clientType, field);
                },

                syncValues() {
                    this.values = Object.fromEntries(new FormData(this.$root));
                },

                sfecIssues() {
                    return ClientRules.sfecIssues(this.clientType, this.recipientType, this.values);
                },

                step(section) {
                    const contact = this.clientType !== 'particulier';
                    const assurance = this.clientType !== 'assureur';

                    return {
                        contact: 4,
                        assurance: 4 + (contact ? 1 : 0),
                        fiscal: 4 + (contact ? 1 : 0) + (assurance ? 1 : 0),
                        notes: 5 + (contact ? 1 : 0) + (assurance ? 1 : 0),
                    }[section] ?? '';
                },
            }
        }
    </script>
</x-app-layout>
