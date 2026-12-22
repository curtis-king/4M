<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Client;
use App\Models\InsuranceContract;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientCreateUxTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::where('email', 'admin@example.com')->firstOrFail();
    }

    private function insurer(string $name = 'ASSURANCE TEST'): Client
    {
        return Client::create([
            'type' => 'assureur',
            'recipient_type' => 'business',
            'name' => $name,
            'phone' => '0610000000',
            'is_taxable' => true,
        ]);
    }

    public function test_create_page_explains_insurance_without_company_agent_link(): void
    {
        $this->seed();

        $this->actingAs($this->admin())
            ->get(route('clients.create'))
            ->assertOk()
            ->assertSee('Type de client')
            ->assertSee('Assurance et prise en charge')
            ->assertSee('Ce client est pris en charge par un assureur')
            ->assertSee('Aucune assurance — le client règle la totalité.')
            ->assertSee("La part assurance s'appliquera automatiquement aux visites et factures de ce client.", false)
            ->assertDontSee('Relier à un assureur ou une entreprise')
            ->assertDontSee('À une entreprise')
            ->assertDontSee('membre/agent');
    }

    public function test_store_particulier_with_insurer_creates_active_contract(): void
    {
        $this->seed();
        $insurer = $this->insurer();
        $agentsBefore = Agent::count();

        $this->actingAs($this->admin())
            ->post(route('clients.store'), [
                'type' => 'particulier',
                'recipient_type' => 'individual',
                'name' => 'KABONGO Pierre',
                'phone' => '+242 06 777 00 11',
                'email' => 'pierre@example.test',
                'city' => 'Pointe-Noire',
                'address' => 'Quartier Loandjili',
                'company_name' => 'NE DOIT PAS ETRE STOCKE',
                'link_type' => 'assureur',
                'assureur_id' => $insurer->id,
                'coverage_rate' => 80,
            ])
            ->assertRedirect(route('clients.index'))
            ->assertSessionHasNoErrors();

        $client = Client::where('name', 'KABONGO Pierre')->firstOrFail();

        $this->assertSame('particulier', $client->type);
        $this->assertSame('individual', $client->recipient_type);
        $this->assertNull($client->company_name);

        $contract = $client->insuranceContracts()->firstOrFail();

        $this->assertSame($insurer->id, $contract->insurer_id);
        $this->assertEquals(80, (float) $contract->coverage_rate);
        $this->assertTrue($contract->is_active);
        $this->assertSame(now()->toDateString(), $contract->start_date->toDateString());
        $this->assertStringStartsWith('CTR-'.date('Y').'-', $contract->contract_number);
        $this->assertSame($agentsBefore, Agent::count());
    }

    public function test_store_entreprise_with_insurer_keeps_company_fields_and_creates_contract(): void
    {
        $this->seed();
        $insurer = $this->insurer();

        $this->actingAs($this->admin())
            ->post(route('clients.store'), [
                'type' => 'entreprise',
                'recipient_type' => 'business',
                'name' => 'SOCIETE TEST',
                'phone' => '+242 05 551 07 78',
                'company_name' => 'Enseigne Test',
                'company_nif' => 'NIF-TEST',
                'company_rcs' => 'RC-TEST',
                'link_type' => 'assureur',
                'assureur_id' => $insurer->id,
                'coverage_rate' => 75.5,
            ])
            ->assertRedirect(route('clients.index'))
            ->assertSessionHasNoErrors();

        $client = Client::where('name', 'SOCIETE TEST')->firstOrFail();

        $this->assertSame('entreprise', $client->type);
        $this->assertSame('Enseigne Test', $client->company_name);
        $this->assertSame('NIF-TEST', $client->company_nif);
        $this->assertSame('RC-TEST', $client->company_rcs);
        $this->assertEquals(75.5, (float) $client->insuranceContracts()->firstOrFail()->coverage_rate);
    }

    public function test_store_rejects_entreprise_link_type_without_creating_agent(): void
    {
        $this->seed();
        $company = Client::create([
            'type' => 'entreprise',
            'recipient_type' => 'business',
            'name' => 'ENTREPRISE EXISTANTE',
            'phone' => '0610000000',
        ]);
        $agentsBefore = Agent::count();

        $this->actingAs($this->admin())
            ->from(route('clients.create'))
            ->post(route('clients.store'), [
                'type' => 'particulier',
                'recipient_type' => 'individual',
                'name' => 'CLIENT REFUSE',
                'phone' => '+242 06 777 00 12',
                'link_type' => 'entreprise',
                'entreprise_id' => $company->id,
            ])
            ->assertRedirect(route('clients.create'))
            ->assertSessionHasErrors('link_type');

        $this->assertDatabaseMissing('clients', ['name' => 'CLIENT REFUSE']);
        $this->assertSame($agentsBefore, Agent::count());
    }

    public function test_store_rejects_insurer_linked_to_another_insurer(): void
    {
        $this->seed();
        $this->insurer('ASSUREUR EXISTANT');
        $otherInsurer = $this->insurer('AUTRE ASSUREUR');
        $contractsBefore = InsuranceContract::count();

        $this->actingAs($this->admin())
            ->from(route('clients.create'))
            ->post(route('clients.store'), [
                'type' => 'assureur',
                'recipient_type' => 'business',
                'name' => 'NOUVEL ASSUREUR',
                'phone' => '+242 05 000 0000',
                'link_type' => 'assureur',
                'assureur_id' => $otherInsurer->id,
                'coverage_rate' => 50,
            ])
            ->assertRedirect(route('clients.create'))
            ->assertSessionHasErrors('link_type');

        $this->assertDatabaseMissing('clients', ['name' => 'NOUVEL ASSUREUR']);
        $this->assertSame($contractsBefore, InsuranceContract::count());
    }

    public function test_store_requires_insurer_and_coverage_rate_when_covered(): void
    {
        $this->seed();
        $contractsBefore = InsuranceContract::count();

        $this->actingAs($this->admin())
            ->from(route('clients.create'))
            ->post(route('clients.store'), [
                'type' => 'particulier',
                'recipient_type' => 'individual',
                'name' => 'CLIENT SANS CONTRAT COMPLET',
                'phone' => '+242 06 777 00 13',
                'link_type' => 'assureur',
            ])
            ->assertRedirect(route('clients.create'))
            ->assertSessionHasErrors(['assureur_id', 'coverage_rate']);

        $this->assertDatabaseMissing('clients', ['name' => 'CLIENT SANS CONTRAT COMPLET']);
        $this->assertSame($contractsBefore, InsuranceContract::count());
    }
}
