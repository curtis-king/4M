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

class VisitDesignationTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['view visits', 'create visit', 'edit visit'] as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo(['view visits', 'create visit', 'edit visit']);

        return $user;
    }

    private function client(): Client
    {
        return Client::create([
            'type' => 'entreprise',
            'name' => 'Société désignation',
            'phone' => '0000000000',
        ]);
    }

    private function service(): Service
    {
        $category = ServiceCategory::create([
            'name' => 'Analyses médicales',
            'group' => 'medical',
            'sort_order' => 1,
        ]);

        return Service::create([
            'category_id' => $category->id,
            'name' => 'Numération formule sanguine',
            'code' => 'NFS',
            'price' => 5000,
            'is_active' => true,
        ]);
    }

    public function test_create_form_exposes_the_required_designation_field(): void
    {
        $this->actingAs($this->userWithPermissions())
            ->get(route('visits.create'))
            ->assertOk()
            ->assertSee('Mode de désignation', false)
            ->assertSee('Désignation libre', false)
            ->assertSee('Désignation / numéro de ticket *', false);
    }

    public function test_free_designation_can_be_stored_without_catalog_service(): void
    {
        $user = $this->userWithPermissions();
        $client = $this->client();
        $service = $this->service();

        $this->actingAs($user)->post(route('visits.store'), [
            'client_id' => $client->id,
            'visit_date' => now()->toDateString(),
            'status' => 'realisee',
            'exam_items' => [[
                // Un service peut rester sélectionné dans le navigateur : le mode libre doit l'ignorer.
                'designation_mode' => 'libre',
                'service_id' => $service->id,
                'description' => 'Ticket 12345',
                'quantity' => 1,
                'unit_price' => 5000,
                'discount_type' => 'pourcentage',
                'discount_value' => 0,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $visit = Visit::latest('id')->first();
        $line = $visit->examLines->first();

        $this->assertNotNull($visit);
        $this->assertNull($line->service_id);
        $this->assertSame('libre', $line->item_type);
        $this->assertSame('Ticket 12345', $line->description);
        $this->assertSame('Ticket 12345', $line->designation);
        $this->assertSame('Ticket 12345', $visit->fresh()->invoice_label);

        $this->actingAs($user)->get(route('visits.show', $visit))
            ->assertOk()
            ->assertSee('Ticket 12345');
    }

    public function test_free_designation_requires_a_value(): void
    {
        $this->actingAs($this->userWithPermissions())->post(route('visits.store'), [
            'client_id' => $this->client()->id,
            'visit_date' => now()->toDateString(),
            'status' => 'planifiee',
            'exam_items' => [[
                'designation_mode' => 'libre',
                'service_id' => '',
                'description' => '',
                'quantity' => 1,
                'unit_price' => 5000,
                'discount_type' => 'pourcentage',
                'discount_value' => 0,
            ]],
        ])->assertSessionHasErrors('exam_items.0.description');
    }

    public function test_legacy_service_line_gets_its_designation_from_the_catalog(): void
    {
        $service = $this->service();

        $this->actingAs($this->userWithPermissions())->post(route('visits.store'), [
            'client_id' => $this->client()->id,
            'visit_date' => now()->toDateString(),
            'status' => 'planifiee',
            'exam_items' => [[
                'service_id' => $service->id,
                'quantity' => 1,
                'unit_price' => 5000,
                'discount_type' => 'pourcentage',
                'discount_value' => 0,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $line = Visit::latest('id')->first()->examLines->first();

        $this->assertSame($service->id, $line->service_id);
        $this->assertSame('service', $line->item_type);
        $this->assertSame('Numération formule sanguine', $line->designation);
    }
}
