<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Services\InvoiceNumberGenerator;
use App\Support\InvoiceTemplate;
use App\Support\Ui;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    use Auditable;

    protected $fillable = [
        'client_id',
        'walk_in_name',
        'agent_id',
        'number',
        'voucher_number',
        'date',
        'due_date',
        'status',
        'payment_status',
        'insurance_contract_id',
        'pec_number',
        'recipient_type',
        'currency',
        'subtotal',
        'tax_rate',
        'tax_amount',
        'discount_type',
        'discount_value',
        'discount_amount',
        'total',
        'insurance_covered',
        'patient_amount',
        'paid_amount',
        'credited_amount',
        'notes',
        'created_by',
        'is_statement',
        'invoice_type',
        'document_type',
        'visit_id',
        'credited_invoice_id',
        'credit_reason',
        'credit_reason_detail',
        'credit_settlement',
        'period_type',
        'subject',
        'sample_nature',
        'company_site',
        'preauthorization_code',
        'preauthorization_total',
        'statement_start_date',
        'statement_end_date',
        'sfec_certified',
        'sfec_certification_number',
        'sfec_signature',
        'sfec_short_signature',
        'sfec_qr_code',
        'sfec_certification_date',
        'sfec_identifier',
        'print_template',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'due_date' => 'date',
            'subtotal' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'insurance_covered' => 'decimal:2',
            'patient_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'credited_amount' => 'decimal:2',
            'preauthorization_total' => 'decimal:2',
            'sfec_certified' => 'boolean',
            'sfec_certification_date' => 'datetime',
            'print_template' => 'array',
            'is_statement' => 'boolean',
            'statement_start_date' => 'date',
            'statement_end_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Invoice $invoice) {
            // Un avoir a sa propre série et ne consomme ni bon ni numéro de PEC.
            if ($invoice->isCreditNote()) {
                if (empty($invoice->number)) {
                    $invoice->number = app(InvoiceNumberGenerator::class)
                        ->nextCreditNote((int) ($invoice->date?->year ?? date('Y')));
                }

                return;
            }

            if (empty($invoice->number)) {
                $year = (int) ($invoice->date?->year ?? date('Y'));
                $invoice->number = app(InvoiceNumberGenerator::class)->next($year);
            }

            if (empty($invoice->voucher_number)) {
                $year = $invoice->date?->year ?? date('Y');
                $last = static::where('voucher_number', 'like', "BON-{$year}-%")
                    ->orderByDesc('voucher_number')
                    ->first();

                if ($last) {
                    $seq = (int) substr($last->voucher_number, -6) + 1;
                } else {
                    $seq = 1;
                }

                $invoice->voucher_number = sprintf('BON-%s-%06d', $year, $seq);
            }

            if (empty($invoice->pec_number) && $invoice->insurance_contract_id) {
                $year = $invoice->date?->year ?? date('Y');
                $last = static::where('pec_number', 'like', "PEC-{$year}-%")
                    ->orderByDesc('pec_number')
                    ->first();

                if ($last) {
                    $seq = (int) substr($last->pec_number, -6) + 1;
                } else {
                    $seq = 1;
                }

                $invoice->pec_number = sprintf('PEC-%s-%06d', $year, $seq);
            }

            if (empty($invoice->created_by)) {
                $invoice->created_by = auth()->id();
            }
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class, 'visit_id');
    }

    public function periodicItems(): HasMany
    {
        return $this->hasMany(InvoicePeriodItem::class, 'periodic_invoice_id')
            ->orderBy('position')
            ->orderBy('id');
    }

    public function periodicInclusion(): HasOne
    {
        return $this->hasOne(InvoicePeriodItem::class, 'visit_invoice_id')
            ->whereHas('periodicInvoice', fn (Builder $query) => $query->where('status', '!=', 'annulee'));
    }

    public function includedVisitInvoices(): BelongsToMany
    {
        return $this->belongsToMany(
            Invoice::class,
            'invoice_period_items',
            'periodic_invoice_id',
            'visit_invoice_id'
        )->withPivot(['included_amount', 'position'])
            ->withTimestamps()
            ->orderBy('invoice_period_items.position')
            ->orderBy('invoice_period_items.id');
    }

    public function relatedPeriodicInvoices(): BelongsToMany
    {
        return $this->belongsToMany(
            Invoice::class,
            'invoice_period_items',
            'visit_invoice_id',
            'periodic_invoice_id'
        )->withPivot(['included_amount', 'position'])
            ->withTimestamps();
    }

    /**
     * Factures assureur / entreprise (nouveau circuit et anciens relevés).
     */
    public function scopePeriodic(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('document_type', 'periodic')->orWhere('is_statement', true))
            ->where(fn (Builder $q) => $q->whereNull('document_type')->orWhere('document_type', '!=', 'credit_note'));
    }

    /**
     * Factures émises, échues et pas entièrement réglées.
     */
    /** Factures de vente : tout sauf les avoirs. */
    public function scopeSales(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('document_type')->orWhere('document_type', '!=', 'credit_note'));
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->sales()->whereIn('status', ['envoyee', 'partiel'])
            ->whereNotNull('due_date')
            ->where('due_date', '<', now()->toDateString())
            ->whereRaw('COALESCE(paid_amount, 0) < total - COALESCE(credited_amount, 0) - 0.01');
    }

    /**
     * Documents qui comptent dans le chiffre d'affaires et les soldes
     * (doc/avoirs.md, § 6) : factures non annulées, factures annulées par un
     * avoir (la vente a bien eu lieu, l'avoir la contre-passe) et avoirs
     * certifiés. Un avoir en brouillon ne compte pas.
     */
    public function scopeCountsInRevenue(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where(function (Builder $sale) {
                $sale->where(fn (Builder $t) => $t->whereNull('document_type')->orWhere('document_type', '!=', 'credit_note'))
                    ->where(fn (Builder $t) => $t->where('status', '!=', 'annulee')->orWhere('credited_amount', '>', 0));
            })->orWhere(function (Builder $note) {
                $note->where('document_type', 'credit_note')->where('sfec_certified', true);
            });
        });
    }

    /** Montant signé pour les sommes : un avoir vient en négatif. */
    public const SIGNED_TOTAL_SQL = "CASE WHEN document_type = 'credit_note' THEN -total ELSE total END";

    /** Chiffre d'affaires net des avoirs d'une requête de factures. */
    public static function netRevenue(Builder $query): float
    {
        return round((float) $query->countsInRevenue()->sum(\Illuminate\Support\Facades\DB::raw(self::SIGNED_TOTAL_SQL)), 2);
    }

    /** Montant signé de ce document (négatif pour un avoir). */
    public function getSignedTotalAttribute(): float
    {
        return $this->isCreditNote() ? -(float) $this->total : (float) $this->total;
    }

    public function scopeNotIncludedInActivePeriodic(Builder $query): Builder
    {
        return $query->whereDoesntHave('periodicInclusion');
    }

    /** Motifs d'avoir (doc/avoirs.md, Q5), imprimés sur l'avoir. */
    public const CREDIT_REASONS = [
        'erreur_prix' => 'Erreur de prix',
        'examen_non_realise' => 'Examen non réalisé',
        'mauvais_destinataire' => 'Mauvais destinataire',
        'doublon' => 'Facture en double',
        'autre' => 'Autre',
    ];

    public function isCreditNote(): bool
    {
        return $this->document_type === 'credit_note';
    }

    /** Facture d'origine d'un avoir. */
    public function creditedInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'credited_invoice_id');
    }

    /** Avoir émis sur cette facture (un seul : règle SFEC). */
    public function creditNote(): HasOne
    {
        return $this->hasOne(Invoice::class, 'credited_invoice_id');
    }

    public function getCreditReasonLabelAttribute(): string
    {
        return self::CREDIT_REASONS[$this->credit_reason] ?? '';
    }

    /** Raison pour laquelle aucun avoir ne peut être créé sur cette facture, ou null. */
    public function creditNoteBlocker(): ?string
    {
        if ($this->isCreditNote()) {
            return 'un avoir ne peut pas faire l\'objet d\'un avoir';
        }

        if (! $this->sfec_certified) {
            return 'seules les factures certifiées SFEC font l\'objet d\'un avoir ; une facture non certifiée se modifie ou s\'annule';
        }

        $existing = $this->relationLoaded('creditNote') ? $this->creditNote : $this->creditNote()->first();
        if ($existing) {
            return 'un avoir existe déjà ('.$existing->number.') : SFEC n\'accepte qu\'un avoir par facture';
        }

        return null;
    }

    public function isVisitInvoice(): bool
    {
        return $this->document_type === 'visit' || $this->visit_id !== null;
    }

    public function isPeriodic(): bool
    {
        if ($this->isCreditNote()) {
            return false;
        }

        return $this->document_type === 'periodic' || (bool) $this->is_statement;
    }

    public function isIncludedInActivePeriodic(): bool
    {
        if (! $this->isVisitInvoice()) {
            return false;
        }

        return $this->periodicInclusion()->exists();
    }

    /** Transitions de statut autorisées (fiche facture et actions groupées). */
    public const STATUS_TRANSITIONS = [
        'brouillon' => ['brouillon', 'envoyee', 'annulee'],
        'envoyee' => ['brouillon', 'envoyee', 'payee', 'partiel', 'annulee'],
        'partiel' => ['envoyee', 'partiel', 'payee', 'annulee'],
        'payee' => ['payee', 'annulee'],
        'annulee' => ['annulee', 'brouillon'],
    ];

    /** Raison pour laquelle la facture ne peut pas être supprimée, ou null. */
    public function deletionBlocker(): ?string
    {
        if ($this->sfec_certified) {
            return 'certifiée SFEC, elle ne peut pas être supprimée';
        }

        if (! in_array($this->status, ['brouillon', 'annulee'], true)) {
            return 'seules les factures en brouillon ou annulées peuvent être supprimées';
        }

        if ($this->isIncludedInActivePeriodic()) {
            return 'incluse dans une facture périodique active : annulez d\'abord la facture périodique';
        }

        return null;
    }

    /** Raison pour laquelle le statut ne peut pas passer à $to, ou null. */
    public function statusTransitionBlocker(string $to): ?string
    {
        if ($this->sfec_certified && $to !== $this->status) {
            return 'certifiée SFEC, son statut ne peut plus changer';
        }

        if (! in_array($to, self::STATUS_TRANSITIONS[$this->status] ?? [], true)) {
            return 'passage de « '.Ui::label($this->status).' » à « '.Ui::label($to).' » non autorisé';
        }

        // Une facture périodique annulée a libéré ses visites : la rétablir
        // après leur refacturation les compterait deux fois.
        if ($this->status === 'annulee' && $to !== 'annulee'
            && $this->includedVisitInvoices()->whereHas('periodicInclusion')->exists()) {
            return 'certaines de ses visites ont été reprises dans une autre facture périodique';
        }

        return null;
    }

    /** Raison pour laquelle la facture ne peut pas être certifiée SFEC, ou null. */
    public function certificationBlocker(): ?string
    {
        if ($this->sfec_certified) {
            return 'déjà certifiée SFEC';
        }

        // Un avoir se certifie directement depuis son brouillon (doc/avoirs.md).
        if ($this->isCreditNote()) {
            return null;
        }

        if ($this->status === 'brouillon') {
            return 'en brouillon : envoyez-la avant de la certifier';
        }

        return null;
    }

    public function getDocumentTypeLabelAttribute(): string
    {
        if ($this->isPeriodic()) {
            return 'Facture périodique';
        }

        if ($this->isVisitInvoice()) {
            return 'Facture de visite';
        }

        if ($this->is_controle_alimentaire) {
            return 'Facture contrôle alimentaire';
        }

        return 'Facture';
    }

    /**
     * Enregistre sur la facture les données renvoyées par la certification SFEC.
     * Commun à la fiche facture et à la facture assureur générée depuis les
     * prestations de services.
     */
    public function storeSfecCertification(array $data): void
    {
        $qrCode = $data['qr_code'] ?? null;
        if ($qrCode && str_starts_with($qrCode, 'data:')) {
            $qrCode = substr($qrCode, strpos($qrCode, ',') + 1);
        }

        \Illuminate\Support\Facades\DB::transaction(fn () => $this->persistSfecCertification($data, $qrCode));
    }

    protected function persistSfecCertification(array $data, ?string $qrCode): void
    {
        $this->update([
            'sfec_certified' => true,
            'sfec_certification_number' => $data['certification_number'] ?? null,
            'sfec_certification_date' => $data['certification_date'] ?? now(),
            'sfec_signature' => $data['signature'] ?? null,
            'sfec_short_signature' => $data['short_signature'] ?? null,
            'sfec_qr_code' => $qrCode,
            'sfec_identifier' => $data['identifier'] ?? null,
            // Une réimpression doit rester identique au document remis.
            'print_template' => InvoiceTemplate::for(InvoiceTemplate::typeFor($this))->snapshot(),
        ]);

        if ($this->isCreditNote()) {
            $this->applyCertifiedCreditNote();
        }
    }

    /**
     * Effets d'un avoir certifié sur sa facture d'origine (doc/avoirs.md, § 4) :
     * le reste à payer diminue du montant de l'avoir ; un avoir total annule
     * la facture (« Annulée par avoir »), qui reste certifiée et réimprimable.
     */
    protected function applyCertifiedCreditNote(): void
    {
        if ($this->status === 'brouillon') {
            $this->update(['status' => 'envoyee']);
        }

        $origin = $this->creditedInvoice()->first();

        if (! $origin) {
            return;
        }

        $changes = ['credited_amount' => round((float) $this->total, 2)];

        if ($this->isFullCreditOf($origin)) {
            $changes['status'] = 'annulee';
        }

        $origin->update($changes);

        \App\Support\Audit::log('action', $origin, $changes, 'Avoir '.$this->number.' certifié SFEC');
    }

    /** L'avoir reprend-il toute la facture d'origine ? */
    public function isFullCreditOf(self $origin): bool
    {
        return (float) $this->total >= (float) $origin->total - 0.01;
    }

    /** Avoir certifié de cette facture, ou null. */
    public function certifiedCreditNote(): ?self
    {
        $note = $this->relationLoaded('creditNote') ? $this->creditNote : $this->creditNote()->first();

        return $note?->sfec_certified ? $note : null;
    }

    /** Trop-perçu remboursable après un avoir certifié (0 s'il n'y en a pas). */
    public function refundableAmount(): float
    {
        return round(max(0, (float) $this->paid_amount - ((float) $this->total - (float) $this->credited_amount)), 2);
    }

    public function isCancelledByCreditNote(): bool
    {
        return $this->status === 'annulee' && $this->certifiedCreditNote() !== null;
    }

    /**
     * Raison pour laquelle cette facture ne peut pas être certifiée SFEC,
     * ou null si la certification est autorisée.
     */
    public function sfecCertificationBlockReason(): ?string
    {
        if ($this->isCreditNote()) {
            $origin = $this->relationLoaded('creditedInvoice') ? $this->creditedInvoice : $this->creditedInvoice()->first();

            if (! $origin?->sfec_certified || ! $origin->sfec_certification_number) {
                return 'La facture d\'origine de cet avoir n\'est pas certifiée SFEC.';
            }

            if ((float) $this->total <= 0) {
                return 'Un avoir à zéro ne peut pas être certifié.';
            }

            return null;
        }

        if ($this->isVisitInvoice()) {
            $visit = $this->relationLoaded('visit')
                ? $this->visit
                : $this->visit()->with('client')->first();

            if ($visit?->insurance_contract_id) {
                // La facture de visite assurée est le ticket du client : sa remise
                // de prise en charge porte la part assureur et son net la part
                // patient. La facture périodique porte la part assureur.
                if (! $this->usesLineCoverageDiscount()) {
                    return 'Cette facture de visite assurée a été générée avant la remise de prise en charge : régénérez-la avant de la certifier.';
                }

                return null;
            }

            if ($visit?->client?->type === 'entreprise') {
                return 'Cette facture de visite concerne un client rattaché à une entreprise : la certification SFEC se fait uniquement sur la facture périodique.';
            }

            return null;
        }

        if ($this->isPeriodic()) {
            $client = $this->relationLoaded('client') ? $this->client : $this->client()->first();

            if ($client?->type === 'particulier') {
                return 'Les factures de visite des particuliers non assurés sont certifiées directement ; la facture périodique ne doit pas être certifiée.';
            }
        }

        return null;
    }

    public function usesLineCoverageDiscount(): bool
    {
        if ($this->relationLoaded('items')) {
            return (float) $this->items->sum('coverage_discount_amount') > 0;
        }

        return $this->items()->where('coverage_discount_amount', '>', 0)->exists();
    }

    public function getRecipientNameAttribute(): string
    {
        return $this->client->name ?? $this->walk_in_name ?? 'Client de passage';
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function insuranceContract(): BelongsTo
    {
        return $this->belongsTo(InsuranceContract::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recalculate(): void
    {
        if ($this->is_statement || $this->document_type === 'periodic') {
            $this->recalculateStatement();

            return;
        }

        $items = $this->items()->get();
        $coverageTotal = round((float) $items->sum('coverage_discount_amount'), 2);
        $hasLineCoverage = $coverageTotal > 0
            || $items->contains(fn ($item) => $item->coverage_discount_rate !== null && (float) $item->coverage_discount_rate > 0);

        if ($hasLineCoverage) {
            // Facture de visite / ticket client : la remise de prise en charge est
            // déjà portée par chaque ligne (net_amount = net après remise).
            $subtotal = round((float) $items->sum(
                fn ($item) => (float) $item->net_amount + (float) $item->coverage_discount_amount
            ), 2);

            $discountAmount = 0;
            if ($this->discount_type === 'pourcentage') {
                $discountAmount = $subtotal * ((float) $this->discount_value / 100);
            } elseif ($this->discount_type === 'montant') {
                $discountAmount = (float) $this->discount_value;
            }

            $discountAmount = round(max(0, min($discountAmount, $subtotal)), 2);
            $afterDiscounts = max(0, round($subtotal - $discountAmount - $coverageTotal, 2));
            $taxAmount = round($afterDiscounts * ((float) $this->tax_rate / 100), 2);
            $total = round($afterDiscounts + $taxAmount, 2);

            $this->update([
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'tax_amount' => $taxAmount,
                'total' => $total,
                'insurance_covered' => $coverageTotal,
                'patient_amount' => $total,
            ]);

            return;
        }

        // Facture manuelle / historique : ventilation assurance au niveau facture.
        $subtotal = round((float) $items->sum('net_amount'), 2);

        $discountAmount = 0;
        if ($this->discount_type === 'pourcentage') {
            $discountAmount = $subtotal * ((float) $this->discount_value / 100);
        } elseif ($this->discount_type === 'montant') {
            $discountAmount = (float) $this->discount_value;
        }

        $discountAmount = max(0, min($discountAmount, $subtotal));
        $afterDiscount = $subtotal - $discountAmount;
        $taxAmount = $afterDiscount * ((float) $this->tax_rate / 100);
        $total = $afterDiscount + $taxAmount;

        $insuranceCovered = 0;
        $patientAmount = $total;

        if ($this->insurance_contract_id && $this->insuranceContract) {
            $insuranceCovered = $total * ((float) $this->insuranceContract->coverage_rate / 100);
            $patientAmount = $total - $insuranceCovered;
        }

        $this->update([
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'tax_amount' => $taxAmount,
            'total' => $total,
            'insurance_covered' => $insuranceCovered,
            'patient_amount' => $patientAmount,
        ]);
    }

    protected function recalculateStatement(): void
    {
        $items = $this->items()->get();

        if ($items->isNotEmpty()) {
            $subtotal = round((float) $items->sum(
                fn ($item) => (float) $item->quantity * (float) $item->unit_price
            ), 2);
            $base = round((float) $items->sum(
                fn ($item) => (float) $item->insurance_part > 0
                    ? (float) $item->insurance_part
                    : (float) $item->net_amount
            ), 2);
        } else {
            $inclusions = $this->document_type === 'periodic'
                ? $this->periodicItems()->with('visitInvoice')->get()
                : collect();

            $subtotal = round((float) $inclusions->sum(
                fn ($inclusion) => (float) ($inclusion->visitInvoice?->subtotal ?? $inclusion->included_amount)
            ), 2);
            $base = round((float) $inclusions->sum(
                fn ($inclusion) => (float) $inclusion->included_amount
            ), 2);
        }

        $discountAmount = 0;
        if ($this->discount_type === 'pourcentage') {
            $discountAmount = $base * ((float) $this->discount_value / 100);
        } elseif ($this->discount_type === 'montant') {
            $discountAmount = min((float) $this->discount_value, $base);
        }

        $discountAmount = round(max(0, $discountAmount), 2);
        $total = max(0, round($base - $discountAmount, 2));

        $this->update([
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'total' => $total,
            'insurance_covered' => $base,
            'patient_amount' => 0,
        ]);
    }

    /**
     * Recalcule le montant réglé et les statuts depuis les paiements (règle
     * unique : encaissement, suppression, remboursement d'avoir). Le dû tient
     * compte de l'avoir certifié ; une facture annulée garde son statut.
     */
    public function syncPaidAmount(): void
    {
        $paid = round((float) $this->payments()->sum('amount'), 2);
        $due = (float) $this->total - (float) $this->credited_amount;
        $changes = ['paid_amount' => $paid];

        if ($this->status !== 'annulee') {
            if ($due > 0 && $paid >= $due - 0.01) {
                $changes += ['status' => 'payee', 'payment_status' => 'payee'];
            } elseif ($paid > 0) {
                $changes += ['status' => 'partiel', 'payment_status' => 'acompte'];
            } else {
                $changes['payment_status'] = 'a_credit';
                if (in_array($this->status, ['payee', 'partiel'], true)) {
                    $changes['status'] = 'envoyee';
                }
            }
        }

        $this->forceFill($changes)->save();
    }

    /** Reste à payer : total, moins l'avoir certifié éventuel, moins les règlements. */
    public function getAmountDueAttribute(): float
    {
        if ($this->isCreditNote()) {
            return 0.0;
        }

        return (float) $this->total - (float) $this->credited_amount - (float) $this->paid_amount;
    }

    public function getInsurancePaidAttribute(): float
    {
        return (float) $this->payments->where('payer', 'assurance')->sum('amount');
    }

    public function getInsuranceRemainingAttribute(): float
    {
        $credited = (float) ($this->creditedAmountIsZero() ? 0 : $this->certifiedCreditNote()?->insurance_covered);

        return max(0, (float) $this->insurance_covered - $credited - $this->insurancePaid);
    }

    public function getPatientPaidAttribute(): float
    {
        return (float) $this->payments->where('payer', 'patient')->sum('amount');
    }

    public function getPatientRemainingAttribute(): float
    {
        $credited = (float) ($this->creditedAmountIsZero() ? 0 : $this->certifiedCreditNote()?->patient_amount);

        return max(0, (float) $this->patient_amount - $credited - $this->patientPaid);
    }

    /** Évite de charger l'avoir quand aucune somme n'a été créditée. */
    protected function creditedAmountIsZero(): bool
    {
        return (float) $this->credited_amount <= 0;
    }

    public function isFullyPaid(): bool
    {
        return (float) $this->paid_amount >= (float) $this->total - (float) $this->credited_amount - 0.01;
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->invoice_type === 'controle_alimentaire'
            ? 'Contrôle Alimentaire'
            : 'Facture ordinaire';
    }

    public function getIsControleAlimentaireAttribute(): bool
    {
        return $this->invoice_type === 'controle_alimentaire';
    }

    public function getStatusBadgeAttribute(): string
    {
        return match ($this->status) {
            'brouillon' => 'bg-gray-100 text-gray-800',
            'envoyee' => 'bg-blue-100 text-blue-800',
            'payee' => 'bg-green-100 text-green-800',
            'partiel' => 'bg-yellow-100 text-yellow-800',
            'annulee' => 'bg-red-100 text-red-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    /**
     * Statut de paiement sélectionné manuellement.
     * Valeurs : a_credit, acompte, payee.
     */
    public function getPaymentStatusAttribute(): string
    {
        $stored = $this->attributes['payment_status'] ?? null;

        // Facture annulée par un avoir certifié : plus rien à encaisser.
        if ($this->status === 'annulee' && (float) $this->credited_amount > 0) {
            return 'annulee';
        }

        if (in_array($stored, ['a_credit', 'acompte', 'payee'], true)) {
            return $stored;
        }

        if ($stored === 'paye' || ($this->amountDue <= 0.01 && (float) $this->total > 0)) {
            return 'payee';
        }

        if ($stored === 'partiel' || (float) $this->paid_amount > 0) {
            return 'acompte';
        }

        return 'a_credit';
    }

    public function getPaymentStatusLabelAttribute(): string
    {
        return match ($this->payment_status) {
            'payee', 'paye' => 'Payée',
            'acompte', 'partiel' => 'Acompte',
            'a_credit', 'impaye' => 'À crédit',
            'annulee' => 'Annulée',
            default => 'À crédit',
        };
    }

    public function getPaymentStatusBadgeAttribute(): string
    {
        return match ($this->payment_status) {
            'payee', 'paye' => 'bg-green-100 text-green-800',
            'acompte', 'partiel' => 'bg-amber-100 text-amber-800',
            'a_credit', 'impaye' => 'bg-red-100 text-red-800',
            'annulee' => 'bg-gray-100 text-gray-600',
            default => 'bg-gray-100 text-gray-800',
        };
    }
}
