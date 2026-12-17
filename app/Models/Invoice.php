<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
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
        'notes',
        'created_by',
        'is_statement',
        'invoice_type',
        'document_type',
        'visit_id',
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
            'preauthorization_total' => 'decimal:2',
            'sfec_certified' => 'boolean',
            'sfec_certification_date' => 'datetime',
            'is_statement' => 'boolean',
            'statement_start_date' => 'date',
            'statement_end_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Invoice $invoice) {
            if (empty($invoice->number)) {
                $year = $invoice->date?->year ?? date('Y');
                // Format historique : F-4M-YYYY-NNNNNN (6 chiffres). Le LIKE à 6
                // underscores ignore les anciens numéros mensuels F-4M-YYYY-MM-NNNNNN.
                $last = static::where('number', 'like', "F-4M-{$year}-______")
                    ->orderByDesc('number')
                    ->first();

                if ($last) {
                    $seq = (int) substr($last->number, -6) + 1;
                } else {
                    $seq = 1;
                }

                $invoice->number = sprintf('F-4M-%s-%06d', $year, $seq);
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

    public function scopeNotIncludedInActivePeriodic(Builder $query): Builder
    {
        return $query->whereDoesntHave('periodicInclusion');
    }

    public function isVisitInvoice(): bool
    {
        return $this->document_type === 'visit' || $this->visit_id !== null;
    }

    public function isPeriodic(): bool
    {
        return $this->document_type === 'periodic' || (bool) $this->is_statement;
    }

    public function isIncludedInActivePeriodic(): bool
    {
        if (! $this->isVisitInvoice()) {
            return false;
        }

        return $this->periodicInclusion()->exists();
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
     * Raison pour laquelle cette facture ne peut pas être certifiée SFEC,
     * ou null si la certification est autorisée.
     */
    public function sfecCertificationBlockReason(): ?string
    {
        if ($this->isVisitInvoice()) {
            $visit = $this->relationLoaded('visit')
                ? $this->visit
                : $this->visit()->with('client')->first();

            if ($visit?->insurance_contract_id) {
                return "Cette facture de visite est rattachée à un contrat d'assurance : la certification SFEC se fait uniquement sur la facture périodique.";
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
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function recalculate(): void
    {
        if ($this->is_statement || $this->document_type === 'periodic') {
            $this->recalculateStatement();

            return;
        }

        $subtotal = $this->items->sum('net_amount');

        $discountAmount = 0;
        if ($this->discount_type === 'pourcentage') {
            $discountAmount = $subtotal * ($this->discount_value / 100);
        } elseif ($this->discount_type === 'montant') {
            $discountAmount = $this->discount_value;
        }

        $discountAmount = max(0, min($discountAmount, $subtotal));
        $afterDiscount = $subtotal - $discountAmount;
        $taxAmount = $afterDiscount * ($this->tax_rate / 100);
        $total = $afterDiscount + $taxAmount;

        $insuranceCovered = 0;
        $patientAmount = $total;

        if ($this->insurance_contract_id && $this->insuranceContract) {
            $insuranceCovered = $total * ($this->insuranceContract->coverage_rate / 100);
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
        $inclusions = $this->document_type === 'periodic'
            ? $this->periodicItems()->with('visitInvoice')->get()
            : collect();

        if ($inclusions->isNotEmpty()) {
            $fullAmount = round($inclusions->sum(
                fn ($inclusion) => (float) ($inclusion->visitInvoice?->total ?? $inclusion->included_amount)
            ), 2);
            $base = round($inclusions->sum(fn ($inclusion) => (float) $inclusion->included_amount), 2);
        } else {
            $fullAmount = round($this->items->sum('net_amount'), 2);
            $base = round($this->items->sum('insurance_part'), 2);
        }

        $discountAmount = 0;
        if ($this->discount_type === 'pourcentage') {
            $discountAmount = $base * ($this->discount_value / 100);
        } elseif ($this->discount_type === 'montant') {
            $discountAmount = min($this->discount_value, $base);
        }

        $total = max(0, round($base - $discountAmount, 2));

        $this->update([
            'subtotal' => $fullAmount,
            'discount_amount' => round($discountAmount, 2),
            'tax_rate' => 0,
            'tax_amount' => 0,
            'total' => $total,
            'insurance_covered' => $base,
            'patient_amount' => 0,
        ]);
    }

    public function getAmountDueAttribute(): float
    {
        return (float) $this->total - (float) $this->paid_amount;
    }

    public function getInsurancePaidAttribute(): float
    {
        return (float) $this->payments->where('payer', 'assurance')->sum('amount');
    }

    public function getInsuranceRemainingAttribute(): float
    {
        return max(0, (float) $this->insurance_covered - $this->insurancePaid);
    }

    public function getPatientPaidAttribute(): float
    {
        return (float) $this->payments->where('payer', 'patient')->sum('amount');
    }

    public function getPatientRemainingAttribute(): float
    {
        return max(0, (float) $this->patient_amount - $this->patientPaid);
    }

    public function isFullyPaid(): bool
    {
        return $this->paid_amount >= $this->total;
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
            'a_credit', 'impaye' => 'A crédit',
            'annulee' => 'Annulée',
            default => 'A crédit',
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
