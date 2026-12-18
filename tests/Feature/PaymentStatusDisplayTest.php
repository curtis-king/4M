<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PaymentStatusDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_status_is_deducted_from_paid_amount(): void
    {
        $invoice = new Invoice(['total' => 10000, 'paid_amount' => 0, 'status' => 'envoyee']);
        $this->assertSame('a_credit', $invoice->payment_status);
        $this->assertSame('À crédit', $invoice->payment_status_label);

        $invoice->paid_amount = 4000;
        $this->assertSame('acompte', $invoice->payment_status);
        $this->assertSame('Acompte', $invoice->payment_status_label);

        $invoice->paid_amount = 10000;
        $this->assertSame('payee', $invoice->payment_status);
        $this->assertSame('Payée', $invoice->payment_status_label);
    }

    public function test_status_is_visible_on_invoice_page_and_print_template(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['view invoices', 'print invoice'] as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo(['view invoices', 'print invoice']);

        $invoice = Invoice::create([
            'number' => 'F-TEST-PARTIEL-000001',
            'date' => now(),
            'due_date' => now()->addDays(30),
            'status' => 'partiel',
            'payment_status' => 'acompte',
            'subtotal' => 10000,
            'total' => 10000,
            'paid_amount' => 4000,
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Acompte');

        $this->actingAs($user)
            ->get(route('invoices.print', $invoice))
            ->assertOk()
            ->assertSee('Acompte')
            ->assertSee('Déjà payé')
            ->assertSee('Reste à payer');
    }

    public function test_print_shows_insurance_breakdown_for_visit_invoice(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['view invoices', 'print invoice'] as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo(['view invoices', 'print invoice']);

        $invoice = Invoice::create([
            'number' => 'F-TEST-ASSUR-000001',
            'date' => now(),
            'due_date' => now()->addDays(30),
            'status' => 'envoyee',
            'payment_status' => 'a_credit',
            'subtotal' => 100000,
            'total' => 100000,
            'insurance_covered' => 70000,
            'patient_amount' => 30000,
            'paid_amount' => 0,
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('invoices.print', $invoice))
            ->assertOk()
            ->assertSee('Assurance')
            ->assertSee('70 000')
            ->assertSee('Ticket modérateur')
            ->assertSee('30 000')
            ->assertSee('Déjà payé')
            ->assertSee('Reste à payer')
            ->assertSee('100 000');

        $statement = Invoice::create([
            'number' => 'F-TEST-RELEVE-000001',
            'date' => now(),
            'due_date' => now()->addDays(30),
            'status' => 'envoyee',
            'payment_status' => 'a_credit',
            'is_statement' => true,
            'document_type' => 'periodic',
            'subtotal' => 100000,
            'total' => 70000,
            'insurance_covered' => 70000,
            'patient_amount' => 0,
            'paid_amount' => 0,
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('invoices.print', $statement))
            ->assertOk()
            ->assertSee('Part assureur')
            ->assertDontSee('Ticket modérateur');
    }
}
