{{--
    Lignes d'examens d'une visite (création et modification) — une carte par ligne,
    lisible dans une colonne étroite comme sur mobile.
    Attend dans le composant Alpine parent : rows, isAlimentaire, setRowMode(),
    lineNet(), fmt() et le mélange servicePickerMixin.
--}}
<div class="space-y-3">
    <template x-for="(row, i) in rows" :key="i">
        <div class="rounded-xl border border-ink-200 bg-white p-3 sm:p-4">
            <div class="flex items-start gap-3">
                <div class="min-w-0 flex-1">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs font-medium text-ink-600" x-text="'Examen ' + (i + 1)"></span>
                        <div class="inline-flex rounded-lg bg-ink-100 p-0.5 text-[11px] font-medium">
                            <button type="button" @click="setRowMode(i, 'service')"
                                :class="row.designation_mode === 'service' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-600 hover:text-ink-900'"
                                class="rounded-md px-2 py-1">Catalogue</button>
                            <button type="button" @click="setRowMode(i, 'libre')"
                                :class="row.designation_mode === 'libre' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-600 hover:text-ink-900'"
                                class="rounded-md px-2 py-1">Libellé libre / ticket</button>
                        </div>
                    </div>
                    <div x-show="row.designation_mode === 'service'">
                        @include('components.service-picker-field', [
                            'itemVar' => 'row',
                            'itemIndex' => 'i',
                            'serviceName' => "'exam_items[' + i + '][service_id]'",
                        ])
                    </div>
                </div>
                <button type="button" @click="rows.splice(i, 1)" title="Retirer cet examen"
                    class="mt-0.5 rounded-lg p-1.5 text-ink-400 transition hover:bg-danger-soft hover:text-danger">
                    <span class="sr-only">Retirer cet examen</span>
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z"/></svg>
                </button>
            </div>

            <div class="mt-3 grid grid-cols-3 items-end gap-3 sm:grid-cols-[minmax(0,1fr)_4.5rem_7rem_4.5rem_6.5rem]">
                <div class="col-span-3 sm:col-span-1">
                    <label class="mb-1 block text-xs font-medium text-ink-600"
                        x-text="row.designation_mode === 'libre' ? 'Libellé ou n° de ticket *' : 'Libellé sur la facture *'"></label>
                    <input type="text" x-model="row.description" :required="row.designation_mode === 'libre'"
                        :name="'exam_items[' + i + '][description]'"
                        :placeholder="row.designation_mode === 'libre' ? 'Ex. Ticket 12345' : 'Libellé de l\'examen'"
                        class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                    <input type="hidden" :name="'exam_items[' + i + '][designation_mode]'" :value="row.designation_mode">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-600">Qté</label>
                    <input type="number" step="0.01" min="0.01" x-model.number="row.quantity"
                        :name="'exam_items[' + i + '][quantity]'"
                        class="w-full rounded-lg border-gray-300 text-right text-sm shadow-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-600">Prix unitaire</label>
                    <input type="number" step="0.01" min="0" x-model.number="row.unit_price"
                        :name="'exam_items[' + i + '][unit_price]'"
                        class="w-full rounded-lg border-gray-300 text-right text-sm shadow-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-600">Remise %</label>
                    <input type="number" step="0.01" min="0" max="100" x-model.number="row.discount_value"
                        :name="'exam_items[' + i + '][discount_value]'"
                        class="w-full rounded-lg border-gray-300 text-right text-sm shadow-sm">
                    <input type="hidden" :name="'exam_items[' + i + '][discount_type]'" value="pourcentage">
                </div>
                <div class="col-span-3 flex items-baseline justify-between border-t border-ink-100 pt-2 sm:col-span-1 sm:block sm:border-0 sm:pt-0 sm:text-right">
                    <span class="text-xs font-medium text-ink-600 sm:mb-1 sm:block">Net</span>
                    <span class="block py-2 text-sm font-semibold tabular-nums text-ink-900" x-text="fmt(lineNet(row)) + ' FCFA'"></span>
                </div>
            </div>

            <template x-if="isAlimentaire">
                <div class="mt-3 flex flex-wrap items-center gap-3 rounded-lg bg-success-soft/60 p-3 text-xs">
                    <input type="text" :name="'exam_items[' + i + '][resultat_valeur]'" x-model="row.resultat_valeur"
                        placeholder="Résultat" class="w-32 rounded-lg border-gray-300 text-sm shadow-sm">
                    <input type="text" :name="'exam_items[' + i + '][unite_mesure]'" x-model="row.unite_mesure"
                        placeholder="Unité" class="w-24 rounded-lg border-gray-300 text-sm shadow-sm">
                    <input type="text" :name="'exam_items[' + i + '][valeur_limite]'" x-model="row.valeur_limite"
                        placeholder="Limite réglementaire" class="w-36 rounded-lg border-gray-300 text-sm shadow-sm">
                    <select :name="'exam_items[' + i + '][est_conforme]'" x-model="row.est_conforme"
                        class="rounded-lg border-gray-300 text-sm shadow-sm">
                        <option value="">Conformité —</option>
                        <option value="1">Conforme</option>
                        <option value="0">Non conforme</option>
                    </select>
                </div>
            </template>
        </div>
    </template>

    <p x-show="!rows.length" class="rounded-xl border border-dashed border-ink-200 px-3 py-6 text-center text-sm text-ink-400">
        Aucun examen ajouté.
    </p>

    <button type="button" @click="addRow()"
        class="flex w-full items-center justify-center gap-2 rounded-xl border border-dashed border-brand-300 px-3 py-2.5 text-sm font-medium text-brand-700 transition hover:bg-brand-50">
        + Ajouter un examen
    </button>
</div>
