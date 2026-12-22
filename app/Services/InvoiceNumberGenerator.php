<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class InvoiceNumberGenerator
{
    /**
     * Génère un numéro de facture unique :
     * F-4M-YYYY-NNNNNN-HHMM-XXXX
     *
     * La séquence est persistée dans invoice_sequences et n'est jamais
     * réutilisée après suppression d'une facture. Le suffixe heure/minute +
     * aléa protège aussi contre une remise à zéro de la base locale, alors
     * que SFEC conserve l'historique des numéros déjà certifiés.
     */
    public function next(?int $year = null): string
    {
        $year = $year ?: (int) date('Y');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $sequence = $this->allocateSequence($year);
            $number = sprintf(
                'F-4M-%d-%06d-%s-%s',
                $year,
                $sequence,
                now()->format('Hi'),
                $this->randomSuffix()
            );

            if (! Invoice::where('number', $number)->exists()) {
                return $number;
            }
        }

        throw new RuntimeException("Impossible de générer un numéro de facture unique pour l'année {$year}.");
    }

    protected function randomSuffix(): string
    {
        return Str::upper(Str::random(4));
    }

    protected function allocateSequence(int $year): int
    {
        return DB::transaction(function () use ($year) {
            $row = DB::table('invoice_sequences')
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                DB::table('invoice_sequences')->insertOrIgnore([
                    'year' => $year,
                    'last_number' => $this->legacyMaxSequence($year),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $row = DB::table('invoice_sequences')
                    ->where('year', $year)
                    ->lockForUpdate()
                    ->first();
            }

            $next = (int) ($row->last_number ?? 0) + 1;

            DB::table('invoice_sequences')
                ->where('year', $year)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            return $next;
        }, 3);
    }

    /**
     * Reprend la séquence après les numéros historiques
     * F-4M-YYYY-NNNNNN ou F-4M-YYYY-MM-NNNNNN déjà présents en base.
     */
    protected function legacyMaxSequence(int $year): int
    {
        return DB::table('invoices')
            ->where('number', 'like', "F-4M-{$year}-%")
            ->pluck('number')
            ->reduce(function (int $max, string $number): int {
                if (preg_match('/^F-4M-\d{4}-(?:(\d{2})-)?(\d{6})$/', $number, $matches)) {
                    return max($max, (int) $matches[2]);
                }

                return $max;
            }, 0);
    }
}
