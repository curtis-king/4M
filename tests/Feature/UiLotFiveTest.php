<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Refonte UI — lot 5 : documents imprimés alignés sur Design.md § 7.
 */
class UiLotFiveTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['view invoices', 'print invoice'] as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }
        $user = User::factory()->create();
        $user->givePermissionTo(['view invoices', 'print invoice']);

        return $user;
    }

    private function invoice(string $clientType, array $attributes): Invoice
    {
        $client = Client::create([
            'type' => $clientType,
            'recipient_type' => $clientType === 'particulier' ? 'individual' : 'business',
            'name' => 'DESTINATAIRE '.strtoupper($clientType),
            'phone' => '06'.random_int(10000000, 99999999),
        ]);

        return Invoice::create(array_merge([
            'client_id' => $client->id,
            'date' => '2026-12-18',
            'due_date' => '2027-01-17',
            'status' => 'envoyee',
            'subtotal' => 10000,
            'total' => 10000,
            'currency' => 'XAF',
        ], $attributes));
    }

    public function test_document_titles_follow_the_glossary(): void
    {
        $user = $this->user();

        $this->actingAs($user)->get(route('invoices.print', $this->invoice('particulier', ['document_type' => 'visit'])))
            ->assertOk()->assertSee('FACTURE PATIENT')->assertSee('#C8102E', false);

        $this->actingAs($user)->get(route('invoices.print', $this->invoice('assureur', ['document_type' => 'periodic', 'is_statement' => true])))
            ->assertOk()->assertSee('FACTURE ASSUREUR');

        $this->actingAs($user)->get(route('invoices.print', $this->invoice('entreprise', ['document_type' => 'periodic', 'is_statement' => true])))
            ->assertOk()->assertSee('FACTURE ENTREPRISE');
    }

    public function test_print_page_can_launch_printing_automatically(): void
    {
        $invoice = $this->invoice('particulier', []);

        $this->actingAs($this->user())->get(route('invoices.print', [$invoice, 'auto' => 1]))
            ->assertOk()->assertSee('window.print()', false);
    }
}
