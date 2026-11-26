<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class GlobalDiscountTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermission(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permissions = ['view invoices', 'create invoice', 'edit invoice', 'view devis', 'create devis'];
        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function payload(float $discountValue): array
    {
        return [
            'walk_in_name' => 'Client test',
            'recipient_type' => 'business',
            'currency' => 'XAF',
            'date' => now()->format('Y-m-d'),
            'due_date' => now()->addDays(7)->format('Y-m-d'),
            'payment_status' => 'a_credit',
            'tax_rate' => 0,
            'discount_type' => 'pourcentage',
            'discount_value' => $discountValue,
            'items' => json_encode([[
                'service_id' => null,
                'description' => 'Prestation test',
                'type' => 'analyse',
                'quantity' => 1,
                'unit_price' => 1000,
                'discount_type' => 'aucun',
                'discount_value' => 0,
            ]]),
        ];
    }

    public function test_global_percentage_discount_accepts_10(): void
    {
        $this->actingAs($this->userWithPermission())
            ->post(route('invoices.store'), $this->payload(10))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $invoice = Invoice::latest('id')->first();
        $this->assertEquals(10, (float) $invoice->discount_value);
        $this->assertEquals(900, (float) $invoice->total);
    }

    public function test_global_percentage_discount_rejects_more_than_100(): void
    {
        $this->actingAs($this->userWithPermission())
            ->post(route('invoices.store'), $this->payload(101))
            ->assertSessionHasErrors('discount_value');
    }

    public function test_free_designation_is_saved_as_a_service_without_catalog_link(): void
    {
        $payload = $this->payload(0);
        $items = json_decode($payload['items'], true);
        $items[0]['designation_mode'] = 'libre';
        $items[0]['description'] = 'Ticket 12345';
        $payload['items'] = json_encode($items);

        $user = $this->userWithPermission();

        $this->actingAs($user)
            ->post(route('invoices.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $invoice = Invoice::latest('id')->first();
        $item = $invoice->items()->first();

        $this->assertSame('Ticket 12345', $item->description);
        $this->assertNull($item->service_id);
        $this->assertSame('service', $item->item_type);

        $this->actingAs($user)->get(route('invoices.edit', $invoice))
            ->assertOk()
            ->assertSee('Désignation libre');

        $this->actingAs($user)->put(route('invoices.update', $invoice), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('service', $invoice->items()->first()->item_type);
        $this->assertNull($invoice->items()->first()->service_id);
    }

    public function test_catalogue_mode_requires_a_selected_service(): void
    {
        $payload = $this->payload(0);
        $items = json_decode($payload['items'], true);
        $items[0]['designation_mode'] = 'service';
        $payload['items'] = json_encode($items);

        $this->actingAs($this->userWithPermission())
            ->post(route('invoices.store'), $payload)
            ->assertSessionHasErrors('items.0.service_id');
    }

    public function test_editing_an_existing_manual_product_preserves_its_item_type(): void
    {
        $user = $this->userWithPermission();
        $payload = $this->payload(0);

        $this->actingAs($user)->post(route('invoices.store'), $payload)
            ->assertSessionHasNoErrors();

        $invoice = Invoice::latest('id')->first();
        $items = json_decode($payload['items'], true);
        $items[0]['designation_mode'] = 'libre';
        $items[0]['item_type'] = 'produit';
        $payload['items'] = json_encode($items);

        $this->actingAs($user)->put(route('invoices.update', $invoice), $payload)
            ->assertSessionHasNoErrors();

        $this->assertSame('produit', $invoice->items()->first()->item_type);
    }

    public function test_discount_inputs_no_longer_force_steps_of_100(): void
    {
        $user = $this->userWithPermission();

        $this->actingAs($user)->get(route('invoices.create'))
            ->assertOk()
            ->assertDontSee('step="100"', false)
            ->assertSee('step="0.01"', false);

        $this->actingAs($user)->get(route('devis.create'))
            ->assertOk()
            ->assertDontSee('step="100"', false);
    }
}
