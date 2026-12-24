<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Insurer;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Visit;
use App\Support\VisitBeneficiary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StatementService
{
    public function companies(Insurer $insurer): Collection
    {
        $clientIds = $insurer->contracts()->pluck('client_id');

        return Client::whereIn('id', $clientIds)
            ->whereIn('type', ['entreprise', 'particulier'])
            ->orderBy('name')
            ->get(['id', 'name', 'type']);
    }

    public function options(Insurer $insurer, string|int|null $companyId, ?string $month): array
    {
        [$start, $end] = $this->resolvePeriod($month);

        $companies = $this->companies($insurer)
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'type' => $c->type,
            ]);

        $result = [
            'companies' => $companies,
            'month' => Carbon::parse($start)->format('Y-m'),
            'period' => ['start' => $start, 'end' => $end],
        ];

        if (! $companyId) {
            return $result;
        }

        $scopeAll = $companyId === 'all';

        // Aucun filtre sur patient_paid : une prestation reste facturable à l'assureur
        // même si le patient n'a pas encore versé son ticket modérateur (avance).
        $query = Visit::with(['client', 'agent', 'agents', 'insuranceContract', 'visitInvoice'])
            ->withCount('agents')
            ->where('status', 'realisee')
            ->whereBetween('visit_date', [$start, $end])
            ->where(function (Builder $query) {
                $query->whereHas('visitInvoice', fn (Builder $invoice) => $invoice->where('status', '!=', 'annulee')->notIncludedInActivePeriodic())
                    ->orWhere(function (Builder $legacy) {
                        $legacy->whereDoesntHave('visitInvoice')->whereDoesntHave('billingItems');
                    });
            });

        $contract = null;
        if ($scopeAll) {
            $query->whereHas('insuranceContract', fn ($q) => $q->where('insurer_id', $insurer->id));
        } else {
            $contract = $insurer->contracts()->where('client_id', (int) $companyId)->first();

            if (! $contract) {
                return $result + ['agents' => [], 'empty_reason' => 'Aucun contrat relié.'];
            }

            $query->where('insurance_contract_id', $contract->id);
        }

        $visits = $query->orderBy('visit_date')->orderBy('id')->get();

        $grouped = $visits->groupBy(fn ($v) => $v->agents_count > 1
            ? 'c'.$v->client_id
            : ($v->agent_id !== null ? 'a'.$v->agent_id : 'c'.$v->client_id));

        $agents = [];
        foreach ($grouped as $key => $group) {
            $first = $group->first();
            $items = $group->map(function ($v) {
                $visitInvoice = $v->visitInvoice;

                return [
                    'id' => $v->id,
                    'visit_invoice_id' => $visitInvoice?->id,
                    'visit_invoice_number' => $visitInvoice?->number,
                    'visit_date' => $v->visit_date->format('d/m/Y'),
                    'objet' => $v->invoice_label,
                    'assured_name' => $v->assured_name,
                    'company_name' => $v->company_name,
                    'coverage_rate' => (float) ($v->insuranceContract?->coverage_rate ?? 0),
                    'subtotal' => (float) $v->subtotal,
                    'discount_amount' => (float) $v->discount_amount,
                    'total' => (float) $v->total,
                    'insurance_covered' => (float) $v->insurance_covered,
                    'included_amount' => round((float) ($visitInvoice?->insurance_covered ?? $v->insurance_covered), 2),
                    'patient_paid' => (float) $v->patient_paid,
                    'patient_amount' => (float) $v->patient_amount,
                    'patient_remaining' => round(max(0, (float) $v->patient_amount - (float) $v->patient_paid), 2),
                ];
            });

            $isCompany = str_starts_with($key, 'c');
            $name = $isCompany || ! $first->agent_id
                ? ($first->client->name ?? 'Assuré')
                : ($first->agent?->name ?: ($first->client->name ?? 'Assuré'));

            if ($scopeAll && ! $isCompany && $first->client_id) {
                $name = ($first->client->name ?? '').' — '.$name;
            }

            $agents[] = [
                'id' => $isCompany ? null : $first->agent_id,
                'name' => $name,
                'visits' => $items,
                'subtotal' => round($items->sum('total'), 2),
                'insurance_total' => round($items->sum('insurance_covered'), 2),
            ];
        }

        $result['agents'] = $agents;
        if ($contract) {
            $result['contract'] = [
                'id' => $contract->id,
                'coverage_rate' => (float) $contract->coverage_rate,
                'client_id' => $contract->client_id,
                'client_name' => $contract->client?->name,
            ];
        }
        $result['grand_total'] = round($visits->sum('total'), 2);
        $result['grand_insurance'] = round($visits->sum('insurance_covered'), 2);

        return $result;
    }

    /**
     * Liste les factures de visite éligibles à une facture périodique pour un
     * destinataire (assureur, entreprise ou particulier) et une période libre.
     */
    public function periodicOptions(Client $recipient, string $start, string $end): array
    {
        [$start, $end] = $this->normalizeDates($start, $end);

        $invoices = $this->eligibleVisitInvoices($recipient, $start, $end)->get();

        $items = $invoices->map(function (Invoice $invoice) use ($recipient) {
            $visit = $invoice->visit;
            $fullAmount = (float) ($visit?->total ?? $invoice->subtotal ?? $invoice->total);
            $includedAmount = $this->includedAmountFor($invoice, $recipient);
            $isInsurer = $recipient->type === 'assureur' && $invoice->insurance_contract_id;

            $coverageDiscountRate = $isInsurer
                ? max(0.0, min(100.0, 100.0 - (float) ($invoice->insuranceContract?->coverage_rate ?? 0)))
                : null;
            $coverageDiscountAmount = $isInsurer
                ? round(max(0.0, $fullAmount - $includedAmount), 2)
                : 0.0;
            $beneficiary = VisitBeneficiary::of($visit, $invoice->client);

            return [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'visit_id' => $invoice->visit_id,
                'visit_date' => $visit?->visit_date?->format('d/m/Y') ?? $invoice->date->format('d/m/Y'),
                'visit_date_iso' => $visit?->visit_date?->toDateString() ?? $invoice->date->toDateString(),
                'objet' => $visit?->invoice_label ?? 'Prestation',
                'assured_name' => $visit?->assured_name ?? $invoice->client?->name ?? 'Client',
                'client_name' => $invoice->client?->name ?? 'Client',
                'company_id' => (int) $invoice->client_id,
                'beneficiary_key' => $beneficiary->key,
                'beneficiary_label' => $beneficiary->label,
                'beneficiary_options' => $beneficiary->options,
                'collective' => $beneficiary->collective,
                'total' => $fullAmount,
                'full_amount' => $fullAmount,
                'insurance_covered' => (float) $invoice->insurance_covered,
                'patient_amount' => (float) $invoice->patient_amount,
                'coverage_discount_rate' => $coverageDiscountRate,
                'coverage_discount_amount' => $coverageDiscountAmount,
                'net_amount' => $includedAmount,
                'included_amount' => $includedAmount,
            ];
        })->values();

        return [
            'recipient' => [
                'id' => $recipient->id,
                'name' => $recipient->name,
                'type' => $recipient->type,
            ],
            'period' => ['start' => $start, 'end' => $end],
            'items' => $items->all(),
            'total_included' => round((float) $items->sum('included_amount'), 2),
        ];
    }

    /**
     * Crée une facture périodique à partir de factures de visite sélectionnées.
     * Le destinataire peut être un assureur, une entreprise ou un particulier.
     */
    public function createPeriodic(
        Client $recipient,
        array $visitInvoiceIds,
        string $start,
        string $end,
        float|int $discountValue = 0,
        array $mission = [],
        ?string $periodType = null
    ): Invoice {
        $visitInvoiceIds = array_values(array_unique(array_map('intval', $visitInvoiceIds)));

        if (empty($visitInvoiceIds)) {
            throw new InvalidArgumentException('Aucune facture de visite sélectionnée.');
        }

        [$start, $end] = $this->normalizeDates($start, $end);
        $discountValue = max(0, (float) $discountValue);

        return DB::transaction(function () use (
            $recipient,
            $visitInvoiceIds,
            $start,
            $end,
            $discountValue,
            $mission,
            $periodType
        ) {
            $visitInvoices = $this->lockedVisitInvoices($recipient, $visitInvoiceIds, $start, $end);

            foreach ($visitInvoices as $visitInvoice) {
                if ($this->includedAmountFor($visitInvoice, $recipient) <= 0) {
                    throw new InvalidArgumentException(
                        "La facture de visite {$visitInvoice->number} n'a aucun montant à inclure pour ce destinataire."
                    );
                }
            }

            return $this->buildPeriodicInvoice(
                $recipient,
                $visitInvoices,
                $start,
                $end,
                $periodType,
                $discountValue,
                $mission
            );
        });
    }

    /**
     * Crée une seule facture périodique, ou une par entreprise ou par assuré.
     * Tout ou rien : si une facture échoue, aucune n'est créée. Le destinataire
     * reste le même pour toutes.
     *
     * @param  string  $groupBy  none, company ou beneficiary
     * @return array<int, Invoice>
     */
    public function createPeriodicBatch(
        Client $recipient,
        array $visitInvoiceIds,
        string $start,
        string $end,
        float|int $discountValue = 0,
        array $mission = [],
        ?string $periodType = null,
        string $groupBy = 'none'
    ): array {
        $allowed = match ($recipient->type) {
            'assureur' => ['none', 'company', 'beneficiary'],
            'entreprise' => ['none', 'beneficiary'],
            default => ['none'],
        };

        if (! in_array($groupBy, $allowed, true)) {
            throw new InvalidArgumentException("Ce regroupement n'est pas possible pour ce destinataire.");
        }

        $visitInvoiceIds = array_values(array_unique(array_map('intval', $visitInvoiceIds)));

        if (empty($visitInvoiceIds)) {
            throw new InvalidArgumentException('Aucune facture de visite sélectionnée.');
        }

        [$start, $end] = $this->normalizeDates($start, $end);

        return DB::transaction(function () use ($recipient, $visitInvoiceIds, $start, $end, $discountValue, $mission, $periodType, $groupBy) {
            $selected = $this->lockedVisitInvoices($recipient, $visitInvoiceIds, $start, $end);
            $eligibleCount = $this->eligibleVisitInvoices($recipient, $start, $end)->count();

            $groups = $selected->groupBy(fn (Invoice $invoice) => match ($groupBy) {
                'company' => (string) $invoice->client_id,
                'beneficiary' => VisitBeneficiary::of($invoice->visit, $invoice->client)->key,
                default => 'all',
            });

            // La pré-autorisation ne vaut que pour une seule facture.
            if ($groups->count() > 1) {
                $mission['preauthorization_code'] = null;
                $mission['preauthorization_total'] = null;
            }

            return $groups->map(function (Collection $group) use ($recipient, $start, $end, $discountValue, $mission, $periodType, $eligibleCount) {
                if ($recipient->type !== 'particulier' && $group->count() < $eligibleCount) {
                    $mission['selection_note'] = $this->selectionNote($recipient, $group);
                }

                return $this->createPeriodic($recipient, $group->pluck('id')->all(), $start, $end, $discountValue, $mission, $periodType);
            })->values()->all();
        });
    }

    /** Entreprises et assurés retenus, quand la facture ne reprend pas toutes les visites. */
    protected function selectionNote(Client $recipient, Collection $visitInvoices): string
    {
        $list = function (\Illuminate\Support\Collection $labels): string {
            $labels = $labels->unique()->sort()->values();
            $extra = $labels->count() - 5;

            return $labels->take(5)->implode(', ').($extra > 0 ? " et {$extra} autre(s)" : '');
        };

        $beneficiaries = $list($visitInvoices->toBase()->map(
            fn (Invoice $invoice) => VisitBeneficiary::of($invoice->visit, $invoice->client)->label
        ));

        if ($recipient->type !== 'assureur') {
            return " Employés retenus : {$beneficiaries}.";
        }

        $companies = $list($visitInvoices->toBase()->map(fn (Invoice $invoice) => $invoice->client?->name ?? 'Client'));

        return " Clients retenus : {$companies}. Assurés retenus : {$beneficiaries}.";
    }

    /**
     * Factures de visite choisies, verrouillées jusqu'à la fin de la transaction :
     * deux clics simultanés ne peuvent pas inclure deux fois les mêmes factures.
     *
     * @param  array<int, int>  $visitInvoiceIds
     */
    protected function lockedVisitInvoices(Client $recipient, array $visitInvoiceIds, string $start, string $end): Collection
    {
        $visitInvoices = $this->eligibleVisitInvoices($recipient, $start, $end)
            ->whereIn('invoices.id', $visitInvoiceIds)
            ->lockForUpdate()
            ->get();

        if ($visitInvoices->isEmpty()) {
            throw new InvalidArgumentException('Aucune facture de visite éligible pour la période donnée.');
        }

        if ($visitInvoices->count() !== count($visitInvoiceIds)) {
            throw new InvalidArgumentException('Certaines factures de visite sélectionnées ne sont plus éligibles (déjà incluses ou hors période).');
        }

        return $visitInvoices;
    }

    /**
     * Compatibilité avec l'assistant historique : accepte des identifiants de
     * visites et garantit qu'une facture de visite existe avant le regroupement.
     */
    public function create(Insurer $insurer, array $visitIds, ?string $month, float|int $discountValue, array $mission = []): Invoice
    {
        if (empty($visitIds)) {
            throw new InvalidArgumentException('Aucune prestation sélectionnée.');
        }

        [$start, $end] = $this->resolvePeriod($month);
        $discountValue = max(0, (float) $discountValue);
        $visitIds = array_values(array_unique(array_map('intval', $visitIds)));

        return DB::transaction(function () use ($insurer, $visitIds, $start, $end, $discountValue, $mission) {
            // Verrouille les prestations jusqu'à la fin de la transaction : deux clics
            // simultanés ne peuvent pas facturer deux fois les mêmes prestations.
            $visits = Visit::with(['client', 'agent', 'agents', 'insuranceContract', 'examLines.service', 'visitInvoice'])
                ->whereIn('id', $visitIds)
                ->whereHas('insuranceContract', fn ($q) => $q->where('insurer_id', $insurer->id))
                ->where('status', 'realisee')
                ->whereBetween('visit_date', [$start, $end])
                ->where(function (Builder $query) {
                    $query->whereHas('visitInvoice', fn (Builder $invoice) => $invoice->where('status', '!=', 'annulee')->notIncludedInActivePeriodic())
                        ->orWhere(function (Builder $legacy) {
                            $legacy->whereDoesntHave('visitInvoice')->whereDoesntHave('billingItems');
                        });
                })
                ->lockForUpdate()
                ->orderBy('visit_date')
                ->orderBy('id')
                ->get();

            if ($visits->isEmpty()) {
                throw new InvalidArgumentException('Aucune prestation éligible pour la période donnée.');
            }

            if ($visits->count() !== count($visitIds)) {
                $found = $visits->pluck('id')->all();
                $missing = array_values(array_diff($visitIds, $found));
                if ($missing) {
                    throw new InvalidArgumentException('Certaines prestations sélectionnées ne sont plus éligibles (déjà facturées ou hors période).');
                }
            }

            $visitInvoices = new Collection;
            foreach ($visits as $visit) {
                $visitInvoice = $visit->visitInvoice;
                if (! $visitInvoice) {
                    $visitInvoice = app(VisitInvoiceService::class)->createFromVisit($visit);
                    $visit->setRelation('visitInvoice', $visitInvoice);
                }
                $visitInvoice->setRelation('visit', $visit);
                $visitInvoice->loadMissing(['client', 'insuranceContract', 'insuranceContract.insurer']);
                $visitInvoices->push($visitInvoice);
            }

            return $this->buildPeriodicInvoice(
                $insurer,
                $visitInvoices,
                $start,
                $end,
                'month',
                $discountValue,
                $mission
            );
        });
    }

    /**
     * Factures de visite de la période pas encore reprises dans une facture
     * assureur / entreprise active, tous destinataires confondus.
     */
    protected function eligibleVisitInvoicesQuery(string $start, string $end): Builder
    {
        return Invoice::query()
            ->with(['client', 'visit.client', 'visit.agent', 'visit.agents', 'visit.examLines.service', 'insuranceContract.insurer'])
            ->where('status', '!=', 'annulee')
            ->where(function (Builder $query) {
                $query->where('document_type', 'visit')->orWhereNotNull('visit_id');
            })
            ->whereHas('visit', function (Builder $visit) use ($start, $end) {
                $visit->where('status', 'realisee')
                    ->whereBetween('visit_date', [$start, $end]);
            })
            ->notIncludedInActivePeriodic();
    }

    /**
     * Écran « À facturer » : par assureur et par entreprise non assurée, le
     * nombre de factures de visite à regrouper et le montant qui sera facturé
     * (mêmes règles que l'assistant : part assureur, ou net pour l'entreprise).
     *
     * @return array{insurers: \Illuminate\Support\Collection, companies: \Illuminate\Support\Collection}
     */
    public function pendingRecipients(string $start, string $end): array
    {
        $invoices = $this->eligibleVisitInvoicesQuery($start, $end)->get();

        $rows = [];

        foreach ($invoices as $invoice) {
            if ($invoice->insurance_contract_id && $invoice->insuranceContract?->insurer) {
                $recipient = $invoice->insuranceContract->insurer;
            } elseif ($invoice->client?->type === 'entreprise') {
                $recipient = $invoice->client;
            } else {
                continue; // Particulier non assuré : réglé au comptoir, pas de facture groupée.
            }

            $key = $recipient->id;
            $rows[$key] ??= [
                'recipient' => $recipient,
                'count' => 0,
                'invoice_ids' => [],
                'amount' => 0.0,
                'first_date' => null,
                'last_date' => null,
            ];
            $date = $invoice->visit?->visit_date?->toDateString() ?? $invoice->date->toDateString();
            $rows[$key]['count']++;
            $rows[$key]['invoice_ids'][] = $invoice->id;
            $rows[$key]['amount'] = round($rows[$key]['amount'] + $this->includedAmountFor($invoice, $recipient), 2);
            $rows[$key]['first_date'] = min($rows[$key]['first_date'] ?? $date, $date);
            $rows[$key]['last_date'] = max($rows[$key]['last_date'] ?? $date, $date);
        }

        $rows = collect($rows)->sortByDesc('amount')->values();

        return [
            'insurers' => $rows->filter(fn ($row) => $row['recipient']->type === 'assureur')->values(),
            'companies' => $rows->filter(fn ($row) => $row['recipient']->type !== 'assureur')->values(),
        ];
    }

    protected function eligibleVisitInvoices(Client $recipient, string $start, string $end): Builder
    {
        $query = $this->eligibleVisitInvoicesQuery($start, $end);

        if ($recipient->type === 'assureur') {
            $query->whereNotNull('insurance_contract_id')
                ->whereHas('insuranceContract', fn (Builder $contract) => $contract->where('insurer_id', $recipient->id));
        } else {
            $query->where('client_id', $recipient->id)
                ->whereNull('insurance_contract_id');
        }

        return $query->orderBy('date')->orderBy('id');
    }

    protected function includedAmountFor(Invoice $visitInvoice, Client $recipient): float
    {
        if ($recipient->type === 'assureur') {
            return round((float) $visitInvoice->insurance_covered, 2);
        }

        return round((float) ($visitInvoice->patient_amount ?: $visitInvoice->total), 2);
    }

    protected function buildPeriodicInvoice(
        Client $recipient,
        Collection $visitInvoices,
        string $start,
        string $end,
        ?string $periodType,
        float $discountValue,
        array $mission
    ): Invoice {
        $isInsurer = $recipient->type === 'assureur';

        $invoice = Invoice::create([
            'client_id' => $recipient->id,
            'created_by' => auth()->id() ?? User::first()?->id,
            'recipient_type' => in_array($recipient->type, ['assureur', 'entreprise'], true) ? 'business' : 'individual',
            'date' => $end,
            'due_date' => Carbon::parse($end)->addDays(30)->toDateString(),
            'status' => 'brouillon',
            'payment_status' => 'a_credit',
            'currency' => 'XAF',
            'is_statement' => true,
            'invoice_type' => 'standard',
            'document_type' => 'periodic',
            'statement_start_date' => $start,
            'statement_end_date' => $end,
            'period_type' => $periodType,
            'subject' => $mission['subject'] ?? null,
            'sample_nature' => $mission['sample_nature'] ?? null,
            'company_site' => $mission['company_site'] ?? null,
            'preauthorization_code' => $mission['preauthorization_code'] ?? null,
            'preauthorization_total' => $mission['preauthorization_total'] ?? null,
            'tax_rate' => 0,
            'discount_type' => $discountValue > 0 ? 'pourcentage' : 'aucun',
            'discount_value' => $discountValue,
            'notes' => sprintf(
                'Facture périodique — période du %s au %s. Remise négociée : %s.',
                Carbon::parse($start)->format('d/m/Y'),
                Carbon::parse($end)->format('d/m/Y'),
                $discountValue > 0 ? number_format($discountValue, 1).' %' : 'aucune'
            ).($mission['selection_note'] ?? ''),
        ]);

        foreach ($visitInvoices as $position => $visitInvoice) {
            $visit = $visitInvoice->visit;
            $included = $this->includedAmountFor($visitInvoice, $recipient);

            if ($isInsurer) {
                $coverageRate = (float) ($visitInvoice->insuranceContract?->coverage_rate ?? 0);
                $coverageDiscountRate = max(0.0, min(100.0, 100.0 - $coverageRate));
                $fullAmount = (float) ($visit?->total
                    ?? round((float) $visitInvoice->insurance_covered + (float) $visitInvoice->patient_amount, 2));
                if ($fullAmount <= 0) {
                    $fullAmount = $included;
                }
                // Facture périodique assureur : la remise de prise en charge est
                // la part patient (100 - couverture), le net est la part assureur.
                $coverageDiscount = round($fullAmount * ($coverageDiscountRate / 100), 2);
                $coverageDiscount = max(0, min($coverageDiscount, $fullAmount));
                $lineNet = round($fullAmount - $coverageDiscount, 2);
            } else {
                $coverageRate = null;
                $coverageDiscountRate = null;
                $fullAmount = $included;
                $coverageDiscount = 0.0;
                $lineNet = $included;
            }

            $item = $invoice->items()->create([
                'source_visit_id' => $visit?->id ?? $visitInvoice->visit_id,
                'service_id' => $visit?->examLines->first()?->service_id,
                'description' => $visit?->invoice_label ?? ('Facture de visite '.$visitInvoice->number),
                'type' => 'analyse',
                'item_type' => 'service',
                'quantity' => 1,
                'unit_price' => $fullAmount,
                'discount_type' => 'aucun',
                'discount_value' => 0,
                'company_name' => $visit?->company_name ?: $recipient->name,
                'assured_name' => $visit?->assured_name ?: ($visitInvoice->client?->name ?? $recipient->name),
                'coverage_rate' => $coverageRate,
                'coverage_discount_rate' => $coverageDiscountRate,
                'coverage_discount_amount' => $coverageDiscount,
                'insurance_part' => $lineNet,
            ]);

            $invoice->periodicItems()->create([
                'visit_invoice_id' => $visitInvoice->id,
                'included_amount' => (float) $item->net_amount,
                'position' => $position,
            ]);
        }

        $invoice->recalculate();

        return $invoice->refresh();
    }

    protected function normalizeDates(string $start, string $end): array
    {
        $startDate = Carbon::parse($start)->startOfDay();
        $endDate = Carbon::parse($end)->startOfDay();

        if ($startDate->gt($endDate)) {
            throw new InvalidArgumentException('La date de début doit précéder la date de fin.');
        }

        return [$startDate->toDateString(), $endDate->toDateString()];
    }

    protected function resolvePeriod(?string $month): array
    {
        if (! $month || ! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = now()->format('Y-m');
        }

        $start = Carbon::parse($month.'-01')->startOfMonth();

        return [
            $start->toDateString(),
            $start->copy()->endOfMonth()->toDateString(),
        ];
    }
}
