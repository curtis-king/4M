{{--
    Bandeau de reprise d'un brouillon de formulaire + indicateur d'état.
    À inclure dans le <form> portant x-data="…()" intégrant autoDraft(...).
--}}
@props(['class' => ''])
<div class="space-y-2 {{ $class }}" data-form-draft-ui>
    <div x-cloak x-show="draftBannerOpen" data-form-draft-banner
        class="rounded-xl border border-warning/30 bg-warning-soft px-4 py-3 text-ink-900">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-sm font-semibold">Vous avez une saisie en cours</p>
                <p class="mt-0.5 text-xs text-ink-600" x-text="draftBannerDetail()"></p>
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-2">
                <button type="button" class="btn btn-primary btn-sm" data-draft-restore
                    @click="restoreDraft()" :disabled="draftRestoring">
                    <span x-text="draftRestoring ? 'Reprise…' : 'Reprendre ma saisie'">Reprendre ma saisie</span>
                </button>
                <button type="button" class="btn btn-secondary btn-sm" data-draft-dismiss
                    @click="dismissDraft()" :disabled="draftRestoring">
                    Ignorer
                </button>
            </div>
        </div>
    </div>

    <p x-cloak x-show="draftNotice" data-form-draft-notice aria-live="polite"
        class="text-xs" :class="draftNoticeIsError ? 'text-danger' : 'text-success'"
        x-text="draftNotice"></p>

    <p x-cloak x-show="draftStatus !== 'idle'" data-form-draft-status aria-live="polite"
        class="text-xs text-ink-500" x-text="draftStatusLabel()"></p>
</div>
