<?php

namespace App\Support\Bulk\Lists;

use App\Http\Controllers\InvoiceController;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Bulk\Actions\Invoices\CancelInvoices;
use App\Support\Bulk\Actions\Invoices\CertifyInvoices;
use App\Support\Bulk\Actions\Invoices\DeleteInvoices;
use App\Support\Bulk\Actions\Invoices\SendInvoices;
use App\Support\Bulk\BulkList;
use App\Support\Ui;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class InvoiceBulkList extends BulkList
{
    public function key(): string
    {
        return 'invoices';
    }

    public function viewPermission(): string
    {
        return 'view invoices';
    }

    public function nouns(): array
    {
        return ['facture', 'factures'];
    }

    public function feminine(): bool
    {
        return true;
    }

    public function query(): Builder
    {
        return Invoice::query();
    }

    public function filterKeys(): array
    {
        return ['ids', 'certified', 'statement', 'overdue', 'controle_alimentaire', 'credit_notes', 'status', 'client_id', 'search', 'date_from', 'date_to'];
    }

    /**
     * Filtres de la liste des factures. Source unique : utilisée par
     * InvoiceController::index et par la sélection « tout le filtre ».
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        $filled = fn (string $key) => isset($filters[$key]) && $filters[$key] !== '';
        $flag = fn (string $key) => $filled($key) && filter_var($filters[$key], FILTER_VALIDATE_BOOLEAN);

        // Lien « Voir les factures créées » après une action groupée.
        if ($filled('ids')) {
            $ids = collect(explode(',', (string) $filters['ids']))
                ->map(fn ($id) => (int) $id)->filter()->take(500)->all();
            $query->whereKey($ids);
        }

        if ($flag('certified')) {
            $query->where('sfec_certified', true);
        }

        if ($flag('statement')) {
            $query->periodic();
        }

        if ($flag('overdue')) {
            $query->overdue();
        }

        if ($flag('credit_notes')) {
            $query->where('document_type', 'credit_note');
        }

        if ($flag('controle_alimentaire')) {
            $query->where('invoice_type', 'controle_alimentaire');
        }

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
                    ->orWhere('voucher_number', 'like', "%{$search}%")
                    ->orWhere('pec_number', 'like', "%{$search}%")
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
        /** @var Invoice $model */
        return trim(($model->number ?: 'Facture #'.$model->id).' — '.($model->client?->name ?? $model->walk_in_name ?? ''), ' —');
    }

    public function actions(): array
    {
        return [
            new SendInvoices,
            new CertifyInvoices,
            new CancelInvoices,
            new DeleteInvoices,
        ];
    }

    public function printPermission(): ?string
    {
        return 'print invoice';
    }

    public function printHtml(Model $model, Request $request): string
    {
        // Même vue et mêmes données que l'impression unitaire.
        return app(InvoiceController::class)->print($request, $model)->render();
    }

    public function exportWith(): array
    {
        return ['client'];
    }

    public function exportColumns(User $user): array
    {
        $columns = [
            'Numéro' => fn (Invoice $i) => $i->number,
            'Date' => fn (Invoice $i) => $i->date?->format('d/m/Y'),
            'Échéance' => fn (Invoice $i) => $i->due_date?->format('d/m/Y'),
            'Client' => fn (Invoice $i) => $i->client?->name ?? $i->walk_in_name,
            'Type' => fn (Invoice $i) => $i->document_type_label,
            'Statut' => fn (Invoice $i) => Ui::label($i->status),
            'Paiement' => fn (Invoice $i) => Ui::label($i->payment_status),
            'Certifiée SFEC' => fn (Invoice $i) => $i->sfec_certified ? 'Oui' : 'Non',
        ];

        if ($user->can('view financial data')) {
            $columns['Total (FCFA)'] = fn (Invoice $i) => (int) round((float) $i->total);
            $columns['Encaissé (FCFA)'] = fn (Invoice $i) => (int) round((float) $i->paid_amount);
            $columns['Reste (FCFA)'] = fn (Invoice $i) => (int) round((float) $i->total - (float) $i->paid_amount);
        }

        return $columns;
    }
}
