<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    use Auditable;

    protected $fillable = [
        'invoice_id',
        'source_visit_id',
        'service_id',
        'description',
        'type',
        'item_type',
        'quantity',
        'unit_price',
        'discount_type',
        'discount_value',
        'discount_amount',
        'net_amount',
        'classification_code',
        'company_name',
        'assured_name',
        'coverage_rate',
        'insurance_part',
        'coverage_discount_rate',
        'coverage_discount_amount',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'coverage_rate' => 'decimal:2',
            'insurance_part' => 'decimal:2',
            'coverage_discount_rate' => 'decimal:2',
            'coverage_discount_amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (InvoiceItem $item) {
            $lineTotal = (float) $item->quantity * (float) $item->unit_price;

            $discount = 0;
            if ($item->discount_type === 'pourcentage') {
                $discount = $lineTotal * ((float) $item->discount_value / 100);
            } elseif ($item->discount_type === 'montant') {
                $discount = (float) $item->discount_value;
            }

            $discount = max(0, min($discount, $lineTotal));
            $baseAfterCommercialDiscount = round($lineTotal - $discount, 2);

            // Remise de prise en charge : distincte de la remise commerciale.
            // - Facture de visite du client : taux = couverture (part assureur).
            // - Facture périodique de l'assureur : taux = 100 - couverture (part patient).
            if ($item->coverage_discount_rate !== null) {
                $coverageDiscount = $baseAfterCommercialDiscount * ((float) $item->coverage_discount_rate / 100);
            } else {
                $coverageDiscount = (float) $item->coverage_discount_amount;
            }

            $coverageDiscount = round(max(0, min($coverageDiscount, $baseAfterCommercialDiscount)), 2);

            $item->discount_amount = $discount;
            $item->coverage_discount_amount = $coverageDiscount;
            $item->net_amount = round($baseAfterCommercialDiscount - $coverageDiscount, 2);
        });
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function sourceVisit(): BelongsTo
    {
        return $this->belongsTo(Visit::class, 'source_visit_id');
    }

    public function getLineGrossAttribute(): float
    {
        return round((float) $this->quantity * (float) $this->unit_price, 2);
    }

    public function getTotalDiscountAttribute(): float
    {
        return round((float) $this->discount_amount + (float) $this->coverage_discount_amount, 2);
    }
}
