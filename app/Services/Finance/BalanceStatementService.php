<?php

namespace App\Services\Finance;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Construit la balance d'un client : solde reporté, factures (débits),
 * encaissements (crédits) et solde progressif sur une période.
 */
class BalanceStatementService
{
    /**
     * Balance détaillée d'un client sur une période.
     */
    public function forClient(Client $client, string $from, string $to): array
    {
        $fromDate = Carbon::parse($from)->startOfDay();
        $toDate = Carbon::parse($to)->startOfDay();

        $fromSql = $fromDate->toDateString();
        $toSql = $toDate->toDateString();

        // Solde reporté : tout ce qui précède la période.
        // Les avoirs certifiés viennent en négatif ; une facture annulée par
        // avoir reste comptée (l'avoir la contre-passe) — doc/avoirs.md, § 6.
        $openingInvoiced = Invoice::netRevenue(Invoice::query()
            ->where('client_id', $client->id)
            ->whereDate('date', '<', $fromSql));

        $openingPaid = (float) Payment::query()
            ->whereIn('invoice_id', $this->countedInvoiceIds($client))
            ->whereDate('payment_date', '<', $fromSql)
            ->sum('amount');

        $invoices = Invoice::query()
            ->with('creditedInvoice:id,number')
            ->where('client_id', $client->id)
            ->countsInRevenue()
            ->whereBetween('date', [$fromSql, $toSql])
            ->orderBy('date')
            ->orderBy('number')
            ->get();

        $payments = Payment::query()
            ->with(['invoice:id,number,client_id,status'])
            ->whereIn('invoice_id', $this->countedInvoiceIds($client))
            ->whereBetween('payment_date', [$fromSql, $toSql])
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();

        $movements = [];

        foreach ($invoices as $invoice) {
            $movements[] = [
                'date' => $invoice->date->copy(),
                'sort_order' => 0,
                'type' => 'invoice',
                'piece' => $invoice->number,
                'label' => $this->invoiceLabel($invoice),
                'debit' => $invoice->isCreditNote() ? 0.0 : (float) $invoice->total,
                'credit' => $invoice->isCreditNote() ? (float) $invoice->total : 0.0,
                'status' => $invoice->status,
                'status_badge' => $invoice->status_badge,
                'due_date' => $invoice->due_date,
                'url' => route('invoices.show', $invoice),
            ];
        }

        foreach ($payments as $payment) {
            $movements[] = [
                'date' => $payment->payment_date->copy(),
                'sort_order' => 1,
                'type' => 'payment',
                'piece' => $payment->reference ?: ($payment->invoice?->number ?? 'P-'.$payment->id),
                'label' => $this->paymentLabel($payment),
                // Un remboursement (montant négatif) augmente la dette du client.
                'debit' => (float) $payment->amount < 0 ? -(float) $payment->amount : 0.0,
                'credit' => (float) $payment->amount > 0 ? (float) $payment->amount : 0.0,
                'status' => null,
                'status_badge' => null,
                'due_date' => null,
                'url' => $payment->invoice ? route('invoices.show', $payment->invoice) : null,
            ];
        }

        usort($movements, function (array $a, array $b): int {
            return [
                $a['date']->toDateString(),
                $a['sort_order'],
                $a['piece'],
            ] <=> [
                $b['date']->toDateString(),
                $b['sort_order'],
                $b['piece'],
            ];
        });

        $openingBalance = $openingInvoiced - $openingPaid;
        $running = $openingBalance;
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($movements as $index => $movement) {
            $totalDebit += $movement['debit'];
            $totalCredit += $movement['credit'];
            $running += $movement['debit'] - $movement['credit'];
            $movements[$index]['balance'] = $running;
        }

        return [
            'client' => $client,
            'from' => $fromDate,
            'to' => $toDate,
            'opening_balance' => $openingBalance,
            'movements' => $movements,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'closing_balance' => $running,
            'invoice_count' => $invoices->count(),
            'payment_count' => $payments->count(),
            'last_payment_at' => $payments->max('payment_date'),
        ];
    }

    /**
     * Soldes actuels (toutes périodes) de tous les clients ayant une activité.
     */
    public function clientBalances(): Collection
    {
        $invoices = Invoice::query()
            ->countsInRevenue()
            ->whereNotNull('client_id')
            ->selectRaw('client_id, SUM('.Invoice::SIGNED_TOTAL_SQL.') as invoiced, COUNT(*) as invoice_count')
            ->groupBy('client_id')
            ->get()
            ->keyBy('client_id');

        $payments = Payment::query()
            ->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->whereIn('payments.invoice_id', Invoice::query()->countsInRevenue()->select('id'))
            ->selectRaw('invoices.client_id, SUM(payments.amount) as paid, COUNT(payments.id) as payment_count')
            ->groupBy('invoices.client_id')
            ->get()
            ->keyBy('client_id');

        $clientIds = $invoices->keys()
            ->merge($payments->keys())
            ->filter()
            ->unique()
            ->values();

        if ($clientIds->isEmpty()) {
            return collect();
        }

        return Client::query()
            ->whereIn('id', $clientIds->all())
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'company_name', 'phone', 'email'])
            ->map(function (Client $client) use ($invoices, $payments) {
                $invoiceRow = $invoices->get($client->id);
                $paymentRow = $payments->get($client->id);

                $invoiced = (float) ($invoiceRow->invoiced ?? 0);
                $paid = (float) ($paymentRow->paid ?? 0);

                return [
                    'client' => $client,
                    'invoiced' => $invoiced,
                    'paid' => $paid,
                    'balance' => $invoiced - $paid,
                    'invoice_count' => (int) ($invoiceRow->invoice_count ?? 0),
                    'payment_count' => (int) ($paymentRow->payment_count ?? 0),
                ];
            })
            ->sortByDesc('balance')
            ->values();
    }

    /** Solde actuel d'un client, net des avoirs ; négatif = crédit en sa faveur. */
    public function balanceFor(Client $client): float
    {
        $invoiced = Invoice::netRevenue(Invoice::query()->where('client_id', $client->id)->where('status', '!=', 'brouillon'));
        $paid = (float) Payment::query()->whereIn('invoice_id', $this->countedInvoiceIds($client))->sum('amount');

        return round($invoiced - $paid, 2);
    }

    /** Sous-requête : documents du client qui comptent dans les soldes. */
    protected function countedInvoiceIds(Client $client)
    {
        return Invoice::query()->where('client_id', $client->id)->countsInRevenue()->select('id');
    }

    protected function invoiceLabel(Invoice $invoice): string
    {
        if ($invoice->isCreditNote()) {
            return 'Avoir'.($invoice->creditedInvoice ? ' sur la facture '.$invoice->creditedInvoice->number : '');
        }

        if ($invoice->is_statement) {
            return 'Facture mensuelle';
        }

        if ($invoice->is_controle_alimentaire) {
            return 'Facture — contrôle alimentaire';
        }

        return 'Facture';
    }

    protected function paymentLabel(Payment $payment): string
    {
        $method = match ($payment->method) {
            'especes' => 'Espèces',
            'virement' => 'Virement',
            'mobile_money' => 'Mobile Money',
            'cheque' => 'Chèque',
            'carte' => 'Carte',
            default => ucfirst((string) $payment->method),
        };

        $payer = match ($payment->payer) {
            'assurance' => 'Part assurance',
            'patient' => 'Part patient',
            default => 'Règlement',
        };

        $label = ((float) $payment->amount < 0 ? 'Remboursement' : 'Encaissement').' · '.$method.' · '.$payer;

        if ($payment->reference) {
            $label .= ' · Réf. '.$payment->reference;
        }

        return $label;
    }
}
