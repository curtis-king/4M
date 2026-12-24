<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\Client;
use App\Models\Visit;

/**
 * Assuré (ou employé) d'une visite, pour filtrer et regrouper sans confondre
 * les homonymes (doc/facturation-flexible.md § 4.2).
 */
final readonly class VisitBeneficiary
{
    /**
     * @param  string  $key  Groupe de la visite dans une facture ou un relevé.
     * @param  array<string, string>  $options  Choix du filtre qui retiennent cette visite (clé => libellé).
     */
    private function __construct(
        public string $key,
        public string $label,
        public array $options,
        public bool $collective = false,
    ) {}

    public static function of(?Visit $visit, ?Client $client): self
    {
        $clientId = $visit?->client_id ?? $client?->id ?? 0;
        $agents = $visit?->agents ?? collect();

        // Ancien mode : plusieurs employés sur une même visite, montant indivisible.
        if ($agents->count() > 1) {
            $options = $agents->mapWithKeys(fn (Agent $agent) => ['agent:'.$agent->id => self::agentLabel($agent)])->all();

            return new self('collective:'.$clientId, 'Visite collective', $options, true);
        }

        if ($agent = $agents->first() ?? $visit?->agent) {
            return self::single('agent:'.$agent->id, self::agentLabel($agent));
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $visit?->beneficiary_name));

        if ($name !== '') {
            return self::single('name:'.$clientId.':'.mb_strtolower($name), $name.' (nom libre)');
        }

        return self::single('client:'.$clientId, $visit?->client?->name ?? $client?->name ?? 'Client');
    }

    private static function single(string $key, string $label): self
    {
        return new self($key, $label, [$key => $label]);
    }

    private static function agentLabel(Agent $agent): string
    {
        return $agent->name.($agent->matricule ? ' ('.$agent->matricule.')' : '');
    }
}
