<?php

namespace App\Support\Bulk\Lists;

use App\Models\Service;
use App\Models\User;
use App\Support\Bulk\BulkList;
use App\Support\Bulk\SimpleBulkAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ServiceBulkList extends BulkList
{
    public function key(): string
    {
        return 'services';
    }

    public function viewPermission(): string
    {
        return 'manage services';
    }

    public function nouns(): array
    {
        return ['examen', 'examens'];
    }

    public function query(): Builder
    {
        return Service::query();
    }

    public function filterKeys(): array
    {
        return ['search', 'category_id', 'group'];
    }

    /** Filtres du catalogue (source unique avec ServiceController::index). */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        $filled = fn (string $key) => isset($filters[$key]) && $filters[$key] !== '';

        if ($filled('search')) {
            $search = $filters['search'];
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
        }

        if ($filled('category_id')) {
            $query->where('category_id', $filters['category_id']);
        }

        if (in_array($filters['group'] ?? null, ['medical', 'alimentaire'], true)) {
            $group = $filters['group'];
            $query->whereHas('category', fn ($q) => $q->where('group', $group));
        }

        return $query;
    }

    public function label(Model $model): string
    {
        /** @var Service $model */
        return trim(($model->code ? $model->code.' — ' : '').$model->name);
    }

    public function actions(): array
    {
        return [
            new SimpleBulkAction(
                'activate', 'Activer', 'manage services',
                fn (Service $s) => $s->is_active ? 'déjà actif' : null,
                fn (Service $s) => $s->update(['is_active' => true]),
                ['1 examen activé.', '{n} examens activés.'],
                'primary',
                max: 1000,
            ),
            new SimpleBulkAction(
                'deactivate', 'Désactiver', 'manage services',
                fn (Service $s) => $s->is_active ? null : 'déjà inactif',
                fn (Service $s) => $s->update(['is_active' => false]),
                ['1 examen désactivé.', '{n} examens désactivés.'],
                max: 1000,
            ),
            new SimpleBulkAction(
                'delete', 'Supprimer', 'manage services',
                fn (Service $s) => $s->deletionBlocker(),
                fn (Service $s) => $s->delete(),
                ['1 examen supprimé.', '{n} examens supprimés.'],
                'danger',
                max: 1000,
            ),
        ];
    }

    public function exportWith(): array
    {
        return ['category'];
    }

    public function exportColumns(User $user): array
    {
        return [
            'Code' => fn (Service $s) => $s->code,
            'Examen' => fn (Service $s) => $s->name,
            'Famille' => fn (Service $s) => $s->category?->name,
            'Prix (FCFA)' => fn (Service $s) => (int) round((float) $s->price),
            'Actif' => fn (Service $s) => $s->is_active ? 'Oui' : 'Non',
        ];
    }
}
