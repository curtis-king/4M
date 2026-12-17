<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rattache les factures générées avant l'introduction de `visit_id` à leur
 * visite, et marque les factures non périodiques correspondantes comme
 * factures de visite. Sans ce rattrapage, une visite déjà facturée via
 * l'ancien circuit direct apparaîtrait comme non facturée.
 */
return new class extends Migration
{
    public function up(): void
    {
        $invoices = DB::table('invoices')
            ->whereNull('visit_id')
            ->where(function ($query) {
                $query->where('is_statement', false)->orWhereNull('is_statement');
            })
            ->where(function ($query) {
                $query->whereNull('document_type')->orWhere('document_type', '!=', 'periodic');
            })
            ->orderBy('id')
            ->get(['id']);

        foreach ($invoices as $invoice) {
            $visitIds = DB::table('invoice_items')
                ->where('invoice_id', $invoice->id)
                ->whereNotNull('source_visit_id')
                ->distinct()
                ->pluck('source_visit_id');

            if ($visitIds->count() !== 1) {
                continue;
            }

            $visitId = (int) $visitIds->first();

            if (! DB::table('visites')->where('id', $visitId)->exists()) {
                continue;
            }

            if (DB::table('invoices')->where('visit_id', $visitId)->exists()) {
                continue;
            }

            DB::table('invoices')
                ->where('id', $invoice->id)
                ->update([
                    'visit_id' => $visitId,
                    'document_type' => 'visit',
                ]);
        }
    }

    public function down(): void
    {
        // Rattrapage de données : volontairement non réversible pour ne pas
        // effacer les liens créés par les nouveaux flux.
    }
};
