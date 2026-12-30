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
 * doc/corrections-30-12-2026.md, lot 4 : menu « Actions ▾ » des factures,
 * limité aux actions permises par le statut et les droits.
 */
class InvoiceActionsMenuTest extends TestCase
{
    use RefreshDatabase;

    private const ALL = ['view invoices', 'edit invoice', 'print invoice', 'delete invoice', 'manage payments', 'view financial data'];

    private function user(array $permissions = self::ALL): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function invoice(array $attributes = []): Invoice
    {
        $client = Client::create(['type' => 'particulier', 'recipient_type' => 'individual', 'name' => 'NGOMA Pierre', 'phone' => '061234567']);

        return Invoice::create(array_merge([
            'number' => 'F-TEST-'.random_int(100000, 999999),
            'client_id' => $client->id,
            'date' => now(),
            'due_date' => now()->addDays(30),
            'status' => 'brouillon',
            'subtotal' => 10000,
            'total' => 10000,
            'patient_amount' => 10000,
            'currency' => 'XAF',
        ], $attributes));
    }

    private function menuOf(string $html): string
    {
        $start = mb_strpos($html, 'aria-haspopup="menu"');
        $this->assertNotFalse($start, 'Menu « Actions » absent.');

        return mb_substr($html, $start, 6000);
    }

    public function test_draft_offers_edit_send_and_delete(): void
    {
        $invoice = $this->invoice();
        $menu = $this->menuOf($this->actingAs($this->user())->get(route('invoices.show', $invoice))->assertOk()->getContent());

        foreach (['Imprimer', 'Modifier', 'Marquer comme envoyée', 'Annuler la facture', 'Supprimer'] as $label) {
            $this->assertStringContainsString($label, $menu);
        }
        $this->assertStringNotContainsString('Certifier SFEC', $menu);
        $this->assertStringNotContainsString('Encaisser', $menu);
    }

    public function test_sent_invoice_offers_payment_and_certification_but_not_delete(): void
    {
        $invoice = $this->invoice(['status' => 'envoyee']);
        $menu = $this->menuOf($this->actingAs($this->user())->get(route('invoices.index'))->assertOk()->getContent());

        foreach (['Voir la facture', 'Encaisser', 'Repasser en brouillon', 'Certifier SFEC', 'Annuler la facture'] as $label) {
            $this->assertStringContainsString($label, $menu);
        }
        $this->assertStringNotContainsString('>Modifier<', $menu);
        $this->assertStringNotContainsString('>Supprimer<', $menu);
    }

    public function test_certified_invoice_offers_no_change(): void
    {
        $invoice = $this->invoice(['status' => 'envoyee', 'sfec_certified' => true]);
        $menu = $this->menuOf($this->actingAs($this->user())->get(route('invoices.show', $invoice))->assertOk()->getContent());

        $this->assertStringContainsString('Imprimer', $menu);
        foreach (['Modifier', 'Marquer comme envoyée', 'Repasser en brouillon', 'Certifier SFEC', 'Annuler la facture', 'Supprimer'] as $label) {
            $this->assertStringNotContainsString($label, $menu);
        }
    }

    public function test_menu_follows_permissions(): void
    {
        $invoice = $this->invoice();
        $menu = $this->menuOf($this->actingAs($this->user(['view invoices']))->get(route('invoices.index'))->assertOk()->getContent());

        $this->assertStringContainsString('Voir la facture', $menu);
        foreach (['Imprimer', 'Modifier', 'Marquer comme envoyée', 'Annuler la facture', 'Supprimer'] as $label) {
            $this->assertStringNotContainsString($label, $menu);
        }
    }
}
