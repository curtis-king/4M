<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Client;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * doc/corrections-30-12-2026.md, lot 2 : choix de l'employé dans le champ,
 * « + Employé » et retrait de « Patient hors liste ».
 */
class VisitAgentPickerTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $permissions): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function company(): Client
    {
        return Client::create(['type' => 'entreprise', 'recipient_type' => 'business', 'name' => 'Entreprise BOMA', 'phone' => '0610000123']);
    }

    public function test_create_form_has_no_free_patient_field_and_offers_add_employee(): void
    {
        $this->actingAs($this->user(['view visits', 'create visit', 'edit client']))
            ->get(route('visits.create'))
            ->assertOk()
            ->assertDontSee('name="beneficiary_name"', false)
            ->assertDontSee('Patient hors liste')
            ->assertSee('＋ Employé')
            ->assertSee('Nouvel employé');
    }

    public function test_add_employee_is_hidden_without_edit_client_right(): void
    {
        $this->actingAs($this->user(['view visits', 'create visit']))
            ->get(route('visits.create'))
            ->assertOk()
            ->assertDontSee('＋ Employé')
            ->assertDontSee('Nouvel employé');
    }

    public function test_employee_can_be_created_from_the_edit_page_without_create_visit_right(): void
    {
        $company = $this->company();

        $this->actingAs($this->user(['view visits', 'edit visit', 'edit client']))
            ->postJson(route('visits.agents.store'), ['client_id' => $company->id, 'name' => 'OKEMBA Luc', 'matricule' => 'M-9'])
            ->assertCreated()
            ->assertJsonPath('agent.name', 'OKEMBA Luc')
            ->assertJsonPath('agent.matricule', 'M-9');

        $this->assertSame(1, Agent::where('client_id', $company->id)->count());
    }

    public function test_employee_creation_requires_rights_and_a_company(): void
    {
        $company = $this->company();
        $person = Client::create(['type' => 'particulier', 'recipient_type' => 'individual', 'name' => 'NGOMA Pierre', 'phone' => '061234567']);

        $this->actingAs($this->user(['view visits', 'create visit']))
            ->postJson(route('visits.agents.store'), ['client_id' => $company->id, 'name' => 'X'])
            ->assertForbidden();

        $this->actingAs($this->user(['view visits', 'create visit', 'edit client']))
            ->postJson(route('visits.agents.store'), ['client_id' => $person->id, 'name' => 'X'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_id');

        $this->assertSame(0, Agent::count());
    }

    public function test_existing_free_patient_name_is_shown_and_kept_on_update(): void
    {
        $company = $this->company();
        $visit = Visit::create([
            'client_id' => $company->id,
            'beneficiary_name' => 'MOUKALA Didier',
            'visit_date' => '2026-12-10',
            'status' => 'planifiee',
        ]);

        $user = $this->user(['view visits', 'edit visit']);

        $this->actingAs($user)->get(route('visits.edit', $visit))
            ->assertOk()
            ->assertDontSee('name="beneficiary_name"', false)
            ->assertSee('Patient enregistré hors liste')
            ->assertSee('MOUKALA Didier');

        $this->actingAs($user)->put(route('visits.update', $visit), [
            'client_id' => $company->id,
            'visit_date' => '2026-12-11',
            'status' => 'planifiee',
            'exam_items' => [],
        ])->assertSessionHasNoErrors();

        $this->assertSame('MOUKALA Didier', $visit->fresh()->beneficiary_name);
        $this->assertSame('2026-12-11', $visit->fresh()->visit_date->toDateString());
    }

    public function test_edit_page_uses_the_creation_layout_and_blocks_billed_visits(): void
    {
        $company = $this->company();
        $visit = Visit::create(['client_id' => $company->id, 'visit_date' => '2026-12-10', 'status' => 'realisee']);

        $this->actingAs($this->user(['view visits', 'edit visit']))
            ->get(route('visits.edit', $visit))
            ->assertOk()
            ->assertSeeInOrder(['Patient', 'Examens', 'Détails', 'Résumé', 'Enregistrer les modifications'])
            ->assertDontSee('Cette visite est déjà facturée');
    }
}
