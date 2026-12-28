<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class CompanySetting extends Model
{
    use Auditable;

    public const DEFAULT_APP_NAME = '4M Santé';

    public const DEFAULT_APP_TAGLINE = 'Diagnostic & expertise';

    public const DEFAULT_NAME = "CENTRE 4M DE SANTE DU DIAGNOSTIC ET DE L'EXPERTISE";

    /** Disque privé : le logo est servi par la route identity.logo. */
    public const LOGO_DISK = 'local';

    private const CURRENT = 'company-settings.current';

    protected $fillable = [
        'name',
        'niu',
        'logo',
        'address',
        'phone',
        'email',
        'nif',
        'rc',
        'patente',
        'cnss',
        'bank_name',
        'bank_rib',
        'sfec_api_key',
        'sfec_api_key_sandbox',
        'sfec_environment',
        'accounting_clients',
        'accounting_ventes',
        'accounting_tva',
        'accounting_caisse',
        'accounting_banque',
        'accounting_assurance',
        'app_name',
        'app_tagline',
        'logo_path',
        'navigation',
        'client_required_fields',
        'invoice_templates',
    ];

    protected $casts = [
        'navigation' => 'array',
        'client_required_fields' => 'array',
        'invoice_templates' => 'array',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => app()->forgetInstance(self::CURRENT));
    }

    public function setNiuAttribute($value): void
    {
        $this->attributes['niu'] = $value === null ? null : strtoupper(trim((string) $value));
    }

    public static function instance(): static
    {
        return static::firstOrCreate([], [
            'name' => self::DEFAULT_NAME,
            'niu' => '',
            'address' => '',
            'phone' => '',
            'email' => '',
            'nif' => '',
            'rc' => '',
        ]);
    }

    /**
     * Paramètres en lecture seule pour l'affichage (menu, logo, nom) : lus une
     * seule fois par requête, sans créer la ligne si elle n'existe pas encore.
     */
    public static function current(): static
    {
        if (! app()->bound(self::CURRENT)) {
            app()->instance(self::CURRENT, static::query()->first() ?? new static);
        }

        return app(self::CURRENT);
    }

    public function displayName(): string
    {
        return $this->app_name ?: self::DEFAULT_APP_NAME;
    }

    public function displayTagline(): string
    {
        return $this->app_tagline ?: self::DEFAULT_APP_TAGLINE;
    }

    /** Un logo personnalisé (fichier envoyé ou ancienne adresse web) est-il utilisé ? */
    public function hasCustomLogo(): bool
    {
        return $this->uploadedLogoExists() || (bool) $this->logo;
    }

    /** Logo envoyé, sinon ancienne adresse web, sinon logo d'origine. */
    public function logoUrl(): string
    {
        if ($this->uploadedLogoExists()) {
            return route('identity.logo', ['file' => basename($this->logo_path)]);
        }

        return $this->logo ?: asset('img/logo.png');
    }

    public function uploadedLogoExists(): bool
    {
        return $this->logo_path && Storage::disk(self::LOGO_DISK)->exists($this->logo_path);
    }
}
