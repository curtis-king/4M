<?php

namespace App\Support;

use App\Models\Client;
use App\Models\CompanySetting;
use App\Rules\NiuRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Champs obligatoires ou facultatifs d'un client, réglables par l'administrateur
 * (doc/champs-clients-configurables.md). Le nom et le type sont toujours exigés.
 */
class ClientFields
{
    public const TYPES = [
        'particulier' => 'Particulier',
        'entreprise' => 'Entreprise',
        'assureur' => 'Assureur',
    ];

    /** Champs configurables : libellé, types de client concernés et format. */
    public const FIELDS = [
        'phone' => ['label' => 'Téléphone', 'types' => ['particulier', 'entreprise', 'assureur'], 'rules' => ['string', 'max:20']],
        'email' => ['label' => 'E-mail', 'types' => ['particulier', 'entreprise', 'assureur'], 'rules' => ['email', 'max:255']],
        'city' => ['label' => 'Ville', 'types' => ['particulier', 'entreprise', 'assureur'], 'rules' => ['string', 'max:100']],
        'address' => ['label' => 'Adresse', 'types' => ['particulier', 'entreprise', 'assureur'], 'rules' => ['string']],
        'niu' => ['label' => 'NIU', 'types' => ['particulier', 'entreprise', 'assureur'], 'rules' => ['string', 'niu']],
        'rccm' => ['label' => 'RCCM', 'types' => ['entreprise', 'assureur'], 'rules' => ['string', 'max:50']],
        'contact_name' => ['label' => 'Nom du contact', 'types' => ['entreprise', 'assureur'], 'rules' => ['string', 'max:255']],
        'contact_phone' => ['label' => 'Téléphone du contact', 'types' => ['entreprise', 'assureur'], 'rules' => ['string', 'max:20']],
        'company_name' => ['label' => "Nom commercial de l'entreprise", 'types' => ['entreprise'], 'rules' => ['string', 'max:255']],
        'company_nif' => ['label' => 'NIF', 'types' => ['entreprise'], 'rules' => ['string', 'max:50']],
        'company_rcs' => ['label' => 'RC', 'types' => ['entreprise'], 'rules' => ['string', 'max:50']],
    ];

    /**
     * Réglage d'origine : seuls le nom et le type sont exigés. NIU, RCCM,
     * e-mail et téléphone restent proposés mais facultatifs — le laboratoire
     * n'a pas toujours de contact direct avec les entreprises assurées
     * (doc/champs-clients-configurables.md § 15).
     */
    public const DEFAULTS = [
        'particulier' => [],
        'entreprise' => [],
        'assureur' => [],
    ];

    public const CITIES = ['Brazzaville', 'Pointe-Noire', 'Dolisie', 'Nkayi', 'Ouésso', 'Impfondo'];

    /** @return array<int, string> */
    public static function fieldsFor(string $type): array
    {
        return array_keys(array_filter(self::FIELDS, fn (array $field) => in_array($type, $field['types'], true)));
    }

    /**
     * Champs obligatoires par type de client.
     *
     * @return array<string, array<int, string>>
     */
    public static function required(): array
    {
        $settings = CompanySetting::current();
        $saved = $settings->client_required_fields;

        if ($settings->getRawOriginal('client_required_fields') !== null && ! is_array($saved)) {
            Log::warning("Réglage des champs clients illisible : le réglage d'origine est appliqué.");
        }

        $required = [];

        foreach (self::DEFAULTS as $type => $default) {
            $fields = is_array($saved) && is_array($saved[$type] ?? null) ? $saved[$type] : $default;
            $required[$type] = array_values(array_intersect(self::fieldsFor($type), $fields));
        }

        return $required;
    }

    /**
     * Règles de validation des champs configurables pour un type de client.
     *
     * Une ancienne fiche reste modifiable : un champ obligatoire déjà vide ne
     * bloque pas, sauf si le type de client change.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(string $type, ?Client $existing = null, string $prefix = ''): array
    {
        $required = self::required()[$type] ?? [];
        $rules = [];

        foreach (self::FIELDS as $field => $definition) {
            $isRequired = in_array($field, $required, true) && ! in_array($field, self::toleratedBlanks($type, $existing), true);

            $rules[$prefix.$field] = [
                $isRequired ? 'required' : 'nullable',
                ...array_map(fn (string $rule) => $rule === 'niu' ? new NiuRule : $rule, $definition['rules']),
            ];
        }

        return $rules;
    }

    /**
     * Champs déjà vides sur une fiche existante dont le type ne change pas.
     *
     * @return array<int, string>
     */
    public static function toleratedBlanks(string $type, ?Client $existing): array
    {
        if ($existing === null || $existing->type !== $type) {
            return [];
        }

        return array_values(array_filter(
            array_keys(self::FIELDS),
            fn (string $field) => self::isBlank($field, $existing->{$field})
        ));
    }

    /** Un téléphone sans chiffre (« - ») équivaut à un champ vide. */
    public static function normalize(Request $request, string $prefix = ''): void
    {
        foreach (['phone', 'contact_phone'] as $field) {
            $value = $request->input($prefix.$field);

            if (is_string($value) && self::isBlank($field, $value)) {
                $request->merge([$prefix.$field => null]);
            }
        }
    }

    /**
     * Noms des champs pour les messages d'erreur.
     *
     * @return array<string, string>
     */
    public static function attributes(string $prefix = ''): array
    {
        $names = [];

        foreach (self::FIELDS as $field => $definition) {
            $label = $definition['label'];
            $names[$prefix.$field] = in_array($label, ['NIU', 'RCCM', 'NIF', 'RC'], true) ? $label : mb_strtolower($label);
        }

        return $names;
    }

    /**
     * Valeurs saisies pour un type de client ; les champs qui ne le concernent
     * pas sont vidés.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, ?string>
     */
    public static function values(string $type, array $validated, string $prefix = ''): array
    {
        $values = [];

        foreach (self::fieldsFor($type) as $field) {
            $value = $validated[$prefix.$field] ?? null;
            $values[$field] = is_string($value) ? trim($value) : $value;
        }

        return $values;
    }

    public static function isBlank(string $field, mixed $value): bool
    {
        $value = trim((string) $value);

        return in_array($field, ['phone', 'contact_phone'], true)
            ? preg_match('/\d/', $value) !== 1
            : $value === '';
    }
}
