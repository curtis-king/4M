<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\User;
use App\Support\Audit;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Création des avoirs (doc/avoirs.md).
 *
 * Un avoir reprend les lignes de la facture d'origine, en totalité ou pour
 * une partie des quantités : les montants de chaque ligne sont repris au
 * prorata, jamais recalculés (mêmes prix, mêmes remises, même prise en
 * charge). Les totaux suivent exactement la formule de la charge utile SFEC
 * (SfecService::buildPayload) pour que l'avoir certifié corresponde au
 * document enregistré.
 */
class CreditNoteService
{
    /**
     * @param  array<int|string, float|int|string>  $quantities  quantité à créditer par identifiant de ligne d'origine (0 = ligne non reprise)
     *
     * @throws DomainException
     */
    public function create(Invoice $origin, array $quantities, string $reason, ?string $detail, ?string $settlement, User $user): Invoice
    {
        if (! array_key_exists($reason, Invoice::CREDIT_REASONS)) {
            throw new DomainException('Motif d\'avoir inconnu.');
        }

        if ($reason === 'autre' && trim((string) $detail) === '') {
            throw new DomainException('Précisez le motif de l\'avoir.');
        }

        return DB::transaction(function () use ($origin, $quantities, $reason, $detail, $settlement, $user) {
            $origin = Invoice::whereKey($origin->id)->lockForUpdate()->firstOrFail();
            $origin->load('items');

            if ($blocker = $origin->creditNoteBlocker()) {
                throw new DomainException('Avoir impossible : '.$blocker.'.');
            }

            $lines = $this->creditedLines($origin, $quantities);
            $isFull = $lines->every(fn (array $line) => $line['quantity'] === (float) $line['item']->quantity)
                && $lines->count() === $origin->items->count();

            $creditNote = Invoice::create([
                'document_type' => 'credit_note',
                'credited_invoice_id' => $origin->id,
                'credit_reason' => $reason,
                'credit_reason_detail' => trim((string) $detail) ?: null,
                'credit_settlement' => (float) $origin->paid_amount > 0 ? $settlement : null,
                'client_id' => $origin->client_id,
                'walk_in_name' => $origin->walk_in_name,
                'agent_id' => $origin->agent_id,
                'insurance_contract_id' => $origin->insurance_contract_id,
                'recipient_type' => $origin->recipient_type,
                'currency' => $origin->currency,
                'is_statement' => $origin->is_statement,
                'invoice_type' => $origin->invoice_type,
                'period_type' => $origin->period_type,
                'statement_start_date' => $origin->statement_start_date,
                'statement_end_date' => $origin->statement_end_date,
                'sample_nature' => $origin->sample_nature,
                'company_site' => $origin->company_site,
                'subject' => mb_substr('Avoir sur la facture '.$origin->number, 0, 100),
                'date' => now()->toDateString(),
                'due_date' => now()->toDateString(),
                'status' => 'brouillon',
                'tax_rate' => $origin->tax_rate,
                'paid_amount' => 0,
                'created_by' => $user->id,
            ]);

            foreach ($lines as $line) {
                $this->copyLine($creditNote, $line['item'], $line['quantity']);
            }

            $creditNote->update($this->totals($origin, $creditNote->items()->get(), $isFull));

            Audit::log('created', $creditNote, [
                'facture d\'origine' => $origin->number,
                'motif' => Invoice::CREDIT_REASONS[$reason],
                'type' => $isFull ? 'total' : 'partiel',
            ], 'Avoir '.$creditNote->number.' sur la facture '.$origin->number);

            return $creditNote->fresh(['items', 'creditedInvoice']);
        });
    }

    /**
     * @return Collection<int, array{item: InvoiceItem, quantity: float}>
     */
    protected function creditedLines(Invoice $origin, array $quantities)
    {
        $lines = collect();

        foreach ($origin->items as $item) {
            $raw = $quantities[$item->id] ?? 0;
            $quantity = round((float) str_replace(',', '.', (string) $raw), 2);
            $max = (float) $item->quantity;

            if ($quantity <= 0) {
                continue;
            }

            if ($quantity > $max + 0.001) {
                throw new DomainException(sprintf('Ligne « %s » : on ne peut pas créditer plus que la quantité facturée (%s).', $item->description, $this->fmt($max)));
            }

            if ($quantity < 1 && $quantity < $max) {
                throw new DomainException(sprintf('Ligne « %s » : la quantité créditée doit être d\'au moins 1 (règle SFEC).', $item->description));
            }

            $lines->push(['item' => $item, 'quantity' => min($quantity, $max)]);
        }

        $unknown = array_diff(array_map('intval', array_keys(array_filter($quantities, fn ($q) => (float) $q > 0))), $origin->items->pluck('id')->all());
        if ($unknown) {
            throw new DomainException('Certaines lignes n\'appartiennent pas à cette facture.');
        }

        if ($lines->isEmpty()) {
            throw new DomainException('Choisissez au moins une ligne à créditer.');
        }

        return $lines;
    }

    protected function copyLine(Invoice $creditNote, InvoiceItem $item, float $quantity): void
    {
        $ratio = (float) $item->quantity > 0 ? $quantity / (float) $item->quantity : 1.0;
        $scale = fn ($value) => $value === null ? null : round((float) $value * $ratio, 2);

        $creditNote->items()->create([
            'source_visit_id' => $item->source_visit_id,
            'service_id' => $item->service_id,
            'description' => $item->description,
            'type' => $item->type,
            'item_type' => $item->item_type,
            'quantity' => $quantity,
            'unit_price' => $item->unit_price,
            'discount_type' => $item->discount_type,
            'discount_value' => $item->discount_type === 'montant' ? $scale($item->discount_value) : $item->discount_value,
            'discount_amount' => $scale($item->discount_amount),
            'net_amount' => $scale($item->net_amount),
            'classification_code' => $item->classification_code,
            'company_name' => $item->company_name,
            'assured_name' => $item->assured_name,
            'coverage_rate' => $item->coverage_rate,
            'insurance_part' => $scale($item->insurance_part),
            'coverage_discount_rate' => $item->coverage_discount_rate,
            'coverage_discount_amount' => $scale($item->coverage_discount_amount),
        ]);
    }

    /**
     * Totaux de l'avoir, selon la formule de SfecService::buildPayload().
     */
    protected function totals(Invoice $origin, $creditItems, bool $isFull): array
    {
        $originNet = $this->linesNet($origin, $origin->items);
        $creditNet = $this->linesNet($origin, $creditItems);
        $ratio = $originNet > 0 ? $creditNet / $originNet : 1.0;

        $discount = $isFull
            ? round((float) $origin->discount_amount, 2)
            : round((float) $origin->discount_amount * $ratio, 2);
        $discount = min(max($discount, 0.0), $creditNet);

        $afterDiscount = round($creditNet - $discount, 2);
        $tax = round($afterDiscount * ((float) $origin->tax_rate / 100), 2);
        $total = round($afterDiscount + $tax, 2);

        $originTotal = (float) $origin->total;
        $patient = abs((float) $origin->patient_amount - $originTotal) < 0.01
            ? $total
            : round((float) $origin->patient_amount * $ratio, 2);
        $insurance = abs((float) $origin->insurance_covered - $originTotal) < 0.01
            ? $total
            : round((float) $origin->insurance_covered * $ratio, 2);

        return [
            'subtotal' => $isFull ? (float) $origin->subtotal : round((float) $origin->subtotal * $ratio, 2),
            'discount_type' => $isFull ? $origin->discount_type : ($discount > 0 ? 'montant' : 'aucun'),
            'discount_value' => $isFull ? $origin->discount_value : $discount,
            'discount_amount' => $discount,
            'tax_amount' => $tax,
            'total' => $total,
            'insurance_covered' => $insurance,
            'patient_amount' => $patient,
        ];
    }

    /** Somme des nets de ligne (après remise commerciale et de prise en charge), comme SFEC. */
    protected function linesNet(Invoice $origin, $items): float
    {
        $net = 0.0;

        foreach ($items as $item) {
            $quantity = $origin->is_statement ? max(1.0, (float) $item->quantity) : (float) $item->quantity;
            $lineSubtotal = round($quantity * (float) $item->unit_price, 2);
            $commercial = round(min(max((float) $item->discount_amount, 0.0), $lineSubtotal), 2);
            $coverage = round(min(max((float) $item->coverage_discount_amount, 0.0), max(0, $lineSubtotal - $commercial)), 2);

            if ($origin->is_statement
                && $item->coverage_discount_rate === null
                && $coverage <= 0
                && (float) $item->insurance_part > 0
                && (float) $item->insurance_part < round($lineSubtotal - $commercial, 2)) {
                $coverage = round(max(0.0, $lineSubtotal - $commercial - (float) $item->insurance_part), 2);
            }

            $net = round($net + $lineSubtotal - min($lineSubtotal, $commercial + $coverage), 2);
        }

        return $net;
    }

    protected function fmt(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', ' '), '0'), ',');
    }

    /**
     * Rembourse au client tout ou partie de ce qu'il a payé en trop après un
     * avoir certifié (doc/avoirs.md, Q3) : sortie de caisse enregistrée comme
     * un encaissement négatif sur la facture d'origine.
     *
     * @param  array{amount: float|int|string, payment_date: string, method: string, payer: string, notes?: ?string}  $data
     */
    public function refund(Invoice $creditNote, array $data, User $user): Payment
    {
        if (! $creditNote->isCreditNote() || ! $creditNote->sfec_certified) {
            throw new DomainException('Seul un avoir certifié SFEC peut donner lieu à un remboursement.');
        }

        return DB::transaction(function () use ($creditNote, $data) {
            $origin = Invoice::whereKey($creditNote->credited_invoice_id)->lockForUpdate()->firstOrFail();
            $origin->load('payments');

            $amount = round((float) $data['amount'], 2);
            $refundable = $origin->refundableAmount();
            $paidByPayer = round((float) $origin->payments->where('payer', $data['payer'])->sum('amount'), 2);
            $limit = min($refundable, $paidByPayer);

            if ($amount <= 0) {
                throw new DomainException('Le montant du remboursement doit être positif.');
            }

            if ($amount > $limit + 0.01) {
                throw new DomainException('Le remboursement dépasse le montant remboursable : '.number_format(max(0, $limit), 0, ',', ' ').' FCFA.');
            }

            $payment = $origin->payments()->create([
                'amount' => -$amount,
                'payment_date' => $data['payment_date'],
                'method' => $data['method'],
                'payer' => $data['payer'],
                'reference' => $creditNote->number,
                'notes' => trim('Remboursement de l\'avoir '.$creditNote->number.'. '.($data['notes'] ?? '')),
            ]);

            Audit::log('created', $payment, ['amount' => -$amount], 'Remboursement de l\'avoir '.$creditNote->number);

            return $payment;
        });
    }
}
