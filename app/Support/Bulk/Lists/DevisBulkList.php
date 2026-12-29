<?php

namespace App\Support\Bulk\Lists;

use App\Http\Controllers\DevisController;
use App\Models\Devis;
use App\Models\User;
use App\Support\Bulk\BulkList;
use App\Support\Bulk\SimpleBulkAction;
use App\Support\Ui;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class DevisBulkList extends BulkList
{
    public function key(): string
    {
        return 'devis';
    }

    public function viewPermission(): string
    {
        return 'view devis';
    }

    public function nouns(): array
    {
        return ['devis', 'devis'];
    }

    public function query(): Builder
    {
        return Devis::query();
    }

    public function filterKeys(): array
    {
        return ['status', 'client_id', 'search', 'date_from', 'date_to'];
    }

    /** Filtres de la liste des devis (source unique avec DevisController::index). */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        $filled = fn (string $key) => isset($filters[$key]) && $filters[$key] !== '';

        if ($filled('status')) {
            $query->where('status', $filters['status']);
        }

        if ($filled('client_id')) {
            $query->where('client_id', $filters['client_id']);
        }

        if ($filled('search')) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('number', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($filled('date_from')) {
            $query->where('date', '>=', $filters['date_from']);
        }

        if ($filled('date_to')) {
            $query->where('date', '<=', $filters['date_to']);
        }

        return $query;
    }

    public function label(Model $model): string
    {
        /** @var Devis $model */
        return trim(($model->number ?: 'Devis #'.$model->id).' — '.($model->client?->name ?? $model->walk_in_name ?? ''), ' —');
    }

    public function actions(): array
    {
        return [
            new SimpleBulkAction(
                'send', 'Marquer envoyé', 'edit devis',
                fn (Devis $d) => $d->status !== 'brouillon'
                    ? 'statut «'."\u{00A0}".Ui::label($d->status)."\u{00A0}".'», seul un brouillon peut être envoyé'
                    : $d->statusTransitionBlocker('envoye'),
                fn (Devis $d) => $d->update(['status' => 'envoye']),
                ['1 devis marqué envoyé.', '{n} devis marqués envoyés.'],
                'primary',
                ['Marquer 1 devis comme envoyé', 'Marquer {n} devis comme envoyés'],
            ),
            new SimpleBulkAction(
                'refuse', 'Marquer refusé', 'edit devis',
                fn (Devis $d) => $d->status === 'refuse' ? 'déjà refusé' : $d->statusTransitionBlocker('refuse'),
                fn (Devis $d) => $d->update(['status' => 'refuse']),
                ['1 devis marqué refusé.', '{n} devis marqués refusés.'],
                'secondary',
                ['Marquer 1 devis comme refusé', 'Marquer {n} devis comme refusés'],
            ),
            new SimpleBulkAction(
                'delete', 'Supprimer', 'delete devis',
                fn (Devis $d) => $d->deletionBlocker(),
                fn (Devis $d) => $d->delete(),
                ['1 devis supprimé.', '{n} devis supprimés.'],
                'danger',
            ),
        ];
    }

    public function printPermission(): ?string
    {
        return 'print devis';
    }

    public function printHtml(Model $model, Request $request): string
    {
        return app(DevisController::class)->print($request, $model)->render();
    }

    public function exportWith(): array
    {
        return ['client'];
    }

    public function exportColumns(User $user): array
    {
        $columns = [
            'Numéro' => fn (Devis $d) => $d->number,
            'Date' => fn (Devis $d) => $d->date?->format('d/m/Y'),
            'Client' => fn (Devis $d) => $d->client?->name ?? $d->walk_in_name,
            'Objet' => fn (Devis $d) => $d->subject,
            'Statut' => fn (Devis $d) => Ui::label($d->status),
        ];

        if ($user->can('view financial data')) {
            $columns['Total (FCFA)'] = fn (Devis $d) => (int) round((float) $d->total);
        }

        return $columns;
    }
}
