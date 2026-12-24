<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Invoice;

/**
 * Informations du destinataire exigées par la facturation SFEC pour certifier une facture
 * (doc/champs-clients-configurables.md § 3).
 *
 * Relevé sur l'API réelle (sandbox) le 24/12/2026 : elle diffère d'openapi.yaml.
 * C'est le seul endroit à modifier si la facturation SFEC change ses règles.
 */
class SfecRecipient
{
    public const REQUIRED = [
        'individual' => [],
        'business' => ['name', 'phone', 'email', 'niu'],
        'government' => ['name', 'phone', 'email'],
        'foreign' => ['name', 'phone', 'email'],
    ];

    public const LABELS = [
        'name' => 'nom',
        'phone' => 'téléphone',
        'email' => 'e-mail',
        'niu' => 'NIU',
    ];

    public const NIU_PATTERN = '/^[MP][A-Z0-9]{15,16}$/';

    public const EMAIL_MAX = 50;

    /**
     * Type sous lequel le client sera facturé. La facture périodique d'une
     * entreprise ou d'un assureur est toujours émise en `business`
     * (StatementService), quel que soit le type de destinataire de la fiche.
     */
    public static function typeFor(string $clientType, ?string $recipientType): string
    {
        if (in_array($clientType, ['entreprise', 'assureur'], true)) {
            return 'business';
        }

        return isset(self::REQUIRED[$recipientType]) ? $recipientType : 'individual';
    }

    /**
     * Valeur transmissible à la facturation SFEC, ou null si elle est vide ou inutilisable
     * (elle serait refusée : téléphone « - », e-mail mal formé, NIU trop court…).
     */
    public static function usable(string $field, mixed $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        return match ($field) {
            'phone' => preg_match('/\d/', $value) === 1 ? $value : null,
            'email' => mb_strlen($value) <= self::EMAIL_MAX && filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? $value : null,
            'niu' => preg_match(self::NIU_PATTERN, strtoupper($value)) === 1 ? strtoupper($value) : null,
            default => $value,
        };
    }

    /**
     * Informations exigées et absentes ou inutilisables.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string> champ => « e-mail manquant », « NIU invalide »…
     */
    public static function issues(string $recipientType, array $values): array
    {
        $issues = [];

        foreach (self::REQUIRED[$recipientType] ?? [] as $field) {
            $value = $values[$field] ?? null;

            if (self::usable($field, $value) === null) {
                $empty = trim((string) $value, " \t\n\r-") === '';
                $issues[$field] = self::LABELS[$field].($empty ? ' manquant' : ' invalide');
            }
        }

        return $issues;
    }

    /** @return array<string, string> */
    public static function clientIssues(Client $client): array
    {
        return self::issues(
            self::typeFor((string) $client->type, $client->recipient_type),
            $client->only(array_keys(self::LABELS))
        );
    }

    /**
     * Ce qui empêche de certifier cette facture, selon son propre type de
     * destinataire.
     *
     * @return array<string, string>
     */
    public static function invoiceIssues(Invoice $invoice): array
    {
        return self::issues(
            (string) $invoice->recipient_type,
            $invoice->client?->only(array_keys(self::LABELS)) ?? ['name' => $invoice->walk_in_name]
        );
    }

    /**
     * Identifiants des clients dont la fiche empêche la certification.
     *
     * @return array<int, int>
     */
    public static function incompleteClientIds(): array
    {
        // Les particuliers facturés comme tels, les plus nombreux, n'ont aucune exigence.
        return Client::query()
            ->where(fn ($query) => $query->where('type', '!=', 'particulier')->orWhere('recipient_type', '!=', 'individual'))
            ->get(['id', 'type', 'recipient_type', ...array_keys(self::LABELS)])
            ->filter(fn (Client $client) => self::clientIssues($client) !== [])
            ->pluck('id')
            ->all();
    }
}
