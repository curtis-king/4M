<?php

namespace App\Support\Bulk\Actions\Visits;

use App\Models\Visit;
use App\Support\Bulk\BulkAction;
use App\Support\Bulk\BulkList;
use App\Support\Bulk\BulkResult;
use Illuminate\Database\Eloquent\Model;

/** Même règle que VisitController::destroy : une visite facturée est conservée. */
class DeleteVisits extends BulkAction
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
        return 'delete visit';
    }

    public function tone(): string
    {
        return 'danger';
    }

    public function blocker(Model $model): ?string
    {
        /** @var Visit $model */
        return $model->isBilled() ? 'déjà facturée' : null;
    }

    public function apply(Model $model, array $options, BulkResult $result): void
    {
        $model->delete();
    }

    public function doneMessage(int $count, BulkList $list): string
    {
        return $count > 1 ? "{$count} visites supprimées." : '1 visite supprimée.';
    }
}
