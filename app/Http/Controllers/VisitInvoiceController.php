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
}
