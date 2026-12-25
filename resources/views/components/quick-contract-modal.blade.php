@props([
    'insurers' => [],
])

@php
    $user = auth()->user();
    $canEditClient = $user?->can('edit client') ?? false;
    $canCreateInsurer = $user && ($user->can('create client') || $user->can('manage insurers'));
    $insurerOptions = collect($insurers ?? [])->map(fn ($insurer) => [
        'id' => (string) $insurer->id,
        'name' => $insurer->name,
    ])->values()->all();
@endphp

@if ($canEditClient)
    <x-client-rules-script />
    @once
        <script>
            function quickContractModal(config = {}) {
                return {
                    visible: false,
                    clientId: null,
                    clientName: '',
                    scope: null,
                    insurers: config.insurers || [],
                    canCreateInsurer: !!config.canCreateInsurer,
                    urlTemplate: config.urlTemplate || '',
                    form: {
                        insurer_id: '',
                        new_insurer_name: '',
                        new_insurer_discount_rate: '',
                        coverage_rate: '',
                        start_date: '',
                        end_date: '',
                        is_active: true,
                    },
                    error: '',
                    saving: false,

                    emptyInsurer() {
                        return Object.fromEntries(ClientRules.fields.assureur.map((field) => ['new_insurer_' + field, '']));
                    },

                    // Tous les champs de l'assureur sont proposés, facultatifs
                    // sauf réglage contraire (même logique que quick-client-modal).
                    showsField(field) {
                        return ClientRules.fields.assureur.includes(field);
                    },

                    sfecIssues() {
                        if (this.form.insurer_id !== '__new__') return [];
                        return ClientRules.sfecIssues('assureur', null, {
                            phone: this.form.new_insurer_phone, email: this.form.new_insurer_email, niu: this.form.new_insurer_niu,
                        });
                    },

                    today() {
                        const d = new Date();
                        const y = d.getFullYear();
                        const m = String(d.getMonth() + 1).padStart(2, '0');
                        const day = String(d.getDate()).padStart(2, '0');
                        return `${y}-${m}-${day}`;
                    },

                    openModal(detail = {}) {
                        if (!detail || !detail.clientId) return;
                        this.clientId = String(detail.clientId);
                        this.clientName = detail.clientName || '';
                        this.scope = detail.scope || null;
                        this.error = '';
                        this.form = {
                            insurer_id: this.insurers.length
                                ? String(this.insurers[0].id)
                                : (this.canCreateInsurer ? '__new__' : ''),
                            new_insurer_name: '',
                            ...this.emptyInsurer(),
                            new_insurer_discount_rate: '',
                            coverage_rate: '',
                            start_date: this.today(),
                            end_date: '',
                            is_active: true,
                        };
                        this.visible = true;
                        this.$nextTick(() => this.$refs.coverageInput?.focus());
                    },

                    close() {
                        if (this.saving) return;
                        this.visible = false;
                        this.error = '';
                    },

                    async submit() {
                        if (this.saving) return;
                        this.error = '';

                        const creatingInsurer = this.form.insurer_id === '__new__';

                        if (!creatingInsurer && !this.form.insurer_id) {
                            this.error = 'Sélectionnez un assureur.';
                            return;
                        }
                        if (creatingInsurer && !(this.form.new_insurer_name || '').trim()) {
                            this.error = 'Le nom du nouvel assureur est obligatoire.';
                            return;
                        }
                        const missing = creatingInsurer
                            ? ClientRules.required.assureur.find((field) => !(this.form['new_insurer_' + field] || '').trim())
                            : null;
                        if (missing) {
                            this.error = `Nouvel assureur : le champ « ${ClientRules.names[missing]} » est obligatoire.`;
                            return;
                        }

                        const payload = {
                            coverage_rate: this.form.coverage_rate,
                            start_date: this.form.start_date,
                            end_date: this.form.end_date || null,
                            is_active: this.form.is_active ? 1 : 0,
                        };

                        if (creatingInsurer) {
                            payload.new_insurer_name = (this.form.new_insurer_name || '').trim();
                            for (const field of ClientRules.fields.assureur) {
                                payload['new_insurer_' + field] = (this.form['new_insurer_' + field] || '').trim() || null;
                            }
                            payload.new_insurer_discount_rate = this.form.new_insurer_discount_rate === ''
                                ? null
                                : this.form.new_insurer_discount_rate;
                        } else {
                            payload.insurer_id = this.form.insurer_id;
                        }

                        const url = this.urlTemplate.replace('__ID__', encodeURIComponent(this.clientId));
                        this.saving = true;
                        try {
                            const response = await fetch(url, {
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
                                    this.error = data.message || 'Impossible de créer le contrat.';
                                }
                                return;
                            }

                            if (!data.contract) {
                                this.error = 'Réponse inattendue du serveur.';
                                return;
                            }

                            if (data.insurer && !this.insurers.some(i => String(i.id) === String(data.insurer.id))) {
                                this.insurers.push({ id: String(data.insurer.id), name: data.insurer.name });
                            }

                            this.visible = false;
                            this.$dispatch('quick-contract-created', {
                                contract: data.contract,
                                insurer: data.insurer || null,
                                clientId: this.clientId,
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

    <div x-data="quickContractModal(@js([
            'insurers' => $insurerOptions,
            'canCreateInsurer' => $canCreateInsurer,
            'urlTemplate' => route('clients.contracts.quick.store', ['client' => '__ID__']),
        ]))"
        x-on:quick-contract-open.window="openModal($event.detail || {})"
        x-on:keydown.escape.window="close()"
        x-show="visible"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        @click.self="close()">
        <div class="w-full max-w-xl rounded-2xl bg-white shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4">
                <div>
                    <h3 class="text-base font-semibold text-gray-900">Nouveau contrat d'assurance</h3>
                    <p class="mt-0.5 text-xs text-gray-500" x-text="clientName ? 'Client : ' + clientName : 'Sélectionnez l\'assureur et le taux de couverture.'"></p>
                </div>
                <button type="button" @click="close()" class="text-gray-400 hover:text-gray-700 text-lg leading-none" aria-label="Fermer">✕</button>
            </div>

            <form @submit.prevent="submit()" class="px-6 py-5 space-y-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Assureur *</label>
                    <select x-model="form.insurer_id" required
                        class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                        <option value="">— Sélectionner un assureur —</option>
                        <template x-for="insurer in insurers" :key="insurer.id">
                            <option :value="insurer.id" x-text="insurer.name"></option>
                        </template>
                        <template x-if="canCreateInsurer">
                            <option value="__new__">＋ Nouvel assureur…</option>
                        </template>
                    </select>
                    <p x-show="!insurers.length && !canCreateInsurer" class="mt-1 text-xs text-amber-600">
                        Aucun assureur enregistré et vous n'avez pas la permission d'en créer un.
                    </p>
                </div>

                <div x-show="form.insurer_id === '__new__'" x-cloak class="rounded-lg border border-gray-200 bg-gray-50 p-4 space-y-3">
                    <div class="text-xs font-semibold text-gray-700">Nouvel assureur</div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="md:col-span-2">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Nom de l'assureur *</label>
                            <input type="text" x-model="form.new_insurer_name" maxlength="255" placeholder="Ex. NASSIMA ASSURANCES"
                                class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Remise négociée (%)</label>
                            <input type="number" x-model="form.new_insurer_discount_rate" step="0.5" min="0" max="100" placeholder="0"
                                class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                        </div>
                        <x-client-quick-fields :fields="\App\Support\ClientFields::fieldsFor('assureur')" model="form.new_insurer_" type="'assureur'" enabled="form.insurer_id === '__new__'" />
                    </div>
                    <x-client-sfec-notice />
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Taux de couverture (%) *</label>
                        <input type="number" x-ref="coverageInput" x-model="form.coverage_rate" required step="0.01" min="0" max="100"
                            placeholder="Ex. 80"
                            class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Début *</label>
                        <input type="date" x-model="form.start_date" required
                            class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Fin (facultatif)</label>
                        <input type="date" x-model="form.end_date" :min="form.start_date"
                            class="block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm text-gray-600">
                    <input type="checkbox" x-model="form.is_active" class="rounded border-gray-300">
                    Contrat actif
                </label>

                <div x-show="error" x-text="error"
                    class="text-xs rounded-lg px-3 py-2 bg-red-50 border border-red-200 text-red-700"></div>

                <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100">
                    <button type="button" @click="close()" class="text-sm text-gray-600 hover:text-gray-900">Annuler</button>
                    <button type="submit" :disabled="saving"
                        class="bg-primary-600 hover:bg-primary-700 disabled:opacity-60 text-white text-sm font-medium px-4 py-2 rounded-lg transition">
                        <span x-text="saving ? 'Création…' : 'Créer le contrat'">Créer le contrat</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif
