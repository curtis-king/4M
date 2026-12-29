<?php

namespace App\Support\Bulk\Actions\Visits;

use App\Models\Visit;
use App\Support\Bulk\BulkAction;
use App\Support\Bulk\BulkList;
use App\Support\Bulk\BulkResult;
use Illuminate\Database\Eloquent\Model;

class RealiseVisits extends BulkAction
{
    public function key(): string
    {
        return 'realise';
    }

    public function label(): string
    {
        return 'Marquer réalisée';
    }

    public function permission(): string
    {
        return 'edit visit';
    }

    public function blocker(Model $model): ?string
    {
        /** @var Visit $model */
        if ($model->isBilled()) {
            return 'déjà facturée';
        }

        return match ($model->status) {
            'realisee' => 'déjà réalisée',
            'annulee' => 'visite annulée',
            default => null,
        };
    }

    public function apply(Model $model, array $options, BulkResult $result): void
    {
        $model->update(['status' => 'realisee']);
    }

    public function confirmLabel(int $count, BulkList $list): string
    {
        return 'Marquer '.$count.' '.$list->noun($count).' comme réalisée'.($count > 1 ? 's' : '');
    }

    public function doneMessage(int $count, BulkList $list): string
    {
        return $count > 1 ? "{$count} visites marquées réalisées." : '1 visite marquée réalisée.';
    }
}
