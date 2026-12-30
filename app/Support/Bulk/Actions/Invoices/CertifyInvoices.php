<?php

namespace App\Support\Bulk\Actions\Invoices;

use App\Models\Invoice;
use App\Services\SfecException;
use App\Services\SfecService;
use App\Support\Audit;
use App\Support\Bulk\BulkAction;
use App\Support\Bulk\BulkList;
use App\Support\Bulk\BulkResult;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Certification SFEC, une facture après l'autre (appel externe) : plafond
 * réduit, et une erreur SFEC n'arrête pas les factures suivantes.
 */
class CertifyInvoices extends BulkAction
{
    public function key(): string
    {
        return 'certify';
    }

    public function label(): string
    {
        return 'Certifier SFEC';
    }

    public function permission(): string
    {
        return 'print invoice';
    }

    public function maxItems(): int
    {
        return 20;
    }

    public function blocker(Model $model): ?string
    {
        /** @var Invoice $model */
        if ($reason = $model->certificationBlocker()) {
            return $reason;
        }

        // Plus strict que la fiche : une facture annulée n'est pas certifiée en masse.
        if ($model->status === 'annulee') {
            return 'facture annulée';
        }

        // Blocages SFEC connus d'avance (ex. destinataire non certifiable).
        $reason = $model->sfecCertificationBlockReason();

        return $reason ? rtrim(lcfirst($reason), '.') : null;
    }

    public function with(): array
    {
        return ['client', 'items'];
    }

    public function apply(Model $model, array $options, BulkResult $result): void
    {
        /** @var Invoice $model */
        $model->load(['client', 'items', 'payments']);

        try {
            $model->storeSfecCertification(app(SfecService::class)->certify($model));
        } catch (SfecException $e) {
            throw new InvalidArgumentException('refus SFEC : '.$e->getMessage(), 0, $e);
        }

        Audit::log('action', $model->fresh(), [
            'sfec_certification_number' => $model->fresh()->sfec_certification_number,
        ]);
    }

    public function confirmLabel(int $count, BulkList $list): string
    {
        return 'Certifier '.$count.' '.$list->noun($count);
    }

    public function doneMessage(int $count, BulkList $list): string
    {
        return $count > 1 ? "{$count} factures certifiées SFEC." : '1 facture certifiée SFEC.';
    }
}
