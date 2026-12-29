<?php

namespace App\Support\Bulk\Lists;

use App\Models\Reagent;
use App\Models\User;
use App\Support\Bulk\BulkList;
use App\Support\Bulk\SimpleBulkAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ReagentBulkList extends BulkList
{
    public function key(): string
    {
        return 'reagents';
    }

    public function viewPermission(): string
    {
        return 'manage reagents';
    }

    public function nouns(): array
    {
        return ['réactif', 'réactifs'];
    }

    public function query(): Builder
    {
        return Reagent::query();
    }

    public function filterKeys(): array
    {
        return ['search', 'low_stock'];
    }

    /** Filtres de la liste des réactifs (source unique avec ReagentController::index). */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (isset($filters['search']) && $filters['search'] !== '') {
            $search = $filters['search'];
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('reference', 'like', "%{$search}%"));
        }

        if (filter_var($filters['low_stock'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereColumn('quantity', '<=', 'min_quantity');
        }

        return $query;
    }

    public function label(Model $model): string
    {
        /** @var Reagent $model */
        return trim($model->name.($model->reference ? ' ('.$model->reference.')' : ''));
    }

    public function actions(): array
    {
        return [
            // Aucun document ne référence un réactif : la suppression ne détruit rien d'autre.
            new SimpleBulkAction(
                'delete', 'Supprimer', 'manage reagents',
                fn (Reagent $r) => null,
                fn (Reagent $r) => $r->delete(),
                ['1 réactif supprimé.', '{n} réactifs supprimés.'],
                'danger',
            ),
        ];
    }

    public function exportColumns(User $user): array
    {
        return [
            'Réactif' => fn (Reagent $r) => $r->name,
            'Référence' => fn (Reagent $r) => $r->reference,
            'Unité' => fn (Reagent $r) => $r->unit,
            'Stock' => fn (Reagent $r) => (float) $r->quantity,
            'Seuil mini' => fn (Reagent $r) => (float) $r->min_quantity,
            'Stock bas' => fn (Reagent $r) => $r->isLowStock() ? 'Oui' : 'Non',
        ];
    }
}
