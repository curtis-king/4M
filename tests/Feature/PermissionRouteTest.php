<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PermissionRouteTest extends TestCase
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

    private function invoice(Client $client, User $user): Invoice
    {
        return Invoice::create([
            'client_id' => $client->id,
            'number' => 'F-4M-2026-900002',
            'date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'recipient_type' => 'business',
            'currency' => 'XAF',
            'status' => 'envoyee',
            'created_by' => $user->id,
        ]);
    }

    public function test_monthly_invoice_wizard_requires_create_invoice_permission(): void
    {
        $user = $this->userWithPermissions(['view invoices']);

        $this->actingAs($user)
            ->get(route('invoices.statement.create'))
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('invoices.statement.options', ['insurer_id' => 1]))
            ->assertForbidden();
    }

    public function test_invoice_client_data_requires_write_permission(): void
    {
        $readOnly = $this->userWithPermissions(['view invoices']);
        $client = $this->client();

        $this->actingAs($readOnly)
            ->get(route('invoices.api.client', $client))
            ->assertForbidden();

        $visitCreator = $this->userWithPermissions(['view invoices', 'create visit']);

        $this->actingAs($visitCreator)
            ->get(route('invoices.api.client', $client))
            ->assertOk();
    }

    public function test_devis_client_data_requires_create_or_edit_permission(): void
    {
        $user = $this->userWithPermissions(['view devis']);
        $client = $this->client();

        $this->actingAs($user)
            ->get(route('devis.api.client', $client))
            ->assertForbidden();
    }

    public function test_service_options_are_available_to_billing_roles(): void
    {
        $user = $this->userWithPermissions(['create invoice']);

        $this->actingAs($user)
            ->get(route('services.options'))
            ->assertOk();
    }

    public function test_payment_validation_errors_are_displayed(): void
    {
        $user = $this->userWithPermissions(['view invoices', 'manage payments']);
        $invoice = $this->invoice($this->client(), $user);

        $response = $this->actingAs($user)
            ->from(route('invoices.show', $invoice))
            ->followingRedirects()
            ->post(route('payments.store', $invoice), [
                'amount' => '0',
                'payment_date' => '2026-12-12',
                'method' => 'especes',
                'payer' => 'patient',
            ]);

        $response->assertOk();
        $response->assertSee('Veuillez corriger les erreurs suivantes');
        $response->assertSee('montant');
    }
}
