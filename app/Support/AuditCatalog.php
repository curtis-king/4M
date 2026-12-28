<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientSite;
use App\Models\CompanySetting;
use App\Models\Devis;
use App\Models\DevisItem;
use App\Models\InsuranceContract;
use App\Models\Insurer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePeriodItem;
use App\Models\Payment;
use App\Models\Reagent;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitExam;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;

/**
 * Catalogue des entités suivies dans le journal d'activité : libellés,
 * regroupements, routes et permissions de consultation.
 */
class AuditCatalog
{
    /**
     * @return array<class-string<Model>, array{singular: string, plural: string, group: string, route: ?string, permission: ?string, parent: ?string}>
     */
    public static function entities(): array
    {
        return [
            Invoice::class => ['singular' => 'Facture', 'plural' => 'Factures', 'group' => 'Facturation', 'route' => 'invoices.show', 'permission' => 'view invoices', 'parent' => null],
            InvoiceItem::class => ['singular' => 'Ligne de facture', 'plural' => 'Lignes de facture', 'group' => 'Facturation', 'route' => 'invoices.show', 'permission' => 'view invoices', 'parent' => 'invoice_id'],
            InvoicePeriodItem::class => ['singular' => 'Reprise de facture assureur', 'plural' => 'Reprises de facture assureur', 'group' => 'Facturation', 'route' => 'invoices.show', 'permission' => 'view invoices', 'parent' => 'periodic_invoice_id'],
            Payment::class => ['singular' => 'Encaissement', 'plural' => 'Encaissements', 'group' => 'Facturation', 'route' => 'invoices.show', 'permission' => 'view invoices', 'parent' => 'invoice_id'],
            Devis::class => ['singular' => 'Devis', 'plural' => 'Devis', 'group' => 'Devis', 'route' => 'devis.show', 'permission' => 'view devis', 'parent' => null],
            DevisItem::class => ['singular' => 'Ligne de devis', 'plural' => 'Lignes de devis', 'group' => 'Devis', 'route' => 'devis.show', 'permission' => 'view devis', 'parent' => 'devis_id'],
            Visit::class => ['singular' => 'Visite', 'plural' => 'Visites', 'group' => 'Visites', 'route' => 'visits.show', 'permission' => 'view visits', 'parent' => null],
            VisitExam::class => ['singular' => 'Examen de visite', 'plural' => 'Examens de visite', 'group' => 'Visites', 'route' => 'visits.show', 'permission' => 'view visits', 'parent' => 'visit_id'],
            Client::class => ['singular' => 'Client', 'plural' => 'Clients', 'group' => 'Clients', 'route' => 'clients.show', 'permission' => 'view clients', 'parent' => null],
            Insurer::class => ['singular' => 'Assureur', 'plural' => 'Assureurs', 'group' => 'Clients', 'route' => 'clients.show', 'permission' => 'view clients', 'parent' => null],
            ClientSite::class => ['singular' => 'Site client', 'plural' => 'Sites clients', 'group' => 'Clients', 'route' => 'clients.show', 'permission' => 'view clients', 'parent' => 'client_id'],
            Agent::class => ['singular' => 'Agent', 'plural' => 'Agents', 'group' => 'Clients', 'route' => 'clients.show', 'permission' => 'view clients', 'parent' => 'client_id'],
            InsuranceContract::class => ['singular' => 'Prise en charge', 'plural' => 'Prises en charge', 'group' => 'Clients', 'route' => 'clients.show', 'permission' => 'view clients', 'parent' => 'client_id'],
            Service::class => ['singular' => 'Examen', 'plural' => 'Catalogue d’examens', 'group' => 'Catalogue', 'route' => 'services.edit', 'permission' => 'manage services', 'parent' => null],
            ServiceCategory::class => ['singular' => 'Catégorie d’examens', 'plural' => 'Catégories d’examens', 'group' => 'Catalogue', 'route' => 'services.index', 'permission' => 'manage services', 'parent' => null],
            Reagent::class => ['singular' => 'Réactif', 'plural' => 'Réactifs', 'group' => 'Stock', 'route' => 'reagents.edit', 'permission' => 'manage reagents', 'parent' => null],
            User::class => ['singular' => 'Utilisateur', 'plural' => 'Utilisateurs', 'group' => 'Administration', 'route' => 'users.edit', 'permission' => 'manage users', 'parent' => null],
            Role::class => ['singular' => 'Rôle', 'plural' => 'Rôles', 'group' => 'Administration', 'route' => 'roles.edit', 'permission' => 'manage roles', 'parent' => null],
            CompanySetting::class => ['singular' => 'Paramètres du centre', 'plural' => 'Paramètres du centre', 'group' => 'Administration', 'route' => 'settings.edit', 'permission' => 'manage settings', 'parent' => null],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::entities() as $class => $config) {
            $options[$class] = $config['plural'];
        }

        return $options;
    }

    public static function singular(?string $type): string
    {
        if ($type === null || $type === '') {
            return 'Action';
        }

        return self::entities()[$type]['singular'] ?? class_basename($type);
    }

    public static function labelFor(Model $model): string
    {
        $suffix = '';

        if ($model instanceof Insurer || ($model instanceof Client && $model->isAssureur())) {
            $prefix = 'Assureur';
            $suffix = trim((string) $model->name);
        } elseif ($model instanceof Client) {
            $prefix = 'Client';
            $suffix = trim((string) $model->name);
        } elseif ($model instanceof Invoice) {
            $prefix = 'Facture';
            $suffix = trim((string) ($model->number ?: '#'.$model->getKey()));
        } elseif ($model instanceof InvoiceItem) {
            $prefix = 'Ligne de facture';
            $suffix = trim((string) ($model->description ?: '#'.$model->getKey()));
        } elseif ($model instanceof InvoicePeriodItem) {
            $prefix = 'Reprise de facture assureur';
        } elseif ($model instanceof Payment) {
            $prefix = 'Encaissement';
            $suffix = trim(Ui::money($model->amount).' '.Ui::currency($model->invoice?->currency ?? 'XAF'));
        } elseif ($model instanceof Devis) {
            $prefix = 'Devis';
            $suffix = trim((string) ($model->number ?: '#'.$model->getKey()));
        } elseif ($model instanceof DevisItem) {
            $prefix = 'Ligne de devis';
            $suffix = trim((string) ($model->description ?: '#'.$model->getKey()));
        } elseif ($model instanceof Visit) {
            $prefix = 'Visite';
            $suffix = $model->visit_date?->format('d/m/Y') ?? '#'.$model->getKey();
        } elseif ($model instanceof VisitExam) {
            $prefix = 'Examen de visite';
            $suffix = trim((string) ($model->designation ?: '#'.$model->getKey()));
        } elseif ($model instanceof ClientSite) {
            $prefix = 'Site client';
            $suffix = trim((string) $model->name);
        } elseif ($model instanceof Agent) {
            $prefix = 'Agent';
            $suffix = trim((string) $model->name);
        } elseif ($model instanceof InsuranceContract) {
            $prefix = 'Prise en charge';
            $suffix = trim((string) ($model->contract_number ?: '#'.$model->getKey()));
        } elseif ($model instanceof Service) {
            $prefix = 'Examen';
            $suffix = trim((string) $model->name);
        } elseif ($model instanceof ServiceCategory) {
            $prefix = 'Catégorie';
            $suffix = trim((string) $model->name);
        } elseif ($model instanceof Reagent) {
            $prefix = 'Réactif';
            $suffix = trim((string) $model->name);
        } elseif ($model instanceof User) {
            $prefix = 'Utilisateur';
            $suffix = trim((string) $model->name);
        } elseif ($model instanceof Role) {
            $prefix = 'Rôle';
            $suffix = trim((string) ($model->label ?: $model->name));
        } elseif ($model instanceof CompanySetting) {
            $prefix = 'Paramètres du centre';
        } else {
            $prefix = self::singular($model::class);
            $suffix = trim((string) ($model->getAttribute('name') ?? $model->getAttribute('number') ?? '#'.$model->getKey()));
        }

        return trim($prefix.' '.$suffix);
    }

    public static function urlFor(AuditLog $log): ?string
    {
        $type = $log->auditable_type;
        $config = self::entities()[$type] ?? null;

        if (! $config || ! $config['route'] || ! $config['permission'] || ! $log->auditable_id) {
            return null;
        }

        if (! auth()->check() || ! auth()->user()->can($config['permission'])) {
            return null;
        }

        if (! class_exists($type) || ! is_subclass_of($type, Model::class)) {
            return null;
        }

        try {
            $id = $log->auditable_id;

            if ($config['parent']) {
                $id = $type::query()->whereKey($log->auditable_id)->value($config['parent']);
                if (! $id) {
                    return null;
                }
            } elseif (! $type::query()->whereKey($id)->exists()) {
                return null;
            }

            return route($config['route'], $id);
        } catch (\Throwable) {
            return null;
        }
    }
}
