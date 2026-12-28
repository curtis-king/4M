<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use Auditable;

    protected $fillable = [
        'invoice_id',
        'amount',
        'payment_date',
        'method',
        'reference',
        'payer',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Payment $payment) {
            $invoice = $payment->invoice;
            $totalPaid = (float) $invoice->payments()->sum('amount');
            $status = $totalPaid >= (float) $invoice->total ? 'payee' : 'partiel';
            $paymentStatus = $totalPaid >= (float) $invoice->total ? 'payee' : ($totalPaid > 0 ? 'acompte' : 'a_credit');
            $invoice->update(['paid_amount' => $totalPaid, 'status' => $status, 'payment_status' => $paymentStatus]);
        });

        static::deleted(function (Payment $payment) {
            $invoice = $payment->invoice;
            $totalPaid = (float) $invoice->payments()->sum('amount');
            $status = $totalPaid >= (float) $invoice->total && (float) $invoice->total > 0 ? 'payee' : ($totalPaid > 0 ? 'partiel' : 'envoyee');
            $paymentStatus = $totalPaid >= (float) $invoice->total && (float) $invoice->total > 0 ? 'payee' : ($totalPaid > 0 ? 'acompte' : 'a_credit');
            if ($invoice->status !== 'annulee') {
                $invoice->update(['paid_amount' => $totalPaid, 'status' => $status, 'payment_status' => $paymentStatus]);
            } else {
                $invoice->update(['paid_amount' => $totalPaid]);
            }
        });
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
