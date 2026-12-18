<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\InsuranceContract;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\Visit;
use App\Services\VisitInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class VisitDirectInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(array $permissions = []): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = array_unique(array_merge([
            'view visits',
            'create invoice',
            'view financial data',
        ], $permissions));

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
            'name' => 'AIRTEL CONGO',
            'phone' => '0610000000',
        ]);
    }

    private function service(string $name = 'Numération formule sanguine', float $price = 10000): Service
    {
        $category = ServiceCategory::firstOrCreate(
            ['name' => 'Analyses médicales'],
            ['group' => 'medical', 'sort_order' => 1]
        );

        return Service::create([
            'category_id' => $category->id,
            'name' => $name,
            'code' => strtoupper(substr(md5($name), 0, 6)),
            'price' => $price,
            'is_active' => true,
        ]);
    }

    private function visit(array $attributes = []): Visit
    {
        return Visit::create(array_merge([
            'client_id' => $this->client()->id,
            'visit_date' => '2026-12-01',
            'status' => 'realisee',
        ], $attributes));
    }

    public function test_it_generates_a_draft_invoice_from_an_uninsured_realised_visit(): void
    {
        $user = $this->userWithPermissions();
        $visit = $this->visit();
        $visit->examLines()->create([
            'service_id' => $this->service()->id,
            'quantity' => 1,
            'unit_price' => 10000,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ]);
        $visit->examLines()->create([
            'service_id' => $this->service('Glycémie', 5000)->id,
            'quantity' => 1,
            'unit_price' => 5000,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ]);

        $response = $this->actingAs($user)->post(route('visits.invoice', $visit));

        $invoice = Invoice::firstOrFail();

        $response->assertRedirect(route('invoices.show', $invoice));

        $this->assertSame('brouillon', $invoice->status);
        $this->assertSame('a_credit', $invoice->payment_status);
        $this->assertFalse($invoice->is_statement);
        $this->assertSame('visit', $invoice->document_type);
        $this->assertSame($visit->id, $invoice->visit_id);
        $this->assertSame($visit->client_id, $invoice->client_id);
        $this->assertSame('2026-12-01', $invoice->date->toDateString());
        $this->assertSame('2026-12-31', $invoice->due_date->toDateString());
        $this->assertEquals(0, $invoice->tax_rate);
        $this->assertEquals(15000, $invoice->total);

        $this->assertCount(2, $invoice->items);
        foreach ($invoice->items as $item) {
            $this->assertSame($visit->id, $item->source_visit_id);
        }

        $this->assertTrue($visit->fresh()->isBilled());
    }

    public function test_it_does_not_create_a_second_invoice_on_double_submission(): void
    {
        $user = $this->userWithPermissions();
        $visit = $this->visit();
        $visit->examLines()->create([
            'service_id' => $this->service()->id,
            'quantity' => 1,
            'unit_price' => 10000,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ]);

        $this->actingAs($user)->post(route('visits.invoice', $visit))
            ->assertRedirect();

        $second = $this->actingAs($user)->post(route('visits.invoice', $visit));

        $second->assertRedirect(route('visits.show', $visit));
        $second->assertSessionHas('error');

        $this->assertSame(1, Invoice::count());
    }

    public function test_it_generates_a_visit_invoice_with_insurer_split_for_an_insured_visit(): void
    {
        $user = $this->userWithPermissions();
        $insurer = Client::create([
            'type' => 'assureur',
            'recipient_type' => 'business',
            'name' => 'NASSIMA',
            'phone' => '0620000000',
        ]);
        $contract = InsuranceContract::create([
            'client_id' => $this->client()->id,
            'insurer_id' => $insurer->id,
            'contract_number' => 'CTR-TEST-0001',
            'coverage_rate' => 80,
            'start_date' => '2026-01-01',
            'is_active' => true,
        ]);
        $visit = $this->visit(['insurance_contract_id' => $contract->id]);
        $visit->examLines()->create([
            'service_id' => $this->service()->id,
            'quantity' => 1,
            'unit_price' => 10000,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ]);

        $response = $this->actingAs($user)->post(route('visits.invoice', $visit));

        $invoice = Invoice::firstOrFail();

        $response->assertRedirect(route('invoices.show', $invoice));
        $this->assertSame('visit', $invoice->document_type);
        $this->assertSame($visit->id, $invoice->visit_id);
        $this->assertSame($contract->id, $invoice->insurance_contract_id);
        $this->assertFalse($invoice->is_statement);
        // Ticket client : remise de prise en charge = part assureur (80 %),
        // net = part patient (20 %).
        $this->assertEquals(2000, $invoice->total);
        $this->assertEquals(8000, $invoice->insurance_covered);
        $this->assertEquals(2000, $invoice->patient_amount);
        $this->assertTrue($visit->fresh()->isBilled());

        $item = $invoice->items->first();
        $this->assertEquals(80, (float) $item->coverage_discount_rate);
        $this->assertEquals(8000, (float) $item->coverage_discount_amount);
        $this->assertEquals(2000, (float) $item->net_amount);

        // La facture de visite assurée est le ticket client certifiable.
        $this->assertNull($invoice->fresh()->sfecCertificationBlockReason());
    }

    public function test_it_refuses_a_visit_without_exam_lines(): void
    {
        $user = $this->userWithPermissions();
        $visit = $this->visit();

        $response = $this->actingAs($user)->post(route('visits.invoice', $visit));

        $response->assertRedirect(route('visits.show', $visit));
        $response->assertSessionHas('error');
        $this->assertSame(0, Invoice::count());
    }

    public function test_it_refuses_a_visit_that_is_not_realised(): void
    {
        $user = $this->userWithPermissions();
        $visit = $this->visit(['status' => 'planifiee']);
        $visit->examLines()->create([
            'service_id' => $this->service()->id,
            'quantity' => 1,
            'unit_price' => 10000,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ]);

        $response = $this->actingAs($user)->post(route('visits.invoice', $visit));

        $response->assertRedirect(route('visits.show', $visit));
        $response->assertSessionHas('error');
        $this->assertSame(0, Invoice::count());
    }

    public function test_a_user_without_create_invoice_permission_cannot_bill_a_visit(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'view visits']);
        $user = User::factory()->create();
        $user->givePermissionTo(['view visits']);

        $visit = $this->visit();
        $visit->examLines()->create([
            'service_id' => $this->service()->id,
            'quantity' => 1,
            'unit_price' => 10000,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ]);

        $this->actingAs($user)->post(route('visits.invoice', $visit))->assertForbidden();

        $this->assertSame(0, Invoice::count());
    }

    public function test_the_visits_list_shows_billing_status_amount_and_invoice_link(): void
    {
        $user = $this->userWithPermissions();
        $this->actingAs($user);

        $unbilled = $this->visit();
        $unbilled->examLines()->create([
            'service_id' => $this->service()->id,
            'quantity' => 1,
            'unit_price' => 106500,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ]);
        $unbilled->recalculate();

        $billed = $this->visit(['visit_date' => '2026-11-10']);
        $billed->examLines()->create([
            'service_id' => $this->service('Glycémie', 5000)->id,
            'quantity' => 1,
            'unit_price' => 5000,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ]);
        $billed->recalculate();
        $invoice = app(VisitInvoiceService::class)->createFromVisit($billed);

        $response = $this->actingAs($user)->get(route('visits.index'));

        $response->assertOk();
        $response->assertSee('À facturer');
        $response->assertSee('Facturée');
        $response->assertSee('106 500 FCFA');
        $response->assertSee($invoice->number);
        $response->assertSee('Facturer');
        $response->assertSee(route('visits.invoice', $unbilled), false);
    }
}
