<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Devis;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Visit;

/**
 * Liste blanche des clés de brouillons de formulaire et contrôles d'accès.
 *
 * Les clés reconnues sont :
 *  - visites.create, visites.grouped.create, visites.edit.{id}
 *  - devis.create, devis.edit.{id}
 *  - invoices.create, invoices.edit.{id}
 *  - clients.create, clients.edit.{id}
 */
class FormDraftRegistry
{
    private const CREATE_KEYS = [
        'visits.create' => 'create visit',
        'visits.grouped.create' => 'create visit',
        'devis.create' => 'create devis',
        'invoices.create' => 'create invoice',
        'clients.create' => 'create client',
    ];

    private const EDIT_KEYS = [
        'visits' => ['permission' => 'edit visit', 'model' => Visit::class],
        'devis' => ['permission' => 'edit devis', 'model' => Devis::class],
        'invoices' => ['permission' => 'edit invoice', 'model' => Invoice::class],
        'clients' => ['permission' => 'edit client', 'model' => Client::class],
    ];

    public function isKnownKey(string $formKey): bool
    {
        if (array_key_exists($formKey, self::CREATE_KEYS)) {
            return true;
        }

        return $this->parseEditKey($formKey) !== null;
    }

    /**
     * Vérifie que la clé est autorisée pour l'utilisateur.
     *
     * @throws FormDraftException 422 clé invalide, 403 droit manquant,
     *                            409 cible absente ou plus modifiable
     */
    public function assertAllowed(User $user, string $formKey, bool $requireModifiable = true): void
    {
        if (array_key_exists($formKey, self::CREATE_KEYS)) {
            if (! $user->can(self::CREATE_KEYS[$formKey])) {
                throw new FormDraftException(403, "Vous n'avez pas le droit d'enregistrer ce formulaire.");
            }

            return;
        }

        $parsed = $this->parseEditKey($formKey);
        if ($parsed === null) {
            throw new FormDraftException(422, 'Clé de brouillon invalide.');
        }

        [$resource, $id] = $parsed;
        $definition = self::EDIT_KEYS[$resource];

        if (! $user->can($definition['permission'])) {
            throw new FormDraftException(403, "Vous n'avez pas le droit d'enregistrer ce formulaire.");
        }

        if (! $requireModifiable) {
            return;
        }

        $model = $definition['model']::find($id);
        if ($model === null) {
            throw new FormDraftException(409, "Ce formulaire n'est plus modifiable.");
        }

        if ($model instanceof Visit && $model->isBilled()) {
            throw new FormDraftException(409, "Ce formulaire n'est plus modifiable.");
        }

        if (($model instanceof Devis || $model instanceof Invoice) && $model->status !== 'brouillon') {
            throw new FormDraftException(409, "Ce formulaire n'est plus modifiable.");
        }
    }

    /**
     * @return array{0: string, 1: int}|null
     */
    private function parseEditKey(string $formKey): ?array
    {
        if (! preg_match('/^(visits|devis|invoices|clients)\.edit\.([1-9][0-9]*)$/', $formKey, $matches)) {
            return null;
        }

        return [$matches[1], (int) $matches[2]];
    }
}
