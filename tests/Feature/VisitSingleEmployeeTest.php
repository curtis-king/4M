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
 * Issue #2 : une visite individuelle concerne un seul employé ; plusieurs
 * employés passent par la visite de groupe (doc/prestations-par-assure.md).
 */
class VisitSingleEmployeeTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permissions = ['view visits', 'create visit', 'edit visit'];
        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function company(): Client
    {
        $company = Client::create(['type' => 'entreprise', 'recipient_type' => 'business', 'name' => 'Entreprise BOMA', 'phone' => '0610000123']);
        Agent::create(['client_id' => $company->id, 'name' => 'NGOMA Paul', 'matricule' => 'M-1']);
        Agent::create(['client_id' => $company->id, 'name' => 'MAKAYA Rose', 'matricule' => 'M-2']);

        return $company;
    }

    public function test_update_refuses_several_employees(): void
    {
        $company = $this->company();
        [$first, $second] = $company->agents()->pluck('id')->all();
        $visit = Visit::create(['client_id' => $company->id, 'agent_id' => $first, 'visit_date' => '2026-12-10', 'status' => 'planifiee']);
        $visit->agents()->sync([$first]);

        $this->actingAs($this->user())->put(route('visits.update', $visit), [
            'client_id' => $company->id,
            'visit_date' => '2026-12-10',
            'status' => 'planifiee',
            'agent_ids' => [$first, $second],
            'exam_items' => [],
        ])->assertSessionHasErrors(['agent_ids' => 'Une visite individuelle concerne un seul patient. Pour plusieurs employés, utilisez « Visite de groupe » : une visite par employé.']);

        $this->assertCount(1, $visit->fresh()->agents);
    }

    public function test_forms_offer_a_single_choice_and_a_link_to_group_visits(): void
    {
        $company = $this->company();

        $this->actingAs($this->user())->get(route('visits.create'))
            ->assertOk()
            // Un seul champ de recherche ; l'employé choisi part dans un seul champ caché.
            ->assertSee('id="agent_search"', false)
            ->assertSee('<input type="hidden" name="agent_ids[]" :value="selectedAgentIds[0]">', false)
            ->assertDontSee('type="checkbox" name="agent_ids[]"', false)
            ->assertDontSee('type="radio" name="agent_ids[]"', false)
            ->assertSee('Plusieurs employés ? Passer en visite de groupe');

        $this->get(route('visits.grouped.create', ['client_id' => $company->id]))
            ->assertOk()
            ->assertSee('const initialClientId = "'.$company->id.'"', false);
    }
}
