<?php

namespace Tests\Unit;

use App\Support\ItemGrouper;
use PHPUnit\Framework\TestCase;

class ItemGrouperTest extends TestCase
{
    public function test_it_groups_items_by_service_category(): void
    {
        $groups = ItemGrouper::byCategory([
            $this->item('Flore aeromesophile', 'Microbiologie'),
            $this->item('Conductivite', 'Physico-chimie'),
            $this->item('Coliformes totaux', 'Microbiologie'),
        ]);

        $this->assertSame(['Microbiologie', 'Physico-chimie'], $groups->keys()->all());
        $this->assertCount(2, $groups['Microbiologie']);
        $this->assertCount(1, $groups['Physico-chimie']);
    }

    public function test_items_without_service_are_grouped_under_other_services(): void
    {
        $groups = ItemGrouper::byCategory([
            $this->item('Analyse connue', 'Microbiologie'),
            $this->item('Prestation libre', null),
        ]);

        $this->assertSame(['Microbiologie', 'Autres prestations'], $groups->keys()->all());
        $this->assertCount(1, $groups['Autres prestations']);
    }

    private function item(string $description, ?string $category): object
    {
        $item = (object) ['description' => $description, 'service' => null];

        if ($category !== null) {
            $item->service = (object) ['category' => (object) ['name' => $category]];
        }

        return $item;
    }
}
