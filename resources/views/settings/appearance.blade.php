<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Apparence et menu" subtitle="Logo, nom affiché et organisation du menu.">
            <x-slot name="actions">
                <x-ui.button variant="secondary" :href="route('settings.edit')">Paramètres du centre</x-ui.button>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-4xl space-y-6">
            <x-flash />

            {{-- Identité --}}
            <form method="POST" action="{{ route('settings.appearance.identity') }}" enctype="multipart/form-data"
                class="rounded-2xl bg-white p-6 shadow-card"
                x-data="{ preview: @js($settings->logoUrl()), original: @js(asset('img/logo.png')), remove: false }">
                @csrf @method('PUT')
                <h2 class="mb-4 text-lg font-semibold text-gray-800">Identité</h2>

                <div class="flex flex-wrap items-center gap-4">
                    <img :src="remove ? original : preview" alt="Logo actuel" class="h-16 w-16 shrink-0 rounded-lg border border-ink-100 object-contain p-1">
                    <div class="min-w-0 flex-1">
                        <label for="logo" class="block text-sm font-medium text-gray-700">Logo</label>
                        <input type="file" id="logo" name="logo" accept="image/png,image/jpeg" class="mt-1 block w-full text-sm text-ink-600"
                            @change="if ($event.target.files[0]) { preview = URL.createObjectURL($event.target.files[0]); remove = false; }">
                        <p class="mt-1 text-xs text-ink-600">PNG ou JPEG, 1 Mo au plus. Utilisé dans le menu, à la connexion et sur les factures, devis et balances imprimés.</p>
                        @if ($settings->hasCustomLogo())
                            <label class="mt-2 flex items-center gap-2 text-sm text-ink-600">
                                <input type="checkbox" name="remove_logo" value="1" x-model="remove" class="rounded border-gray-300 text-brand-600"
                                    @change="if (remove) document.getElementById('logo').value = ''">
                                Revenir au logo d'origine
                            </label>
                        @endif
                    </div>
                </div>

                <div class="mt-4 grid grid-cols-1 gap-6 md:grid-cols-2">
                    <div>
                        <label for="app_name" class="block text-sm font-medium text-gray-700">Nom affiché</label>
                        <input type="text" id="app_name" name="app_name" maxlength="40" value="{{ old('app_name', $settings->app_name) }}"
                            placeholder="{{ \App\Models\CompanySetting::DEFAULT_APP_NAME }}" class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm">
                    </div>
                    <div>
                        <label for="app_tagline" class="block text-sm font-medium text-gray-700">Sous-titre</label>
                        <input type="text" id="app_tagline" name="app_tagline" maxlength="60" value="{{ old('app_tagline', $settings->app_tagline) }}"
                            placeholder="{{ \App\Models\CompanySetting::DEFAULT_APP_TAGLINE }}" class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm">
                    </div>
                </div>
                <p class="mt-2 text-xs text-ink-600">Laissez vide pour garder le texte d'origine. Le nom complet du centre se modifie dans « Paramètres du centre ».</p>

                <div class="mt-4 flex justify-end">
                    <x-ui.button type="submit">Enregistrer l'identité</x-ui.button>
                </div>
            </form>

            {{-- Menu --}}
            <section class="rounded-2xl bg-white p-6 shadow-card" x-data="menuEditor()">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-800">Menu</h2>
                        <p class="text-sm text-ink-600">Ce menu est commun à tous. Chacun n'y voit que les pages autorisées par son rôle.</p>
                    </div>
                    @if ($isCustomized)
                        <form method="POST" action="{{ route('settings.appearance.menu.reset') }}"
                            data-confirm="Rétablir le menu d'origine ? Tous les noms, l'ordre et les groupes personnalisés seront perdus. Le logo et le nom affiché ne changent pas."
                            data-confirm-action="Rétablir">
                            @csrf @method('DELETE')
                            <x-ui.button type="submit" variant="danger" size="sm">Rétablir le menu d'origine</x-ui.button>
                        </form>
                    @endif
                </div>

                <div class="space-y-4">
                    <template x-for="(group, g) in groups" :key="group.key">
                        <div class="rounded-lg border border-ink-200 p-4">
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="text" x-model="group.label" maxlength="40" required aria-label="Nom du groupe"
                                    class="w-full min-w-0 rounded-lg border-gray-300 text-sm font-semibold shadow-sm sm:w-auto sm:flex-1">
                                <button type="button" class="btn btn-secondary btn-sm" @click="move(groups, g, -1)" :disabled="g === 0" :aria-label="'Monter le groupe ' + group.label">Monter</button>
                                <button type="button" class="btn btn-secondary btn-sm" @click="move(groups, g, 1)" :disabled="g === groups.length - 1" :aria-label="'Descendre le groupe ' + group.label">Descendre</button>
                                <button type="button" class="btn btn-danger btn-sm" x-show="group.items.length === 0" @click="groups.splice(g, 1)" :aria-label="'Supprimer le groupe ' + group.label">Supprimer</button>
                            </div>

                            <ul class="mt-3 space-y-2">
                                <template x-for="(item, i) in group.items" :key="item.route">
                                    <li class="rounded-lg border border-ink-100 px-3 py-2" :class="item.hidden && 'bg-ink-25'">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <div class="flex w-full min-w-0 items-center gap-2 sm:w-auto sm:flex-1">
                                                <svg class="h-5 w-5 shrink-0 text-ink-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" :d="icons[item.icon]" />
                                                </svg>
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate text-sm font-medium" :class="item.hidden ? 'text-ink-400' : 'text-ink-900'">
                                                        <span x-text="item.label.trim() || pages[item.route].label"></span>
                                                        <span class="badge badge-neutral" x-show="item.hidden">Masquée</span>
                                                        <span class="badge badge-warning" x-show="isLimited(item)">Affichage limité</span>
                                                    </p>
                                                    <p class="truncate text-xs text-ink-600" x-show="item.label.trim() && item.label.trim() !== pages[item.route].label" x-text="'D’origine : ' + pages[item.route].label"></p>
                                                    <p class="text-xs text-ink-600" x-show="isLimited(item)">Visible seulement par les administrateurs et par ceux qui n'ont pas accès à « Patients &amp; clients ».</p>
                                                </div>
                                            </div>
                                            <button type="button" class="btn btn-secondary btn-sm" x-show="isLimited(item)" @click="item.always = true" :aria-label="'Toujours afficher ' + item.label">Toujours afficher</button>
                                            <button type="button" class="btn btn-ghost btn-sm" @click="editing = editing === item.route ? null : item.route" :aria-expanded="(editing === item.route).toString()" :aria-label="'Modifier ' + item.label">Modifier</button>
                                            <button type="button" class="btn btn-secondary btn-sm" @click="move(group.items, i, -1)" :disabled="i === 0" :aria-label="'Monter ' + item.label">Monter</button>
                                            <button type="button" class="btn btn-secondary btn-sm" @click="move(group.items, i, 1)" :disabled="i === group.items.length - 1" :aria-label="'Descendre ' + item.label">Descendre</button>
                                            <button type="button" class="btn btn-secondary btn-sm" x-show="item.route !== protectedRoute" @click="toggle(group, i)" :aria-label="(item.hidden ? 'Afficher ' : 'Masquer ') + item.label" x-text="item.hidden ? 'Afficher' : (pages[item.route].default ? 'Masquer' : 'Retirer')"></button>
                                        </div>

                                        <div x-show="editing === item.route" class="mt-3 space-y-3 border-t border-ink-100 pt-3">
                                            <p class="text-xs text-ink-600"><span x-text="pages[item.route].description"></span> Visible par : <span x-text="pages[item.route].roles"></span>.</p>
                                            <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                                                <label class="block text-sm font-medium text-gray-700">Nom
                                                    <input type="text" x-model="item.label" maxlength="40" :placeholder="pages[item.route].label" class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm">
                                                </label>
                                                <label class="block text-sm font-medium text-gray-700">Groupe
                                                    <select class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm" @change="changeGroup(g, i, $event.target.value)">
                                                        <template x-for="option in groups" :key="option.key">
                                                            <option :value="option.key" :selected="option.key === group.key" x-text="option.label"></option>
                                                        </template>
                                                    </select>
                                                </label>
                                            </div>
                                            <div>
                                                <p class="text-sm font-medium text-gray-700">Icône</p>
                                                <div class="mt-1 flex flex-wrap gap-2">
                                                    <template x-for="(path, name) in icons" :key="name">
                                                        <button type="button" class="rounded-lg border p-1.5" @click="item.icon = name" :aria-pressed="(item.icon === name).toString()" :aria-label="'Icône ' + name"
                                                            :class="item.icon === name ? 'border-brand-600 bg-brand-50 text-brand-700' : 'border-ink-200 text-ink-600 hover:bg-ink-25'">
                                                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" :d="path" /></svg>
                                                        </button>
                                                    </template>
                                                </div>
                                            </div>
                                            <label class="flex items-start gap-2 text-sm text-ink-600" x-show="pages[item.route].conditional">
                                                <input type="checkbox" x-model="item.always" class="rounded border-gray-300 text-brand-600">
                                                <span>Toujours afficher. Sinon, cette entrée est réservée aux administrateurs et aux utilisateurs qui n'ont pas accès à « Patients &amp; clients », où les assureurs sont déjà un onglet.</span>
                                            </label>
                                        </div>
                                    </li>
                                </template>
                            </ul>

                            <button type="button" class="btn btn-ghost btn-sm mt-3" @click="openPicker(group.key)" :aria-expanded="(picker === group.key).toString()">+ Ajouter une page</button>
                            <template x-if="picker === group.key">
                                <div class="mt-2 rounded-lg border border-ink-200 p-3">
                                    <input type="search" x-model="query" x-init="$nextTick(() => $el.focus())" @keydown.escape="picker = null" placeholder="Rechercher une page : agenda, devis…" aria-label="Rechercher une page"
                                        class="block w-full rounded-lg border-gray-300 text-sm shadow-sm">
                                    <ul class="mt-2 max-h-72 space-y-1 overflow-y-auto">
                                        <template x-for="route in results()" :key="route">
                                            <li>
                                                <button type="button" class="w-full rounded-lg px-3 py-2 text-left hover:bg-ink-25 disabled:cursor-not-allowed disabled:opacity-50" @click="add(group, route)" :disabled="isPlaced(route)">
                                                    <span class="block text-sm font-medium text-ink-900"><span x-text="pages[route].label"></span> <span class="badge badge-neutral" x-show="isPlaced(route)">Déjà au menu</span></span>
                                                    <span class="block text-xs text-ink-600" x-text="pages[route].description + ' Visible par : ' + pages[route].roles + '.'"></span>
                                                </button>
                                            </li>
                                        </template>
                                    </ul>
                                    <p class="px-3 py-2 text-sm text-ink-600" x-show="results().length === 0">Aucune page ne correspond.</p>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>

                <form method="POST" action="{{ route('settings.appearance.menu') }}" class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    @csrf @method('PUT')
                    <input type="hidden" name="navigation" :value="JSON.stringify(groups)">
                    <button type="button" class="btn btn-secondary" @click="addGroup()" :disabled="groups.length >= 12">+ Ajouter un groupe</button>
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="text-sm text-warning" x-show="dirty()" x-cloak role="status">Modifications non enregistrées</span>
                        <x-ui.button type="submit">Enregistrer le menu</x-ui.button>
                    </div>
                </form>
            </section>
        </div>
    </div>

    <script>
        function menuEditor() {
            const groups = @js($groups);
            const normalize = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

            return {
                groups,
                saved: @js(! $errors->any()) ? JSON.stringify(groups) : null,
                pages: @js($pages),
                icons: @js(array_map(fn (array $paths) => implode(' ', $paths), \App\Support\Navigation::ICONS)),
                protectedRoute: @js(\App\Support\PageCatalog::PROTECTED_ROUTE),
                editing: null,
                picker: null,
                query: '',

                dirty() {
                    return JSON.stringify(this.groups) !== this.saved;
                },
                move(list, index, step) {
                    const [moved] = list.splice(index, 1);
                    list.splice(index + step, 0, moved);
                },
                // Entrée absente du menu d'une partie des utilisateurs qui ont pourtant accès à la page.
                isLimited(item) {
                    return this.pages[item.route].conditional && !item.always && !item.hidden;
                },
                // Une page d'origine reste listée comme masquée ; une page ajoutée est retirée.
                toggle(group, index) {
                    const item = group.items[index];
                    if (item.hidden || this.pages[item.route].default) {
                        item.hidden = !item.hidden;
                    } else {
                        group.items.splice(index, 1);
                    }
                },
                changeGroup(from, index, key) {
                    const target = this.groups.find((group) => group.key === key);
                    if (target && target !== this.groups[from]) {
                        target.items.push(this.groups[from].items.splice(index, 1)[0]);
                    }
                },
                addGroup() {
                    this.groups.push({ key: 'custom-' + Date.now().toString(36), label: 'Nouveau groupe', items: [] });
                },
                openPicker(key) {
                    this.picker = this.picker === key ? null : key;
                    this.query = '';
                },
                isPlaced(route) {
                    return this.groups.some((group) => group.items.some((item) => item.route === route));
                },
                results() {
                    const words = normalize(this.query).split(/\s+/).filter(Boolean);
                    return Object.keys(this.pages).filter((route) => {
                        const page = this.pages[route];
                        const text = normalize([page.label, page.description, page.keywords, page.group].join(' '));
                        return words.every((word) => text.includes(word));
                    });
                },
                add(group, route) {
                    const page = this.pages[route];
                    group.items.push({ route, label: page.label, icon: page.icon, hidden: false, always: page.conditional });
                    this.picker = null;
                },
            };
        }
    </script>
</x-app-layout>
