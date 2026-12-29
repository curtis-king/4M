<?php

namespace App\Support\Bulk\Actions\Visits;

use App\Models\Visit;
use App\Services\VisitInvoiceService;
use App\Support\Bulk\BulkAction;
use App\Support\Bulk\BulkList;
use App\Support\Bulk\BulkResult;
use App\Support\Ui;
use Illuminate\Database\Eloquent\Model;

/**
 * Une facture patient par visite, via le même service que le bouton
 * « Facturer » d'une ligne (aucun calcul spécifique ici).
 */
class InvoiceVisits extends BulkAction
{
    public function key(): string
    {
        return 'invoice';
    }

    public function label(): string
    {
        return 'Facturer';
    }

    public function permission(): string
    {
        return 'create invoice';
    }

    public function tone(): string
    {
        return 'primary';
    }

    public function options(): array
    {
        return [
            ['name' => 'emit', 'label' => 'Émettre directement les factures (statut « Envoyée »)', 'default' => true],
        ];
    }

    public function with(): array
    {
        return ['examLines'];
    }

    public function blocker(Model $model): ?string
    {
        /** @var Visit $model */
        if ($model->status !== 'realisee') {
            return 'visite '.mb_strtolower(Ui::label($model->status)).', pas réalisée';
        }

        if ($model->isBilled()) {
            return 'déjà facturée';
        }

        if ($model->examLines->isEmpty()) {
            return 'aucun examen';
        }

        return null;
    }

    public function apply(Model $model, array $options, BulkResult $result): void
    {
        /** @var Visit $model */
        $invoice = app(VisitInvoiceService::class)->createFromVisit($model);

        if (! empty($options['emit'])) {
            $invoice->update(['status' => 'envoyee']);
        }

        $result->created[] = $invoice->id;
    }

    public function doneMessage(int $count, BulkList $list): string
    {
        return $count > 1
            ? "{$count} visites facturées ({$count} factures patient créées)."
            : '1 visite facturée (1 facture patient créée).';
    }

    public function confirmLabel(int $count, BulkList $list): string
    {
        return 'Facturer '.$count.' '.$list->noun($count);
    }
}
