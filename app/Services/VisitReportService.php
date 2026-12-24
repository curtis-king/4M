<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Visit;
use App\Support\VisitBeneficiary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Relevé détaillé des visites d'un destinataire, facturées ou non. Document
 * d'information en lecture seule (doc/facturation-flexible.md § 5.2 et 5.3).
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

        return [
            'date' => $visit->visit_date,
            'company_id' => (int) $visit->client_id,
            'company_name' => $visit->client?->name ?? 'Client',
            'beneficiary' => VisitBeneficiary::of($visit, $visit->client),
            'assured_name' => $visit->assured_name,
            'label' => $visit->invoice_label,
            'exams' => $visit->objet
                ? $visit->examLines->map(fn ($line) => $line->designation)->filter()->implode(', ')
                : '',
            'visit_invoice' => $visitInvoice?->number,
            'billed_by' => $this->billedBy($visit, $visitInvoice, $recipient)?->number,
            'total' => $total,
            'insurer_part' => $insurerPart,
            'patient_part' => $patientPart,
            'amount' => match ($recipient->type) {
                'assureur' => $insurerPart,
                'particulier' => $patientPart,
                default => $total,
            },
        ];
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

        return [
            'count' => $rows->count(),
            'total' => round((float) $rows->sum('total'), 2),
            'insurer_part' => round((float) $rows->sum('insurer_part'), 2),
            'patient_part' => round((float) $rows->sum('patient_part'), 2),
            'amount' => round((float) $rows->sum('amount'), 2),
            'billed' => round((float) $billed->sum('amount'), 2),
            'unbilled' => round((float) $unbilled->sum('amount'), 2),
        ];
    }
}
