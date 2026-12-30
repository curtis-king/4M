<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre un paiement sur une facture : verrou, contrôle du reste dû du
 * payeur, puis mise à jour du montant réglé et des statuts.
 *
 * Utilisé par l'encaissement depuis la fiche facture et depuis le formulaire
 * « Nouvelle visite », pour garder une seule règle.
 */
class PaymentRecorder
{
    /**
     * @param  array{amount: float|int|string, payment_date: string, method: string, payer: string, reference?: ?string, notes?: ?string}  $data
     */
    public function record(Invoice $invoice, array $data): Payment
    {
        return DB::transaction(function () use ($invoice, $data) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($invoice->isCreditNote()) {
                throw ValidationException::withMessages([
                    'amount' => 'Un avoir ne reçoit pas de paiement.',
                ]);
            }

            if (in_array($invoice->status, ['brouillon', 'annulee'], true)) {
                throw ValidationException::withMessages([
                    'amount' => 'Cette facture ne peut pas recevoir de paiement.',
                ]);
            }

            $invoice->load('payments');

            $remaining = $data['payer'] === 'assurance'
                ? (float) $invoice->insuranceRemaining
                : (float) $invoice->patientRemaining;

            if ((float) $data['amount'] > $remaining + 0.01) {
                $label = $data['payer'] === 'assurance' ? 'la part assurance' : 'la part patient';

                throw ValidationException::withMessages([
                    'amount' => "Le montant dépasse {$label} restant : "
                        .number_format($remaining, 0, ',', ' ')
                        .' FCFA.',
                ]);
            }

            $payment = $invoice->payments()->create($data);

            $paidAmount = (float) $invoice->payments()->sum('amount');
            $invoice->paid_amount = $paidAmount;

            if ($paidAmount >= (float) $invoice->total - 0.01) {
                $invoice->status = 'payee';
                $invoice->payment_status = 'payee';
            } elseif ($paidAmount > 0) {
                $invoice->status = 'partiel';
                $invoice->payment_status = 'acompte';
            } else {
                $invoice->payment_status = 'a_credit';
            }

            $invoice->save();

            return $payment;
        });
    }
}
