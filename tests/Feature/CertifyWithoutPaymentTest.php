<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use App\Services\SfecService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CertifyWithoutPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_can_be_certified_without_any_payment(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['view invoices', 'print invoice'] as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo(['view invoices', 'print invoice']);

        $invoice = Invoice::create([
            'number' => 'F-TEST-000001',
            'date' => now(),
            'due_date' => now()->addDays(30),
            'status' => 'envoyee',
            'subtotal' => 10000,
            'total' => 10000,
            'created_by' => $user->id,
        ]);

        $this->assertSame(0, $invoice->payments()->count());

        $this->actingAs($user)
            ->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Certifier SFEC');

        $this->mock(SfecService::class, function ($mock) {
            $mock->shouldReceive('certify')->once()->andReturn([
                'certification_number' => 'CERT-TEST-001',
                'signature' => 'signature-test',
                'short_signature' => 'short-test',
                'qr_code' => 'data:image/png;base64,AAAA',
                'identifier' => 'IDENT-TEST',
            ]);
        });

        $this->actingAs($user)
            ->post(route('invoices.certify', $invoice))
            ->assertRedirect();

        $invoice->refresh();

        $this->assertTrue($invoice->sfec_certified);
        $this->assertSame('CERT-TEST-001', $invoice->sfec_certification_number);
        $this->assertSame('AAAA', $invoice->sfec_qr_code);
    }
}
