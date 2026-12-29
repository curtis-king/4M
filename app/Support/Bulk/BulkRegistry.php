<?php

namespace App\Support\Bulk;

use App\Support\Bulk\Lists\ClientBulkList;
use App\Support\Bulk\Lists\DevisBulkList;
use App\Support\Bulk\Lists\InvoiceBulkList;
use App\Support\Bulk\Lists\ReagentBulkList;
use App\Support\Bulk\Lists\ServiceBulkList;
use App\Support\Bulk\Lists\VisitBulkList;

class BulkRegistry
{
    /** @var array<string, class-string<BulkList>> */
    private const LISTS = [
        'visits' => VisitBulkList::class,
        'invoices' => InvoiceBulkList::class,
        'devis' => DevisBulkList::class,
        'clients' => ClientBulkList::class,
        'services' => ServiceBulkList::class,
        'reagents' => ReagentBulkList::class,
    ];

    public static function get(string $key): ?BulkList
    {
        $class = self::LISTS[$key] ?? null;

        return $class ? app($class) : null;
    }
}
