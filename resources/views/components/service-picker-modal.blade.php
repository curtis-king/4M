@can('manage services')
<div x-show="serviceEdit" style="display: none"
     class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
     @click.self="closeServiceEditor()">
    <template x-if="serviceEdit">
    <div class="w-full max-w-xl rounded-2xl bg-white shadow-2xl overflow-hidden">
        <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4">
            <div>
                <h3 class="text-base font-semibold text-gray-900">Corriger le service sélectionné</h3>
                <p class="mt-0.5 text-xs text-gray-500">La modification sera appliquée immédiatement à toutes les lignes concernées.</p>
            </div>
            <button type="button" @click="closeServiceEditor()" class="text-gray-400 hover:text-gray-700 text-lg leading-none">✕</button>
        </div>

        <div class="px-6 py-5 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-gray-500 mb-1">Nom du service *</label>
                    <input type="text" x-model="serviceEdit.name"
                           class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Code interne</label>
                    <input type="text" x-model="serviceEdit.code"
                           class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Catégorie *</label>
                    <select x-model="serviceEdit.category_id"
                            class="w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                        <template x-for="cat in serviceCategories" :key="cat.id">
                            <option :value="cat.id" x-text="cat.name"></option>
                        </template>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Prix standard (FCFA)</label>
                    <input type="number" min="0" step="0.01" x-model.number="serviceEdit.price"
                           class="w-full rounded-lg border-gray-300 shadow-sm text-sm text-right">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Comptant (FCFA)</label>
                    <input type="number" min="0" step="0.01" x-model.number="serviceEdit.comptant"
                           class="w-full rounded-lg border-gray-300 shadow-sm text-sm text-right">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Crédit (FCFA)</label>
                    <input type="number" min="0" step="0.01" x-model.number="serviceEdit.credit"
                           class="w-full rounded-lg border-gray-300 shadow-sm text-sm text-right">
                </div>
            </div>

            <p x-show="serviceFeedback" x-text="serviceFeedback"
               class="text-xs rounded-lg px-3 py-2 bg-blue-50 text-blue-700"></p>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 bg-gray-50 px-6 py-4">
            <button type="button" @click="openServiceTab(serviceEditIndex)"
                    class="text-xs font-medium text-primary-700 hover:text-primary-900 underline">
                Ouvrir la fiche complète dans un nouvel onglet ↗
            </button>
            <div class="flex items-center gap-3">
                <button type="button" @click="closeServiceEditor()" class="text-sm text-gray-600 hover:text-gray-900">Annuler</button>
                <button type="button" @click="saveServiceEditor()" :disabled="serviceSaving"
                        class="bg-primary-600 hover:bg-primary-700 disabled:opacity-60 text-white text-sm font-medium px-4 py-2 rounded-lg">
                    <span x-text="serviceSaving ? 'Enregistrement…' : 'Enregistrer'">Enregistrer</span>
                </button>
            </div>
        </div>
    </div>
    </template>
</div>
@endcan
