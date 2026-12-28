<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;

class Audit
{
    /**
     * @param  array<string, mixed>  $changes
     */
    public static function log(
        string $event,
        ?Model $subject = null,
        array $changes = [],
        ?string $label = null,
        ?User $causer = null,
        ?string $causerName = null,
    ): ?AuditLog {
        return app(AuditLogger::class)->log($event, $subject, $changes, $label, $causer, $causerName);
    }

    public static function without(callable $callback): mixed
    {
        return app(AuditLogger::class)->withoutAuditing($callback);
    }
}
