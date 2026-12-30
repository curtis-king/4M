<?php

namespace App\Support\Bulk\Actions\Invoices;

use App\Models\Invoice;
use App\Support\Bulk\BulkAction;
use App\Support\Bulk\BulkList;
use App\Support\Bulk\BulkResult;
use Illuminate\Database\Eloquent\Model;

class DeleteInvoices extends BulkAction
{
    public function key(): string
    {
        return 'delete';
    }

    public function label(): string
    {
        return 'Supprimer';
    }

    public function permission(): string
    {
        return 'delete invoice';
    }

    public function tone(): string
    {
        return 'danger';
    }

    public function blocker(Model $model): ?string
    {
        /** @var Invoice $model */
        return $model->deletionBlocker();
    }

    public function apply(Model $model, array $options, BulkResult $result): void
    {
        $model->delete();
    }

    public function doneMessage(int $count, BulkList $list): string
    {
        return $count > 1 ? "{$count} factures supprimées." : '1 facture supprimée.';
    }
}
