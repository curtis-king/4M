<?php

namespace App\Support\Bulk\Lists;

use App\Models\User;
use App\Models\Visit;
use App\Support\Bulk\Actions\Visits\CancelVisits;
use App\Support\Bulk\Actions\Visits\DeleteVisits;
use App\Support\Bulk\Actions\Visits\InvoiceVisits;
use App\Support\Bulk\Actions\Visits\RealiseVisits;
use App\Support\Bulk\BulkList;
use App\Support\Ui;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class VisitBulkList extends BulkList
{
    public function key(): string
    {
        return 'visits';
    }

    public function viewPermission(): string
    {
        return 'view visits';
    }

    public function nouns(): array
    {
        return ['visite', 'visites'];
    }

    public function feminine(): bool
    {
        return true;
    }

    public function query(): Builder
    {
        return Visit::query();
    }

    public function filterKeys(): array
    {
        return ['status', 'billing', 'client_id', 'search', 'date_from', 'date_to'];
    }

    /**
     * Filtres de la liste des visites. Source unique : utilisée par
     * VisitController::index et par la sélection « tout le filtre ».
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        $filled = fn (string $key) => isset($filters[$key]) && $filters[$key] !== '';

        if ($filled('status')) {
            $query->where('status', $filters['status']);
        }

        if ($filled('billing')) {
            if ($filters['billing'] === 'a_facturer') {
                $query->where('status', 'realisee')
                    ->whereDoesntHave('visitInvoice')
                    ->whereDoesntHave('billingItems');
            } elseif ($filters['billing'] === 'facturee') {
                $query->where(function ($q) {
                    $q->whereHas('visitInvoice')->orWhereHas('billingItems');
                });
            }
        }

        if ($filled('client_id')) {
            $query->where('client_id', $filters['client_id']);
        }

        if ($filled('search')) {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($q) use ($search) {
                $q->where('objet', 'like', $search)
                    ->orWhereHas('client', fn ($cq) => $cq->where('name', 'like', $search))
                    ->orWhereHas('agent', fn ($aq) => $aq->where('name', 'like', $search))
                    ->orWhereHas('agents', fn ($aq) => $aq->where('name', 'like', $search));
            });
        }

        if ($filled('date_from')) {
            $query->where('visit_date', '>=', $filters['date_from']);
        }

        if ($filled('date_to')) {
            $query->where('visit_date', '<=', $filters['date_to']);
        }

        return $query;
    }

    public function label(Model $model): string
    {
        /** @var Visit $model */
        $patient = trim((string) strtok((string) $model->assured_name, ','));

        return 'Visite du '.$model->visit_date?->format('d/m/Y')
            .' — '.($patient !== '' ? $patient : ($model->client?->name ?? '#'.$model->id));
    }

    public function actions(): array
    {
        return [
            new InvoiceVisits,
            new RealiseVisits,
            new CancelVisits,
            new DeleteVisits,
        ];
    }

    public function exportWith(): array
    {
        return ['client', 'visitInvoice', 'statementItems.invoice'];
    }

    public function exportColumns(User $user): array
    {
        $columns = [
            'Date' => fn (Visit $v) => $v->visit_date?->format('d/m/Y'),
            'Client' => fn (Visit $v) => $v->client?->name,
            'Patient(s)' => fn (Visit $v) => $v->assured_name,
            'Objet' => fn (Visit $v) => $v->objet,
            'Statut' => fn (Visit $v) => Ui::label($v->status),
        ];

        if ($user->can('view financial data')) {
            $columns['Montant (FCFA)'] = fn (Visit $v) => (int) round((float) $v->total);
        }

        $columns['Facture'] = fn (Visit $v) => ($v->visitInvoice ?? $v->statementItems->first()?->invoice)?->number;

        return $columns;
    }
}
