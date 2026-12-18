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
                // La remise globale de la visite est répartie sur les lignes pour
                // que la remise de prise en charge de chaque ligne s'applique sur
                // le montant réellement dû après remises commerciales.
                'discount_type' => 'aucun',
                'discount_value' => 0,
                'notes' => sprintf('Facture générée depuis la prestation du %s.', $date->format('d/m/Y')),
            ]);

            $coverageRate = $locked->insuranceContract
                ? (float) $locked->insuranceContract->coverage_rate
                : null;

            $lines = [];
            $totalBase = 0.0;

            foreach ($locked->examLines as $line) {
                $unitPrice = (float) ($line->unit_price ?? $line->service?->price ?? 0);
                $quantity = (float) $line->quantity;
                $gross = round($quantity * $unitPrice, 2);

                $lineDiscount = 0.0;
                if ($line->discount_type === 'pourcentage') {
                    $lineDiscount = $gross * ((float) $line->discount_value / 100);
                } elseif ($line->discount_type === 'montant') {
                    $lineDiscount = (float) $line->discount_value;
                }
                $lineDiscount = round(max(0, min($lineDiscount, $gross)), 2);
                $base = round($gross - $lineDiscount, 2);

                $lines[] = [
                    'line' => $line,
                    'unit_price' => $unitPrice,
                    'quantity' => $quantity,
                    'gross' => $gross,
                    'discount' => $lineDiscount,
                    'base' => $base,
                ];
                $totalBase = round($totalBase + $base, 2);
            }

            $globalDiscount = round(min(max(0, (float) ($locked->discount_amount ?? 0)), $totalBase), 2);
            $globalShares = $this->allocate($globalDiscount, array_column($lines, 'base'));

            foreach ($lines as $index => $lineData) {
                $line = $lineData['line'];
                $commercialDiscount = round(min($lineData['gross'], $lineData['discount'] + $globalShares[$index]), 2);
                $baseAfterCommercial = round($lineData['gross'] - $commercialDiscount, 2);
                $coverageDiscount = $coverageRate !== null
                    ? round($baseAfterCommercial * ($coverageRate / 100), 2)
                    : 0.0;

                $invoice->items()->create([
                    'source_visit_id' => $locked->id,
                    'service_id' => $line->service_id,
                    'description' => $line->description ?: ($line->service?->name ?? 'Prestation'),
                    'type' => 'analyse',
                    'item_type' => 'service',
                    'quantity' => $lineData['quantity'],
                    'unit_price' => $lineData['unit_price'],
                    'discount_type' => $commercialDiscount > 0 ? 'montant' : 'aucun',
                    'discount_value' => $commercialDiscount,
                    'coverage_rate' => $coverageRate,
                    'coverage_discount_rate' => $coverageRate,
                    'insurance_part' => $coverageDiscount,
                ]);
            }

            $invoice->recalculate();

            return $invoice->refresh();
        });
    }

    /**
     * Répartit un montant au prorata de poids, au centime près.
     * Le dernier poids positif absorbe le reste pour que la somme soit exacte.
     *
     * @param  array<int, float>  $weights
     * @return array<int, float>
     */
    protected function allocate(float $total, array $weights): array
    {
        $shares = array_fill(0, count($weights), 0.0);

        if ($total <= 0 || empty($weights)) {
            return $shares;
        }

        $positive = [];
        $sum = 0.0;
        foreach ($weights as $i => $weight) {
            if ((float) $weight > 0) {
                $positive[] = $i;
                $sum += (float) $weight;
            }
        }

        if (empty($positive) || $sum <= 0) {
            return $shares;
        }

        $last = end($positive);
        $allocated = 0.0;

        foreach ($positive as $i) {
            if ($i === $last) {
                $share = round($total - $allocated, 2);
            } else {
                $share = round($total * ((float) $weights[$i] / $sum), 2);
                $allocated = round($allocated + $share, 2);
            }

            $shares[$i] = max(0.0, min($share, (float) $weights[$i]));
        }

        return $shares;
    }
}
