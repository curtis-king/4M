<?php

namespace App\Http\Controllers;

use App\Models\Visit;
use App\Services\VisitInvoiceService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class VisitInvoiceController extends Controller
{
    public function __construct(private VisitInvoiceService $service) {}

    public function store(Visit $visit)
    {
        try {
            $invoice = $this->service->createFromVisit($visit);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('visits.show', $visit)->with('error', $e->getMessage());
        }

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', 'Facture générée depuis la prestation avec succès.');
    }

    public function storeBatch(string $batch)
    {
        if (! Visit::where('collective_batch_id', $batch)->exists()) {
            abort(404);
        }

        $created = 0;
        $skipped = 0;

        try {
            DB::transaction(function () use ($batch, &$created, &$skipped) {
                $visits = Visit::with(['client', 'agent', 'agents', 'examLines.service', 'insuranceContract'])
                    ->where('collective_batch_id', $batch)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($visits as $visit) {
                    if ($visit->status !== 'realisee' || $visit->isBilled()) {
                        $skipped++;

                        continue;
                    }

                    $this->service->createFromVisit($visit);
                    $created++;
                }
            });
        } catch (InvalidArgumentException $e) {
            return redirect()->route('visits.batch.show', $batch)
                ->with('error', $e->getMessage());
        }

        if ($created === 0) {
            return redirect()->route('visits.batch.show', $batch)
                ->with('error', 'Aucune facture générée : les prestations du lot sont déjà facturées ou ne sont pas réalisées.');
        }

        $factureLabel = $created > 1 ? 'factures de visite générées' : 'facture de visite générée';
        $message = "{$created} {$factureLabel}";

        if ($skipped > 0) {
            $skipLabel = $skipped > 1 ? 'prestations ignorées' : 'prestation ignorée';
            $message .= " — {$skipped} {$skipLabel} (déjà facturée".($skipped > 1 ? 's' : '').' ou non réalisée'.($skipped > 1 ? 's' : '').')';
        }

        return redirect()->route('visits.batch.show', $batch)
            ->with('success', $message.'.');
    }
}
