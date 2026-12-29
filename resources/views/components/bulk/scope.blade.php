{{--
    Zone de liste avec sélection multiple (doc/actions-groupees.md).
    $bulk : ['list', 'actions', 'filters', 'total'] fourni par le contrôleur.
    $pageIds : identifiants des lignes affichées, dans l'ordre.
--}}
@props(['bulk', 'pageIds' => []])

@php
    $config = [
        'list' => $bulk['list'],
        'actions' => $bulk['actions'],
        'filters' => (object) $bulk['filters'],
        'total' => $bulk['total'],
        'pageIds' => array_values(array_map('strval', $pageIds)),
        'csrf' => csrf_token(),
        'urls' => [
            'preview' => route('bulk.preview', $bulk['list']),
            'run' => route('bulk.run', $bulk['list']),
            'export' => route('bulk.export', $bulk['list']),
        ],
    ];
    $hasActions = $bulk['actions'] !== [];
@endphp

<div {{ $attributes }} @if ($hasActions) x-data="bulkSelect(@js($config))" @endif>
    @if ($hasActions)
        {{-- Proposition « tout le filtre » quand toute la page est cochée --}}
        <div x-show="canSelectFilter || allFilter" x-cloak
            class="flex flex-wrap items-center justify-center gap-2 border-b border-primary-100 bg-primary-50 px-4 py-2 text-sm text-ink-900">
            <template x-if="!allFilter">
                <span>
                    Les <strong x-text="pageIds.length"></strong> lignes de la page sont sélectionnées.
                    <button type="button" class="link font-semibold" @click="selectFilter()">
                        Sélectionner les <span x-text="total"></span> résultats du filtre
                    </button>
                </span>
            </template>
            <template x-if="allFilter">
                <span>
                    Les <strong x-text="total"></strong> résultats du filtre sont sélectionnés.
                    <button type="button" class="link font-semibold" @click="clear()">Tout désélectionner</button>
                </span>
            </template>
        </div>
    @endif

    {{ $slot }}

    @if ($hasActions)
        @php
            $primary = collect($bulk['actions'])->where('tone', 'primary')->values();
            $secondary = collect($bulk['actions'])->where('tone', 'secondary')->values();
            $danger = collect($bulk['actions'])->where('tone', 'danger')->values();
        @endphp

        {{-- Barre d'actions fixe --}}
        <div x-show="count > 0" x-cloak x-transition.opacity
            class="fixed inset-x-0 bottom-4 z-40 flex justify-center px-4 print:hidden" role="region" aria-label="Actions groupées">
            <div class="flex max-w-full flex-wrap items-center gap-2 rounded-xl border border-ink-100 bg-white px-4 py-2.5 shadow-xl">
                <span class="text-sm font-semibold text-ink-900">
                    <span x-text="count"></span>
                    <span x-text="count > 1 ? 'sélectionnées' : 'sélectionnée'"></span>
                </span>
                <button type="button" class="link text-sm" @click="clear()">Tout désélectionner</button>
                <span class="mx-1 hidden h-5 w-px bg-ink-100 sm:block"></span>

                @foreach ($primary as $action)
                    <button type="button" class="btn btn-primary btn-sm" @click="start(@js($action))">{{ $action['label'] }}</button>
                @endforeach
                @foreach ($secondary as $action)
                    <button type="button" class="btn btn-secondary btn-sm" @click="start(@js($action))">{{ $action['label'] }}</button>
                @endforeach

                @if ($danger->isNotEmpty())
                    <div class="relative" x-data="{ more: false }" @click.outside="more = false" @keydown.escape="more = false">
                        <button type="button" class="btn btn-secondary btn-sm" @click="more = !more" :aria-expanded="more">Plus ▾</button>
                        <div x-show="more" x-cloak class="absolute bottom-full right-0 mb-2 w-48 rounded-lg border border-ink-100 bg-white py-1 shadow-card">
                            @foreach ($danger as $action)
                                <button type="button" class="block w-full px-4 py-2 text-left text-sm text-danger hover:bg-danger-soft"
                                    @click="more = false; start(@js($action))">{{ $action['label'] }}</button>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

        {{-- Fenêtre de confirmation avec prévisualisation serveur --}}
        <div x-show="dialog.open" x-cloak @keydown.escape.window="close()">
            <div class="fixed inset-0 z-[60] bg-ink-900/40" @click="close()"></div>
            <div class="pointer-events-none fixed inset-0 z-[61] flex items-center justify-center p-4">
                <div class="pointer-events-auto w-full max-w-lg rounded-[10px] bg-white p-6 shadow-xl" role="alertdialog" aria-modal="true" aria-labelledby="bulk-title">
                    <h2 id="bulk-title" class="text-[17px] font-semibold text-ink-900" x-text="dialog.action ? dialog.action.label : ''"></h2>

                    <p x-show="dialog.loading" class="mt-3 text-sm text-ink-600">Vérification de la sélection…</p>
                    <p x-show="dialog.error" class="mt-3 rounded-lg bg-danger-soft px-3 py-2 text-sm text-danger" x-text="dialog.error"></p>

                    <template x-if="dialog.preview">
                        <div class="mt-3 space-y-3 text-sm text-ink-600">
                            <p x-text="summary()"></p>
                            <ul x-show="dialog.preview.ignored.length" class="max-h-40 space-y-1 overflow-y-auto rounded-lg bg-ink-25 px-3 py-2 text-xs">
                                <template x-for="item in dialog.preview.ignored" :key="item.label + item.reason">
                                    <li><span class="font-medium text-ink-900" x-text="item.label"></span> — <span x-text="item.reason"></span></li>
                                </template>
                            </ul>
                            <template x-for="option in dialog.action.options" :key="option.name">
                                <label class="flex items-start gap-2 text-ink-900">
                                    <input type="checkbox" class="mt-0.5 rounded border-ink-200 text-primary-600 focus:ring-primary-500" x-model="dialog.options[option.name]">
                                    <span x-text="option.label"></span>
                                </label>
                            </template>
                            <p x-show="dialog.preview.ok === 0" class="font-medium text-danger">Aucun élément de la sélection ne peut être traité.</p>
                        </div>
                    </template>

                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="close()" :disabled="busy">Retour</button>
                        <button type="button" class="btn"
                            :class="dialog.action && dialog.action.tone === 'danger' ? 'btn-danger-solid' : 'btn-primary'"
                            :disabled="!dialog.preview || dialog.preview.ok === 0 || busy"
                            @click="confirm()"
                            x-text="busy ? 'Traitement en cours…' : (dialog.preview ? dialog.preview.confirm_label : (dialog.action ? dialog.action.label : ''))"></button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
