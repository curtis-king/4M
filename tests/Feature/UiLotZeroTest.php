<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Visit;
use App\Support\Ui;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Refonte UI — lot 0 (doc/proposition-refonte-ui.md § 4).
 */
class UiLotZeroTest extends TestCase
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

    private function invoice(User $user, array $attributes = []): Invoice
    {
        return Invoice::create(array_merge([
            'date' => now(),
            'due_date' => now()->addDays(30),
            'status' => 'envoyee',
            'subtotal' => 10000,
            'total' => 10000,
            'currency' => 'XAF',
            'created_by' => $user->id,
        ], $attributes));
    }

    public function test_status_codes_are_displayed_with_french_labels(): void
    {
        $this->assertSame('Réalisée', Ui::label('realisee'));
        $this->assertSame('Envoyée', Ui::label('envoyee'));
        $this->assertSame('Annulée', Ui::label('annulee'));
        $this->assertSame('Planifiée', Ui::label('planifiee'));
        $this->assertSame('À crédit', Ui::label('a_credit'));
        $this->assertSame('Mobile Money', Ui::label('mobile_money'));
        $this->assertSame('—', Ui::label(null));
        $this->assertSame('Code inconnu', Ui::label('code_inconnu'));
        $this->assertSame('FCFA', Ui::currency('XAF'));
        $this->assertSame('USD', Ui::currency('USD'));
    }

    public function test_certified_invoice_does_not_offer_status_changes(): void
    {
        $user = $this->userWithPermissions(['view invoices', 'edit invoice', 'print invoice', 'view financial data']);
        $invoice = $this->invoice($user, [
            'sfec_certified' => true,
            'sfec_certification_number' => 'CERT-LOT0-001',
        ]);

        $this->actingAs($user)
            ->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('son statut ne peut plus être modifié', false)
            ->assertDontSee('Repasser en brouillon')
            ->assertDontSee('Annuler la facture')
            ->assertSee('FCFA')
            ->assertSee('Envoyée');
    }

    public function test_draft_invoice_offers_only_allowed_transitions(): void
    {
        $user = $this->userWithPermissions(['view invoices', 'edit invoice']);
        $invoice = $this->invoice($user, ['status' => 'brouillon']);

        $this->actingAs($user)
            ->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Marquer comme envoyée')
            ->assertSee('Annuler la facture')
            ->assertDontSee('Repasser en brouillon');

        $this->actingAs($user)
            ->patch(route('invoices.status', $invoice), ['status' => 'envoyee'])
            ->assertRedirect();

        $this->assertSame('envoyee', $invoice->fresh()->status);
    }

    public function test_visit_list_uses_french_labels_and_pagination(): void
    {
        $user = $this->userWithPermissions(['view visits']);
        $client = Client::create([
            'type' => 'particulier',
            'recipient_type' => 'individual',
            'name' => 'PATIENT TEST',
            'phone' => '0610000001',
        ]);

        for ($i = 0; $i < 16; $i++) {
            Visit::create([
                'client_id' => $client->id,
                'visit_date' => now()->subDays($i),
                'status' => 'realisee',
            ]);
        }

        $this->actingAs($user)
            ->get(route('visits.index'))
            ->assertOk()
            ->assertSee('Réalisée')
            ->assertDontSee('Realisee')
            ->assertSee('sur')
            ->assertDontSee('Showing');
    }

    public function test_empty_menu_sections_are_hidden(): void
    {
        $user = $this->userWithPermissions(['view dashboard', 'view clients']);

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Patients &amp; clients', false)
            ->assertDontSee('>Laboratoire</p>', false)
            ->assertDontSee('>Administration</p>', false);
    }
}
