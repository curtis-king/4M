@props([
    'types' => ['assureur', 'entreprise', 'particulier'],
    'title' => 'Nouveau client',
])

@php
    $user = auth()->user();
    $canCreateClient = $user?->can('create client') ?? false;
    $canManageInsurers = $user?->can('manage insurers') ?? false;
    $allowedTypes = collect($types)->filter(function ($type) use ($canCreateClient, $canManageInsurers) {
        return match ($type) {
            'assureur' => $canCreateClient || $canManageInsurers,
            'entreprise', 'particulier' => $canCreateClient,
            default => false,
        };
    })->values()->all();
    $typeLabels = [
        'assureur' => 'Assureur',
        'entreprise' => 'Entreprise',
        'particulier' => 'Particulier',
    ];
@endphp

@if (count($allowedTypes))
    @once
        <script>
            function quickClientModal(config = {}) {
                return {
                    visible: false,
                    types: config.types || [],
                    typeLabels: config.typeLabels || {},
                    type: (config.types && config.types[0]) || 'entreprise',
                    scope: null,
                    storeUrl: config.storeUrl || '',
                    form: { name: '', phone: '', email: '', niu: '', rccm: '', discount_rate: '' },
                    error: '',
                    saving: false,

                    openModal(detail = {}) {
                        if (detail && detail.type && this.types.includes(detail.type)) {
                            this.type = detail.type;
                        } else if (!this.types.includes(this.type)) {
                            this.type = this.types[0];
                        }
                        this.scope = (detail && detail.scope) || null;
                        this.form = { name: '', phone: '', email: '', niu: '', rccm: '', discount_rate: '' };
                        this.error = '';
                        this.visible = true;
                        this.$nextTick(() => this.$refs.nameInput?.focus());
                    },

                    close() {
                        if (this.saving) return;
                        this.visible = false;
                        this.error = '';
                    },

                    async submit() {
                        if (this.saving) return;
                        this.error = '';

                        const payload = {
                            type: this.type,
                            name: (this.form.name || '').trim(),
                            phone: (this.form.phone || '').trim(),
                            email: (this.form.email || '').trim() || null,
                        };

                        if (this.type === 'entreprise') {
                            payload.niu = (this.form.niu || '').trim() || null;
                            payload.rccm = (this.form.rccm || '').trim() || null;
                        }

                        if (this.type === 'assureur') {
                            payload.discount_rate = this.form.discount_rate === '' ? null : this.form.discount_rate;
                        }

                        this.saving = true;
                        try {
                            const response = await fetch(this.storeUrl, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                                },
                                body: JSON.stringify(payload),
                            });
                            const data = await response.json().catch(() => ({}));

                            if (!response.ok) {
                                if (response.status === 419) {
                                    window.location.reload();
                                    return;
                                }
                                if (response.status === 422 && data.errors) {
                                    const first = Object.values(data.errors)[0];
                                    this.error = Array.isArray(first) ? first[0] : (first || 'Champs invalides.');
                                } else {
                                    this.error = data.message || 'Impossible de créer le client.';
                                }
                                return;
                            }

                            if (!data.client) {
                                this.error = 'Réponse inattendue du serveur.';
                                return;
                            }

                            this.visible = false;
                            this.$dispatch('quick-client-created', {
                                ...data.client,
                                scope: this.scope,
                            });
                        } catch (e) {
                            this.error = 'Impossible de joindre le serveur.';
                        } finally {
                            this.saving = false;
                        }
                    },
                };
            }
        </script>
    @endonce

    <div x-data="quickClientModal(@js([
            'types' => $allowedTypes,
            'typeLabels' => $typeLabels,
            'storeUrl' => route('clients.quick.store'),
        ]))"
        x-on:quick-client-open.window="openModal($event.detail || {})"
        x-on:keydown.escape.window="close()"
        x-show="visible"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        @click.self="close()">
        <div class="w-full max-w-xl rounded-2xl bg-white shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4">
                <div>
                    <h3 class="text-base font-semibold text-gray-900">{{ $title }}</h3>
                    <p class="mt-0.5 text-xs text-gray-500">Créé et sélectionné automatiquement dans votre formulaire.</p>
                </div>
                <button type="button" @click="close()" class="text-gray-400 hover:text-gray-700 text-lg leading-none" aria-label="Fermer">✕</button>
            </div>

            <form @submit.prevent="submit()" class="px-6 py-5 space-y-4">
                <div x-show="types.length > 1" class="flex rounded-lg border border-gray-200 overflow-hidden">
                    <template x-for="t in types" :key="t">
                        <button type="button" @click="type = t"
                            :class="type === t ? 'bg-gray-800 text-white' : 'bg-gray-50 text-gray-600 hover:bg-gray-100'"
                            class="flex-1 py-2 text-xs font-medium transition border-r border-gray-200 last:border-0"
                            x-text="typeLabels[t] || t"></button>
                    </template>
                </div>
                <div x-show="types.length === 1" class="text-xs font-medium text-gray-500 uppercase tracking-wide"
                    x-text="typeLabels[types[0]] || types[0]"></div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="md:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">
                            <span x-text="type === 'particulier' ? 'Nom complet *' : 'Raison sociale *'"></span>
                        </label>
                        <input type="text" x-ref="nameInput" x-model="form.name" required maxlength="255"
                            placeholder="Ex. NASSIMA ASSURANCES / Entreprise MOKO"
                            class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Téléphone *</label>
                        <input type="tel" x-model="form.phone" required maxlength="20" inputmode="tel"
                            placeholder="+242 06 XXX XXXX"
                            class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Email</label>
                        <input type="email" x-model="form.email" maxlength="255"
                            placeholder="contact@exemple.cg"
                            class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                    </div>

                    <template x-if="type === 'entreprise'">
                        <div class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">NIU</label>
                                <input type="text" x-model="form.niu" maxlength="20" placeholder="M1234567890123456"
                                    class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">RCCM</label>
                                <input type="text" x-model="form.rccm" maxlength="50" placeholder="Ex. CG-BZV-01-2026-B12-00001"
                                    class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                            </div>
                        </div>
                    </template>

                    <template x-if="type === 'assureur'">
                        <div class="md:col-span-2">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Remise négociée (%)</label>
                            <input type="number" x-model="form.discount_rate" step="0.5" min="0" max="100"
                                placeholder="0"
                                class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                            <p class="mt-1 text-xs text-gray-400">Facultatif — utilisée par défaut dans les factures périodiques de cet assureur.</p>
                        </div>
                    </template>
                </div>

                <div x-show="error" x-text="error"
                    class="text-xs rounded-lg px-3 py-2 bg-red-50 border border-red-200 text-red-700"></div>

                <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100">
                    <button type="button" @click="close()" class="text-sm text-gray-600 hover:text-gray-900">Annuler</button>
                    <button type="submit" :disabled="saving"
                        class="bg-primary-600 hover:bg-primary-700 disabled:opacity-60 text-white text-sm font-medium px-4 py-2 rounded-lg transition">
                        <span x-text="saving ? 'Création…' : 'Créer et sélectionner'">Créer et sélectionner</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif
