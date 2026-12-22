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
        // Facturation d'une visite
        'a_facturer' => 'À facturer',
        'facturee' => 'Facturée',
        'actif' => 'Actif',
        'inactif' => 'Inactif',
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

    /** @var array<string, string> Ton du badge (Design.md § 5.2). */
    private const TONES = [
        'brouillon' => 'neutral',
        'envoyee' => 'info',
        'partiel' => 'warning',
        'payee' => 'success',
        'annulee' => 'danger',
        'a_credit' => 'warning',
        'acompte' => 'warning',
        'impaye' => 'danger',
        'planifiee' => 'info',
        'realisee' => 'success',
        'absent' => 'neutral',
        'envoye' => 'info',
        'accepte' => 'success',
        'refuse' => 'danger',
        'converti' => 'neutral',
        'en_attente' => 'warning',
        'conforme' => 'success',
        'non_conforme' => 'danger',
        'a_facturer' => 'warning',
        'facturee' => 'success',
        'actif' => 'success',
        'inactif' => 'neutral',
    ];

    /**
     * Ton de badge d'un code : success, warning, danger, info, patient ou neutral.
     */
    public static function tone(?string $code): string
    {
        return self::TONES[strtolower(trim((string) $code))] ?? 'neutral';
    }

    /**
     * Montant sans décimale, séparateur de milliers = espace fine insécable,
     * vrai signe moins (Design.md § 5.3).
     */
    public static function money(float|int|string|null $amount): string
    {
        $value = (float) $amount;
        $formatted = number_format(abs($value), 0, ',', "\u{202F}");

        return ($value < 0 ? "\u{2212}\u{202F}" : '').$formatted;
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
