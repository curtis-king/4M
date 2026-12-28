<?php

namespace App\Support;

use App\Services\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Mise en forme lisible des entrées du journal d'activité.
 */
class AuditFormatter
{
    /** @var array<string, string> */
    private const FIELD_LABELS = [
        'name' => 'Nom',
        'label' => 'Libellé',
        'email' => 'E-mail',
        'phone' => 'Téléphone',
        'address' => 'Adresse',
        'city' => 'Ville',
        'notes' => 'Notes',
        'type' => 'Type',
        'status' => 'Statut',
        'payment_status' => 'Statut de paiement',
        'recipient_type' => 'Type de destinataire',
        'invoice_type' => 'Type de facture',
        'document_type' => 'Type de document',
        'number' => 'Numéro',
        'voucher_number' => 'N° de bon',
        'pec_number' => 'N° PEC',
        'contract_number' => 'N° de contrat',
        'matricule' => 'Matricule',
        'reference' => 'Référence',
        'code' => 'Code',
        'classification_code' => 'Code classification',
        'date' => 'Date',
        'due_date' => 'Échéance',
        'visit_date' => 'Date de visite',
        'payment_date' => 'Date de paiement',
        'date_prelevement' => 'Date de prélèvement',
        'start_date' => 'Début',
        'end_date' => 'Fin',
        'statement_start_date' => 'Début de période',
        'statement_end_date' => 'Fin de période',
        'sfec_certification_date' => 'Date de certification SFEC',
        'last_login_at' => 'Dernière connexion',
        'client_id' => 'Client',
        'agent_id' => 'Agent',
        'insurance_contract_id' => 'Prise en charge',
        'insurer_id' => 'Assureur',
        'service_id' => 'Examen',
        'category_id' => 'Catégorie',
        'invoice_id' => 'Facture',
        'devis_id' => 'Devis',
        'periodic_invoice_id' => 'Facture assureur',
        'visit_invoice_id' => 'Facture de visite',
        'visit_id' => 'Visite',
        'source_visit_id' => 'Visite d’origine',
        'created_by' => 'Créé par',
        'invoice_number' => 'N° de facture',
        'subtotal' => 'Sous-total',
        'tax_rate' => 'Taux de TVA',
        'tax_amount' => 'Montant TVA',
        'discount_type' => 'Type de remise',
        'discount_value' => 'Valeur de remise',
        'discount_amount' => 'Montant de remise',
        'total' => 'Total',
        'insurance_covered' => 'Part assurance',
        'patient_amount' => 'Part patient',
        'paid_amount' => 'Montant payé',
        'patient_paid' => 'Payé par le patient',
        'amount' => 'Montant',
        'included_amount' => 'Montant repris',
        'unit_price' => 'Prix unitaire',
        'price' => 'Prix',
        'comptant' => 'Prix comptant',
        'credit' => 'Prix crédit',
        'quantity' => 'Quantité',
        'min_quantity' => 'Seuil minimum',
        'max_quantity' => 'Seuil maximum',
        'unit' => 'Unité',
        'description' => 'Description',
        'designation' => 'Désignation',
        'item_type' => 'Type d’article',
        'method' => 'Moyen de paiement',
        'payer' => 'Payeur',
        'currency' => 'Devise',
        'coverage_rate' => 'Taux de couverture',
        'coverage_discount_rate' => 'Taux de prise en charge',
        'coverage_discount_amount' => 'Montant de prise en charge',
        'insurance_part' => 'Part assurance',
        'is_active' => 'Actif',
        'is_taxable' => 'Assujetti TVA',
        'is_statement' => 'Facture assureur / entreprise',
        'sfec_certified' => 'Certifiée SFEC',
        'sfec_certification_number' => 'N° de certification SFEC',
        'sfec_environment' => 'Environnement SFEC',
        'reminder_sent' => 'Rappel envoyé',
        'est_conforme' => 'Conforme',
        'statut_resultat' => 'Résultat du contrôle',
        'type_controle' => 'Type de contrôle',
        'beneficiary_name' => 'Bénéficiaire',
        'objet' => 'Objet',
        'sample_nature' => 'Nature de l’échantillon',
        'produit_alimentaire' => 'Produit alimentaire',
        'numero_lot' => 'Numéro de lot',
        'origine_produit' => 'Origine du produit',
        'result' => 'Résultat',
        'resultat_valeur' => 'Valeur du résultat',
        'unite_mesure' => 'Unité de mesure',
        'valeur_limite' => 'Valeur limite',
        'collective_batch_id' => 'Lot de visite groupée',
        'company_name' => 'Nom de l’entreprise',
        'company_nif' => 'NIF',
        'company_rcs' => 'RCS',
        'company_site' => 'Site de l’entreprise',
        'niu' => 'NIU',
        'rccm' => 'RCCM',
        'contact_name' => 'Contact',
        'contact_phone' => 'Téléphone du contact',
        'discount_rate' => 'Taux de remise',
        'bank_name' => 'Banque',
        'bank_rib' => 'RIB',
        'sfec_api_key' => 'Clé API SFEC',
        'accounting_clients' => 'Compte clients',
        'accounting_ventes' => 'Compte ventes',
        'accounting_tva' => 'Compte TVA',
        'accounting_caisse' => 'Compte caisse',
        'accounting_banque' => 'Compte banque',
        'accounting_assurance' => 'Compte assurance',
        'app_name' => 'Nom affiché',
        'app_tagline' => 'Slogan',
        'logo_path' => 'Logo',
        'navigation' => 'Organisation du menu',
        'client_required_fields' => 'Champs clients requis',
        'invoice_templates' => 'Modèles de factures',
        'print_template' => 'Modèle d’impression',
        'subject' => 'Objet',
        'preauthorization_code' => 'Code de préautorisation',
        'preauthorization_total' => 'Total préautorisé',
        'position' => 'Position',
        'sort_order' => 'Ordre',
        'group' => 'Groupe',
        'reference' => 'Référence',
        'permissions' => 'Permissions',
        'roles' => 'Rôles',
        'fichier' => 'Fichier',
        'facture' => 'Facture',
        'origine' => 'Origine',
        'periode' => 'Période',
        'prestations' => 'Prestations reprises',
        'role' => 'Rôle',
        'roles' => 'Rôles',
        'agents' => 'Agents',
        'importees' => 'Lignes importées',
        'creees' => 'Lignes créées',
        'mises_a_jour' => 'Lignes mises à jour',
        'ignorees' => 'Lignes ignorées',
        'erreurs' => 'Erreurs',
        'type_import' => 'Type d’import',
        'lignes' => 'Lignes',
        'resultat' => 'Résultat',
    ];

    /** Champs affichés en montant FCFA. */
    private const MONEY_FIELDS = [
        'subtotal',
        'tax_amount',
        'discount_amount',
        'total',
        'insurance_covered',
        'patient_amount',
        'paid_amount',
        'patient_paid',
        'insurance_part',
        'coverage_discount_amount',
        'amount',
        'included_amount',
        'unit_price',
        'price',
        'comptant',
        'credit',
        'preauthorization_total',
    ];

    private const BOOLEAN_FIELDS = [
        'is_active',
        'is_taxable',
        'is_statement',
        'sfec_certified',
        'reminder_sent',
        'est_conforme',
    ];

    private const DATE_FIELDS = [
        'date',
        'due_date',
        'visit_date',
        'payment_date',
        'date_prelevement',
        'start_date',
        'end_date',
        'statement_start_date',
        'statement_end_date',
        'sfec_certification_date',
    ];

    public static function eventLabel(string $event): string
    {
        return match ($event) {
            'created' => 'Création',
            'updated' => 'Modification',
            'deleted' => 'Suppression',
            'login' => 'Connexion',
            'logout' => 'Déconnexion',
            'login_failed' => 'Échec de connexion',
            'action' => 'Action',
            default => ucfirst(str_replace('_', ' ', $event)),
        };
    }

    public static function eventTone(string $event): string
    {
        return match ($event) {
            'created', 'login' => 'success',
            'deleted', 'login_failed' => 'danger',
            'updated' => 'info',
            'logout' => 'neutral',
            default => 'neutral',
        };
    }

    public static function eventBadgeClasses(string $event): string
    {
        return match (self::eventTone($event)) {
            'success' => 'bg-green-50 text-green-700',
            'danger' => 'bg-red-50 text-red-700',
            'info' => 'bg-blue-50 text-blue-700',
            default => 'bg-gray-100 text-gray-700',
        };
    }

    public static function fieldLabel(string $field): string
    {
        return self::FIELD_LABELS[$field] ?? Str::headline(str_replace('_', ' ', $field));
    }

    public static function formatValue(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if ($value === AuditLogger::MASK) {
            return AuditLogger::MASK;
        }

        if (in_array($field, self::BOOLEAN_FIELDS, true)
            || (self::looksBoolean($field) && in_array($value, [true, false, 0, 1, '0', '1'], true))) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'Oui' : 'Non';
        }

        if (in_array($field, self::MONEY_FIELDS, true)) {
            return Ui::money((float) $value).' FCFA';
        }

        if (str_ends_with($field, '_rate')) {
            $number = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

            return $number.' %';
        }

        if (in_array($field, self::DATE_FIELDS, true) || str_ends_with($field, '_at')) {
            return self::formatDate($value, in_array($field, ['last_login_at', 'sfec_certification_date'], true));
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '—';
        }

        if (is_bool($value)) {
            return $value ? 'Oui' : 'Non';
        }

        if (is_string($value) && Str::length($value) > 200) {
            return Str::limit($value, 200, '…');
        }

        return (string) $value;
    }

    /**
     * Transforme un diff ou des métadonnées en lignes lisibles.
     *
     * @param  array<string, mixed>|null  $changes
     * @return array<int, array{field: string, label: string, old: ?string, new: ?string, value: ?string}>
     */
    public static function rows(?array $changes): array
    {
        if (! $changes) {
            return [];
        }

        $rows = [];

        foreach ($changes as $field => $value) {
            $isDiff = is_array($value)
                && array_key_exists('old', $value)
                && array_key_exists('new', $value);

            if ($isDiff) {
                $rows[] = [
                    'field' => $field,
                    'label' => self::fieldLabel($field),
                    'old' => self::formatValue($field, $value['old']),
                    'new' => self::formatValue($field, $value['new']),
                    'value' => null,
                ];
            } else {
                $rows[] = [
                    'field' => $field,
                    'label' => self::fieldLabel($field),
                    'old' => null,
                    'new' => null,
                    'value' => self::formatMetadataValue($field, $value),
                ];
            }
        }

        return $rows;
    }

    public static function summary(?array $changes, int $limit = 3): string
    {
        $rows = self::rows($changes);

        if ($rows === []) {
            return '';
        }

        $parts = array_map(
            fn (array $row) => $row['value'] !== null
                ? $row['label'].' : '.$row['value']
                : $row['label'].' : '.$row['old'].' → '.$row['new'],
            array_slice($rows, 0, $limit)
        );

        if (count($rows) > $limit) {
            $parts[] = '+'.(count($rows) - $limit).' autre'.(count($rows) - $limit > 1 ? 's' : '');
        }

        return implode(' · ', $parts);
    }

    private static function formatMetadataValue(string $field, mixed $value): string
    {
        if ($field === 'email' && is_string($value)) {
            return $value;
        }

        if (is_bool($value)) {
            return $value ? 'Oui' : 'Non';
        }

        if (is_array($value)) {
            return implode(', ', array_map(fn ($item) => is_scalar($item) ? (string) $item : json_encode($item, JSON_UNESCAPED_UNICODE), $value));
        }

        return self::formatValue($field, $value);
    }

    private static function looksBoolean(string $field): bool
    {
        return str_starts_with($field, 'is_') || str_starts_with($field, 'est_');
    }

    private static function formatDate(mixed $value, bool $withTime): string
    {
        try {
            $date = $value instanceof CarbonInterface ? $value : Carbon::parse((string) $value);
        } catch (\Throwable) {
            return (string) $value;
        }

        $hasTime = $withTime || $date->format('H:i:s') !== '00:00:00';

        return $hasTime ? $date->format('d/m/Y à H:i') : $date->format('d/m/Y');
    }
}
