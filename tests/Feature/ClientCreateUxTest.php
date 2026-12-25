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
                'email' => 'societe@example.test',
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
                'email' => 'assureur@example.test',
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

    public function test_create_form_renders_sfec_conditional_contact_requirements_and_optional_rccm(): void
    {
        $this->seed();

        $response = $this->actingAs($this->admin())
            ->get(route('clients.create'))
            ->assertOk()
            ->assertSee('ClientRules.isRequired(this.clientType, field)', false)
            ->assertSee('Fiche incomplète pour la facturation SFEC');

        $html = $response->getContent();

        foreach (['phone', 'email', 'niu', 'rccm'] as $field) {
            $this->assertStringContainsString(":required=\"isRequired('$field')\"", $html);
        }
        $this->assertStringNotContainsString('pattern="[0-9+ ]{8,20}" required', $html);
    }

    public function test_edit_form_renders_sfec_conditional_contact_requirements_and_optional_rccm(): void
    {
        $this->seed();
        $client = Client::create([
            'type' => 'particulier',
            'recipient_type' => 'individual',
            'name' => 'CLIENT A MODIFIER',
            'is_taxable' => false,
        ]);

        $response = $this->actingAs($this->admin())
            ->get(route('clients.edit', $client))
            ->assertOk()
            ->assertSee('ClientRules.isRequired(this.clientType, field)', false)
            ->assertSee('Fiche incomplète pour la facturation SFEC');

        $html = $response->getContent();

        foreach (['phone', 'email', 'niu', 'rccm'] as $field) {
            $this->assertStringContainsString(":required=\"isRequired('$field')\"", $html);
        }
    }

    public function test_store_individual_does_not_require_phone_email_or_rccm(): void
    {
        $this->seed();

        $this->actingAs($this->admin())
            ->post(route('clients.store'), [
                'type' => 'particulier',
                'recipient_type' => 'individual',
                'name' => 'PARTICULIER SANS CONTACT',
            ])
            ->assertRedirect(route('clients.index'))
            ->assertSessionHasNoErrors();

        $client = Client::where('name', 'PARTICULIER SANS CONTACT')->firstOrFail();

        $this->assertNull($client->phone);
        $this->assertNull($client->email);
        $this->assertNull($client->rccm);
    }

    public function test_store_business_accepts_missing_contact_details_but_validates_formats(): void
    {
        $this->seed();

        // Entreprise sans aucune coordonnée (cas des entreprises liées à un
        // assureur) : enregistrée, les champs restent proposés mais facultatifs.
        $this->actingAs($this->admin())
            ->post(route('clients.store'), [
                'type' => 'entreprise',
                'recipient_type' => 'business',
                'name' => 'ENTREPRISE SANS CONTACT',
            ])
            ->assertRedirect(route('clients.index'))
            ->assertSessionHasNoErrors();

        $client = Client::where('name', 'ENTREPRISE SANS CONTACT')->firstOrFail();

        $this->assertNull($client->phone);
        $this->assertNull($client->email);
        $this->assertNull($client->rccm);

        // Une valeur mal formée reste refusée, même facultative.
        $this->actingAs($this->admin())
            ->from(route('clients.create'))
            ->post(route('clients.store'), [
                'type' => 'entreprise',
                'recipient_type' => 'business',
                'name' => 'ENTREPRISE MAIL INVALIDE',
                'email' => 'pas-un-email',
            ])
            ->assertRedirect(route('clients.create'))
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('clients', ['name' => 'ENTREPRISE MAIL INVALIDE']);
    }

    public function test_store_government_and_foreign_accept_missing_contact_details(): void
    {
        $this->seed();

        // Mêmes règles pour un destinataire administration ou étranger : la
        // fiche se crée sans coordonnées, la certification directe restera
        // bloquée tant qu'elle n'est pas complétée.
        foreach (['government', 'foreign'] as $recipientType) {
            $name = 'DESTINATAIRE '.strtoupper($recipientType);

            $this->actingAs($this->admin())
                ->post(route('clients.store'), [
                    'type' => 'entreprise',
                    'recipient_type' => $recipientType,
                    'name' => $name,
                ])
                ->assertRedirect(route('clients.index'))
                ->assertSessionHasNoErrors();

            $client = Client::where('name', $name)->firstOrFail();

            $this->assertNull($client->phone);
            $this->assertNull($client->email);
            $this->assertNull($client->rccm);
        }
    }

    public function test_update_applies_conditional_contact_requirements_and_optional_rccm(): void
    {
        $this->seed();
        $client = Client::create([
            'type' => 'particulier',
            'recipient_type' => 'individual',
            'name' => 'CLIENT MODIFIABLE',
            'is_taxable' => false,
        ]);

        $this->actingAs($this->admin())
            ->put(route('clients.update', $client), [
                'type' => 'particulier',
                'recipient_type' => 'individual',
                'name' => 'CLIENT MODIFIE SANS CONTACT',
            ])
            ->assertRedirect(route('clients.show', $client))
            ->assertSessionHasNoErrors();

        $client->refresh();
        $this->assertSame('CLIENT MODIFIE SANS CONTACT', $client->name);
        $this->assertNull($client->phone);
        $this->assertNull($client->email);

        // Passage d'un particulier à une entreprise sans aucune coordonnée :
        // accepté, les champs sont facultatifs et la fiche porte le badge
        // « Incomplet pour la facturation SFEC » jusqu'à complétion.
        $this->actingAs($this->admin())
            ->put(route('clients.update', $client), [
                'type' => 'entreprise',
                'recipient_type' => 'business',
                'name' => 'CLIENT MODIFIE SANS RCCM',
            ])
            ->assertRedirect(route('clients.show', $client))
            ->assertSessionHasNoErrors();

        $client->refresh();
        $this->assertSame('entreprise', $client->type);
        $this->assertSame('CLIENT MODIFIE SANS RCCM', $client->name);
        $this->assertNull($client->phone);
        $this->assertNull($client->rccm);
    }
}
