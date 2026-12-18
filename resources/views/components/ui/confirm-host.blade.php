{{--
    Fenêtre de confirmation commune (Design.md § 5.7).
    Remplace confirm() : ajouter data-confirm="Message" sur un <form> ou sur son
    bouton d'envoi ; facultatif : data-confirm-title, data-confirm-action,
    data-confirm-tone="danger|primary".
--}}
<div x-data="confirmHost()" x-cloak
    @confirm-request.window="ask($event.detail)"
    @keydown.escape.window="if (open) cancel()">
    <div x-show="open" x-transition.opacity class="fixed inset-0 z-[60] bg-ink-900/40" @click="cancel()"></div>
    <div x-show="open" x-transition class="fixed inset-0 z-[61] flex items-center justify-center p-4 pointer-events-none">
        <div class="pointer-events-auto w-full max-w-md rounded-[10px] bg-white p-6 shadow-xl"
            role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-message">
            <h2 id="confirm-title" class="text-[17px] font-semibold text-ink-900" x-text="title"></h2>
            <p id="confirm-message" class="mt-2 whitespace-pre-line text-sm text-ink-600" x-text="message"></p>
            <div class="mt-6 flex justify-end gap-2">
                <button type="button" class="btn btn-secondary" @click="cancel()">Retour</button>
                <button type="button" x-ref="confirmButton" class="btn"
                    :class="tone === 'danger' ? 'btn-danger-solid' : 'btn-primary'"
                    @click="accept()" x-text="action"></button>
            </div>
        </div>
    </div>
</div>
