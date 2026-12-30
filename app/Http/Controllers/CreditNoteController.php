<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\CreditNoteService;
use App\Support\Ui;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Avoirs sur facture certifiée SFEC (doc/avoirs.md).
 */
class CreditNoteController extends Controller
{
    public function create(Invoice $invoice)
    {
        if ($blocker = $invoice->creditNoteBlocker()) {
            return redirect()->route('invoices.show', $invoice)->with('error', 'Avoir impossible : '.$blocker.'.');
        }

        $invoice->load(['client', 'items', 'payments']);

        return view('credit-notes.create', [
            'invoice' => $invoice,
            'reasons' => Invoice::CREDIT_REASONS,
        ]);
    }

    public function store(Request $request, Invoice $invoice, CreditNoteService $service)
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::in(['total', 'partiel'])],
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['nullable', 'numeric', 'min:0'],
            'credit_reason' => ['required', Rule::in(array_keys(Invoice::CREDIT_REASONS))],
            'credit_reason_detail' => ['nullable', 'string', 'max:500', 'required_if:credit_reason,autre'],
            'credit_settlement' => ['nullable', Rule::in(['refund', 'credit'])],
        ], [
            'credit_reason_detail.required_if' => 'Précisez le motif de l\'avoir.',
        ]);

        $invoice->load('items');

        $quantities = $validated['mode'] === 'total'
            ? $invoice->items->mapWithKeys(fn ($item) => [$item->id => (float) $item->quantity])->all()
            : ($validated['quantities'] ?? []);

        if ((float) $invoice->paid_amount > 0 && empty($validated['credit_settlement'])) {
            return back()->withInput()->withErrors([
                'credit_settlement' => 'La facture a déjà été payée : indiquez si le montant est remboursé ou gardé en crédit.',
            ]);
        }

        try {
            $creditNote = $service->create(
                $invoice,
                $quantities,
                $validated['credit_reason'],
                $validated['credit_reason_detail'] ?? null,
                $validated['credit_settlement'] ?? null,
                $request->user()
            );
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['quantities' => $e->getMessage()]);
        }

        return redirect()->route('invoices.show', $creditNote)
            ->with('success', 'Avoir '.$creditNote->number.' enregistré. Vérifiez-le puis certifiez-le : SFEC n\'accepte qu\'un avoir par facture.');
    }

    public function refund(Request $request, Invoice $invoice, CreditNoteService $service)
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(['especes', 'virement', 'mobile_money', 'cheque', 'carte'])],
            'payer' => ['required', Rule::in(['patient', 'assurance'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $service->refund($invoice, $validated, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['refund' => $e->getMessage()]);
        }

        return back()->with('success', 'Remboursement de '.Ui::money($validated['amount']).' FCFA enregistré : il apparaît en sortie dans la caisse du jour.');
    }
}
