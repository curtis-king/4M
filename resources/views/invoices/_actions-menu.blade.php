{{--
    Menu « Actions ▾ » d'une facture (doc/corrections-30-12-2026.md, D7).
    $invoice ; $context = 'row' (liste) ou 'page' (fiche).
    Seules les actions permises par les droits et par les règles du modèle
    (statusTransitionBlocker, certificationBlocker, deletionBlocker) sont
    proposées ; le serveur revérifie chaque action.
--}}
@php
    $context = $context ?? 'row';
    $user = auth()->user();
    $isCancelled = $invoice->status === 'annulee';

    $canPrint = ! $isCancelled && $user->can('print invoice');
    $canEdit = $invoice->status === 'brouillon' && ! $invoice->is_statement && ! $invoice->isCreditNote() && $user->can('edit invoice');
    $canSend = $user->can('edit invoice') && $invoice->status === 'brouillon' && ! $invoice->statusTransitionBlocker('envoyee');
    $canBackToDraft = $user->can('edit invoice') && $invoice->status === 'envoyee' && ! $invoice->statusTransitionBlocker('brouillon');
    $canPay = $user->can('manage payments') && $user->can('view financial data') && ! $invoice->isCreditNote()
        && ! in_array($invoice->status, ['brouillon', 'annulee'], true) && $invoice->amountDue > 0;
    $canCertify = $user->can('print invoice') && ! $isCancelled
        && ! $invoice->certificationBlocker()
        && ! $invoice->sfecCertificationBlockReason()
        && ! \App\Support\SfecRecipient::invoiceIssues($invoice);
    $canCancel = $user->can('edit invoice') && ! $isCancelled && ! $invoice->statusTransitionBlocker('annulee');
    $canDelete = $user->can('delete invoice') && ! $invoice->deletionBlocker();
    $canCreditNote = $user->can('create credit note') && ! $invoice->creditNoteBlocker();

    $hasDanger = $canCancel || $canDelete;
    $itemClass = 'block w-full px-4 py-2 text-left text-sm text-ink-700 hover:bg-ink-25';
@endphp

<div class="relative inline-block text-left" x-data="rowMenu()"
    @click.outside="open = false" @keydown.escape="open = false"
    @scroll.window="open = false" @resize.window="open = false">
    <button type="button" x-ref="trigger" @click="toggle()" :aria-expanded="open" aria-haspopup="menu"
        class="{{ $context === 'page' ? 'btn btn-secondary' : 'inline-flex items-center gap-1 rounded-lg border border-ink-200 bg-white px-2.5 py-1.5 text-xs font-medium text-ink-700 hover:bg-ink-25' }}">
        Actions
        <svg class="h-4 w-4 text-ink-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
        <span class="sr-only">pour la facture {{ $invoice->number }}</span>
    </button>
    <div x-show="open" x-cloak x-transition.opacity role="menu" :style="pos"
        class="fixed z-40 w-60 rounded-lg border border-ink-100 bg-white py-1 shadow-card">
        @if ($context === 'row')
            <a href="{{ route('invoices.show', $invoice) }}" role="menuitem" class="{{ $itemClass }}">Voir la facture</a>
        @endif
        @if ($canPrint)
            <a href="{{ route('invoices.print', $invoice) }}" target="_blank" rel="noopener" role="menuitem" class="{{ $itemClass }}">Imprimer</a>
        @endif
        @if ($canEdit)
            <a href="{{ route('invoices.edit', $invoice) }}" role="menuitem" class="{{ $itemClass }}">Modifier</a>
        @endif
        @if ($canPay)
            <a href="{{ route('invoices.show', $invoice) }}#encaisser" role="menuitem" class="{{ $itemClass }}"
                @if ($context === 'page') @click="open = false; $dispatch('open-payment-form')" @endif>Encaisser</a>
        @endif
        @if ($canSend)
            <form method="POST" action="{{ route('invoices.status', $invoice) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="status" value="envoyee">
                <button type="submit" role="menuitem" class="{{ $itemClass }}">Marquer comme envoyée</button>
            </form>
        @endif
        @if ($canBackToDraft)
            <form method="POST" action="{{ route('invoices.status', $invoice) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="status" value="brouillon">
                <button type="submit" role="menuitem" class="{{ $itemClass }}">Repasser en brouillon</button>
            </form>
        @endif
        @if ($canCertify)
            <form method="POST" action="{{ route('invoices.certify', $invoice) }}">
                @csrf
                <button type="submit" role="menuitem" class="{{ $itemClass }}"
                    data-confirm="La facture {{ $invoice->number }} sera transmise pour la certification SFEC. Après certification, elle ne pourra plus être modifiée ni changer de statut."
                    data-confirm-action="Certifier" data-confirm-tone="primary" data-confirm-title="Certifier cette facture ?">
                    Certifier SFEC
                </button>
            </form>
        @endif
        @if ($canCreditNote)
            <a href="{{ route('invoices.credit-note.create', $invoice) }}" role="menuitem" class="{{ $itemClass }}">Créer un avoir</a>
        @endif

        @if ($hasDanger)
            <div class="my-1 border-t border-ink-100"></div>
            @if ($canCancel)
                <form method="POST" action="{{ route('invoices.status', $invoice) }}"
                    data-confirm="Annuler la facture {{ $invoice->number }} ? Elle ne pourra plus être encaissée." data-confirm-action="Annuler la facture" data-confirm-tone="danger">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="annulee">
                    <button type="submit" role="menuitem" class="block w-full px-4 py-2 text-left text-sm text-danger hover:bg-danger-soft">Annuler la facture</button>
                </form>
            @endif
            @if ($canDelete)
                <form method="POST" action="{{ route('invoices.destroy', $invoice) }}"
                    data-confirm="{{ 'Supprimer la facture '.$invoice->number.' ?' }}" data-confirm-action="Supprimer" data-confirm-tone="danger">
                    @csrf @method('DELETE')
                    <button type="submit" role="menuitem" class="block w-full px-4 py-2 text-left text-sm text-danger hover:bg-danger-soft">Supprimer</button>
                </form>
            @endif
        @endif
    </div>
</div>
