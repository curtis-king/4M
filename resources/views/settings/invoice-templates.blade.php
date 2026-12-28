@php
    use App\Support\InvoiceTemplate;

    $input = 'mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm';
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Modèles de factures" subtitle="Désignations, blocs et éléments affichés sur chaque type de facture.">
            <x-slot name="actions">
                <x-ui.button variant="secondary" :href="route('settings.edit')">Paramètres du centre</x-ui.button>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-6" x-data="invoiceTemplateEditor()" @beforeunload.window="if (dirty() && !submitting) $event.preventDefault()">
            <x-flash />

            <nav class="flex flex-wrap gap-2" aria-label="Types de factures">
                @foreach (InvoiceTemplate::TYPES as $key => $definition)
                    <a href="{{ route('settings.invoice-templates.edit', $key) }}" class="btn btn-sm {{ $key === $type ? 'btn-primary' : 'btn-secondary' }}"
                        @if ($key === $type) aria-current="page" @endif>{{ $definition['label'] }}</a>
                @endforeach
            </nav>
            <p class="text-sm text-ink-600">
                {{ InvoiceTemplate::TYPES[$type]['description'] }} Seule la présentation change : les montants et la facturation SFEC ne sont pas modifiés.
                Une facture déjà certifiée garde le modèle en vigueur le jour de sa certification.
            </p>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <div class="min-w-0 space-y-6">
                    {{-- Blocs --}}
                    <section class="rounded-2xl bg-white p-6 shadow-card">
                        <h2 class="text-lg font-semibold text-gray-800">Blocs</h2>
                        <p class="text-sm text-ink-600">Ils s'impriment dans cet ordre, sous l'en-tête. Un bloc supprimé peut être remis à tout moment.</p>

                        <ul class="mt-4 space-y-2">
                            <template x-for="(block, i) in config.blocks" :key="block.uid">
                                <li class="rounded-lg border border-ink-100 px-3 py-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="w-full min-w-0 text-sm font-medium text-ink-900 sm:w-auto sm:flex-1">
                                            <span x-text="name(block)"></span>
                                            <span class="badge badge-neutral" x-show="blocks[block.type].locked">Obligatoire</span>
                                        </p>
                                        <button type="button" class="btn btn-ghost btn-sm" x-show="block.type === 'text'" @click="editing = editing === block.uid ? null : block.uid" :aria-expanded="(editing === block.uid).toString()" :aria-label="'Modifier ' + name(block)">Modifier</button>
                                        <button type="button" class="btn btn-secondary btn-sm" @click="move(i, -1)" :disabled="i === 0" :aria-label="'Monter ' + name(block)">Monter</button>
                                        <button type="button" class="btn btn-secondary btn-sm" @click="move(i, 1)" :disabled="i === config.blocks.length - 1" :aria-label="'Descendre ' + name(block)">Descendre</button>
                                        <button type="button" class="btn btn-danger btn-sm" x-show="!blocks[block.type].locked" @click="config.blocks.splice(i, 1)" :aria-label="'Supprimer ' + name(block)">Supprimer</button>
                                    </div>
                                    <template x-if="block.type === 'text' && editing === block.uid">
                                        <div class="mt-3 space-y-3 border-t border-ink-100 pt-3">
                                            <label class="block text-sm font-medium text-gray-700">Titre (facultatif)
                                                <input type="text" x-model="block.title" maxlength="80" class="{{ $input }}">
                                            </label>
                                            <label class="block text-sm font-medium text-gray-700">Texte
                                                <textarea x-model="block.body" maxlength="1000" rows="4" class="{{ $input }}"></textarea>
                                            </label>
                                            <div class="flex flex-wrap items-center gap-4">
                                                <label class="text-sm font-medium text-gray-700">Position
                                                    <select x-model="block.align" class="{{ $input }}">
                                                        <option value="left">À gauche</option>
                                                        <option value="center">Au centre</option>
                                                        <option value="right">À droite</option>
                                                    </select>
                                                </label>
                                                <label class="flex items-center gap-2 text-sm text-ink-600">
                                                    <input type="checkbox" x-model="block.boxed" class="rounded border-gray-300 text-brand-600"> Encadrer
                                                </label>
                                            </div>
                                        </div>
                                    </template>
                                </li>
                            </template>
                        </ul>

                        <p class="mt-4 text-sm font-medium text-gray-700">Ajouter un bloc</p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <template x-for="key in available()" :key="key">
                                <button type="button" class="btn btn-secondary btn-sm" @click="add(key)" :disabled="config.blocks.length >= {{ InvoiceTemplate::MAX_BLOCKS }}" x-text="'+ ' + blocks[key].label"></button>
                            </template>
                        </div>
                    </section>

                    {{-- Colonnes et éléments --}}
                    <section class="rounded-2xl bg-white p-6 shadow-card">
                        <h2 class="text-lg font-semibold text-gray-800">Colonnes et éléments affichés</h2>
                        <p class="text-sm text-ink-600">Masquer une colonne ne change aucun montant : les totaux restent complets.</p>
                        <div class="mt-4 space-y-2">
                            @foreach ($elements as $key => $element)
                                <label class="flex items-start gap-2 text-sm text-ink-900">
                                    <input type="checkbox" :checked="!config.hidden.includes('{{ $key }}')" @change="toggle('{{ $key }}', $event.target.checked)" class="rounded border-gray-300 text-brand-600">
                                    <span>{{ $element['label'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    </section>

                    {{-- Désignations --}}
                    <section class="rounded-2xl bg-white p-6 shadow-card">
                        <h2 class="text-lg font-semibold text-gray-800">Désignations</h2>
                        <p class="text-sm text-ink-600">Laissez vide pour garder le texte d'origine, affiché en gris.</p>
                        @foreach (collect($labels)->groupBy('group', true) as $group => $entries)
                            <h3 class="mt-4 text-sm font-semibold text-gray-800">{{ $group }}</h3>
                            <div class="mt-2 grid grid-cols-1 gap-3 md:grid-cols-2">
                                @foreach ($entries as $key => $label)
                                    <label class="block text-xs text-ink-600">{{ \Illuminate\Support\Str::limit($label['text'], 60) }}
                                        <input type="text" x-model="config.labels.{{ $key }}" maxlength="{{ $label['max'] }}" placeholder="{{ $label['text'] }}" class="{{ $input }}">
                                    </label>
                                @endforeach
                            </div>
                        @endforeach
                    </section>
                </div>

                {{-- Aperçu --}}
                <section class="min-w-0 rounded-2xl bg-white p-6 shadow-card">
                    <h2 class="text-lg font-semibold text-gray-800">Aperçu</h2>
                    <p class="text-sm text-ink-600">Données fictives. L'aperçu suit vos changements, sans les enregistrer.</p>
                    {{-- Page à sa largeur réelle, réduite pour tenir dans le cadre : aucune colonne n'est coupée. --}}
                    <div x-ref="frame" class="mt-4 overflow-hidden rounded-lg border border-ink-200" :style="{ height: `${1200 * scale}px` }">
                        <iframe name="template-preview" title="Aperçu du modèle" style="width: 820px; height: 1200px; border: 0; transform-origin: 0 0;" :style="{ transform: `scale(${scale})` }"></iframe>
                    </div>
                    <form x-ref="preview" method="POST" action="{{ route('settings.invoice-templates.preview', $type) }}" target="template-preview">
                        @csrf
                        <input type="hidden" name="template" :value="payload()">
                    </form>
                </section>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white p-6 shadow-card">
                <div>
                    @if ($isCustomized)
                        <form method="POST" action="{{ route('settings.invoice-templates.reset', $type) }}" @submit="submitting = true"
                            data-confirm="Rétablir le modèle d'origine ? Vos désignations, blocs et textes libres de ce type de facture seront perdus. Les autres types ne changent pas."
                            data-confirm-action="Rétablir">
                            @csrf @method('DELETE')
                            <x-ui.button type="submit" variant="danger">Rétablir le modèle d'origine</x-ui.button>
                        </form>
                    @endif
                </div>
                <form method="POST" action="{{ route('settings.invoice-templates.update', $type) }}" @submit="submitting = true" class="flex flex-wrap items-center gap-3">
                    @csrf @method('PUT')
                    <input type="hidden" name="template" :value="payload()">
                    <span class="text-sm text-warning" x-show="dirty()" x-cloak role="status">Modifications non enregistrées</span>
                    <x-ui.button type="submit">Enregistrer le modèle</x-ui.button>
                </form>
            </div>
        </div>
    </div>

    <script>
        function invoiceTemplateEditor() {
            const config = @js($config);
            let next = 0;
            config.labels = { ...config.labels };
            config.blocks = config.blocks.map((block) => ({ ...block, uid: ++next }));

            return {
                config,
                blocks: @js($blocks),
                editing: null,
                submitting: false,
                saved: null,
                timer: null,
                scale: 1,

                init() {
                    this.saved = @js(! $errors->any()) ? this.payload() : null;
                    new ResizeObserver(([entry]) => { this.scale = Math.min(1, entry.contentRect.width / 820); }).observe(this.$refs.frame);
                    this.$nextTick(() => this.$refs.preview.submit());
                    this.$watch('config', () => {
                        clearTimeout(this.timer);
                        this.timer = setTimeout(() => this.$refs.preview.submit(), 600);
                    });
                },
                payload() {
                    const labels = Object.fromEntries(Object.entries(this.config.labels).filter(([, text]) => text && text.trim()));
                    return JSON.stringify({
                        labels,
                        hidden: [...this.config.hidden].sort(),
                        blocks: this.config.blocks.map(({ uid, ...block }) => block),
                    });
                },
                dirty() {
                    return this.payload() !== this.saved;
                },
                name(block) {
                    const label = this.blocks[block.type].label;
                    const text = (block.title || block.body || '').trim();
                    return block.type === 'text' && text ? label + ' : ' + text.slice(0, 40) : label;
                },
                available() {
                    return Object.keys(this.blocks).filter((key) => this.blocks[key].multiple || !this.config.blocks.some((block) => block.type === key));
                },
                add(type) {
                    const block = { type, uid: ++next };
                    if (type === 'text') {
                        Object.assign(block, { title: '', body: '', align: 'left', boxed: false });
                        this.editing = block.uid;
                    }
                    // Un bloc ajouté se place avant le bas de page, puis se déplace librement.
                    const footer = this.config.blocks.findIndex((item) => item.type === 'footer');
                    this.config.blocks.splice(type === 'footer' || footer === -1 ? this.config.blocks.length : footer, 0, block);
                },
                move(index, step) {
                    const [moved] = this.config.blocks.splice(index, 1);
                    this.config.blocks.splice(index + step, 0, moved);
                },
                toggle(key, visible) {
                    this.config.hidden = visible ? this.config.hidden.filter((item) => item !== key) : [...this.config.hidden, key];
                },
            };
        }
    </script>
</x-app-layout>
