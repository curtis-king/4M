<?php

namespace App\Support;

use Illuminate\Support\Collection;

class ServiceOptions
{
    /**
     * Format unique des services utilisés par les combos (factures, devis, visites)
     * et par les endpoints de modification rapide.
     *
     * @param  \Illuminate\Support\Collection|\Illuminate\Database\Eloquent\Collection  $services
     */
    public static function payload($services): array
    {
        return Collection::make($services)->map(fn ($s) => [
            'id' => (string) $s->id,
            'name' => $s->name,
            'code' => $s->code,
            'price' => (float) $s->price,
            'comptant' => (float) $s->comptant,
            'credit' => (float) $s->credit,
            'category_id' => $s->category_id,
            'category_name' => $s->category?->name ?? 'Autres prestations',
            'is_alimentaire' => (bool) $s->is_alimentaire,
            'is_active' => (bool) $s->is_active,
        ])->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function payloadOne($service): ?array
    {
        if (! $service) {
            return null;
        }

        return static::payload(Collection::make([$service]))[0] ?? null;
    }
}
