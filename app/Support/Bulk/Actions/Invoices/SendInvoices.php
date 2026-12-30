<?php

namespace App\Support\Bulk\Actions\Invoices;

use App\Models\Invoice;
use App\Support\Bulk\BulkAction;
use App\Support\Bulk\BulkList;
use App\Support\Bulk\BulkResult;
use App\Support\Ui;
use Illuminate\Database\Eloquent\Model;

/** Brouillon → Envoyée, comme « Marquer comme envoyée » sur la fiche. */
class SendInvoices extends BulkAction
{
    public function key(): string
    {
        return 'send';
    }

    public function label(): string
    {
        return 'Marquer envoyée';
    }

    public function permission(): string
    {
        return 'edit invoice';
    }

    public function tone(): string
    {
        return 'primary';
    }

    public function blocker(Model $model): ?string
    {
        /** @var Invoice $model */
        if ($model->status !== 'brouillon') {
            return 'statut « '.Ui::label($model->status).' », seul un brouillon peut être envoyé';
        }

        return $model->statusTransitionBlocker('envoyee');
    }

    public function apply(Model $model, array $options, BulkResult $result): void
    {
        $model->update(['status' => 'envoyee']);
    }

    public function confirmLabel(int $count, BulkList $list): string
    {
        return 'Marquer '.$count.' '.$list->noun($count).' comme envoyée'.($count > 1 ? 's' : '');
    }

    public function doneMessage(int $count, BulkList $list): string
    {
        return $count > 1 ? "{$count} factures marquées envoyées." : '1 facture marquée envoyée.';
    }
}
