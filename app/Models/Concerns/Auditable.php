<?php

namespace App\Models\Concerns;

use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;

trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            app(AuditLogger::class)->recordModelEvent('created', $model);
        });

        static::updated(function (Model $model): void {
            app(AuditLogger::class)->recordModelEvent('updated', $model);
        });

        static::deleted(function (Model $model): void {
            app(AuditLogger::class)->recordModelEvent('deleted', $model);
        });
    }

    /**
     * Champs supplémentaires à ne jamais détailler dans le journal.
     *
     * @return array<int, string>
     */
    public function auditExcludedFields(): array
    {
        return [];
    }
}
