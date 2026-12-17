<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class VisitInvoiceService
{
    /**
     * Génère la facture individuelle d'une prestation réalisée, assurée ou non.
     */
    public function createFromVisit(Visit $visit): Invoice
    {
        return DB::transaction(function () use ($visit) {
            /** @var Visit $locked */
            $locked = Visit::with(['client', 'agent', 'examLines.service', 'insuranceContract'])
                ->whereKey($visit->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'realisee') {
                throw new InvalidArgumentException('Seule une prestation réalisée peut être facturée.');
            }

            if ($locked->visitInvoice()->exists() || $locked->isBilled()) {
                throw new InvalidArgumentException('Cette prestation est déjà facturée.');
            }

            if ($locked->examLines->isEmpty()) {
                throw new InvalidArgumentException('Cette prestation ne contient aucune ligne à facturer.');
            }

            $date = $locked->visit_date ? $locked->visit_date->copy() : now();

            $invoice = Invoice::create([
                'client_id' => $locked->client_id,
                'agent_id' => $locked->agent_id,
                'insurance_contract_id' => $locked->insurance_contract_id,
                'recipient_type' => $locked->client?->recipient_type
                    ?: ($locked->client?->type === 'particulier' ? 'individual' : 'business'),
                'date' => $date->toDateString(),
                'due_date' => $date->copy()->addDays(30)->toDateString(),
                'status' => 'brouillon',
                'payment_status' => 'a_credit',
                'currency' => 'XAF',
                'invoice_type' => $locked->is_controle_alimentaire ? 'controle_alimentaire' : 'standard',
                'document_type' => 'visit',
                'visit_id' => $locked->id,
                'tax_rate' => 0,
                'discount_type' => $locked->discount_type ?: 'aucun',
                'discount_value' => $locked->discount_value ?? 0,
                'notes' => sprintf('Facture générée depuis la prestation du %s.', $date->format('d/m/Y')),
            ]);

            foreach ($locked->examLines as $line) {
                $invoice->items()->create([
                    'source_visit_id' => $locked->id,
                    'service_id' => $line->service_id,
                    'description' => $line->description ?: ($line->service?->name ?? 'Prestation'),
                    'type' => 'analyse',
                    'item_type' => 'service',
                    'quantity' => $line->quantity,
                    'unit_price' => $line->unit_price ?? $line->service?->price ?? 0,
                    'discount_type' => $line->discount_type,
                    'discount_value' => $line->discount_value,
                ]);
            }

            $invoice->recalculate();

            return $invoice->refresh();
        });
    }
}
