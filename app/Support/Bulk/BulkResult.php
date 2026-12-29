<?php

namespace App\Support\Bulk;

/**
 * Bilan d'une action groupée : éléments traités, ignorés (avec raison) et liens utiles.
 */
class BulkResult
{
    /** @var array<int, int|string> */
    public array $processed = [];

    /** @var array<int, array{label: string, reason: string}> */
    public array $ignored = [];

    /** @var array<int, int|string> Identifiants créés (ex. factures). */
    public array $created = [];

    /** @var array<int, array{label: string, url: string}> */
    public array $links = [];

    public function ignore(string $label, string $reason): void
    {
        $this->ignored[] = ['label' => $label, 'reason' => $reason];
    }
}
