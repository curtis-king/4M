<?php

namespace App\Support\Bulk\Lists;

use App\Models\Client;
use App\Models\User;
use App\Support\Bulk\BulkList;
use App\Support\Bulk\SimpleBulkAction;
use App\Support\SfecRecipient;
use App\Support\Ui;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ClientBulkList extends BulkList
{
    public function key(): string
    {
        return 'clients';
    }

    public function viewPermission(): string
    {
        return 'view clients';
    }

    public function nouns(): array
    {
        return ['fiche', 'fiches'];
    }

    public function feminine(): bool
    {
        return true;
    }

    public function query(): Builder
    {
        return Client::query();
    }

    public function filterKeys(): array
    {
        return ['type', 'sfec', 'search'];
    }

    /** Filtres de la liste des clients (source unique avec ClientController::index). */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        $filled = fn (string $key) => isset($filters[$key]) && $filters[$key] !== '';

        if ($filled('type')) {
            $query->where('type', $filters['type']);
        }

        if (($filters['sfec'] ?? null) === 'incomplet') {
            $query->whereIn('id', SfecRecipient::incompleteClientIds());
        }

        if ($filled('search')) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('niu', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    public function label(Model $model): string
    {
        /** @var Client $model */
        return $model->name;
    }

    public function actions(): array
    {
        return [
            new SimpleBulkAction(
                'delete', 'Supprimer', 'delete client',
                fn (Client $c) => $c->deletionBlocker(),
                fn (Client $c) => $c->delete(),
                ['1 fiche supprimée.', '{n} fiches supprimées.'],
                'danger',
            ),
        ];
    }

    public function exportColumns(User $user): array
    {
        return [
            'Nom' => fn (Client $c) => $c->name,
            'Type' => fn (Client $c) => Ui::label($c->type),
            'Téléphone' => fn (Client $c) => $c->phone,
            'E-mail' => fn (Client $c) => $c->email,
            'Adresse' => fn (Client $c) => trim(($c->address ?? '').' '.($c->city ?? '')),
            'Société' => fn (Client $c) => $c->company_name,
            'NIU' => fn (Client $c) => $c->niu,
            'RCCM' => fn (Client $c) => $c->rccm,
            'Contact' => fn (Client $c) => trim(($c->contact_name ?? '').' '.($c->contact_phone ?? '')),
        ];
    }
}
