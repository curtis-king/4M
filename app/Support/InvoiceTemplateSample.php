<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Service;
use App\Models\ServiceCategory;
use Carbon\Carbon;

/**
 * Données fictives de l'aperçu des modèles de factures. Rien n'est lu ni écrit
 * en base : les modèles Eloquent ne sont jamais enregistrés.
 */
class InvoiceTemplateSample
{
    /** @return array{0: string, 1: array<string, mixed>} vue et données */
    public static function for(string $type): array
    {
        return match ($type) {
            'assureur', 'entreprise', 'releve' => ['invoices.report.print', self::report($type)],
            default => ['invoices.print', ['invoice' => self::invoice($type), 'printIp' => null]],
        };
    }

    public static function invoice(string $type): Invoice
    {
        $statement = in_array($type, ['assureur', 'entreprise'], true);
        $client = self::client($statement ? $type : ($type === 'patient' ? 'particulier' : 'entreprise'));

        $invoice = (new Invoice)->forceFill([
            'number' => 'F-EXEMPLE-000001',
            'voucher_number' => 'BON-EXEMPLE-000001',
            'date' => '2026-01-15',
            'status' => 'envoyee',
            'payment_status' => 'a_credit',
            'document_type' => $statement ? 'periodic' : ($type === 'patient' ? 'visit' : 'standard'),
            'is_statement' => $statement,
            'statement_start_date' => $statement ? '2026-01-01' : null,
            'statement_end_date' => $statement ? '2026-01-31' : null,
            'subject' => 'Bilan de santé',
            'subtotal' => 30000,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'insurance_covered' => $statement ? 24000 : 0,
            'patient_amount' => 6000,
            'paid_amount' => 0,
            'total' => $statement ? 24000 : 6000,
            'currency' => 'XAF',
            'notes' => 'Exemple d\'observation.',
        ]);

        $category = (new ServiceCategory)->forceFill(['name' => 'Hématologie']);
        $items = collect([['NFS adulte', 10000], ['Bilan lipidique', 20000]])->map(function (array $line) use ($statement, $category) {
            [$name, $price] = $line;
            $service = (new Service)->forceFill(['name' => $name, 'code' => 'EX']);
            $service->setRelation('category', $category);

            return (new InvoiceItem)->forceFill([
                'description' => $name,
                'quantity' => 1,
                'unit_price' => $price,
                'discount_amount' => 0,
                'coverage_rate' => 80,
                'coverage_discount_rate' => $statement ? 20 : 80,
                'coverage_discount_amount' => $price * ($statement ? 0.2 : 0.8),
                'insurance_part' => $price * 0.8,
                'net_amount' => $price * ($statement ? 0.8 : 0.2),
                'company_name' => 'Entreprise exemple',
                'assured_name' => 'Patient exemple',
            ])->setRelation('service', $service)->setRelation('sourceVisit', null);
        });

        return $invoice->setRelation('client', $client)
            ->setRelation('items', $invoice->newCollection($items->all()))
            ->setRelation('payments', $invoice->newCollection());
    }

    /** @return array<string, mixed> */
    private static function report(string $type): array
    {
        $billed = $type === 'releve';
        $rows = collect([['NFS adulte', 10000, true], ['Bilan lipidique', 20000, false]])->map(fn (array $line) => [
            'date' => Carbon::parse('2026-01-15'),
            'label' => $line[0],
            'exams' => '',
            'beneficiary' => (object) ['collective' => false],
            'assured_name' => 'Patient exemple',
            'billed_by' => $billed ? 'F-EXEMPLE-000001' : null,
            'insured' => true,
            'coverage_rate' => 80.0,
            'coverage_discount_rate' => 20.0,
            'total' => $line[1],
            'insurer_part' => $line[1] * 0.8,
            'patient_part' => $line[1] * 0.2,
            'ticket_paid' => $line[2] ? $line[1] * 0.2 : 0,
            'ticket_remaining' => $line[2] ? 0 : $line[1] * 0.2,
            'ticket_status' => $line[2] ? 'payee' : 'impaye',
            'ticket_payment_date' => $line[2] ? Carbon::parse('2026-01-15') : null,
            'ticket_payment_method' => null,
        ]);
        $totals = [
            'count' => 2, 'unbilled_count' => $billed ? 0 : 2, 'billed_count' => $billed ? 2 : 0,
            'total' => 30000, 'insurer_part' => 24000, 'patient_part' => 6000, 'coverage_discount' => 6000,
            'coverage_rate' => 80.0, 'coverage_discount_rate' => 20.0, 'net' => 24000,
            'ticket_due' => 6000, 'ticket_paid' => 2000, 'ticket_remaining' => 4000,
            'ticket_paid_count' => 1, 'ticket_partial_count' => 0, 'ticket_unpaid_count' => 1,
        ];

        return [
            'report' => [
                'recipient' => self::client($type === 'entreprise' ? 'entreprise' : 'assureur'),
                'companies' => [], 'beneficiaries' => [], 'selected_companies' => [], 'selected_beneficiaries' => [],
                'groups' => collect([[
                    'name' => 'Entreprise exemple',
                    'totals' => $totals,
                    'beneficiaries' => [['name' => 'Patient exemple', 'rows' => $rows, 'totals' => $totals]],
                ]]),
                'has_collective' => false,
                'totals' => $totals,
            ],
            'invoice' => null,
            'excluded' => ['count' => 0, 'numbers' => []],
            'start' => Carbon::parse('2026-01-01'),
            'end' => Carbon::parse('2026-01-31'),
            'printIp' => null,
        ];
    }

    private static function client(string $type): Client
    {
        return (new Client)->forceFill([
            'type' => $type,
            'name' => ['assureur' => 'Assureur exemple', 'particulier' => 'Patient exemple'][$type] ?? 'Entreprise exemple',
            'address' => 'Centre-ville, Pointe-Noire',
            'phone' => '06 000 00 00',
        ]);
    }
}
