<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ServicePickerEditTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'view invoices', 'create invoice', 'edit invoice',
            'view devis', 'create devis', 'edit devis',
            'view visits', 'create visit', 'edit visit',
            'manage services',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function category(): ServiceCategory
    {
        return ServiceCategory::create([
            'name' => 'Analyses médicales',
            'group' => 'medical',
            'sort_order' => 1,
        ]);
    }

    public function test_invoice_and_devis_forms_expose_service_edit_actions(): void
    {
        $user = $this->userWithPermissions();

        $this->actingAs($user)->get(route('invoices.create'))
            ->assertOk()
            ->assertSee('servicePickerMixin', false)
            ->assertSee('selectServiceFromSearch', false)
            ->assertSee('chooseService', false)
            ->assertSee('Aucun service trouvé', false)
            ->assertSee('Personnalisé (sans service)', false)
            ->assertDontSee('<select x-model="item.service_id"', false)
            ->assertSee('✎ Modifier', false)
            ->assertSee('✓ Modifié', false)
            ->assertSee('↗ Nouvel onglet', false)
            ->assertSee('Corriger le service sélectionné', false);

        $this->actingAs($user)->get(route('devis.create'))
            ->assertOk()
            ->assertSee('servicePickerMixin', false)
            ->assertSee('selectServiceFromSearch', false)
            ->assertSee('chooseService', false)
            ->assertSee('Aucun service trouvé', false)
            ->assertSee('Personnalisé (sans service)', false)
            ->assertDontSee('<select x-model="item.service_id"', false)
            ->assertSee('✎ Modifier', false)
            ->assertSee('✓ Modifié', false)
            ->assertSee('↗ Nouvel onglet', false)
            ->assertSee('Corriger le service sélectionné', false);
    }

    public function test_options_endpoint_returns_reactive_payload(): void
    {
        $user = $this->userWithPermissions();
        $category = $this->category();

        Service::create([
            'category_id' => $category->id,
            'name' => 'Numération formule sanguine',
            'code' => 'NFS',
            'price' => 5000,
            'comptant' => 4500,
            'credit' => 5500,
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->getJson(route('services.options'))
            ->assertOk()
            ->assertJsonFragment([
                'name' => 'Numération formule sanguine',
                'code' => 'NFS',
                'category_name' => 'Analyses médicales',
            ]);

        $this->assertArrayHasKey('price', $response->json()[0]);
        $this->assertArrayHasKey('comptant', $response->json()[0]);
        $this->assertArrayHasKey('is_alimentaire', $response->json()[0]);
    }

    public function test_quick_update_returns_updated_service_payload(): void
    {
        $user = $this->userWithPermissions();
        $category = $this->category();

        $service = Service::create([
            'category_id' => $category->id,
            'name' => 'Ancien nom',
            'price' => 1000,
            'is_active' => true,
        ]);

        $this->actingAs($user)->patchJson(route('services.quick-update', $service), [
            'category_id' => $category->id,
            'name' => 'Nouveau nom',
            'code' => 'NEW',
            'price' => 2500,
            'comptant' => 2000,
            'credit' => 3000,
        ])
            ->assertOk()
            ->assertJsonFragment([
                'id' => (string) $service->id,
                'name' => 'Nouveau nom',
                'code' => 'NEW',
                'price' => 2500,
            ]);

        $this->assertSame('Nouveau nom', $service->fresh()->name);
        $this->assertSame('2500.00', $service->fresh()->price);
    }

    public function test_full_edit_from_picker_notifies_opener_after_update(): void
    {
        $user = $this->userWithPermissions();
        $category = $this->category();

        $service = Service::create([
            'category_id' => $category->id,
            'name' => 'Service à corriger',
            'price' => 1000,
            'is_active' => true,
        ]);

        $payload = [
            'category_id' => $category->id,
            'name' => 'Service corrigé',
            'price' => 1500,
            'from_picker' => 1,
        ];

        $redirectUrl = route('services.edit', $service) . '?from_picker=1&updated=1';

        $this->actingAs($user)->put(route('services.update', $service), $payload)
            ->assertRedirect($redirectUrl);

        $this->actingAs($user)->get($redirectUrl)
            ->assertOk()
            ->assertSee('postMessage', false)
            ->assertSee('4m:service-updated', false)
            ->assertSee('Service corrigé', false);
    }

    public function test_visit_forms_use_the_same_instant_service_search(): void
    {
        $user = $this->userWithPermissions();

        $this->actingAs($user)->get(route('visits.create'))
            ->assertOk()
            ->assertSee('servicePickerMixin', false)
            ->assertSee('chooseService', false)
            ->assertSee('Aucun service trouvé', false)
            ->assertSee("exam_items[' + i + '][service_id]", false)
            ->assertDontSee('<select x-model="row.service_id"', false);

        $client = Client::create([
            'type' => 'entreprise',
            'name' => 'Société test',
            'phone' => '0000000000',
        ]);
        $visit = Visit::create([
            'client_id' => $client->id,
            'visit_date' => now()->toDateString(),
        ]);

        $this->actingAs($user)->get(route('visits.edit', $visit))
            ->assertOk()
            ->assertSee('chooseService', false)
            ->assertSee("exam_items[' + i + '][service_id]", false)
            ->assertDontSee('<select x-model="row.service_id"', false);
    }

    public function test_grouped_visit_offers_service_edit_actions_only_with_the_permission(): void
    {
        $user = $this->userWithPermissions();

        $this->actingAs($user)->get(route('visits.grouped.create'))
            ->assertOk()
            ->assertSee('openServiceEditor(pickerIndex(ei, ri))', false)
            ->assertSee('openServiceTab(pickerIndex(ei, ri))', false)
            ->assertSee('keepManualPrice: true', false)
            ->assertSee('Corriger le service sélectionné');

        $user->revokePermissionTo('manage services');

        $this->actingAs($user->fresh())->get(route('visits.grouped.create'))
            ->assertOk()
            ->assertDontSee('openServiceEditor(pickerIndex(ei, ri))', false)
            ->assertDontSee('openServiceTab(pickerIndex(ei, ri))', false)
            ->assertDontSee('Corriger le service sélectionné');
    }
}
