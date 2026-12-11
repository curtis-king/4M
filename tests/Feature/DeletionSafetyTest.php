<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DeletionSafetyTest extends TestCase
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

    private function client(): Client
    {
        return Client::create([
            'type' => 'entreprise',
            'recipient_type' => 'business',
            'name' => 'CLIENT TEST',
            'phone' => '0610000000',
        ]);
    }

    private function invoice(Client $client, User $user, string $number = 'F-4M-2026-900001'): Invoice
    {
        return Invoice::create([
            'client_id' => $client->id,
            'number' => $number,
            'date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'recipient_type' => 'business',
            'currency' => 'XAF',
            'status' => 'brouillon',
            'created_by' => $user->id,
        ]);
    }

    public function test_deleting_a_client_with_invoices_is_refused(): void
    {
        $user = $this->userWithPermissions(['view clients', 'delete client']);
        $client = $this->client();
        $invoice = $this->invoice($client, $user);

        $response = $this->actingAs($user)->delete(route('clients.destroy', $client));

        $response->assertRedirect(route('clients.index'));
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('clients', ['id' => $client->id]);
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);
    }

    public function test_deleting_a_client_with_visits_is_refused(): void
    {
        $user = $this->userWithPermissions(['view clients', 'delete client']);
        $client = $this->client();
        Visit::create([
            'client_id' => $client->id,
            'visit_date' => '2026-12-01',
            'status' => 'realisee',
        ]);

        $response = $this->actingAs($user)->delete(route('clients.destroy', $client));

        $response->assertRedirect(route('clients.index'));
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('clients', ['id' => $client->id]);
        $this->assertDatabaseHas('visites', ['client_id' => $client->id]);
    }

    public function test_deleting_a_client_without_documents_is_allowed(): void
    {
        $user = $this->userWithPermissions(['view clients', 'delete client']);
        $client = $this->client();

        $response = $this->actingAs($user)->delete(route('clients.destroy', $client));

        $response->assertRedirect(route('clients.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
    }

    public function test_deleting_a_user_preserves_the_invoices_they_created(): void
    {
        $admin = $this->userWithPermissions(['manage users']);
        $author = User::factory()->create();
        $client = $this->client();
        $invoice = $this->invoice($client, $author);

        $response = $this->actingAs($admin)->delete(route('users.destroy', $author));

        $response->assertRedirect(route('users.index'));
        $this->assertDatabaseMissing('users', ['id' => $author->id]);
        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'created_by' => null,
        ]);
    }
}
