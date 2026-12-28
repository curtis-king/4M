<?php

namespace App\Support;

use App\Models\CompanySetting;
use App\Models\Invoice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Modèle d'impression d'un type de facture : désignations, éléments masqués et
 * blocs (doc/modeles-factures-configurables.md).
 *
 * Seule la présentation est réglable. Les montants viennent toujours de la
 * facture, et les blocs obligatoires ne peuvent pas être retirés.
 */
class InvoiceTemplate
{
    public const TYPES = [
        'assureur' => ['label' => 'Facture de vente', 'description' => 'Factures adressées à un assureur.', 'family' => 'periodic'],
        'entreprise' => ['label' => 'Facture entreprise', 'description' => "Factures d'une période adressées à une entreprise.", 'family' => 'periodic'],
        'patient' => ['label' => 'Facture patient', 'description' => 'Factures de visite remises au patient.', 'family' => 'detail'],
        'simple' => ['label' => 'Facture simple', 'description' => 'Autres factures, dont le contrôle alimentaire.', 'family' => 'detail'],
        'releve' => ['label' => 'Relevé des prestations', 'description' => 'Relevé imprimé quand tout est déjà facturé.', 'family' => 'periodic'],
    ];

    /**
     * Blocs, dans leur ordre d'origine. « locked » : ne peut pas être retiré ;
     * « default » : présent sans réglage ; « multiple » : ajoutable plusieurs fois.
     */
    public const BLOCKS = [
        'meta' => ['label' => 'Date et référence', 'locked' => true],
        'parties' => ['label' => 'Client et références de facturation', 'locked' => true],
        'object' => ['label' => 'Objet de la facture'],
        'items' => ['label' => 'Tableau des prestations', 'locked' => true],
        'totals' => ['label' => 'Totaux', 'locked' => true],
        'ticket' => ['label' => 'Situation du ticket modérateur (part patient)', 'default' => false, 'family' => 'periodic'],
        'sfec' => ['label' => 'Certification SFEC', 'locked' => true],
        'footer' => ['label' => 'Paiement et signature'],
        'text' => ['label' => 'Texte libre', 'default' => false, 'multiple' => true],
        'separator' => ['label' => 'Ligne de séparation', 'default' => false, 'multiple' => true],
    ];

    /** Colonnes et éléments que l'on peut masquer. */
    public const ELEMENTS = [
        'col_date' => ['label' => 'Colonne « Date »', 'family' => 'periodic'],
        'col_rate' => ['label' => 'Colonne « Couverture »', 'family' => 'periodic'],
        'col_deposit' => ['label' => 'Colonne « Acompte (part patient) »', 'family' => 'periodic'],
        'ticket_status' => ['label' => 'Mention Payé / Partiel / Impayé sur chaque ligne', 'family' => 'periodic'],
        'deposit_line' => ['label' => "Ligne « Acompte » sous le sous-total de l'entreprise", 'family' => 'periodic'],
        'col_discount' => ['label' => 'Colonne « Remise »', 'family' => 'detail'],
        'col_coverage' => ['label' => 'Colonne « Prise en charge »', 'family' => 'detail'],
        'badge' => ['label' => 'Caducée en haut à droite'],
        'voucher' => ['label' => 'Bon / Référence'],
        'payment_state' => ['label' => 'État du paiement'],
        'iso' => ['label' => 'Logo ISO 9001'],
        'payment' => ['label' => 'Mode de paiement'],
        'notice' => ['label' => 'Mention sous le mode de paiement', 'family' => 'periodic'],
        'notes' => ['label' => 'Observations'],
        'print_ip' => ['label' => "Adresse IP d'impression"],
        'signature' => ['label' => 'Signature et cachet'],
    ];

    /** Désignations : groupe, texte d'origine, textes propres à un type, longueur. */
    public const LABELS = [
        'title' => ['group' => 'En-tête', 'text' => 'FACTURE', 'types' => [
            'assureur' => 'FACTURE DE VENTE', 'entreprise' => 'FACTURE ENTREPRISE',
            'patient' => 'FACTURE PATIENT', 'releve' => 'RELEVÉ DES PRESTATIONS',
        ]],
        'title_food' => ['group' => 'En-tête', 'text' => 'FACTURE — CONTRÔLE ALIMENTAIRE', 'only' => ['simple']],
        'date' => ['group' => 'En-tête', 'text' => 'Date'],
        'voucher' => ['group' => 'En-tête', 'text' => 'Bon / Référence'],
        'payment_state' => ['group' => 'En-tête', 'text' => 'État du paiement'],
        'references' => ['group' => 'En-tête', 'text' => 'Références de facturation'],
        'number' => ['group' => 'En-tête', 'text' => 'N° facture'],
        'object' => ['group' => 'En-tête', 'text' => 'Objet / prestation de services :', 'types' => ['patient' => 'Objet :', 'simple' => 'Objet :']],

        'col_assured' => ['group' => 'Tableau', 'text' => 'Assuré', 'family' => 'periodic'],
        'col_service' => ['group' => 'Tableau', 'text' => 'Prestation de services', 'family' => 'periodic'],
        'col_date' => ['group' => 'Tableau', 'text' => 'Date', 'family' => 'periodic'],
        'col_amount' => ['group' => 'Tableau', 'text' => 'Montant', 'family' => 'periodic'],
        'col_rate' => ['group' => 'Tableau', 'text' => 'Couv.', 'family' => 'periodic'],
        'col_deposit' => ['group' => 'Tableau', 'text' => 'Acompte (part patient)', 'family' => 'periodic'],
        'col_net' => ['group' => 'Tableau', 'text' => 'Net (part assureur)', 'family' => 'periodic'],
        'subtotal' => ['group' => 'Tableau', 'text' => 'Sous-total', 'family' => 'periodic'],
        'unit' => ['group' => 'Tableau', 'text' => 'prestation(s) de services', 'family' => 'periodic'],
        'col_designation' => ['group' => 'Tableau', 'text' => 'Désignation', 'family' => 'detail'],
        'col_quantity' => ['group' => 'Tableau', 'text' => 'Qté', 'family' => 'detail'],
        'col_unit_price' => ['group' => 'Tableau', 'text' => 'P.U.', 'family' => 'detail'],
        'col_discount' => ['group' => 'Tableau', 'text' => 'Remise', 'family' => 'detail'],
        'col_coverage' => ['group' => 'Tableau', 'text' => 'Prise en charge', 'family' => 'detail'],
        'col_total' => ['group' => 'Tableau', 'text' => 'P.T.', 'family' => 'detail'],

        'total_amount' => ['group' => 'Totaux', 'text' => 'Montant', 'family' => 'periodic'],
        'total_deposit' => ['group' => 'Totaux', 'text' => 'Acompte (part patient)', 'family' => 'periodic'],
        'total_insurer' => ['group' => 'Totaux', 'text' => 'Part assureur', 'family' => 'periodic'],
        'total_negotiated' => ['group' => 'Totaux', 'text' => 'Remise négociée', 'family' => 'periodic'],
        'total_subtotal' => ['group' => 'Totaux', 'text' => 'Sous-total HT', 'family' => 'detail'],
        'total_coverage' => ['group' => 'Totaux', 'text' => 'Remise prise en charge', 'family' => 'detail'],
        'total_discount' => ['group' => 'Totaux', 'text' => 'Remise', 'family' => 'detail'],
        'total_tax' => ['group' => 'Totaux', 'text' => 'TVA', 'family' => 'detail'],
        'total_insurance' => ['group' => 'Totaux', 'text' => 'Assurance', 'family' => 'detail'],
        'total_patient' => ['group' => 'Totaux', 'text' => 'Part patient — Ticket modérateur', 'family' => 'detail'],
        'total_paid' => ['group' => 'Totaux', 'text' => 'Déjà payé'],
        'total_remaining' => ['group' => 'Totaux', 'text' => 'Reste à payer'],
        'total_due' => ['group' => 'Totaux', 'text' => 'NET À PAYER', 'types' => [
            'patient' => 'TOTAL TTC', 'simple' => 'TOTAL TTC', 'releve' => 'TOTAL DÉJÀ FACTURÉ',
        ]],

        'ticket_title' => ['group' => 'Ticket modérateur', 'text' => 'Situation du ticket modérateur (part patient)', 'family' => 'periodic'],
        'ticket_due' => ['group' => 'Ticket modérateur', 'text' => 'Ticket dû', 'family' => 'periodic'],
        'ticket_paid' => ['group' => 'Ticket modérateur', 'text' => 'Encaissé', 'family' => 'periodic'],
        'ticket_remaining' => ['group' => 'Ticket modérateur', 'text' => 'Reste à encaisser', 'family' => 'periodic'],
        'ticket_count' => ['group' => 'Ticket modérateur', 'text' => 'Payé / Partiel / Impayé', 'family' => 'periodic'],

        'payment_title' => ['group' => 'Bas de page', 'text' => 'Mode de paiement :'],
        'payment_text' => ['group' => 'Bas de page', 'text' => 'Espèces, chèque ou virement bancaire.', 'max' => 300],
        'notice' => ['group' => 'Bas de page', 'text' => 'Montants des prestations de services avant la remise négociée éventuelle appliquée à la facture et sans tenir compte des règlements.', 'max' => 300, 'family' => 'periodic'],
        'notes' => ['group' => 'Bas de page', 'text' => 'Observations :'],
        'signature_by' => ['group' => 'Bas de page', 'text' => 'Le service comptabilité'],
        'signature_text' => ['group' => 'Bas de page', 'text' => 'Signature et cachet'],
    ];

    public const MAX_LABEL = 80;

    public const MAX_BODY = 1000;

    public const MAX_BLOCKS = 25;

    /** @param array{labels: array<string, string>, hidden: array<int, string>, blocks: array<int, array<string, mixed>>} $config */
    private function __construct(public readonly string $type, private array $config) {}

    /** Modèle en vigueur pour un type. */
    public static function for(string $type): self
    {
        $templates = CompanySetting::current()->invoice_templates;

        if ($templates !== null && ! is_array($templates)) {
            Log::warning("Modèles de factures illisibles : modèle d'origine appliqué.");
            $templates = null;
        }

        return self::make($type, $templates[$type] ?? null);
    }

    /**
     * Modèle d'une facture. Une facture certifiée garde celui de sa
     * certification ; certifiée avant les modèles, elle garde celui d'origine.
     */
    public static function forInvoice(Invoice $invoice): self
    {
        if (! $invoice->sfec_certified) {
            return self::for(self::typeFor($invoice));
        }

        $snapshot = $invoice->print_template;
        // Le type figé prime : celui du client a pu changer depuis.
        $type = is_array($snapshot) ? ($snapshot['type'] ?? null) : null;

        return self::make(is_string($type) && isset(self::TYPES[$type]) ? $type : self::typeFor($invoice), $snapshot);
    }

    public static function typeFor(Invoice $invoice): string
    {
        return match (true) {
            (bool) $invoice->is_statement => $invoice->client?->type === 'assureur' ? 'assureur' : 'entreprise',
            ! $invoice->is_controle_alimentaire && $invoice->isVisitInvoice() => 'patient',
            default => 'simple',
        };
    }

    /** Construit un modèle sûr, quelle que soit la configuration reçue. */
    public static function make(string $type, mixed $config): self
    {
        $config = is_array($config) ? $config : [];

        return new self($type, [
            'labels' => self::cleanLabels($type, $config['labels'] ?? []),
            'hidden' => array_values(array_intersect(array_keys(self::elementsFor($type)), array_filter((array) ($config['hidden'] ?? []), 'is_string'))),
            'blocks' => self::cleanBlocks($type, $config['blocks'] ?? null),
        ]);
    }

    /** Désignation réglée, à défaut le texte propre à la vue, à défaut celui d'origine. */
    public function label(string $key, ?string $default = null): string
    {
        return $this->config['labels'][$key] ?? $default ?? self::defaultLabel($this->type, $key);
    }

    public function shows(string $element): bool
    {
        return ! in_array($element, $this->config['hidden'], true);
    }

    /** @return array<int, array<string, mixed>> */
    public function blocks(): array
    {
        return $this->config['blocks'];
    }

    public function has(string $block): bool
    {
        return in_array($block, array_column($this->config['blocks'], 'type'), true);
    }

    /** @return array{labels: array<string, string>, hidden: array<int, string>, blocks: array<int, array<string, mixed>>} */
    public function toArray(): array
    {
        return $this->config;
    }

    /** Modèle à figer sur une facture certifiée, avec son type. */
    public function snapshot(): array
    {
        return ['type' => $this->type] + $this->config;
    }

    public static function defaultLabel(string $type, string $key): string
    {
        return self::LABELS[$key]['types'][$type] ?? self::LABELS[$key]['text'];
    }

    /** @return array<string, array<string, mixed>> */
    public static function labelsFor(string $type): array
    {
        return array_filter(self::LABELS, fn (array $label) => self::applies($type, $label)
            && in_array($type, $label['only'] ?? [$type], true));
    }

    /** @return array<string, array<string, mixed>> */
    public static function elementsFor(string $type): array
    {
        return array_filter(self::ELEMENTS, fn (array $element) => self::applies($type, $element));
    }

    /** @return array<string, array<string, mixed>> */
    public static function blocksFor(string $type): array
    {
        return array_filter(self::BLOCKS, fn (array $block) => self::applies($type, $block));
    }

    private static function applies(string $type, array $definition): bool
    {
        return ($definition['family'] ?? self::TYPES[$type]['family']) === self::TYPES[$type]['family'];
    }

    /** Seuls les écarts avec les textes d'origine sont conservés. */
    private static function cleanLabels(string $type, mixed $labels): array
    {
        $clean = [];

        foreach (self::labelsFor($type) as $key => $definition) {
            $text = is_array($labels) && is_string($labels[$key] ?? null) ? trim($labels[$key]) : '';

            if ($text !== '' && $text !== self::defaultLabel($type, $key)) {
                $clean[$key] = Str::limit($text, $definition['max'] ?? self::MAX_LABEL, '');
            }
        }

        return $clean;
    }

    private static function text(mixed $value, int $max): string
    {
        return is_string($value) ? Str::limit(trim($value), $max, '') : '';
    }

    private static function cleanBlocks(string $type, mixed $blocks): array
    {
        $catalog = self::blocksFor($type);

        if (! is_array($blocks)) {
            return array_values(array_map(
                fn (string $key) => ['type' => $key],
                array_keys(array_filter($catalog, fn (array $block) => $block['default'] ?? true))
            ));
        }

        $clean = [];
        $seen = [];

        foreach ($blocks as $block) {
            $key = is_array($block) ? ($block['type'] ?? null) : null;

            if (! is_string($key) || ! isset($catalog[$key]) || isset($seen[$key])) {
                continue;
            }

            if (! ($catalog[$key]['multiple'] ?? false)) {
                $seen[$key] = true;
            }

            $clean[] = $key !== 'text' ? ['type' => $key] : [
                'type' => 'text',
                'title' => self::text($block['title'] ?? null, self::MAX_LABEL),
                'body' => self::text($block['body'] ?? null, self::MAX_BODY),
                'align' => in_array($block['align'] ?? null, ['left', 'center', 'right'], true) ? $block['align'] : 'left',
                'boxed' => (bool) ($block['boxed'] ?? false),
            ];
        }

        // Un bloc obligatoire absent est toujours rétabli.
        foreach ($catalog as $key => $definition) {
            if (($definition['locked'] ?? false) && ! isset($seen[$key])) {
                $clean[] = ['type' => $key];
            }
        }

        return $clean;
    }
}
