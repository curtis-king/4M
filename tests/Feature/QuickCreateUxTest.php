<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\InsuranceContract;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class QuickCreateUxTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(array $permissions): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function client(string $type, string $name, array $attributes = []): Client
    {
        return Client::create(array_merge([
            'type' => $type,
            'recipient_type' => in_array($type, ['assureur', 'entreprise'], true) ? 'business' : 'individual',
            'name' => $name,
            'phone' => '0610000000',
            'is_taxable' => in_array($type, ['assureur', 'entreprise'], true),
        ], $attributes));
    }

    public function test_quick_client_store_creates_entreprise_and_returns_json(): void
    {
        $user = $this->userWithPermissions(['view clients', 'create client']);

        $response = $this->actingAs($user)->postJson(route('clients.quick.store'), [
            'type' => 'entreprise',
            'name' => '  Société Test  ',
            'phone' => '  +242 06 111 22 33  ',
            'email' => 'contact@societe.test',
            'niu' => 'm123456789012345',
            'rccm' => 'RCCM-TEST-01',
            'discount_rate' => 25,
        ]);

        $response->assertCreated()
            ->assertJsonPath('client.name', 'Société Test')
            ->assertJsonPath('client.type', 'entreprise')
            ->assertJsonPath('client.recipient_type', 'business')
            ->assertJsonPath('client.display_type', 'Entreprise')
            ->assertJsonPath('client.discount_rate', 0);

        $client = Client::findOrFail($response->json('client.id'));

        $this->assertSame('entreprise', $client->type);
        $this->assertSame('business', $client->recipient_type);
        $this->assertSame('Société Test', $client->name);
        $this->assertSame('+242 06 111 22 33', $client->phone);
        $this->assertSame('contact@societe.test', $client->email);
        $this->assertSame('M123456789012345', $client->niu);
        $this->assertSame('RCCM-TEST-01', $client->rccm);
        $this->assertTrue($client->is_taxable);
        $this->assertNull($client->discount_rate);
    }

    public function test_quick_client_store_creates_assureur_with_discount(): void
    {
        $user = $this->userWithPermissions(['view clients', 'create client']);

        $response = $this->actingAs($user)->postJson(route('clients.quick.store'), [
            'type' => 'assureur',
            'name' => 'Nouvel Assureur',
            'phone' => '+242 05 000 0000',
            'email' => 'contact@assureur.test',
            'discount_rate' => 15.5,
        ]);

        $response->assertCreated()
            ->assertJsonPath('client.type', 'assureur')
            ->assertJsonPath('client.recipient_type', 'business')
            ->assertJsonPath('client.display_type', 'Assureur');

        $this->assertEquals(15.5, $response->json('client.discount_rate'));

        $client = Client::findOrFail($response->json('client.id'));

        $this->assertSame('assureur', $client->type);
        $this->assertTrue($client->is_taxable);
        $this->assertEquals(15.5, (float) $client->discount_rate);
    }

    public function test_quick_client_store_creates_particulier_with_individual_recipient_type(): void
    {
        $user = $this->userWithPermissions(['view clients', 'create client']);

        $response = $this->actingAs($user)->postJson(route('clients.quick.store'), [
            'type' => 'particulier',
            'name' => 'Client Particulier',
            'phone' => '+242 06 222 33 44',
            'niu' => 'M123456789012345',
            'rccm' => 'RCCM-IGNORE',
            'discount_rate' => 30,
        ]);

        $response->assertCreated()
            ->assertJsonPath('client.type', 'particulier')
            ->assertJsonPath('client.recipient_type', 'individual')
            ->assertJsonPath('client.display_type', 'Particulier')
            ->assertJsonPath('client.discount_rate', 0);

        $client = Client::findOrFail($response->json('client.id'));

        $this->assertFalse($client->is_taxable);
        $this->assertNull($client->niu);
        $this->assertNull($client->rccm);
        $this->assertNull($client->discount_rate);
    }

    public function test_quick_client_store_validates_type_required_fields_and_niu(): void
    {
        $user = $this->userWithPermissions(['view clients', 'create client']);

        $this->actingAs($user)
            ->postJson(route('clients.quick.store'), ['type' => 'inconnu'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');

        $this->actingAs($user)
            ->postJson(route('clients.quick.store'), ['type' => 'entreprise'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name')
            ->assertJsonMissingValidationErrors('phone');

        $this->actingAs($user)
            ->postJson(route('clients.quick.store'), [
                'type' => 'entreprise',
                'name' => 'NIU invalide',
                'phone' => '0610000000',
                'niu' => '123',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('niu');

        $this->assertSame(0, Client::count());
    }

    public function test_quick_client_store_permissions_limit_non_billing_client_types(): void
    {
        $readOnly = $this->userWithPermissions(['view clients']);

        $this->actingAs($readOnly)
            ->postJson(route('clients.quick.store'), [
                'type' => 'assureur',
                'name' => 'Assureur interdit',
                'phone' => '0610000000',
            ])
            ->assertForbidden();

        $insurerManager = $this->userWithPermissions(['view clients', 'manage insurers']);

        $this->actingAs($insurerManager)
            ->postJson(route('clients.quick.store'), [
                'type' => 'entreprise',
                'name' => 'Entreprise interdite',
                'phone' => '0610000000',
            ])
            ->assertForbidden();

        $this->actingAs($insurerManager)
            ->postJson(route('clients.quick.store'), [
                'type' => 'particulier',
                'name' => 'Particulier interdit',
                'phone' => '0610000000',
            ])
            ->assertForbidden();

        $this->actingAs($insurerManager)
            ->postJson(route('clients.quick.store'), [
                'type' => 'assureur',
                'name' => 'Assureur autorisé',
                'phone' => '0610000000',
                'email' => 'contact@assureur.test',
            ])
            ->assertCreated()
            ->assertJsonPath('client.type', 'assureur');

        $this->assertSame(1, Client::where('type', 'assureur')->count());
    }

    public function test_quick_contract_store_with_existing_insurer_and_duplicate_guard(): void
    {
        $user = $this->userWithPermissions(['view clients', 'edit client']);
        $client = $this->client('entreprise', 'Entreprise Contrat');
        $insurer = $this->client('assureur', 'Assureur Contrat');

        $response = $this->actingAs($user)->postJson(route('clients.contracts.quick.store', $client), [
            'insurer_id' => $insurer->id,
            'coverage_rate' => 80,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('contract.insurer_id', $insurer->id)
            ->assertJsonPath('contract.insurer', 'Assureur Contrat')
            ->assertJsonPath('contract.is_active', true)
            ->assertJsonPath('insurer.id', $insurer->id)
            ->assertJsonPath('insurer.name', 'Assureur Contrat');

        $this->assertEquals(80.0, $response->json('contract.coverage_rate'));
        $this->assertSame('2026-01-01', $response->json('contract.start_date'));
        $this->assertSame('2026-12-31', $response->json('contract.end_date'));
        $this->assertStringStartsWith('CTR-', $response->json('contract.contract_number'));

        $contract = InsuranceContract::findOrFail($response->json('contract.id'));

        $this->assertSame($client->id, $contract->client_id);
        $this->assertSame($insurer->id, $contract->insurer_id);
        $this->assertEquals(80.0, (float) $contract->coverage_rate);
        $this->assertTrue($contract->is_active);

        $this->actingAs($user)->postJson(route('clients.contracts.quick.store', $client), [
            'insurer_id' => $insurer->id,
            'coverage_rate' => 70,
            'start_date' => '2026-01-01',
            'is_active' => true,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('insurer_id');

        $this->assertSame(1, InsuranceContract::where('client_id', $client->id)->count());
    }

    public function test_quick_contract_store_can_create_new_insurer_with_contract(): void
    {
        $user = $this->userWithPermissions(['view clients', 'edit client', 'create client']);
        $client = $this->client('particulier', 'Particulier Contrat');

        $response = $this->actingAs($user)->postJson(route('clients.contracts.quick.store', $client), [
            'new_insurer_name' => '  Assureur Créé  ',
            'new_insurer_phone' => '+242 05 999 00 00',
            'new_insurer_email' => 'contact@nouvel-assureur.test',
            'new_insurer_discount_rate' => 12.5,
            'coverage_rate' => 70,
            'start_date' => '2026-02-01',
            'is_active' => 1,
        ]);

        $response->assertCreated()
            ->assertJsonPath('insurer.name', 'Assureur Créé')
            ->assertJsonPath('contract.insurer', 'Assureur Créé')
            ->assertJsonPath('contract.insurer_id', $response->json('insurer.id'));

        $insurer = Client::findOrFail($response->json('insurer.id'));

        $this->assertSame('assureur', $insurer->type);
        $this->assertSame('business', $insurer->recipient_type);
        $this->assertSame('Assureur Créé', $insurer->name);
        $this->assertSame('+242 05 999 00 00', $insurer->phone);
        $this->assertSame('contact@nouvel-assureur.test', $insurer->email);
        $this->assertTrue($insurer->is_taxable);
        $this->assertEquals(12.5, (float) $insurer->discount_rate);

        $contract = InsuranceContract::findOrFail($response->json('contract.id'));

        $this->assertSame($client->id, $contract->client_id);
        $this->assertSame($insurer->id, $contract->insurer_id);
        $this->assertEquals(70.0, (float) $contract->coverage_rate);
    }

    public function test_quick_contract_store_requires_edit_client_and_insurer_creation_permission(): void
    {
        $client = $this->client('entreprise', 'Entreprise Permissions');
        $insurer = $this->client('assureur', 'Assureur Permissions');

        $readOnly = $this->userWithPermissions(['view clients']);

        $this->actingAs($readOnly)->postJson(route('clients.contracts.quick.store', $client), [
            'insurer_id' => $insurer->id,
            'coverage_rate' => 80,
            'start_date' => '2026-01-01',
        ])->assertForbidden();

        $editorOnly = $this->userWithPermissions(['view clients', 'edit client']);

        $this->actingAs($editorOnly)->postJson(route('clients.contracts.quick.store', $client), [
            'new_insurer_name' => 'Assureur non autorisé',
            'new_insurer_phone' => '+242 05 000 0001',
            'coverage_rate' => 80,
            'start_date' => '2026-01-01',
        ])->assertForbidden();

        $this->assertSame(0, InsuranceContract::count());
        $this->assertSame(0, Client::where('name', 'Assureur non autorisé')->count());
    }

    public function test_quick_contract_store_validates_payload_and_rejects_non_insurer_targets(): void
    {
        $user = $this->userWithPermissions(['view clients', 'edit client']);
        $client = $this->client('entreprise', 'Entreprise Validation');
        $otherClient = $this->client('particulier', 'Particulier Non Assureur');

        $this->actingAs($user)->postJson(route('clients.contracts.quick.store', $client), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['insurer_id', 'coverage_rate', 'start_date']);

        $this->actingAs($user)->postJson(route('clients.contracts.quick.store', $client), [
            'insurer_id' => $otherClient->id,
            'coverage_rate' => 80,
            'start_date' => '2026-01-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('insurer_id');

        $this->actingAs($user)->postJson(route('clients.contracts.quick.store', $client), [
            'new_insurer_name' => 'Assureur Dates',
            'new_insurer_phone' => '+242 05 000 0002',
            'coverage_rate' => 80,
            'start_date' => '2026-12-31',
            'end_date' => '2026-01-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('end_date');

        $insurer = $this->client('assureur', 'Assureur Cible');

        $this->actingAs($user)->postJson(route('clients.contracts.quick.store', $insurer), [
            'insurer_id' => $insurer->id,
            'coverage_rate' => 80,
            'start_date' => '2026-01-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('client');

        $this->assertSame(0, InsuranceContract::count());
    }

    public function test_statement_wizard_shows_quick_client_actions_only_with_permission(): void
    {
        $authorized = $this->userWithPermissions(['view invoices', 'create invoice', 'view clients', 'create client']);

        $this->actingAs($authorized)
            ->get(route('invoices.statement.create'))
            ->assertOk()
            ->assertSee('Nouveau destinataire', false)
            ->assertSee('quickClientModal(', false)
            ->assertSee('quick-client-open', false);

        $readOnly = $this->userWithPermissions(['view invoices', 'create invoice', 'view clients']);

        $this->actingAs($readOnly)
            ->get(route('invoices.statement.create'))
            ->assertOk()
            ->assertDontSee('Nouveau destinataire', false)
            ->assertDontSee('quickClientModal(', false);
    }

    public function test_visit_forms_show_quick_client_and_contract_actions_only_with_permission(): void
    {
        $authorized = $this->userWithPermissions([
            'view visits',
            'create visit',
            'view clients',
            'create client',
            'edit client',
        ]);

        $this->actingAs($authorized)
            ->get(route('visits.create'))
            ->assertOk()
            ->assertSee('Nouveau client', false)
            ->assertSee('Nouveau contrat', false)
            ->assertSee('quickClientModal(', false)
            ->assertSee('quickContractModal(', false);

        $this->actingAs($authorized)
            ->get(route('visits.grouped.create'))
            ->assertOk()
            ->assertSee('Nouvelle société', false)
            ->assertSee('Nouveau contrat', false)
            ->assertSee('quickClientModal(', false)
            ->assertSee('quickContractModal(', false);

        $visitOnly = $this->userWithPermissions(['view visits', 'create visit']);

        $this->actingAs($visitOnly)
            ->get(route('visits.create'))
            ->assertOk()
            ->assertDontSee('Nouveau client', false)
            ->assertDontSee('Nouveau contrat', false)
            ->assertDontSee('quickClientModal(', false)
            ->assertDontSee('quickContractModal(', false);

        $this->actingAs($visitOnly)
            ->get(route('visits.grouped.create'))
            ->assertOk()
            ->assertDontSee('Nouvelle société', false)
            ->assertDontSee('Nouveau contrat', false)
            ->assertDontSee('quickClientModal(', false)
            ->assertDontSee('quickContractModal(', false);
    }

    public function test_insurer_assures_page_shows_quick_client_action_only_with_create_client_permission(): void
    {
        $insurer = $this->client('assureur', 'Assureur Page');
        $creator = $this->userWithPermissions(['view clients', 'create client', 'manage insurers']);

        $this->actingAs($creator)
            ->get(route('assureurs.assures', $insurer))
            ->assertOk()
            ->assertSee('Nouveau client', false)
            ->assertSee('quickClientModal(', false)
            ->assertSee('quick-client-open', false);

        $insurerManager = $this->userWithPermissions(['view clients', 'manage insurers']);

        $this->actingAs($insurerManager)
            ->get(route('assureurs.assures', $insurer))
            ->assertOk()
            ->assertDontSee('Nouveau client', false)
            ->assertDontSee('quickClientModal(', false)
            ->assertDontSee('quick-client-open', false);
    }
}
