<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VisitCreateUxTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::where('email', 'admin@example.com')->firstOrFail();
    }

    public function test_visit_creation_exposes_a_single_controle_alimentaire_toggle(): void
    {
        $this->seed();

        $html = $this->actingAs($this->admin())
            ->get(route('visits.create'))
            ->assertOk()
            ->assertSee('Active les informations produit et les champs de résultat par examen.', false)
            ->assertDontSee('catFilter', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, 'name="produit_alimentaire"'));
        $this->assertStringContainsString('x-data="{ open: true }"', $html);
    }

    public function test_visit_edit_exposes_the_same_single_toggle(): void
    {
        $this->seed();

        $visit = Visit::create([
            'client_id' => Client::where('type', 'entreprise')->firstOrFail()->id,
            'visit_date' => '2026-12-01',
            'status' => 'realisee',
        ]);

        $this->actingAs($this->admin())
            ->get(route('visits.edit', $visit))
            ->assertOk()
            ->assertSee('Active les informations produit et les champs de résultat par examen.', false)
            ->assertDontSee('catFilter', false);
    }

    public function test_grouped_visit_creation_offers_applying_prestations_to_all(): void
    {
        $this->seed();

        $this->actingAs($this->admin())
            ->get(route('visits.grouped.create'))
            ->assertOk()
            ->assertSee('Appliquer les prestations du 1er employé à tous', false)
            ->assertSee('Active les informations produit et les champs de résultat.', false);
    }
}
