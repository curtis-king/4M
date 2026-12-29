<?php

namespace App\Support\Bulk\Actions\Invoices;

use App\Models\Invoice;
use App\Support\Bulk\BulkAction;
use App\Support\Bulk\BulkList;
use App\Support\Bulk\BulkResult;
use Illuminate\Database\Eloquent\Model;

class CancelInvoices extends BulkAction
{
    public function key(): string
    {
        return 'cancel';
    }

    public function label(): string
    {
        return 'Annuler';
    }

    public function permission(): string
    {
        return 'edit invoice';
    }

    public function tone(): string
    {
        return 'danger';
    }

    public function blocker(Model $model): ?string
    {
        /** @var Invoice $model */
        if ($model->status === 'annulee') {
            return 'déjà annulée';
        }

        return $model->statusTransitionBlocker('annulee');
    }

    public function apply(Model $model, array $options, BulkResult $result): void
    {
        $model->update(['status' => 'annulee']);
    }

    public function doneMessage(int $count, BulkList $list): string
    {
        return $count > 1 ? "{$count} factures annulées." : '1 facture annulée.';
    }
}
