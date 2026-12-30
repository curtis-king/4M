@php $canFin = auth()->user()->can('view financial data'); @endphp
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-900 leading-tight">
                @if ($invoice->isCreditNote())
                    Avoir {{ $invoice->number }}
                @elseif ($invoice->isPeriodic())
                    Facture périodique {{ $invoice->number }}
                @elseif ($invoice->is_controle_alimentaire)
                    Facture Contrôle Alimentaire {{ $invoice->number }}
                @else
                    Facture {{ $invoice->number }}
                @endif
                @unless ($invoice->isCreditNote())
                <span class="ml-2 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $invoice->payment_status_badge }}">
                    {{ $invoice->payment_status_label }}
                </span>
                @endunless
                @if ($invoice->sfec_certified)
                    <span class="ml-2 text-sm text-green-600 font-normal">✓ Certifiée SFEC</span>
                @endif
            </h2>
            <div class="flex flex-wrap items-center gap-2">
                @if ($invoice->status !== 'annulee' && auth()->user()->can('print invoice'))
                    <a href="{{ route('invoices.print', $invoice) }}" target="_blank" rel="noopener" class="btn btn-primary">Imprimer</a>
                @endif
                @include('invoices._actions-menu', ['invoice' => $invoice, 'context' => 'page'])
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (request()->boolean('imprimer'))
                @can('print invoice')
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-brand-100 bg-brand-50 px-5 py-4">
                        <p class="text-sm text-brand-900">
                            <strong>Facture {{ $invoice->number }} prête.</strong>
                            Reste à payer par le patient : {{ \App\Support\Ui::money($invoice->patientRemaining) }} FCFA.
                        </p>
                        <a href="{{ route('invoices.print', [$invoice, 'auto' => 1]) }}" target="_blank" rel="noopener" class="btn btn-primary">
                            Imprimer la facture
                        </a>
                    </div>
                @endcan
            @endif
            <x-flash />

            {{-- Avoirs (doc/avoirs.md) --}}
            @if ($invoice->isCreditNote() && $invoice->creditedInvoice)
                <div class="rounded-2xl border border-info/20 bg-info-soft px-5 py-4 text-sm text-ink-900" role="status">
                    <strong>Avoir</strong> sur la facture
                    <a href="{{ route('invoices.show', $invoice->creditedInvoice) }}" class="link font-medium">{{ $invoice->creditedInvoice->number }}</a>
                    @if ($invoice->creditedInvoice->sfec_certification_number)
                        (SFEC {{ \Illuminate\Support\Str::limit($invoice->creditedInvoice->sfec_certification_number, 20) }})
                    @endif
                    · Motif : {{ $invoice->credit_reason_label }}@if ($invoice->credit_reason_detail) — {{ $invoice->credit_reason_detail }}@endif
                    @if ($invoice->credit_settlement)
                        · {{ $invoice->credit_settlement === 'refund' ? 'Montant remboursé au client' : 'Montant gardé en crédit pour le client' }}
                    @endif
                    @if (! $invoice->sfec_certified)
                        <p class="mt-1 text-ink-600">Brouillon : relisez l'avoir, supprimez-le s'il est faux, puis certifiez-le. SFEC n'accepte qu'un avoir par facture.</p>
                    @endif
                </div>
            @elseif ($invoice->creditNote?->sfec_certified)
                <div class="rounded-2xl border border-info/20 bg-info-soft px-5 py-4 text-sm text-ink-900" role="status">
                    @if ($invoice->status === 'annulee')
                        <strong>Annulée par avoir</strong> : l'avoir
                    @else
                        <strong>Avoir partiel</strong> :
                    @endif
                    <a href="{{ route('invoices.show', $invoice->creditNote) }}" class="link font-medium">{{ $invoice->creditNote->number }}</a>
                    certifié SFEC le {{ $invoice->creditNote->sfec_certification_date?->format('d/m/Y') }}
                    ({{ \App\Support\Ui::money($invoice->creditNote->total) }} FCFA){{ $invoice->status !== 'annulee' ? ', déduit du reste à payer' : '' }}.
                    La facture reste certifiée et réimprimable.
                </div>
            @elseif ($invoice->creditNote)
                <div class="rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-900" role="status">
                    Avoir <a href="{{ route('invoices.show', $invoice->creditNote) }}" class="link font-medium">{{ $invoice->creditNote->number }}</a>
                    du {{ $invoice->creditNote->date->format('d/m/Y') }} sur cette facture
                    ({{ \App\Support\Ui::money($invoice->creditNote->total) }} FCFA)@if (! $invoice->creditNote->sfec_certified), pas encore certifié@endif.
                </div>
            @endif

            {{-- Remboursement du trop-perçu après un avoir certifié (doc/avoirs.md, Q3) --}}
            @php
                $refundOrigin = $invoice->isCreditNote() && $invoice->sfec_certified ? $invoice->creditedInvoice : null;
                $refundable = $refundOrigin?->refundableAmount() ?? 0;
                $refunded = $refundOrigin ? -(float) $refundOrigin->payments()->where('amount', '<', 0)->sum('amount') : 0;
            @endphp
            @if ($refundOrigin && ($refundable > 0 || $refunded > 0) && auth()->user()->can('manage payments') && $canFin)
                <div class="rounded-2xl bg-white p-5 shadow-card sm:p-6" id="rembourser">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="text-base font-semibold text-ink-900">Trop-perçu du client</h3>
                            <p class="mt-0.5 text-sm text-ink-600">
                                @if ($refundable > 0)
                                    Le client a payé {{ \App\Support\Ui::money($refundable) }} FCFA de plus que ce qu'il doit après cet avoir.
                                    {{ $invoice->credit_settlement === 'credit' ? 'Choix retenu : garder en crédit. Vous pouvez quand même le rembourser.' : 'Choix retenu : rembourser.' }}
                                @else
                                    Rien à rembourser.
                                @endif
                                @if ($refunded > 0)
                                    Déjà remboursé : {{ \App\Support\Ui::money($refunded) }} FCFA.
                                @endif
                            </p>
                        </div>
                    </div>
                    @if ($refundable > 0)
                        @error('refund')<p class="mt-3 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                        <form method="POST" action="{{ route('invoices.credit-note.refund', $invoice) }}" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-5 sm:items-end"
                            data-confirm="Le remboursement sera enregistré comme une sortie de caisse sur la facture {{ $refundOrigin->number }}. Il apparaîtra dans la caisse du jour."
                            data-confirm-action="Rembourser" data-confirm-tone="primary" data-confirm-title="Enregistrer ce remboursement ?">
                            @csrf
                            <div>
                                <label for="refund_amount" class="block text-xs font-medium text-ink-600">Montant</label>
                                <input id="refund_amount" type="number" name="amount" min="1" step="1" max="{{ (int) floor($refundable) }}" value="{{ old('amount', (int) floor($refundable)) }}" required class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                            </div>
                            <div>
                                <label for="refund_method" class="block text-xs font-medium text-ink-600">Mode</label>
                                <select id="refund_method" name="method" class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    @foreach (['especes' => 'Espèces', 'mobile_money' => 'Mobile Money', 'virement' => 'Virement', 'cheque' => 'Chèque', 'carte' => 'Carte'] as $value => $label)
                                        <option value="{{ $value }}" @selected(old('method') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="refund_payer" class="block text-xs font-medium text-ink-600">Rembourser à</label>
                                <select id="refund_payer" name="payer" class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="patient">Patient / client</option>
                                    @if ($refundOrigin->payments->where('payer', 'assurance')->sum('amount') > 0)
                                        <option value="assurance" @selected(old('payer') === 'assurance')>Assurance</option>
                                    @endif
                                </select>
                            </div>
                            <div>
                                <label for="refund_date" class="block text-xs font-medium text-ink-600">Date</label>
                                <input id="refund_date" type="date" name="payment_date" value="{{ old('payment_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                            </div>
                            <button type="submit" class="btn btn-primary justify-center">Rembourser</button>
                        </form>
                    @endif
                </div>
            @endif

            {{-- Résumé des montants --}}
            @if ($canFin && $invoice->isCreditNote())
            <div class="rounded-2xl bg-white p-6 shadow-card">
                <p class="text-sm text-ink-600">Montant de l'avoir</p>
                <p class="mt-1 text-3xl font-semibold tabular-nums text-ink-900">− {{ \App\Support\Ui::money($invoice->total) }} <span class="text-base font-normal text-ink-400">FCFA</span></p>
                <p class="mt-1 text-xs text-ink-500">Vient en déduction de la facture {{ $invoice->creditedInvoice?->number }} ; un avoir ne reçoit pas de paiement.</p>
            </div>
            @elseif ($canFin)
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
                <div class="rounded-2xl bg-white p-6 shadow-card">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary-50 text-primary-600">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-4.5-9h18a1.5 1.5 0 011.5 1.5v9a1.5 1.5 0 01-1.5 1.5h-18a1.5 1.5 0 01-1.5-1.5v-9a1.5 1.5 0 011.5-1.5z" />
                        </svg>
                    </div>
                    <div class="mt-4 text-2xl font-bold text-gray-900">{{ number_format($invoice->total, 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">{{ \App\Support\Ui::currency($invoice->currency) }}</span></div>
                    <div class="mt-1 text-sm text-gray-500">{{ $invoice->is_statement ? 'Net à payer' : 'Total TTC' }}</div>
                </div>

                <div class="rounded-2xl bg-white p-6 shadow-card">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
                        </svg>
                    </div>
                    <div class="mt-4 text-2xl font-bold text-gray-900">{{ number_format($invoice->paid_amount, 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">{{ \App\Support\Ui::currency($invoice->currency) }}</span></div>
                    <div class="mt-1 text-sm text-gray-500">Déjà payé</div>
                    <div class="mt-1 text-xs text-gray-400">{{ $payments->count() }} paiement(s)</div>
                </div>

                <div class="rounded-2xl bg-white p-6 shadow-card">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl {{ $invoice->amountDue > 0 ? 'bg-amber-50 text-amber-600' : 'bg-gray-50 text-gray-400' }}">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z" />
                        </svg>
                    </div>
                    <div class="mt-4 text-2xl font-bold {{ $invoice->amountDue > 0 ? 'text-rose-600' : 'text-gray-400' }}">{{ number_format(max(0, $invoice->amountDue), 0, ',', ' ') }} <span class="text-sm font-normal text-gray-400">{{ \App\Support\Ui::currency($invoice->currency) }}</span></div>
                    <div class="mt-1 text-sm text-gray-500">Reste à payer</div>
                </div>
            </div>
            @else
                <div class="rounded-2xl bg-gray-50 px-4 py-3 text-sm text-gray-500">
                    Les montants de cette facture ne sont pas visibles pour votre profil.
                </div>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                {{-- Sidebar infos --}}
                <div class="lg:col-span-1 space-y-6">
                    <div class="bg-white shadow-card rounded-2xl p-6">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Détails</h3>
                        <dl class="space-y-3 text-sm">
                            <div class="flex justify-between">
                                <dt class="text-gray-500">Statut</dt>
                                <dd>
                                    <x-ui.status :value="$invoice->status" />
                                </dd>
                            </div>
                            @unless ($invoice->isCreditNote())
                            <div class="flex justify-between">
                                <dt class="text-gray-500">Paiement</dt>
                                <dd>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $invoice->payment_status_badge }}">
                                        {{ $invoice->payment_status_label }}
                                    </span>
                                </dd>
                            </div>
                            @endunless
                            @if ($invoice->is_controle_alimentaire)
                            <div class="flex justify-between">
                                <dt class="text-gray-500">Type</dt>
                                <dd>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800">Contrôle Alimentaire</span>
                                </dd>
                            </div>
                            @endif
                            @if ($invoice->subject)
                            <div class="flex justify-between border-t border-gray-100 pt-3">
                                <dt class="text-gray-500">Objet</dt>
                                <dd class="text-gray-900 text-right ml-4">{{ $invoice->subject }}</dd>
                            </div>
                            @endif
                            @if ($invoice->sample_nature)
                            <div class="flex justify-between">
                                <dt class="text-gray-500">Nature des échantillons</dt>
                                <dd class="text-gray-900 text-right ml-4">{{ $invoice->sample_nature }}</dd>
                            </div>
                            @endif
                            @if ($invoice->preauthorization_code)
                            <div class="flex justify-between">
                                <dt class="text-gray-500">Code pré-auto</dt>
                                <dd class="text-gray-900 text-right ml-4">{{ $invoice->preauthorization_code }}</dd>
                            </div>
                            @endif
                            @if ($invoice->preauthorization_total)
                            <div class="flex justify-between">
                                <dt class="text-gray-500">Prix total (P.T)</dt>
                                <dd class="text-gray-900 text-right ml-4">{{ number_format((float) $invoice->preauthorization_total, 0, ',', ' ') }} FCFA</dd>
                            </div>
                            @endif
                            @if ($invoice->is_statement)
                            <div class="flex justify-between">
                                <dt class="text-gray-500">Période</dt>
                                <dd class="text-gray-900">
                                    {{ $invoice->statement_start_date?->format('d/m/Y') }} — {{ $invoice->statement_end_date?->format('d/m/Y') }}
                                </dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-gray-500">Visites</dt>
                                <dd class="text-gray-900">{{ $invoice->items->count() }} {{ $invoice->items->count() > 1 ? 'lignes' : 'ligne' }}</dd>
                            </div>
                            @endif
                            <div class="flex justify-between">
                                <dt class="text-gray-500">Date</dt>
                                <dd class="text-gray-900">{{ $invoice->date->format('d/m/Y') }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-gray-500">Échéance</dt>
                                <dd class="text-gray-900">{{ $invoice->due_date->format('d/m/Y') }}</dd>
                            </div>
                            @if ($invoice->voucher_number)
                            <div class="flex justify-between">
                                <dt class="text-gray-500">N° Bon</dt>
                                <dd class="text-gray-900">{{ $invoice->voucher_number }}</dd>
                            </div>
                            @endif
                            @if ($invoice->pec_number)
                            <div class="flex justify-between">
                                <dt class="text-gray-500">N° PEC</dt>
                                <dd class="text-gray-900">{{ $invoice->pec_number }}</dd>
                            </div>
                            @endif
                            <div class="flex justify-between">
                                <dt class="text-gray-500">Créé par</dt>
                                <dd class="text-gray-900">{{ $invoice->creator->name ?? '—' }}</dd>
                            </div>
                            @if ($invoice->sfec_certified)
                            <div class="border-t border-gray-200 pt-3">
                                <div class="flex items-center justify-between gap-3" x-data="{ copied: false }">
                                    <dt class="shrink-0 text-gray-500">N° SFEC</dt>
                                    <dd class="flex min-w-0 items-center gap-2">
                                        <span class="truncate font-mono text-xs text-green-700" title="{{ $invoice->sfec_certification_number }}">{{ $invoice->sfec_certification_number }}</span>
                                        <button type="button" class="shrink-0 text-xs font-medium text-gray-500 hover:text-gray-800"
                                            @click="navigator.clipboard.writeText(@js($invoice->sfec_certification_number)); copied = true; setTimeout(() => copied = false, 1500)"
                                            x-text="copied ? 'Copié' : 'Copier'">Copier</button>
                                    </dd>
                                </div>
                                <div class="flex justify-between mt-1">
                                    <dt class="text-gray-500">Date certif.</dt>
                                    <dd class="text-gray-900">{{ $invoice->sfec_certification_date?->format('d/m/Y H:i') }}</dd>
                                </div>
                            </div>
                            @endif
                        </dl>
                    </div>

                    <div class="bg-white shadow-card rounded-2xl p-6">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">
                            @if ($invoice->is_statement) Assureur @else Client @endif
                        </h3>
                        <dl class="space-y-2 text-sm">
                            @if ($invoice->client)
                                <div>
                                    <a href="{{ route('clients.show', $invoice->client) }}" class="text-primary-700 hover:underline font-medium">
                                        {{ $invoice->client->name }}
                                    </a>
                                </div>
                                <div class="text-gray-600">{{ $invoice->client->phone }}</div>
                                @if ($invoice->client->email)
                                    <div class="text-gray-600">{{ $invoice->client->email }}</div>
                                @endif
                            @else
                                <div class="font-medium text-gray-900">{{ $invoice->recipient_name }}</div>
                                <div class="text-xs text-gray-400">Client de passage (sans fiche)</div>
                            @endif
                            @if ($invoice->company_site)
                                <div class="border-t border-gray-200 pt-2 mt-2">
                                    <div class="text-xs text-gray-400">Site</div>
                                    <div class="text-gray-900">{{ $invoice->company_site }}</div>
                                </div>
                            @endif
                            @if ($invoice->agent)
                                <div class="border-t border-gray-200 pt-2 mt-2">
                                    <div class="text-xs text-gray-400">Agent</div>
                                    <div class="text-gray-900">{{ $invoice->agent->name }}</div>
                                </div>
                            @endif
                            @if ($invoice->insuranceContract)
                                <div class="border-t border-gray-200 pt-2 mt-2">
                                    <div class="text-xs text-gray-400">Assurance</div>
                                    <div class="text-gray-900">{{ $invoice->insuranceContract->insurer->name }} — {{ $invoice->insuranceContract->coverage_rate }}%</div>
                                </div>
                            @endif
                            @if ($invoice->isPeriodic())
                                <div class="border-t border-gray-200 pt-2 mt-2">
                                    <div class="text-xs text-gray-400">Type</div>
                                    <div class="text-purple-700 font-medium">Facture périodique</div>
                                </div>
                            @endif
                        </dl>
                    </div>

                    {{-- Actions statut --}}
                    @canany(['edit invoice', 'print invoice', 'delete invoice'])
                    <div class="bg-white shadow-card rounded-2xl p-6">
                        <h3 class="text-sm font-semibold text-gray-700 mb-3">Statut et certification</h3>
                        <div class="space-y-2">
                            @can('edit invoice')
                            @if ($invoice->sfec_certified)
                                <p class="text-xs text-gray-500">Facture certifiée SFEC : son statut ne peut plus être modifié.</p>
                            @endif

                            @unless ($invoice->isCreditNote())
                            <form method="POST" action="{{ route('invoices.status', $invoice) }}">
                                @csrf @method('PATCH')
                                <label class="block text-xs font-medium text-gray-500 mb-1">Statut de paiement</label>
                                <div class="flex gap-2">
                                    <select name="payment_status" class="flex-1 rounded-lg border-gray-300 shadow-sm text-sm">
                                        <option value="a_credit" {{ $invoice->payment_status === 'a_credit' ? 'selected' : '' }}>À crédit</option>
                                        <option value="acompte" {{ $invoice->payment_status === 'acompte' ? 'selected' : '' }}>Acompte</option>
                                        <option value="payee" {{ $invoice->payment_status === 'payee' ? 'selected' : '' }}>Payée</option>
                                    </select>
                                    <button type="submit" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 text-sm px-3 py-1.5 rounded-lg">Mettre à jour</button>
                                </div>
                            </form>
                            @endunless
                            @endcan

                            @can('print invoice')
                            @php
                                $certificationBlock = $invoice->sfecCertificationBlockReason();
                                $recipientIssues = \App\Support\SfecRecipient::invoiceIssues($invoice);
                            @endphp
                            @if (!$invoice->sfec_certified && !$certificationBlock && $recipientIssues && $invoice->status !== 'annulee')
                                <div class="rounded-lg border border-amber-200 bg-warning-soft px-3 py-2 text-xs text-warning">
                                    <p>Certification SFEC impossible : {{ implode(', ', $recipientIssues) }}.</p>
                                    @if (! $invoice->client)
                                        <p class="mt-1">Rattachez la facture à une fiche client.</p>
                                    @elsecan('edit client')
                                        <a href="{{ route('clients.edit', $invoice->client) }}" class="link">Compléter la fiche client</a>
                                    @endif
                                </div>
                            @elseif (!$invoice->sfec_certified && !$certificationBlock && !in_array($invoice->status, ['brouillon', 'annulee']))
                                <p class="text-xs text-ink-600">Prête pour la certification SFEC : menu <strong>Actions › Certifier SFEC</strong>.@if ($payments->count() === 0) Aucun paiement enregistré : elle sera certifiée avec son net à payer.@endif</p>
                            @elseif (!$invoice->sfec_certified && $certificationBlock)
                                <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                                    {{ $certificationBlock }}
                                </p>
                            @endif
                            <p class="text-center text-xs"><a href="{{ route('guide.index') }}#comprendre-sfec" class="link">Comprendre la facturation SFEC</a></p>
                            @endcan

                        </div>
                    </div>
                    @endcanany
                </div>

                {{-- Contenu principal --}}
                <div class="lg:col-span-2 space-y-6">
                    {{-- Lignes de facture --}}
                    <div class="bg-white shadow-card rounded-2xl p-6">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">
                            @if ($invoice->is_statement)
                                Détail des prestations facturées
                            @else
                                Lignes de facture
                            @endif
                        </h3>

                        @if ($invoice->is_statement)
                            @include('invoices._statement_tables')
                        @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Désignation</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Type</th>
                                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Qté</th>
                                        @if ($canFin)
                                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Prix unit.</th>
                                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Remise</th>
                                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Prise en charge</th>
                                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Net</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    @php
                                        $groupedItems = \App\Support\ItemGrouper::byCategory($invoice->items);
                                    @endphp
                                    @foreach ($groupedItems as $category => $categoryItems)
                                    <tr class="bg-green-50">
                                        <td colspan="{{ $canFin ? 7 : 3 }}" class="px-4 py-2 text-xs font-bold uppercase tracking-wide text-green-800">
                                            {{ $category }}
                                        </td>
                                    </tr>
                                    @foreach ($categoryItems as $item)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-2 font-medium text-gray-900">
                                            @if ($item->service)
                                                {{ $item->service->name }}
                                                @if ($item->service->code)
                                                    <div class="text-xs text-gray-400">{{ $item->service->code }}</div>
                                                @endif
                                            @else
                                                {{ $item->description ?: '—' }}
                                            @endif
                                        </td>
                                        <td class="px-4 py-2 text-gray-600">{{ \App\Support\Ui::label($item->type) }}</td>
                                        <td class="px-4 py-2 text-right text-gray-600">{{ $item->quantity }}</td>
                                        @if ($canFin)
                                            <td class="px-4 py-2 text-right text-gray-600">{{ number_format($item->unit_price, 0, ',', ' ') }}</td>
                                            <td class="px-4 py-2 text-right text-gray-600">
                                                @if ($item->discount_amount > 0)
                                                    -{{ number_format($item->discount_amount, 0, ',', ' ') }}
                                                @else
                                                    —
                                                @endif
                                            </td>
                                            <td class="px-4 py-2 text-right text-gray-600">
                                                @if ($item->coverage_discount_amount > 0)
                                                    <span class="text-blue-700">-{{ number_format($item->coverage_discount_amount, 0, ',', ' ') }}</span>
                                                    @if ($item->coverage_discount_rate !== null)
                                                        <div class="text-xs text-gray-400">{{ rtrim(rtrim(number_format((float) $item->coverage_discount_rate, 2, ',', ' '), '0'), ',') }}%</div>
                                                    @endif
                                                @else
                                                    —
                                                @endif
                                            </td>
                                            <td class="px-4 py-2 text-right font-medium text-gray-900">{{ number_format($item->net_amount, 0, ',', ' ') }} FCFA</td>
                                        @endif
                                    </tr>
                                    @endforeach
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @endif

                        <div class="mt-4 flex justify-end">
                            @if ($canFin)
                            <div class="w-72 space-y-1 text-sm">
                                @php $coverageDiscountTotal = (float) $invoice->items->sum('coverage_discount_amount'); @endphp
                                @if ($invoice->is_statement)
                                <div class="flex justify-between">
                                    <span class="text-gray-500">Montant (prestations) :</span>
                                    <span class="font-medium">{{ number_format($invoice->subtotal, 0, ',', ' ') }} FCFA</span>
                                </div>
                                @if ($coverageDiscountTotal > 0)
                                <div class="flex justify-between text-blue-700">
                                    <span>Acompte (part patient) :</span>
                                    <span class="font-medium">- {{ number_format($coverageDiscountTotal, 0, ',', ' ') }} FCFA</span>
                                </div>
                                @endif
                                <div class="flex justify-between text-blue-600">
                                    <span>Part assureur (base) :</span>
                                    <span class="font-medium">{{ number_format($invoice->insurance_covered, 0, ',', ' ') }} FCFA</span>
                                </div>
                                @else
                                <div class="flex justify-between">
                                    <span class="text-gray-500">Sous-total HT :</span>
                                    <span class="font-medium">{{ number_format($invoice->subtotal, 0, ',', ' ') }} FCFA</span>
                                </div>
                                @if ($coverageDiscountTotal > 0)
                                <div class="flex justify-between text-blue-700">
                                    <span>Remise prise en charge :</span>
                                    <span class="font-medium">- {{ number_format($coverageDiscountTotal, 0, ',', ' ') }} FCFA</span>
                                </div>
                                @endif
                                @endif
                                @if ($invoice->discount_amount > 0)
                                <div class="flex justify-between text-red-600">
                                    <span>{{ $invoice->is_statement ? 'Remise négociée :' : 'Remise :' }}</span>
                                    <span class="font-medium">- {{ number_format($invoice->discount_amount, 0, ',', ' ') }} FCFA</span>
                                </div>
                                @endif
                                @if (!$invoice->is_statement)
                                <div class="flex justify-between">
                                    <span class="text-gray-500">TVA ({{ $invoice->tax_rate }}%) :</span>
                                    <span class="font-medium">{{ number_format($invoice->tax_amount, 0, ',', ' ') }} FCFA</span>
                                </div>
                                @endif
                                <div class="flex justify-between border-t border-gray-300 pt-1">
                                    @if ($invoice->is_statement)
                                        <span class="font-semibold">Net à payer :</span>
                                    @else
                                        <span class="font-semibold">Total TTC :</span>
                                    @endif
                                    <span class="font-bold text-lg">{{ number_format($invoice->total, 0, ',', ' ') }} FCFA</span>
                                </div>
                                @if (!$invoice->is_statement && $invoice->insurance_covered > 0)
                                <div class="flex justify-between text-blue-600">
                                    <span>Assurance :</span>
                                    <span class="font-medium">{{ number_format($invoice->insurance_covered, 0, ',', ' ') }} FCFA</span>
                                </div>
                                <div class="flex justify-between text-orange-600">
                                    <span class="font-semibold">Ticket modérateur :</span>
                                    <span class="font-bold">{{ number_format($invoice->patient_amount, 0, ',', ' ') }} FCFA</span>
                                </div>
                                @endif
                                <div class="flex justify-between text-green-600 border-t border-gray-300 pt-1">
                                    <span>Déjà payé :</span>
                                    <span class="font-medium">{{ number_format($invoice->paid_amount, 0, ',', ' ') }} FCFA</span>
                                </div>
                                @if ((float) $invoice->credited_amount > 0)
                                <div class="flex justify-between text-info">
                                    <span>Avoir {{ $invoice->creditNote?->number }} :</span>
                                    <span class="font-medium">− {{ number_format($invoice->credited_amount, 0, ',', ' ') }} FCFA</span>
                                </div>
                                @endif
                                <div class="flex justify-between {{ $invoice->amountDue > 0 ? 'text-red-600' : 'text-gray-400' }}">
                                    <span class="font-semibold">Reste à payer :</span>
                                    <span class="font-bold">{{ number_format(max(0, $invoice->amountDue), 0, ',', ' ') }} FCFA</span>
                                </div>
                            </div>
                            @endif
                        </div>
                    </div>

                    {{-- Paiements (un avoir n'en reçoit pas) --}}
                    @if ($canFin && ! $invoice->isCreditNote())
                    <div id="encaisser" class="scroll-mt-24 bg-white shadow-card rounded-2xl p-6"
                        x-data="{ open: {{ $errors->hasAny(['amount', 'payment_date', 'method', 'payer', 'reference', 'notes']) ? 'true' : 'false' }}, payer: @js(old('payer', $invoice->is_statement ? 'assurance' : 'patient')) }"
                        x-init="if (location.hash === '#encaisser') open = true"
                        @open-payment-form.window="open = true; $nextTick(() => $el.scrollIntoView({ behavior: 'smooth' }))">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold text-gray-800">Paiements ({{ $payments->count() }})</h3>
                            @if ($invoice->amountDue > 0 && !in_array($invoice->status, ['brouillon', 'annulee']))
                            @can('manage payments')
                            <button @click="open = !open"
                                class="bg-primary-600 hover:bg-primary-700 text-white text-sm font-medium px-3 py-1.5 rounded-lg transition">
                                + Enregistrer un paiement
                            </button>
                            @endcan
                            @endif
                        </div>

                        {{-- Formulaire paiement --}}
                        @can('manage payments')
                        <div x-show="open" x-cloak class="mb-4 bg-gray-50 border border-gray-200 rounded-lg p-4">
                            <form method="POST" action="{{ route('payments.store', $invoice) }}" class="space-y-3">
                                @csrf
                                <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Montant *</label>
                                        <input type="text" name="amount" inputmode="decimal" placeholder="Ex : 1500 ou 1500,50" value="{{ old('amount') }}" required
                                            class="w-full rounded-lg border-gray-300 shadow-sm text-sm">
                                        <p class="text-xs text-gray-400 mt-1">
                                            <span x-show="payer === 'assurance'">Reste : {{ number_format($invoice->insuranceRemaining > 0 ? $invoice->insuranceRemaining : $invoice->amountDue, 0, ',', ' ') }} FCFA</span>
                                            <span x-show="payer === 'patient'">Reste patient : {{ number_format($invoice->patientRemaining, 0, ',', ' ') }} FCFA</span>
                                        </p>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Date *</label>
                                        <input type="date" name="payment_date" value="{{ old('payment_date', now()->format('Y-m-d')) }}" required
                                            class="w-full rounded-lg border-gray-300 shadow-sm text-sm">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Moyen *</label>
                                        <select name="method" required class="w-full rounded-lg border-gray-300 shadow-sm text-sm">
                                            @foreach (['especes' => 'Espèces', 'virement' => 'Virement', 'mobile_money' => 'Mobile Money', 'cheque' => 'Chèque', 'carte' => 'Carte'] as $methodValue => $methodLabel)
                                                <option value="{{ $methodValue }}" {{ old('method', 'especes') === $methodValue ? 'selected' : '' }}>{{ $methodLabel }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Payé par *</label>
                                        <select name="payer" x-model="payer" required class="w-full rounded-lg border-gray-300 shadow-sm text-sm">
                                            @if ($invoice->is_statement)
                                                <option value="assurance">Assurance</option>
                                            @else
                                                <option value="patient">Patient</option>
                                            @endif
                                            @if ($invoice->insurance_covered > 0 && !$invoice->is_statement && !$invoice->usesLineCoverageDiscount())
                                                <option value="assurance">Assurance</option>
                                            @endif
                                            @if ($invoice->is_statement)
                                                <option value="patient">Patient</option>
                                            @endif
                                        </select>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Référence</label>
                                        <input type="text" name="reference" value="{{ old('reference') }}" class="w-full rounded-lg border-gray-300 shadow-sm text-sm">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-500 mb-1">Notes</label>
                                        <input type="text" name="notes" value="{{ old('notes') }}" class="w-full rounded-lg border-gray-300 shadow-sm text-sm">
                                    </div>
                                </div>
                                <div class="flex gap-2">
                                    <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white text-sm px-4 py-1.5 rounded-lg">Enregistrer</button>
                                    <button type="button" @click="open = false" class="text-sm text-gray-600 hover:text-gray-900 px-3 py-1.5">Annuler</button>
                                </div>
                            </form>
                        </div>
                        @endcan

                        @if ($payments->count())
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Moyen</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Payé par</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Référence</th>
                                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Montant</th>
                                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    @foreach ($payments as $payment)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-2 text-gray-600">{{ $payment->payment_date->format('d/m/Y') }}</td>
                                        <td class="px-4 py-2 text-gray-600">{{ \App\Support\Ui::label($payment->method) }}</td>
                                        <td class="px-4 py-2 text-gray-600">{{ \App\Support\Ui::label($payment->payer) }}</td>
                                        <td class="px-4 py-2 text-gray-600">{{ $payment->reference ?? '—' }}</td>
                                        <td class="px-4 py-2 text-right font-medium {{ $payment->amount < 0 ? 'text-danger' : 'text-green-600' }}">@if ($payment->amount < 0)<span class="mr-1 text-xs font-normal">Remboursement</span>@endif{{ number_format($payment->amount, 0, ',', ' ') }} FCFA</td>
                                        <td class="px-4 py-2 text-right">
                                            @can('manage payments')
                                            <form method="POST" action="{{ route('payments.destroy', [$invoice, $payment]) }}" class="inline"
                                                data-confirm="Supprimer ce paiement ?" data-confirm-action="Supprimer" data-confirm-tone="danger">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="text-red-600 hover:text-red-900 text-xs">Supprimer</button>
                                            </form>
                                            @endcan
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @else
                        <p class="text-sm text-gray-500">Aucun paiement enregistré.</p>
                        @endif
                    </div>
                    @endif

                    @include('invoices._history')
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
