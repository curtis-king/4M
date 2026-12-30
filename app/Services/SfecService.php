<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Support\SfecRecipient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SfecService
{
    protected const PAYMENT_METHOD_MAP = [
        'especes' => 'cash',
        'virement' => 'bank_transfer',
        'mobile_money' => 'mobile_money',
        'cheque' => 'cheque',
        'carte' => 'card',
    ];

    protected const ITEM_TYPE_MAP = [
        'produit' => 'product',
        'service' => 'service',
    ];

    /**
     * Certify an invoice with SFEC. Returns the decoded response data on success.
     *
     * @throws SfecException
     */
    public function certify(Invoice $invoice): array
    {
        if ($reason = $invoice->sfecCertificationBlockReason()) {
            throw new SfecException($reason);
        }

        if ($issues = SfecRecipient::invoiceIssues($invoice)) {
            throw new SfecException(sprintf(
                'Certification impossible : %s pour « %s ». Complétez sa fiche client puis réessayez.',
                implode(', ', $issues),
                $invoice->client?->name ?? $invoice->walk_in_name ?? 'le destinataire'
            ));
        }

        $company = CompanySetting::instance();

        $environment = $company->sfec_environment ?: 'sandbox';
        $apiKey = $environment === 'production' ? $company->sfec_api_key : $company->sfec_api_key_sandbox;

        if (empty($apiKey)) {
            throw new SfecException("Aucune clé API SFEC ({$environment}) configurée dans Paramètres.");
        }

        $baseUrl = $environment === 'production'
            ? 'https://api.sfec.gouv.cg'
            : 'https://sandbox.api.sfec.gouv.cg';

        $payload = $this->buildPayload($invoice);

        try {
            $response = Http::withHeaders([
                'X-API-Key' => $apiKey,
                'Accept' => 'application/json',
            ])->timeout(20)->post("{$baseUrl}/api/v1/invoices", $payload);
        } catch (ConnectionException $e) {
            throw new SfecException("Impossible de contacter le serveur SFEC ({$environment}) : ".$e->getMessage());
        }

        if ($response->failed()) {
            // Une facture déjà certifiée côté SFEC (409) ne doit pas être
            // considérée comme un échec : on récupère la certification
            // existante pour rendre l'opération idempotente.
            if ($response->status() === 409) {
                $existing = $this->fetchCertifiedInvoice($baseUrl, $apiKey, $invoice->number);

                if ($existing !== null) {
                    $mismatch = $this->certificationMismatch($existing, $payload);

                    if ($mismatch !== null) {
                        Log::warning('Conflit de numéro de facture SFEC : facture distante différente', [
                            'invoice' => $invoice->number,
                            'differences' => $mismatch,
                        ]);

                        throw new SfecException(
                            "Le numéro de facture {$invoice->number} est déjà utilisé dans la facturation SFEC par une autre facture ({$mismatch}). "
                            .'La facture locale n\'a pas été marquée certifiée : attribuez-lui un nouveau numéro.'
                        );
                    }

                    return $this->extractCertification($existing, $invoice->number);
                }
            }

            if ($invoice->isCreditNote() && ($hint = $this->creditNoteRefusal($response->status()))) {
                throw new SfecException($hint.' Détail SFEC : '.$this->formatError($response->status(), $response->json()));
            }

            throw new SfecException($this->formatError($response->status(), $response->json()));
        }

        $data = $response->json() ?? [];

        if (! empty($data['warnings'])) {
            Log::warning('Avertissements de certification SFEC', [
                'invoice' => $invoice->number,
                'warnings' => $data['warnings'],
            ]);
        }

        return $data;
    }

    /**
     * Récupère la facture certifiée déjà existante (reprise après 409).
     * Retourne les données brutes SFEC pour pouvoir vérifier qu'elles
     * correspondent bien à la facture locale avant de reprendre la certification.
     */
    protected function fetchCertifiedInvoice(string $baseUrl, string $apiKey, string $invoiceNumber): ?array
    {
        try {
            $response = Http::withHeaders([
                'X-API-Key' => $apiKey,
                'Accept' => 'application/json',
            ])->timeout(20)->get("{$baseUrl}/api/v1/invoices/".rawurlencode($invoiceNumber));
        } catch (ConnectionException $e) {
            return null;
        }

        if ($response->failed()) {
            return null;
        }

        $data = $response->json();

        if (! is_array($data) || ($data['certification_status'] ?? null) !== 'certified') {
            return null;
        }

        return $data;
    }

    /**
     * Transforme la réponse GET SFEC en données de certification locales.
     */
    protected function extractCertification(array $data, string $invoiceNumber): array
    {
        return [
            'certification_number' => $data['certification_signature'] ?? null,
            'signature' => $data['certification_signature'] ?? null,
            'short_signature' => $data['certification_short_signature'] ?? null,
            'identifier' => $data['certification_short_signature'] ?? null,
            'invoice_number' => $data['invoice_number'] ?? $invoiceNumber,
            'certification_date' => $data['certification_date'] ?? null,
            'qr_code' => $data['certification_qr_code'] ?? null,
        ];
    }

    /**
     * Compare la facture distante SFEC au payload local. Retourne null si
     * c'est bien la même facture (reprise idempotente), sinon un résumé
     * des différences.
     */
    protected function certificationMismatch(array $remote, array $payload): ?string
    {
        $differences = [];

        if (isset($remote['invoice_number'])
            && (string) $remote['invoice_number'] !== (string) $payload['invoice_id']) {
            $differences[] = "numéro {$remote['invoice_number']}";
        }

        $remoteName = $this->normalizeComparable($remote['buyer_name'] ?? null);
        $localName = $this->normalizeComparable($payload['recipient_name'] ?? null);

        if ($remoteName !== null && $localName !== null && $remoteName !== $localName) {
            $differences[] = "acheteur {$remote['buyer_name']}";
        }

        $remoteNiu = $this->normalizeNiu($remote['buyer_niu'] ?? null);
        $localNiu = $this->normalizeNiu($payload['recipient_niu'] ?? null);

        if ($remoteNiu !== $localNiu) {
            $differences[] = sprintf(
                'NIU acheteur %s au lieu de %s',
                $remoteNiu ?? 'absent',
                $localNiu ?? 'absent'
            );
        }

        if (isset($remote['total_ttc']) && $remote['total_ttc'] !== null) {
            $remoteTotal = round((float) $remote['total_ttc'], 2);
            $localTotal = round((float) $payload['total_amount'], 2);

            if (abs($remoteTotal - $localTotal) > 0.01) {
                $differences[] = sprintf(
                    'total TTC %s au lieu de %s',
                    number_format($remoteTotal, 2, '.', ''),
                    number_format($localTotal, 2, '.', '')
                );
            }
        }

        if (isset($remote['item_count']) && (int) $remote['item_count'] !== count($payload['items'])) {
            $differences[] = sprintf(
                '%d ligne(s) au lieu de %d',
                (int) $remote['item_count'],
                count($payload['items'])
            );
        }

        return $differences ? implode(', ', $differences) : null;
    }

    protected function normalizeComparable($value): ?string
    {
        $value = $this->cleanString($value);

        if ($value === null) {
            return null;
        }

        return Str::lower(preg_replace('/\s+/u', ' ', $value));
    }

    protected function buildPayload(Invoice $invoice): array
    {
        $rate = (float) $invoice->tax_rate;

        if (! in_array($rate, [0.0, 5.0, 18.0], true)) {
            throw new SfecException("Taux de TVA {$rate} % non pris en charge par la certification SFEC (0, 5 ou 18 %).");
        }

        $lines = [];
        $subtotal = 0.0;
        $totalLineDiscount = 0.0;

        foreach ($invoice->items as $item) {
            $quantity = $invoice->is_statement
                ? max(1.0, (float) $item->quantity)
                : (float) $item->quantity;
            $unitPrice = (float) $item->unit_price;
            $lineSubtotal = round($quantity * $unitPrice, 2);

            $commercialDiscount = round(min(max((float) $item->discount_amount, 0.0), $lineSubtotal), 2);
            $coverageDiscount = round(
                min(max((float) $item->coverage_discount_amount, 0.0), max(0, $lineSubtotal - $commercialDiscount)),
                2
            );

            // Compatibilité avec l'ancien modèle de relevé : la part assureur
            // était stockée comme prix unitaire, sans remise de prise en charge.
            if ($invoice->is_statement
                && $item->coverage_discount_rate === null
                && $coverageDiscount <= 0
                && (float) $item->insurance_part > 0
                && (float) $item->insurance_part < round($lineSubtotal - $commercialDiscount, 2)) {
                $coverageDiscount = round(
                    max(0.0, $lineSubtotal - $commercialDiscount - (float) $item->insurance_part),
                    2
                );
            }

            $lineDiscount = round(min($lineSubtotal, $commercialDiscount + $coverageDiscount), 2);

            if ($quantity < 1) {
                throw new SfecException(sprintf(
                    'La ligne « %s » a une quantité de %s : la facturation SFEC exige une quantité minimale de 1.',
                    $item->description,
                    $quantity
                ));
            }

            if ($unitPrice < 1) {
                throw new SfecException(sprintf(
                    'La ligne « %s » a un prix unitaire de %s : la facturation SFEC exige un prix unitaire minimal de 1.',
                    $item->description,
                    $unitPrice
                ));
            }

            $lineNet = round($lineSubtotal - $lineDiscount, 2);

            $lines[] = [
                'item' => $item,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => $lineNet,
                'line_discount' => $lineDiscount,
            ];

            $subtotal = round($subtotal + $lineNet, 2);
            $totalLineDiscount = round($totalLineDiscount + $lineDiscount, 2);
        }

        if (empty($lines)) {
            throw new SfecException('Impossible de certifier une facture sans ligne.');
        }

        $discountAmount = round(min(max((float) $invoice->discount_amount, 0.0), $subtotal), 2);
        $afterDiscountTotal = round($subtotal - $discountAmount, 2);

        // La remise globale doit être répercutée sur chaque ligne : sans cela,
        // la somme des TTC de ligne ne correspond plus au total de la facture.
        $discountShares = $this->allocate($discountAmount, array_column($lines, 'subtotal'));

        $allocatedAfterDiscount = 0.0;
        $lastIndex = count($lines) - 1;

        foreach ($lines as $i => $line) {
            if ($i === $lastIndex) {
                $afterDiscount = round($afterDiscountTotal - $allocatedAfterDiscount, 2);
            } else {
                $afterDiscount = round($line['subtotal'] - $discountShares[$i], 2);
                $allocatedAfterDiscount = round($allocatedAfterDiscount + $afterDiscount, 2);
            }

            $lines[$i]['after_discount'] = max(0.0, $afterDiscount);
        }

        $taxAmount = round($afterDiscountTotal * ($rate / 100), 2);
        $taxShares = $this->allocate($taxAmount, array_column($lines, 'after_discount'));

        $formattedItems = [];
        $taxT = 0.0;
        $taxR = 0.0;

        foreach ($lines as $i => $line) {
            $itemTax = $taxShares[$i];
            $netAmount = round($line['after_discount'] + $itemTax, 2);

            if ($rate === 5.0) {
                $taxR = round($taxR + $itemTax, 2);
            } elseif ($rate === 18.0) {
                $taxT = round($taxT + $itemTax, 2);
            }

            $formattedItems[] = [
                'designation' => (string) $line['item']->description,
                'type' => self::ITEM_TYPE_MAP[$line['item']->item_type] ?? 'service',
                'unit_price' => $line['unit_price'],
                'quantity' => $line['quantity'],
                'subtotal' => $line['subtotal'],
                'discount_amount' => $line['line_discount'],
                'amount_after_discount' => $line['after_discount'],
                'net_amount' => $netAmount,
                'tax_rate' => (string) (int) $rate,
                'tax_amount' => $itemTax,
                'total_amount' => $netAmount,
                'classification_code' => $this->cleanString($line['item']->classification_code),
            ];
        }

        $exempt = $rate === 0.0 ? $afterDiscountTotal : 0.0;
        $totalAmount = round($afterDiscountTotal + $taxAmount, 2);

        // Le montant dû transmis à SFEC est le net à payer de la facture,
        // jamais le reste à payer après règlements.
        $amountDue = $totalAmount;

        $client = $invoice->client;
        $lastPayment = $invoice->payments->sortByDesc('payment_date')->first();

        $recipientNiu = $client ? $this->normalizeNiu($client->niu) : null;

        if ($invoice->recipient_type === 'business' && ! $recipientNiu) {
            $who = $client?->name ?? 'le destinataire';
            throw new SfecException(
                "NIU manquant pour la certification : la fiche de « {$who} » (destinataire professionnel) ne contient aucun NIU valide (16 ou 17 caractères commençant par M ou P). "
                .'Renseignez-le depuis la fiche client puis réessayez.'
            );
        }

        $recipientName = $client
            ? $this->cleanString($client->name)
            : $this->cleanString($invoice->walk_in_name);
        $recipientName = $this->limit($recipientName ?: 'Client de passage', 100);

        $recipientEmail = $client ? SfecRecipient::usable('email', $client->email) : null;

        $currency = strtoupper((string) ($invoice->currency ?: 'XAF'));

        if (! in_array($currency, ['XAF', 'USD', 'EUR'], true)) {
            throw new SfecException("Devise « {$currency} » non prise en charge par la certification SFEC (XAF, USD ou EUR).");
        }

        $payload = [
            'invoice_id' => $invoice->number,
            'invoice_type' => 'salesInvoice',
            'invoice_subject' => $this->limit($this->cleanString($invoice->subject), 100),
            'recipient_type' => $invoice->recipient_type,
            'recipient_name' => $recipientName,
            'recipient_niu' => $recipientNiu,
            'recipient_rccm' => $client ? $this->limit($this->cleanString($client->rccm), 20) : null,
            'recipient_address' => $client ? $this->limit($this->cleanString($client->address), 250) : null,
            'recipient_phone' => $client ? $this->normalizePhone($client->phone) : null,
            'recipient_email' => $recipientEmail,
            'is_recipient_taxable' => (bool) ($client->is_taxable ?? false),
            'invoice_due_date' => optional($invoice->due_date)->toIso8601String(),
            'notes' => $this->limit($this->cleanString($invoice->notes), 500),
            // Total avant toute remise : la facture certifiée doit se lire
            // « total − remises = net à payer ». Les lignes, elles, portent
            // un sous-total remise déduite, comme l'exige la spécification.
            'subtotal' => round($subtotal + $totalLineDiscount, 2),
            'total_tax_t_amount' => $taxT,
            'total_tax_r_amount' => $taxR,
            'total_exempt_amount' => $exempt,
            'total_tax_amount' => $taxAmount,
            'discount_amount' => $discountAmount,
            'total_line_discount_amount' => $totalLineDiscount,
            'additional_cent_tax' => 0,
            'electronic_stamp_duty' => 0,
            'total_amount' => $totalAmount,
            'amount_due' => $amountDue,
            'currency' => $currency,
            'payment_method' => $lastPayment ? (self::PAYMENT_METHOD_MAP[$lastPayment->method] ?? null) : null,
            'payment_reference' => $lastPayment ? $this->limit($this->cleanString($lastPayment->reference), 100) : null,
            'payment_date' => $lastPayment ? optional($lastPayment->payment_date)->toIso8601String() : null,
            'items' => $formattedItems,
        ];

        if ($invoice->isCreditNote()) {
            $payload = $this->withCreditNoteReference($invoice, $payload);
        }

        $this->assertPayloadConsistency($payload);

        return $payload;
    }

    /**
     * Vérifie la cohérence arithmétique du payload avant l'envoi à SFEC.
     * Une incohérence (régression, arrondi, donnée corrompue) doit bloquer
     * la certification plutôt que produire un document fiscal faux.
     *
     * @throws SfecException
     */
    protected function assertPayloadConsistency(array $payload): void
    {
        $sum = fn (string $key): float => round(array_sum(array_column($payload['items'], $key)), 2);

        $afterLineDiscounts = round($payload['subtotal'] - $payload['total_line_discount_amount'], 2);

        $checks = [
            'somme des remises de ligne ≠ total des remises de ligne' => [
                $sum('discount_amount'),
                $payload['total_line_discount_amount'],
            ],
            'somme des sous-totaux ≠ sous-total facture − remises de ligne' => [$sum('subtotal'), $afterLineDiscounts],
            'somme des montants après remise ≠ sous-total − remises' => [
                $sum('amount_after_discount'),
                round($afterLineDiscounts - $payload['discount_amount'], 2),
            ],
            'somme des TVA de ligne ≠ TVA totale' => [$sum('tax_amount'), $payload['total_tax_amount']],
            'somme des nets de ligne ≠ total facture' => [$sum('net_amount'), $payload['total_amount']],
            'total ≠ sous-total − remises + taxes + centimes + timbre' => [
                $payload['total_amount'],
                round(
                    $afterLineDiscounts - $payload['discount_amount']
                    + $payload['total_tax_amount']
                    + $payload['additional_cent_tax']
                    + $payload['electronic_stamp_duty'],
                    2
                ),
            ],
        ];

        foreach ($checks as $label => [$actual, $expected]) {
            if (abs($actual - $expected) > 0.01) {
                throw new SfecException(sprintf(
                    'Incohérence des montants avant certification SFEC (%s) : %s ≠ %s.',
                    $label,
                    $actual,
                    $expected
                ));
            }
        }
    }

    protected function cleanString($value): ?string
    {
        if (is_null($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    protected function limit(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        return Str::length($value) > $max ? Str::substr($value, 0, $max) : $value;
    }

    /**
     * Répartit un montant au prorata de poids, au centime près.
     * Le dernier poids positif absorbe le reste pour que la somme soit exacte.
     *
     * @param  array<int, float>  $weights
     * @return array<int, float>
     */
    protected function allocate(float $total, array $weights): array
    {
        $shares = array_fill(0, count($weights), 0.0);

        if ($total <= 0 || empty($weights)) {
            return $shares;
        }

        $positive = [];

        foreach ($weights as $i => $weight) {
            if ((float) $weight > 0) {
                $positive[] = $i;
            }
        }

        if (empty($positive)) {
            return $shares;
        }

        $sum = 0.0;
        foreach ($positive as $i) {
            $sum += (float) $weights[$i];
        }

        $last = end($positive);
        $allocated = 0.0;

        foreach ($positive as $i) {
            if ($i === $last) {
                $share = round($total - $allocated, 2);
            } else {
                $share = round($total * ((float) $weights[$i] / $sum), 2);
                $allocated = round($allocated + $share, 2);
            }

            $shares[$i] = max(0.0, $share);
        }

        return $shares;
    }

    protected function normalizeNiu($value): ?string
    {
        return SfecRecipient::usable('niu', $value);
    }

    protected function normalizePhone($value): ?string
    {
        $phone = SfecRecipient::usable('phone', $value);

        if (! $phone) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $phone);

        // National format: 06/05/04 XXXXXXX → +2420XXXXXXXX
        if (preg_match('/^0([456]\d{7})$/', $digits)) {
            return '+242'.$digits;
        }

        // Local with 242 prefix: 242069990011 → +242069990011
        if (preg_match('/^242(0[456]\d{7})$/', $digits, $m)) {
            return '+242'.$m[1];
        }

        return $phone;
    }

    /**
     * Avoir (doc/avoirs.md) : type creditNote et référence à la facture
     * d'origine certifiée. SFEC n'accepte qu'un avoir par facture.
     */
    protected function withCreditNoteReference(Invoice $invoice, array $payload): array
    {
        $origin = $invoice->relationLoaded('creditedInvoice') ? $invoice->creditedInvoice : $invoice->creditedInvoice()->first();

        if (! $origin?->sfec_certified || ! $origin->sfec_certification_number) {
            throw new SfecException('La facture d\'origine de cet avoir n\'est pas certifiée SFEC.');
        }

        return array_merge($payload, [
            'invoice_type' => 'creditNote',
            // Numéro de la facture d'origine tel qu'envoyé à SFEC (invoice_id).
            'reference_invoice_id' => $origin->number,
            'external_credit_note_number' => $invoice->number,
            'original_sfec_invoice_number' => $origin->sfec_certification_number,
            // Un avoir ne reçoit pas de paiement.
            'payment_method' => null,
            'payment_reference' => null,
            'payment_date' => null,
        ]);
    }

    /** Explication en clair des refus SFEC propres aux avoirs. */
    protected function creditNoteRefusal(int $status): ?string
    {
        return match ($status) {
            404 => 'SFEC ne retrouve pas la facture d\'origine de cet avoir.',
            409 => 'SFEC refuse l\'avoir : la facture d\'origine a déjà un avoir certifié (un seul avoir par facture).',
            400 => 'SFEC refuse l\'avoir : la facture d\'origine n\'est pas certifiée ou est elle-même un avoir, ou des données sont invalides.',
            default => null,
        };
    }

    protected function formatError(int $status, ?array $body): string
    {
        $prefix = match ($status) {
            400 => 'Données invalides',
            401 => 'Clé API SFEC invalide ou inactive',
            404 => 'Facture introuvable côté SFEC',
            409 => 'Facture déjà certifiée côté SFEC',
            422 => 'Erreur de validation métier',
            429 => 'Quota de requêtes SFEC dépassé',
            default => "Erreur SFEC ({$status})",
        };

        $messages = [];

        // Format documenté des erreurs de validation : une liste de
        // { field, code, message } (et des warnings non bloquants).
        foreach (['errors', 'warnings'] as $key) {
            $issues = $body[$key] ?? null;

            if (! is_array($issues)) {
                continue;
            }

            foreach ($issues as $issue) {
                if (is_array($issue) && isset($issue['message'])) {
                    $field = $issue['field'] ?? null;
                    $messages[] = $field ? "{$field}: {$issue['message']}" : (string) $issue['message'];
                } elseif (is_string($issue)) {
                    $messages[] = $issue;
                } elseif (is_array($issue)) {
                    $messages[] = implode('; ', array_filter($issue, 'is_scalar'));
                }
            }
        }

        foreach (['error', 'fail', 'message', 'detail', 'details', 'validation'] as $key) {
            $value = $body[$key] ?? null;

            if (empty($value)) {
                continue;
            }

            if (is_array($value)) {
                foreach ($value as $field => $errs) {
                    if (is_string($field)) {
                        $messages[] = $field.': '.(is_array($errs) ? implode('; ', array_filter($errs, 'is_scalar')) : (string) $errs);
                    } elseif (is_array($errs)) {
                        $messages[] = implode('; ', array_filter($errs, 'is_scalar'));
                    } else {
                        $messages[] = (string) $errs;
                    }
                }
            } else {
                $messages[] = (string) $value;
            }
        }

        $messages = array_values(array_unique(array_filter($messages)));

        return $messages ? "{$prefix} : ".implode(' | ', $messages) : $prefix;
    }
}
