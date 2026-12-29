<?php

namespace App\Http\Controllers;

use App\Models\Visit;
use App\Services\VisitInvoiceService;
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
        $errors = [];

        // Chaque visite est facturée dans sa propre transaction (verrou dans
        // VisitInvoiceService) : une visite en erreur n'annule plus tout le lot.
        $visits = Visit::with(['examLines'])
            ->where('collective_batch_id', $batch)
            ->orderBy('id')
            ->get();

        foreach ($visits as $visit) {
            if ($visit->status !== 'realisee' || $visit->isBilled()) {
                $skipped++;

                continue;
            }

            try {
                $this->service->createFromVisit($visit);
                $created++;
            } catch (InvalidArgumentException $e) {
                $errors[] = trim(($visit->assured_name ?: 'Visite #'.$visit->id)).' : '.$e->getMessage();
            }
        }

        if ($created === 0 && $errors !== []) {
            return redirect()->route('visits.batch.show', $batch)
                ->with('error', 'Aucune facture générée. '.implode(' ; ', $errors));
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

        $redirect = redirect()->route('visits.batch.show', $batch)
            ->with('success', $message.'.');

        if ($errors !== []) {
            $redirect->with('error', count($errors).' visite(s) non facturée(s) : '.implode(' ; ', $errors));
        }

        return $redirect;
    }
}
