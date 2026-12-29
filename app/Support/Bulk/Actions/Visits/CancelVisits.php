<?php

namespace App\Support\Bulk\Actions\Visits;

use App\Models\Visit;
use App\Support\Bulk\BulkAction;
use App\Support\Bulk\BulkList;
use App\Support\Bulk\BulkResult;
use Illuminate\Database\Eloquent\Model;

class CancelVisits extends BulkAction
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
        return 'edit visit';
    }

    public function tone(): string
    {
        return 'danger';
    }

    public function blocker(Model $model): ?string
    {
        /** @var Visit $model */
        if ($model->isBilled()) {
            return 'déjà facturée';
        }

        return $model->status === 'annulee' ? 'déjà annulée' : null;
    }

    public function apply(Model $model, array $options, BulkResult $result): void
    {
        $model->update(['status' => 'annulee']);
    }

    public function doneMessage(int $count, BulkList $list): string
    {
        return $count > 1 ? "{$count} visites annulées." : '1 visite annulée.';
    }
}
