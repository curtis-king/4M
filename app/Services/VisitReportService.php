<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoicePeriodItem;
use App\Models\Visit;
use App\Support\VisitBeneficiary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Relevé des prestations de services d'un destinataire, facturées ou
 * à facturer, avec le détail de la couverture, du ticket modérateur et de la
 * remise de prise en charge (doc/facturation-flexible.md § 5).
 *
 * Le calcul ici reste en lecture seule : la facture numérotée et certifiable
 * est matérialisée par StatementService au moment de la génération.
 */
class VisitReportService
{
    /**
     * @param  array<int, int>  $companyIds  Entreprises ou particuliers assurés retenus ; vide : tous.
     * @param  array<int, string>  $beneficiaryKeys  Assurés retenus (VisitBeneficiary) ; vide : tous.
     * @param  string  $billing  all, billed ou unbilled
     * @return array<string, mixed>
     */
    public function build(
        Client $recipient,
        string $start,
        string $end,
        array $companyIds = [],
        array $beneficiaryKeys = [],
        string $billing = 'all'
    ): array {
        $rows = $this->visits($recipient, $start, $end)->map(fn (Visit $visit) => $this->row($visit, $recipient));

        $companies = $recipient->type === 'assureur'
            ? $this->options($rows, fn (array $row) => [$row['company_id'] => $row['company_name']])
            : [];
        // Un choix devenu sans objet (autre période, autre destinataire) est ignoré.
        $companyIds = array_values(array_intersect($companyIds, array_keys($companies)));
        $rows = $rows->when($companyIds !== [], fn (Collection $rows) => $rows->whereIn('company_id', $companyIds));

        $beneficiaries = $recipient->type === 'particulier'
            ? []
            : $this->options($rows, fn (array $row) => $row['beneficiary']->options);
        $beneficiaryKeys = array_values(array_intersect($beneficiaryKeys, array_keys($beneficiaries)));
        $rows = $rows
            ->when($beneficiaryKeys !== [], fn (Collection $rows) => $rows->filter(
                fn (array $row) => array_intersect(array_keys($row['beneficiary']->options), $beneficiaryKeys) !== []
            ))
            ->when($billing !== 'all', fn (Collection $rows) => $rows->filter(
                fn (array $row) => ($row['billed_by'] !== null) === ($billing === 'billed')
            ))
            ->values();

        return [
            'recipient' => $recipient,
            'companies' => $companies,
            'beneficiaries' => $beneficiaries,
            'selected_companies' => $companyIds,
            'selected_beneficiaries' => $beneficiaryKeys,
            'billing' => $billing,
            'groups' => $this->group($rows),
            'has_collective' => $rows->contains(fn (array $row) => $row['beneficiary']->collective),
            'totals' => $this->totals($rows),
        ];
    }

    /** @return Collection<int, Visit> */
    private function visits(Client $recipient, string $start, string $end): Collection
    {
        return Visit::query()
            ->with([
                'client', 'agent', 'agents', 'examLines.service',
                'visitInvoice.payments',
                'visitInvoice.periodicInclusion.periodicInvoice',
                'billingItems.invoice',
            ])
            ->where('status', 'realisee')
            ->whereBetween('visit_date', [$start, $end])
            ->when(
                $recipient->type === 'assureur',
                fn (Builder $query) => $query->whereHas('insuranceContract', fn (Builder $contract) => $contract->where('insurer_id', $recipient->id)),
                fn (Builder $query) => $query->where('client_id', $recipient->id)
            )
            ->orderBy('visit_date')
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /** @return array<string, mixed> */
    private function row(Visit $visit, Client $recipient): array
    {
        $visitInvoice = $visit->visitInvoice?->status === 'annulee' ? null : $visit->visitInvoice;
        // La facture de visite fait foi : elle a pu être ajustée après la visite.
        $source = $visitInvoice ?? $visit;
        $insurerPart = $visit->insurance_contract_id ? round((float) $source->insurance_covered, 2) : 0.0;
        $patientPart = $visit->insurance_contract_id
            ? round((float) $source->patient_amount, 2)
            : round((float) ($source->patient_amount ?: $source->total), 2);
        $total = round($insurerPart + $patientPart, 2);

        // Suivi du ticket modérateur (part patient) : les paiements enregistrés
        // sur la facture de visite font foi ; à défaut de facture, le montant
        // historique visites.patient_paid est pris en compte.
        $patientPayments = $visitInvoice?->payments?->where('payer', 'patient');
        $ticketDue = $patientPart;
        $ticketPaid = $visitInvoice
            ? round((float) ($patientPayments?->sum('amount') ?? 0), 2)
            : round(min(max(0, (float) $visit->patient_paid), $ticketDue), 2);
        $ticketPaid = min($ticketPaid, $ticketDue);
        $ticketRemaining = round(max(0, $ticketDue - $ticketPaid), 2);
        $ticketStatus = $this->ticketStatus($ticketDue, $ticketPaid);
        $lastPatientPayment = $patientPayments?->sortByDesc('payment_date')->first();
        $carrier = $this->billedBy($visit, $visitInvoice, $recipient);

        return [
            'date' => $visit->visit_date,
            'visit_id' => $visit->id,
            'company_id' => (int) $visit->client_id,
            'company_name' => $visit->client?->name ?? 'Client',
            'beneficiary' => VisitBeneficiary::of($visit, $visit->client),
            'assured_name' => $visit->assured_name,
            'label' => $visit->invoice_label,
            'exams' => $visit->objet
                ? $visit->examLines->map(fn ($line) => $line->designation)->filter()->implode(', ')
                : '',
            'visit_invoice' => $visitInvoice?->number,
            'visit_invoice_id' => $visitInvoice?->id,
            'visit_invoice_certified' => (bool) $visitInvoice?->sfec_certified,
            'billed_by' => $carrier?->number,
            'billed_by_id' => $carrier?->id,
            'billed_by_certified' => (bool) $carrier?->sfec_certified,
            'insured' => (bool) $visit->insurance_contract_id,
            'coverage_rate' => $visit->insurance_contract_id && $total > 0
                ? round($insurerPart / $total * 100, 2)
                : null,
            'coverage_discount_rate' => $visit->insurance_contract_id && $total > 0
                ? round($patientPart / $total * 100, 2)
                : null,
            'total' => $total,
            'insurer_part' => $insurerPart,
            'patient_part' => $patientPart,
            'ticket_due' => $ticketDue,
            'ticket_paid' => $ticketPaid,
            'ticket_remaining' => $ticketRemaining,
            'ticket_status' => $ticketStatus,
            'ticket_payment_date' => $lastPatientPayment?->payment_date,
            'ticket_payment_method' => $lastPatientPayment?->method,
            'amount' => match ($recipient->type) {
                'assureur' => $insurerPart,
                'particulier' => $patientPart,
                default => $total,
            },
        ];
    }

    /**
     * Restreint un relevé aux seules prestations reprises dans une facture
     * périodique (impression d'une facture existante avec `?invoice=`).
     *
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    public function restrictToInvoice(array $report, Invoice $invoice): array
    {
        $included = $invoice->periodicItems()
            ->pluck('visit_invoice_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $this->restrict($report, fn (array $row) => $row['visit_invoice_id'] !== null
            && in_array((int) $row['visit_invoice_id'], $included, true));
    }

    /**
     * Restreint un aperçu aux prestations encore à facturer, comme le fera la
     * génération. Un relevé entièrement facturé est rendu tel quel.
     *
     * @param  array<string, mixed>  $report
     * @return array{0: array<string, mixed>, 1: array{count: int, numbers: array<int, string>}}
     */
    public function restrictToUnbilled(array $report): array
    {
        if ($report['totals']['unbilled_count'] === 0 || $report['totals']['billed_count'] === 0) {
            return [$report, ['count' => 0, 'numbers' => []]];
        }

        $numbers = collect($report['groups'])
            ->flatMap(fn (array $company) => $company['beneficiaries'])
            ->flatMap(fn (array $beneficiary) => $beneficiary['rows'])
            ->pluck('billed_by')->filter()->unique()->values()->all();

        return [
            $this->restrict($report, fn (array $row) => $row['billed_by'] === null),
            ['count' => $report['totals']['billed_count'], 'numbers' => $numbers],
        ];
    }

    /**
     * Ne garde que les lignes voulues et recalcule les totaux.
     *
     * @param  array<string, mixed>  $report
     * @param  callable(array<string, mixed>): bool  $keep
     * @return array<string, mixed>
     */
    private function restrict(array $report, callable $keep): array
    {
        $groups = collect($report['groups'])->map(function (array $company) use ($keep) {
            $beneficiaries = collect($company['beneficiaries'])->map(function (array $beneficiary) use ($keep) {
                $rows = collect($beneficiary['rows'])->filter($keep)->values();

                if ($rows->isEmpty()) {
                    return null;
                }

                return [
                    'name' => $beneficiary['name'],
                    'rows' => $rows,
                    'totals' => $this->totals($rows),
                ];
            })->filter()->values();

            if ($beneficiaries->isEmpty()) {
                return null;
            }

            $rows = $beneficiaries->flatMap(fn (array $beneficiary) => $beneficiary['rows'])->values();

            return [
                'name' => $company['name'],
                'totals' => $this->totals($rows),
                'beneficiaries' => $beneficiaries->all(),
            ];
        })->filter()->values();

        $rows = $groups
            ->flatMap(fn (array $company) => $company['beneficiaries'])
            ->flatMap(fn (array $beneficiary) => $beneficiary['rows']);

        return array_merge($report, [
            // L'en-tête imprimé ne cite que les choix encore présents.
            'selected_companies' => array_values(array_intersect(
                $report['selected_companies'], $rows->pluck('company_id')->all()
            )),
            'selected_beneficiaries' => array_values(array_intersect(
                $report['selected_beneficiaries'],
                $rows->flatMap(fn (array $row) => array_keys($row['beneficiary']->options))->all()
            )),
            'groups' => $groups,
            'has_collective' => $rows->contains(fn (array $row) => $row['beneficiary']->collective),
            'totals' => $this->totals($rows),
        ]);
    }

    /**
     * Suivi du ticket modérateur d'une facture périodique, par entreprise
     * (bloc facultatif des modèles de factures).
     *
     * @return array{rows: array<int, array{name: string, totals: array<string, float|int>}>, total: array<string, float|int>}
     */
    public function ticketSummary(Invoice $invoice): array
    {
        $lines = $invoice->periodicItems()->with('visitInvoice.client', 'visitInvoice.payments')->get()
            ->map(fn (InvoicePeriodItem $item) => $item->visitInvoice)
            ->filter()
            ->map(function (Invoice $visitInvoice) {
                // Même règle que row() : sans assurance, le patient doit le total.
                $due = round((float) ($visitInvoice->insurance_contract_id
                    ? $visitInvoice->patient_amount
                    : ($visitInvoice->patient_amount ?: $visitInvoice->total)), 2);
                $paid = min($due, round((float) $visitInvoice->payments->where('payer', 'patient')->sum('amount'), 2));

                return [
                    'name' => $visitInvoice->client?->name ?? 'Client',
                    'due' => $due,
                    'paid' => $paid,
                    'status' => $this->ticketStatus($due, $paid),
                ];
            })
            ->toBase();

        $totals = fn (Collection $lines) => [
            'count' => $lines->count(),
            'ticket_due' => round((float) $lines->sum('due'), 2),
            'ticket_paid' => round((float) $lines->sum('paid'), 2),
            'ticket_remaining' => round((float) $lines->sum('due') - (float) $lines->sum('paid'), 2),
            'ticket_paid_count' => $lines->where('status', 'payee')->count(),
            'ticket_partial_count' => $lines->where('status', 'partiel')->count(),
            'ticket_unpaid_count' => $lines->where('status', 'impaye')->count(),
        ];

        return [
            'rows' => $lines->groupBy('name')->sortKeys()
                ->map(fn (Collection $group, string $name) => ['name' => $name, 'totals' => $totals($group)])
                ->values()->all(),
            'total' => $totals($lines),
        ];
    }

    private function ticketStatus(float $due, float $paid): string
    {
        return match (true) {
            $due <= 0.01 => 'sans_objet',
            $paid >= $due - 0.01 => 'payee',
            $paid > 0.01 => 'partiel',
            default => 'impaye',
        };
    }

    /**
     * Facture qui porte la visite : la facture périodique active, à défaut un
     * document plus ancien. Un particulier est facturé par sa facture de visite.
     */
    private function billedBy(Visit $visit, ?Invoice $visitInvoice, Client $recipient): ?Invoice
    {
        if ($recipient->type === 'particulier' && $visitInvoice) {
            return $visitInvoice;
        }

        return $visitInvoice?->periodicInclusion?->periodicInvoice
            ?? $visit->billingItems
                ->map(fn ($item) => $item->invoice)
                ->first(fn (?Invoice $invoice) => $invoice !== null
                    && $invoice->status !== 'annulee'
                    && ! $invoice->isVisitInvoice());
    }

    /**
     * Choix proposés par un filtre, avec le nombre de visites et leur montant.
     *
     * @param  callable(array<string, mixed>): array<int|string, string>  $choices
     * @return array<int|string, array{label: string, count: int, amount: float}>
     */
    private function options(Collection $rows, callable $choices): array
    {
        $options = [];

        foreach ($rows as $row) {
            foreach ($choices($row) as $key => $label) {
                $options[$key] ??= ['label' => $label, 'count' => 0, 'amount' => 0.0];
                $options[$key]['count']++;
                $options[$key]['amount'] = round($options[$key]['amount'] + $row['amount'], 2);
            }
        }

        uasort($options, fn (array $a, array $b) => strcasecmp($a['label'], $b['label']));

        return $options;
    }

    /** Visites par entreprise, puis par assuré. */
    private function group(Collection $rows): Collection
    {
        return $rows
            ->groupBy('company_id')
            ->map(fn (Collection $companyRows) => [
                'name' => $companyRows->first()['company_name'],
                'totals' => $this->totals($companyRows),
                'beneficiaries' => $companyRows
                    ->groupBy(fn (array $row) => $row['beneficiary']->key)
                    ->map(fn (Collection $group) => [
                        'name' => $group->first()['beneficiary']->label,
                        'rows' => $group->values(),
                        'totals' => $this->totals($group),
                    ])
                    ->sortBy(fn (array $group) => mb_strtolower($group['name']))
                    ->values(),
            ])
            ->sortBy(fn (array $company) => mb_strtolower($company['name']))
            ->values();
    }

    /** @return array<string, float|int> */
    private function totals(Collection $rows): array
    {
        [$billed, $unbilled] = $rows->partition(fn (array $row) => $row['billed_by'] !== null);
        // Certification : une prestation est « faite » quand la facture qui
        // la porte (périodique, ou facture de visite pour un particulier)
        // est certifiée SFEC.
        $certifiedCount = $billed->filter(fn (array $row) => $row['billed_by_certified'])->count();

        $total = round((float) $rows->sum('total'), 2);
        $insurerPart = round((float) $rows->sum('insurer_part'), 2);
        $patientPart = round((float) $rows->sum('patient_part'), 2);
        // Remise de prise en charge = part patient des seules lignes assurées.
        $coverageDiscount = round((float) $rows
            ->filter(fn (array $row) => $row['insured'])
            ->sum('patient_part'), 2);
        $net = round((float) $rows->sum(fn (array $row) => $row['insured'] ? $row['insurer_part'] : $row['total']), 2);

        return [
            'count' => $rows->count(),
            'billed_count' => $billed->count(),
            'certified_count' => $certifiedCount,
            'uncertified_count' => $billed->count() - $certifiedCount,
            'unbilled_count' => $unbilled->count(),
            'total' => $total,
            'insurer_part' => $insurerPart,
            'patient_part' => $patientPart,
            'coverage_discount' => $coverageDiscount,
            'coverage_rate' => $total > 0 ? round($insurerPart / $total * 100, 2) : null,
            'coverage_discount_rate' => $total > 0 ? round($coverageDiscount / $total * 100, 2) : null,
            'net' => $net,
            'ticket_due' => round((float) $rows->sum('ticket_due'), 2),
            'ticket_paid' => round((float) $rows->sum('ticket_paid'), 2),
            'ticket_remaining' => round((float) $rows->sum('ticket_remaining'), 2),
            'ticket_paid_count' => $rows->filter(fn (array $row) => $row['ticket_status'] === 'payee')->count(),
            'ticket_partial_count' => $rows->filter(fn (array $row) => $row['ticket_status'] === 'partiel')->count(),
            'ticket_unpaid_count' => $rows->filter(fn (array $row) => $row['ticket_status'] === 'impaye')->count(),
            'amount' => round((float) $rows->sum('amount'), 2),
            'billed' => round((float) $billed->sum('amount'), 2),
            'unbilled' => round((float) $unbilled->sum('amount'), 2),
        ];
    }
}
