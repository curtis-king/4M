<?php

namespace App\Support\Bulk;

use App\Support\Bulk\Lists\VisitBulkList;

class BulkRegistry
{
    /** @var array<string, class-string<BulkList>> */
    private const LISTS = [
        'visits' => VisitBulkList::class,
    ];

    public static function get(string $key): ?BulkList
    {
        $class = self::LISTS[$key] ?? null;

        return $class ? app($class) : null;
    }
}
