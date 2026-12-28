<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditCatalog;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Journal centralisé des connexions et des modifications métier.
 *
 * Le journal est append-only : aucune méthode de mise à jour ou de suppression
 * n'est exposée. Les champs sensibles sont toujours remplacés par un masque.
 */
class AuditLogger
{
    public const MASK = '••••';

    private const IGNORED_FIELDS = [
        'id',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    private const SENSITIVE_FIELDS = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'sfec_api_key',
        'sfec_api_key_sandbox',
        'sfec_signature',
        'sfec_short_signature',
        'sfec_qr_code',
    ];

    private static bool $enabled = true;

    public function enabled(): bool
    {
        return self::$enabled;
    }

    /**
     * Exécute un traitement sans journaliser les événements Eloquent
     * (seeds, migrations, imports massifs).
     */
    public function withoutAuditing(callable $callback): mixed
    {
        $previous = self::$enabled;
        self::$enabled = false;

        try {
            return $callback();
        } finally {
            self::$enabled = $previous;
        }
    }

    public function recordModelEvent(string $event, Model $model): ?AuditLog
    {
        if (! self::$enabled) {
            return null;
        }

        $changes = match ($event) {
            'created' => $this->snapshot($model, 'created'),
            'updated' => $this->diff($model),
            'deleted' => $this->snapshot($model, 'deleted'),
            default => [],
        };

        if ($event === 'updated' && $changes === []) {
            return null;
        }

        return $this->log($event, $model, $changes);
    }

    /**
     * Enregistre un événement explicite (connexion, action métier, rôle...).
     *
     * @param  array<string, mixed>  $changes
     */
    public function log(
        string $event,
        ?Model $subject = null,
        array $changes = [],
        ?string $label = null,
        ?User $causer = null,
        ?string $causerName = null,
    ): ?AuditLog {
        if (! self::$enabled) {
            return null;
        }

        $causer ??= auth()->check() ? auth()->user() : null;
        $causerName ??= $causer?->name ?? 'Système';

        return AuditLog::create([
            'event' => $event,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'auditable_label' => $label ?? ($subject ? AuditCatalog::labelFor($subject) : null),
            'causer_id' => $causer?->getKey(),
            'causer_name' => $causerName,
            'changes' => $changes === [] ? null : $changes,
            'ip_address' => $this->requestIp(),
        ]);
    }

    /**
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function snapshot(Model $model, string $event): array
    {
        $changes = [];
        $excluded = $this->excludedFields($model);

        foreach (array_keys($model->getAttributes()) as $field) {
            if (in_array($field, self::IGNORED_FIELDS, true) || in_array($field, $excluded, true)) {
                continue;
            }

            $value = $model->getAttribute($field);

            if ($value === null) {
                continue;
            }

            $safe = $this->isSensitive($field, $model)
                ? self::MASK
                : $this->normalizeValue($value);

            $changes[$field] = $event === 'created'
                ? ['old' => null, 'new' => $safe]
                : ['old' => $safe, 'new' => null];
        }

        return $changes;
    }

    /**
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function diff(Model $model): array
    {
        $changes = [];
        $excluded = $this->excludedFields($model);

        foreach (array_keys($model->getChanges()) as $field) {
            if (in_array($field, self::IGNORED_FIELDS, true) || in_array($field, $excluded, true)) {
                continue;
            }

            $old = $model->getOriginal($field);
            $new = $model->getAttribute($field);

            if ($this->isSensitive($field, $model)) {
                $changes[$field] = [
                    'old' => $old === null ? null : self::MASK,
                    'new' => $new === null ? null : self::MASK,
                ];

                continue;
            }

            $changes[$field] = [
                'old' => $this->normalizeValue($old),
                'new' => $this->normalizeValue($new),
            ];
        }

        return $changes;
    }

    /**
     * @return array<int, string>
     */
    private function excludedFields(Model $model): array
    {
        return method_exists($model, 'auditExcludedFields')
            ? $model->auditExcludedFields()
            : [];
    }

    private function isSensitive(string $field, Model $model): bool
    {
        $lower = strtolower($field);

        return in_array($lower, self::SENSITIVE_FIELDS, true)
            || in_array($field, $model->getHidden(), true)
            || str_ends_with($lower, '_secret')
            || str_ends_with($lower, '_token')
            || str_ends_with($lower, '_api_key');
    }

    private function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        if (is_array($value) || is_object($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return Str::limit($encoded === false ? '[données illisibles]' : $encoded, 1000, '…');
        }

        return Str::limit((string) $value, 1000, '…');
    }

    private function requestIp(): ?string
    {
        if (app()->runningInConsole() && ! app()->bound('request')) {
            return null;
        }

        return app()->bound('request') ? request()->ip() : null;
    }
}
