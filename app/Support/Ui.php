<?php

namespace App\Support;

/**
 * Libellés et formats d'affichage partagés par les vues (voir Design.md § 5 et § 6).
 *
 * Les vues ne doivent jamais afficher un code interne brut (« realisee »,
 * « envoyee ») : elles passent par Ui::label().
 */
class Ui
{
    /** @var array<string, string> */
    private const LABELS = [
        // Factures
        'brouillon' => 'Brouillon',
        'envoyee' => 'Envoyée',
        'partiel' => 'Payée en partie',
        'payee' => 'Payée',
        'annulee' => 'Annulée',
        // Statut de paiement
        'a_credit' => 'À crédit',
        'acompte' => 'Acompte',
        'impaye' => 'Impayée',
        // Visites
        'planifiee' => 'Planifiée',
        'realisee' => 'Réalisée',
        'absent' => 'Absent',
        // Devis
        'envoye' => 'Envoyé',
        'accepte' => 'Accepté',
        'refuse' => 'Refusé',
        'converti' => 'Converti',
        // Résultats (contrôle alimentaire)
        'en_attente' => 'En attente',
        'conforme' => 'Conforme',
        'non_conforme' => 'Non conforme',
        // Types de ligne
        'analyse' => 'Analyse',
        'consultation' => 'Consultation',
        'prelevement' => 'Prélèvement',
        'frais' => 'Frais',
        // Payeurs et moyens de paiement
        'patient' => 'Patient',
        'assurance' => 'Assurance',
        'assureur' => 'Assureur',
        'entreprise' => 'Entreprise',
        'particulier' => 'Particulier',
        'especes' => 'Espèces',
        'cheque' => 'Chèque',
        'virement' => 'Virement',
        'mobile_money' => 'Mobile Money',
        'carte' => 'Carte bancaire',
    ];

    /**
     * Libellé français d'un code interne (statut, type, moyen de paiement).
     */
    public static function label(?string $code): string
    {
        if ($code === null || $code === '') {
            return '—';
        }

        $key = strtolower(trim($code));

        return self::LABELS[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }

    /**
     * Unité monétaire affichée à l'écran : « FCFA » pour le XAF.
     */
    public static function currency(?string $code): string
    {
        $code = strtoupper(trim((string) $code));

        return in_array($code, ['', 'XAF', 'FCFA'], true) ? 'FCFA' : $code;
    }
}
