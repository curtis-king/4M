{{-- Nouvel avoir sur une facture certifiée SFEC (doc/avoirs.md, § 5). --}}
@php
    $lines = $invoice->items->map(function ($item) {
        $gross = (float) $item->quantity * (float) $item->unit_price;
        $net = max(0, $gross - (float) $item->discount_amount - (float) $item->coverage_discount_amount);

        return [
            'id' => $item->id,
            'description' => $item->description,
            'assured' => $item->assured_name,
            'quantity' => (float) $item->quantity,
            'unit_price' => (float) $item->unit_price,
            'net' => round($net, 2),
        ];
    })->values();
    $oldQuantities = old('quantities', []);
@endphp
<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-ink-900">Nouvel avoir</h2>
            <p class="mt-0.5 text-sm text-ink-600">Sur la facture <a href="{{ route('invoices.show', $invoice) }}" class="link">{{ $invoice->number }}</a></p>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('invoices.credit-note.store', $invoice) }}"
                x-data="creditNoteForm(@js($lines), @js((float) $invoice->total), @js(old('mode', 'total')), @js($oldQuantities))"
                class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                @csrf

                <div class="min-w-0 space-y-6">
                    <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="note">
                        <strong>Un seul avoir par facture.</strong> SFEC n'accepte qu'un avoir sur une même facture : un avoir partiel ne pourra pas être complété ensuite. Vérifiez bien les lignes et les quantités.
                    </div>

                    @if ($errors->any())
                        <div class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3" role="alert">
                            <ul class="list-inside list-disc space-y-1 text-sm text-red-600">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <section class="rounded-2xl bg-white p-5 shadow-card sm:p-6">
                        <h3 class="mb-4 text-base font-semibold text-ink-900">Facture d'origine</h3>
                        <dl class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-4">
                            <div><dt class="text-ink-500">Numéro</dt><dd class="font-medium text-ink-900">{{ $invoice->number }}</dd></div>
                            <div><dt class="text-ink-500">N° SFEC</dt><dd class="truncate font-medium text-ink-900" title="{{ $invoice->sfec_certification_number }}">{{ \Illuminate\Support\Str::limit($invoice->sfec_certification_number, 18) }}</dd></div>
                            <div><dt class="text-ink-500">Client</dt><dd class="font-medium text-ink-900">{{ $invoice->client?->name ?? $invoice->walk_in_name }}</dd></div>
                            <div><dt class="text-ink-500">Total</dt><dd class="font-medium tabular-nums text-ink-900">{{ \App\Support\Ui::money($invoice->total) }} FCFA</dd></div>
                        </dl>
                    </section>

                    <section class="rounded-2xl bg-white p-5 shadow-card sm:p-6">
                        <h3 class="mb-4 text-base font-semibold text-ink-900">Ce que l'avoir annule</h3>
                        <div class="mb-4 inline-flex rounded-lg bg-ink-100 p-1 text-sm font-medium" role="radiogroup" aria-label="Type d'avoir">
                            <label class="cursor-pointer rounded-md px-3 py-1.5" :class="mode === 'total' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-600'">
                                <input type="radio" name="mode" value="total" x-model="mode" class="sr-only"> Toute la facture
                            </label>
                            <label class="cursor-pointer rounded-md px-3 py-1.5" :class="mode === 'partiel' ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-600'">
                                <input type="radio" name="mode" value="partiel" x-model="mode" class="sr-only"> Une partie
                            </label>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-ink-100 text-sm">
                                <thead>
                                    <tr class="text-left text-xs uppercase text-ink-500">
                                        <th class="py-2 pr-3 font-medium">Ligne</th>
                                        <th class="px-3 py-2 text-right font-medium">Facturé</th>
                                        <th class="px-3 py-2 text-right font-medium">Quantité créditée</th>
                                        <th class="py-2 pl-3 text-right font-medium">Net de la ligne</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-ink-100">
                                    <template x-for="line in lines" :key="line.id">
                                        <tr>
                                            <td class="py-2 pr-3">
                                                <div class="font-medium text-ink-900" x-text="line.description"></div>
                                                <div class="text-xs text-ink-500" x-show="line.assured" x-text="line.assured"></div>
                                            </td>
                                            <td class="px-3 py-2 text-right tabular-nums text-ink-600" x-text="fmtQty(line.quantity)"></td>
                                            <td class="px-3 py-2 text-right">
                                                <input type="number" step="1" min="0" :max="line.quantity"
                                                    :name="'quantities[' + line.id + ']'" x-model.number="qty[line.id]"
                                                    :disabled="mode === 'total'"
                                                    :aria-label="'Quantité créditée pour ' + line.description"
                                                    class="w-20 rounded-lg border-gray-300 text-right text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 disabled:bg-ink-25 disabled:text-ink-500">
                                            </td>
                                            <td class="py-2 pl-3 text-right tabular-nums text-ink-900" x-text="fmt(lineCredit(line)) + ' FCFA'"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                        <p x-show="mode === 'partiel'" x-cloak class="mt-3 text-xs text-ink-600">Mettez 0 pour une ligne à ne pas reprendre. Les prix, remises et prises en charge de la facture d'origine sont repris au prorata.</p>
                    </section>

                    <section class="rounded-2xl bg-white p-5 shadow-card sm:p-6">
                        <h3 class="mb-4 text-base font-semibold text-ink-900">Motif</h3>
                        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                            <div>
                                <label for="credit_reason" class="block text-sm font-medium text-gray-700">Motif de l'avoir *</label>
                                <select name="credit_reason" id="credit_reason" required x-model="reason"
                                    class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="">— Choisir —</option>
                                    @foreach ($reasons as $code => $label)
                                        <option value="{{ $code }}" @selected(old('credit_reason') === $code)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="credit_reason_detail" class="block text-sm font-medium text-gray-700">
                                    Précision <span x-text="reason === 'autre' ? '*' : '(facultatif)'"></span>
                                </label>
                                <input type="text" name="credit_reason_detail" id="credit_reason_detail" maxlength="500" :required="reason === 'autre'"
                                    value="{{ old('credit_reason_detail') }}" placeholder="Ex. Examen HEM001 facturé deux fois"
                                    class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                            </div>
                        </div>

                        @if ((float) $invoice->paid_amount > 0)
                            <fieldset class="mt-5">
                                <legend class="text-sm font-medium text-gray-700">La facture a déjà été payée ({{ \App\Support\Ui::money($invoice->paid_amount) }} FCFA). Que fait-on du montant ? *</legend>
                                <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-ink-200 px-3 py-2 text-sm hover:bg-ink-25">
                                        <input type="radio" name="credit_settlement" value="refund" @checked(old('credit_settlement') === 'refund') class="mt-0.5 text-primary-600 focus:ring-primary-500">
                                        <span><span class="block font-medium text-ink-900">Rembourser maintenant</span><span class="text-xs text-ink-600">Sortie de caisse, visible dans la caisse du jour.</span></span>
                                    </label>
                                    <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-ink-200 px-3 py-2 text-sm hover:bg-ink-25">
                                        <input type="radio" name="credit_settlement" value="credit" @checked(old('credit_settlement') === 'credit') class="mt-0.5 text-primary-600 focus:ring-primary-500">
                                        <span><span class="block font-medium text-ink-900">Garder en crédit</span><span class="text-xs text-ink-600">Le client garde un solde en sa faveur pour une prochaine visite.</span></span>
                                    </label>
                                </div>
                            </fieldset>
                        @endif
                    </section>
                </div>

                <aside class="space-y-4 lg:sticky lg:top-20 lg:self-start">
                    <div class="rounded-2xl bg-white p-5 shadow-card">
                        <h3 class="overline mb-3">Résumé</h3>
                        <dl class="space-y-1.5 text-sm">
                            <div class="flex justify-between gap-3">
                                <dt class="text-ink-600">Facture d'origine</dt>
                                <dd class="tabular-nums">{{ \App\Support\Ui::money($invoice->total) }} FCFA</dd>
                            </div>
                            <div class="flex justify-between gap-3 border-t border-ink-100 pt-2 text-base font-semibold text-ink-900">
                                <dt>Montant de l'avoir</dt>
                                <dd class="tabular-nums" x-text="(mode === 'total' ? '' : '≈ ') + fmt(estimate()) + ' FCFA'"></dd>
                            </div>
                        </dl>
                        <p class="mt-2 text-xs text-ink-500" x-show="mode === 'partiel'" x-cloak>Montant exact calculé à l'enregistrement (remise et TVA réparties au prorata).</p>
                    </div>
                    <div class="space-y-2">
                        <button type="submit" class="btn btn-primary w-full justify-center" :disabled="estimate() <= 0">Enregistrer l'avoir</button>
                        <a href="{{ route('invoices.show', $invoice) }}" class="block py-1 text-center text-sm text-ink-600 hover:text-ink-900">Annuler</a>
                    </div>
                    <p class="text-xs text-ink-500">L'avoir est enregistré en brouillon : vous pourrez le relire, le supprimer s'il est faux, puis le certifier.</p>
                </aside>
            </form>
        </div>
    </div>

    <script>
        function creditNoteForm(lines, originTotal, mode, oldQuantities) {
            const qty = {};
            lines.forEach(l => { qty[l.id] = oldQuantities[l.id] !== undefined ? Number(oldQuantities[l.id]) : l.quantity; });
            const originNet = lines.reduce((s, l) => s + l.net, 0);

            return {
                lines, mode, qty, reason: @js(old('credit_reason', '')),
                quantityOf(line) {
                    if (this.mode === 'total') return line.quantity;
                    const q = Number(this.qty[line.id]) || 0;
                    return Math.min(Math.max(q, 0), line.quantity);
                },
                lineCredit(line) {
                    return line.quantity > 0 ? line.net * this.quantityOf(line) / line.quantity : 0;
                },
                estimate() {
                    if (this.mode === 'total') return originTotal;
                    const credited = this.lines.reduce((s, l) => s + this.lineCredit(l), 0);
                    return originNet > 0 ? originTotal * credited / originNet : 0;
                },
                fmt(v) { return Math.round(v).toLocaleString('fr-FR'); },
                fmtQty(v) { return Number(v).toLocaleString('fr-FR'); },
            };
        }
    </script>
</x-app-layout>
