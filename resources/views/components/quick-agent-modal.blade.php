{{--
    Création rapide d'un employé depuis une visite individuelle
    (doc/corrections-30-12-2026.md, D1). Écoute « quick-agent-open »
    ({ clientId, clientName, name }) et émet « quick-agent-created »
    ({ agent, clientId }).
--}}
@can('edit client')
    @once
        <script>
            function quickAgentModal(url) {
                return {
                    visible: false,
                    clientId: null,
                    clientName: '',
                    form: { name: '', matricule: '', phone: '' },
                    error: '',
                    saving: false,

                    openModal(detail = {}) {
                        if (!detail || !detail.clientId) return;
                        this.clientId = String(detail.clientId);
                        this.clientName = detail.clientName || '';
                        this.form = { name: (detail.name || '').trim(), matricule: '', phone: '' };
                        this.error = '';
                        this.visible = true;
                        this.$nextTick(() => this.$refs.nameInput?.focus());
                    },

                    close() {
                        if (this.saving) return;
                        this.visible = false;
                    },

                    async submit() {
                        if (this.saving) return;
                        if (!this.form.name.trim()) {
                            this.error = 'Le nom de l\'employé est obligatoire.';
                            return;
                        }
                        this.saving = true;
                        this.error = '';
                        try {
                            const response = await fetch(url, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                                },
                                body: JSON.stringify({
                                    client_id: this.clientId,
                                    name: this.form.name.trim(),
                                    matricule: this.form.matricule.trim() || null,
                                    phone: this.form.phone.trim() || null,
                                }),
                            });
                            const data = await response.json().catch(() => ({}));
                            if (response.status === 419) {
                                window.location.reload();
                                return;
                            }
                            if (!response.ok || !data.agent) {
                                const first = data.errors ? Object.values(data.errors)[0] : null;
                                this.error = (Array.isArray(first) ? first[0] : first) || data.message || 'Impossible de créer l\'employé.';
                                return;
                            }
                            this.visible = false;
                            this.$dispatch('quick-agent-created', { agent: data.agent, clientId: this.clientId });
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
    <div x-data="quickAgentModal(@js(route('visits.agents.store')))"
        x-on:quick-agent-open.window="openModal($event.detail || {})"
        x-on:keydown.escape.window="close()"
        x-show="visible" x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        role="dialog" aria-modal="true" aria-labelledby="quick-agent-title"
        @click.self="close()">
        <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4">
                <div>
                    <h3 id="quick-agent-title" class="text-base font-semibold text-gray-900">Nouvel employé</h3>
                    <p class="mt-0.5 text-xs text-gray-500" x-text="clientName ? 'Société : ' + clientName : ''"></p>
                </div>
                <button type="button" @click="close()" class="text-lg leading-none text-gray-400 hover:text-gray-700" aria-label="Fermer">✕</button>
            </div>
            <form @submit.prevent="submit()" class="space-y-4 px-6 py-5">
                <div>
                    <label for="quick_agent_name" class="mb-1 block text-xs font-medium text-gray-600">Nom et prénom *</label>
                    <input id="quick_agent_name" type="text" x-ref="nameInput" x-model="form.name" maxlength="255" required
                        class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="quick_agent_matricule" class="mb-1 block text-xs font-medium text-gray-600">Matricule</label>
                        <input id="quick_agent_matricule" type="text" x-model="form.matricule" maxlength="50"
                            class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                    </div>
                    <div>
                        <label for="quick_agent_phone" class="mb-1 block text-xs font-medium text-gray-600">Téléphone</label>
                        <input id="quick_agent_phone" type="tel" x-model="form.phone" maxlength="20"
                            class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                    </div>
                </div>
                <p x-show="error" x-text="error" class="rounded-lg bg-danger-soft px-3 py-2 text-sm text-danger" role="alert"></p>
                <div class="flex justify-end gap-3 pt-1">
                    <button type="button" @click="close()" class="btn btn-secondary">Annuler</button>
                    <button type="submit" class="btn btn-primary" :disabled="saving">
                        <span x-text="saving ? 'Enregistrement…' : 'Ajouter l\'employé'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
@endcan
