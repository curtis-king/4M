<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PermissionUiTest extends TestCase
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

    public function test_read_only_client_role_does_not_see_creation_or_deletion_actions(): void
    {
        $user = $this->userWithPermissions(['view clients']);
        Client::create([
            'type' => 'entreprise',
            'recipient_type' => 'business',
            'name' => 'CLIENT LECTURE SEULE',
            'phone' => '0610000000',
        ]);

        $response = $this->actingAs($user)->get(route('clients.index'));

        $response->assertOk();
        $response->assertDontSee('Nouveau client');
        $response->assertDontSee(route('clients.edit', 1));
        $response->assertDontSee('Supprimer définitivement');
    }

    public function test_read_only_invoice_role_does_not_see_creation_actions(): void
    {
        $user = $this->userWithPermissions(['view invoices']);

        $response = $this->actingAs($user)->get(route('invoices.index'));

        $response->assertOk();
        $response->assertDontSee('Nouvelle facture');
        $response->assertDontSee('Facture mensuelle');
    }
}
