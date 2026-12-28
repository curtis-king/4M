<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoicePeriodItem extends Model
{
    use Auditable;

    protected $fillable = [
        'periodic_invoice_id',
        'visit_invoice_id',
        'included_amount',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'included_amount' => 'decimal:2',
            'position' => 'integer',
        ];
    }

    public function periodicInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'periodic_invoice_id');
    }

    public function visitInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'visit_invoice_id');
    }
}
