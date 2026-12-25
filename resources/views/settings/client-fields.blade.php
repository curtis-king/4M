@php
    use App\Support\ClientFields;
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Champs des clients" subtitle="Choisissez ce qui est obligatoire pour enregistrer un client.">
            <x-slot name="actions">
                <x-ui.button variant="secondary" :href="route('settings.edit')">Paramètres du centre</x-ui.button>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-4xl space-y-6" x-data="clientFieldsEditor()">
            <x-flash />

            <section class="rounded-2xl bg-white p-6 shadow-card">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <p class="w-full text-sm text-ink-600 sm:w-auto sm:flex-1">
                        Une case cochée rend le champ obligatoire. Réglage d'origine : <strong>seul le nom est obligatoire</strong>,
                        tous les autres champs restent proposés mais facultatifs. La mention <span class="badge badge-info">SFEC</span> signale une
                        information exigée pour certifier les factures adressées directement au client — une entreprise assurée
                        est facturée via son assureur et n'en a pas besoin.
                    </p>
                    <button type="button" class="btn btn-secondary btn-sm" @click="applySfec()"
                        title="Attention : bloque la création des entreprises et assureurs dont vous n'avez pas les coordonnées.">Appliquer les exigences SFEC</button>
                </div>
                <p class="mb-4 rounded-lg border border-amber-200 bg-warning-soft px-4 py-3 text-sm text-warning">
                    <strong>Avant d'exiger ces champs :</strong> le laboratoire n'a pas toujours de contact direct avec les
                    entreprises liées à un assureur. Rendre le téléphone, l'e-mail ou le NIU obligatoires empêche
                    d'enregistrer ces fiches ; préférez les laisser facultatifs et comptez sur l'avertissement non bloquant.
                </p>

                <form id="client-fields" method="POST" action="{{ route('settings.client-fields.update') }}">
                    @csrf @method('PUT')
                    <input type="hidden" name="submitted" value="1">
                    <table class="w-full table-fixed text-sm">
                        <thead>
                            <tr class="border-b border-ink-100 text-xs text-ink-600">
                                <th scope="col" class="py-2 pr-2 text-left font-medium">Champ</th>
                                @foreach (ClientFields::TYPES as $type => $label)
                                    <th scope="col" class="px-1 py-2 text-center font-medium">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100">
                            <tr>
                                <th scope="row" class="py-3 pr-2 text-left font-medium text-ink-900">Nom</th>
                                @foreach (ClientFields::TYPES as $type => $label)
                                    <td class="px-1 py-3 text-center"><input type="checkbox" checked disabled class="rounded border-gray-300 text-brand-600 opacity-50" aria-label="Nom obligatoire — {{ $label }}, non modifiable"></td>
                                @endforeach
                            </tr>
                            @foreach (ClientFields::FIELDS as $field => $definition)
                                <tr>
                                    <th scope="row" class="py-3 pr-2 text-left font-medium text-ink-900">{{ $definition['label'] }}</th>
                                    @foreach (ClientFields::TYPES as $type => $label)
                                        <td class="px-1 py-3 text-center align-top">
                                            @if (in_array($type, $definition['types'], true))
                                                <input type="checkbox" name="required[{{ $type }}][]" value="{{ $field }}" x-model="required.{{ $type }}"
                                                    class="rounded border-gray-300 text-brand-600 focus:ring-primary-500"
                                                    aria-label="{{ $definition['label'] }} obligatoire — {{ $label }}">
                                                @if (in_array($field, $sfec[$type], true))
                                                    <span class="mt-1 block"><span class="badge" :class="required.{{ $type }}.includes('{{ $field }}') ? 'badge-info' : 'badge-warning'">SFEC</span></span>
                                                @endif
                                            @else
                                                <span class="text-ink-400" title="Sans objet pour ce type de client">—</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </form>

                <div role="status" aria-live="polite" class="mt-4">
                    <template x-if="warnings().length">
                        <div class="rounded-lg border border-amber-200 bg-warning-soft px-4 py-3 text-sm text-warning">
                            <p class="font-medium">Conséquences pour la facturation SFEC</p>
                            <ul class="mt-1 list-inside list-disc space-y-1">
                                <template x-for="warning in warnings()" :key="warning"><li x-text="warning"></li></template>
                            </ul>
                            <p class="mt-2">Les factures de ces clients seront refusées tant que leur fiche ne sera pas complétée. Un avertissement s'affichera à la saisie.</p>
                        </div>
                    </template>
                </div>

                <p class="mt-4 text-xs text-ink-600">
                    Un particulier facturé comme entreprise, administration ou destinataire étranger est lui aussi soumis aux exigences
                    de la facturation SFEC : l'avertissement s'affiche à la saisie. Les fiches existantes restent modifiables même si elles sont incomplètes.
                </p>

                <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
                    @if ($isCustomized)
                        <form method="POST" action="{{ route('settings.client-fields.reset') }}"
                            data-confirm="Rétablir le réglage d'origine ? Aucun champ ne sera obligatoire en dehors du nom."
                            data-confirm-action="Rétablir">
                            @csrf @method('DELETE')
                            <x-ui.button type="submit" variant="danger" size="sm">Rétablir le réglage d'origine</x-ui.button>
                        </form>
                    @else
                        <span class="text-xs text-ink-600">Réglage d'origine en vigueur.</span>
                    @endif
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="text-sm text-warning" x-show="dirty()" x-cloak role="status">Modifications non enregistrées</span>
                        <x-ui.button type="submit" form="client-fields">Enregistrer</x-ui.button>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <script>
        function clientFieldsEditor() {
            const required = @js($required);
            const serialize = (value) => JSON.stringify(Object.keys(value).map((type) => [...value[type]].sort()));

            return {
                required,
                saved: @js(! $errors->any()) ? serialize(required) : null,
                sfec: @js($sfec),
                missing: @js($missing),
                names: @js(ClientFields::attributes()),
                groups: { particulier: 'particuliers', entreprise: 'entreprises', assureur: 'assureurs' },

                dirty() {
                    return serialize(this.required) !== this.saved;
                },
                applySfec() {
                    for (const [type, fields] of Object.entries(this.sfec)) {
                        this.required[type] = [...new Set([...this.required[type], ...fields])];
                    }
                },
                warnings() {
                    const list = [];
                    for (const [type, fields] of Object.entries(this.sfec)) {
                        for (const field of fields.filter((name) => !this.required[type].includes(name))) {
                            const count = this.missing[type][field];
                            const existing = count ? ` (${count} fiche${count > 1 ? 's' : ''} déjà concernée${count > 1 ? 's' : ''})` : '';
                            list.push(`${this.names[field]} facultatif pour les ${this.groups[type]}${existing}`.replace(/^./, (c) => c.toUpperCase()));
                        }
                    }
                    return list;
                },
            };
        }
    </script>
</x-app-layout>
