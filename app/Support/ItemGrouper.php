<?php

namespace App\Support;

use Illuminate\Support\Collection;

class ItemGrouper
{
    /**
     * Regroupe les lignes d'une facture ou d'un devis par catégorie de service.
     *
     * Les lignes sans service (ou dont le service n'a pas de catégorie) sont
     * regroupées sous « Autres prestations » afin qu'aucune ligne ne soit perdue.
     *
     * @param  iterable  $items
     * @return Collection<string, Collection>
     */
    public static function byCategory(iterable $items): Collection
    {
        return collect($items)->groupBy(function ($item) {
            return $item->service?->category?->name ?: 'Autres prestations';
        });
    }
}
