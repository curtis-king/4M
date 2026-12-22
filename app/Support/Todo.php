<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\Reagent;
use App\Models\User;
use App\Models\Visit;
use App\Services\StatementService;

/**
 * Bloc « À traiter » des tableaux de bord : ce qui attend une action,
 * limité à ce que l'utilisateur a le droit de voir.
 */
class Todo
{
    /**
     * @return array<int, array{label: string, count: int, detail: ?string, url: string, tone: string}>
     */
    public static function items(User $user): array
    {
        $items = [];
        $today = now()->toDateString();

        if ($user->can('view visits')) {
            $planned = Visit::where('status', 'planifiee')->whereDate('visit_date', $today)->count();
            $items[] = [
                'label' => $planned > 1 ? 'rendez-vous prévus aujourd\'hui' : 'rendez-vous prévu aujourd\'hui',
                'count' => $planned,
                'detail' => null,
                'url' => route('visits.index', ['status' => 'planifiee', 'date_from' => $today, 'date_to' => $today]),
                'tone' => 'info',
            ];

            $toBill = Visit::where('status', 'realisee')
                ->whereDoesntHave('visitInvoice')
                ->whereDoesntHave('billingItems')
                ->count();
            $items[] = [
                'label' => $toBill > 1 ? 'visites réalisées sans facture' : 'visite réalisée sans facture',
                'count' => $toBill,
                'detail' => null,
                'url' => route('visits.index', ['billing' => 'a_facturer']),
                'tone' => 'warning',
            ];
        }

        if ($user->can('view invoices')) {
            $drafts = Invoice::where('status', 'brouillon')->count();
            $items[] = [
                'label' => $drafts > 1 ? 'factures à émettre' : 'facture à émettre',
                'count' => $drafts,
                'detail' => null,
                'url' => route('invoices.index', ['status' => 'brouillon']),
                'tone' => 'warning',
            ];

            $overdue = Invoice::overdue();
            $overdueCount = (clone $overdue)->count();
            $items[] = [
                'label' => $overdueCount > 1 ? 'factures en retard de paiement' : 'facture en retard de paiement',
                'count' => $overdueCount,
                'detail' => $user->can('view financial data') && $overdueCount > 0
                    ? Ui::money((clone $overdue)->selectRaw('SUM(total - COALESCE(paid_amount, 0)) as due')->value('due')).' FCFA'
                    : null,
                'url' => route('invoices.index', ['overdue' => 1]),
                'tone' => 'danger',
            ];
        }

        if ($user->can('create invoice') && $user->can('view invoices')) {
            $pending = app(StatementService::class)->pendingRecipients(
                now()->startOfMonth()->toDateString(),
                now()->endOfMonth()->toDateString()
            );
            $recipients = $pending['insurers']->count() + $pending['companies']->count();
            $items[] = [
                'label' => $recipients > 1 ? 'assureurs / entreprises à facturer ce mois' : 'assureur / entreprise à facturer ce mois',
                'count' => $recipients,
                'detail' => null,
                'url' => route('invoices.to-bill'),
                'tone' => 'info',
            ];
        }

        if ($user->can('manage reagents')) {
            $low = Reagent::whereColumn('quantity', '<=', 'min_quantity')->count();
            $items[] = [
                'label' => $low > 1 ? 'réactifs en stock bas' : 'réactif en stock bas',
                'count' => $low,
                'detail' => null,
                'url' => route('reagents.index'),
                'tone' => 'danger',
            ];
        }

        return array_values(array_filter($items, fn (array $item) => $item['count'] > 0));
    }
}
