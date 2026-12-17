<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\InsuranceContract;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\Visit;
use App\Services\SfecException;
use App\Services\SfecService;
use App\Services\StatementService;
use App\Services\VisitInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PeriodicInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(array $permissions = []): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = array_unique(array_merge([
            'view invoices',
            'create invoice',
            'print invoice',
            'view financial data',
        ], $permissions));

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function service(string $name = 'Analyse', float $price = 10000): Service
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

    private function client(string $type, string $name, array $attributes = []): Client
    {
        return Client::create(array_merge([
            'type' => $type,
            'recipient_type' => in_array($type, ['assureur', 'entreprise'], true) ? 'business' : 'individual',
            'name' => $name,
            'phone' => '0610000000',
            'niu' => in_array($type, ['assureur', 'entreprise'], true) ? 'M1234567890123456' : null,
        ], $attributes));
    }

    private function visit(Client $client, string $date, float $price = 10000, ?InsuranceContract $contract = null): Visit
    {
        $visit = Visit::create([
            'client_id' => $client->id,
            'insurance_contract_id' => $contract?->id,
            'visit_date' => $date,
            'status' => 'realisee',
        ]);

        $visit->examLines()->create([
            'service_id' => $this->service()->id,
            'quantity' => 1,
            'unit_price' => $price,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ]);

        $visit->recalculate();

        return $visit->fresh(['client', 'examLines']);
    }

    public function test_free_period_periodic_groups_insured_visit_invoices_on_insurer_share(): void
    {
        $insurer = $this->client('assureur', 'SGAM');
        $company = $this->client('entreprise', 'Entreprise MOKO');
        $contract = InsuranceContract::create([
            'client_id' => $company->id,
            'insurer_id' => $insurer->id,
            'contract_number' => 'CTR-PERIODIC-0001',
            'coverage_rate' => 80,
            'start_date' => '2026-01-01',
            'is_active' => true,
        ]);

        $visitOne = $this->visit($company, '2026-11-20', 10000, $contract);
        $visitTwo = $this->visit($company, '2026-12-05', 20000, $contract);
        $outside = $this->visit($company, '2027-01-10', 30000, $contract);

        $service = app(VisitInvoiceService::class);
        $invoiceOne = $service->createFromVisit($visitOne);
        $invoiceTwo = $service->createFromVisit($visitTwo);
        $service->createFromVisit($outside);

        $statementService = app(StatementService::class);
        $options = $statementService->periodicOptions($insurer, '2026-11-01', '2026-12-31');

        $this->assertCount(2, $options['items']);
        $this->assertSame(24000.0, $options['total_included']);
        $this->assertSame([8000.0, 16000.0], array_column($options['items'], 'included_amount'));

        $periodic = $statementService->createPeriodic(
            $insurer,
            [$invoiceOne->id, $invoiceTwo->id],
            '2026-11-01',
            '2026-12-31',
            0,
            [],
            'custom'
        );

        $this->assertTrue($periodic->isPeriodic());
        $this->assertSame('periodic', $periodic->document_type);
        $this->assertSame('2026-11-01', $periodic->statement_start_date->toDateString());
        $this->assertSame('2026-12-31', $periodic->statement_end_date->toDateString());
        $this->assertSame('custom', $periodic->period_type);
        $this->assertCount(2, $periodic->items);
        $this->assertCount(2, $periodic->periodicItems);
        $this->assertEquals(8000, $periodic->periodicItems[0]->included_amount);
        $this->assertEquals(16000, $periodic->periodicItems[1]->included_amount);
        $this->assertEquals(24000, $periodic->total);
        $this->assertEquals(24000, $periodic->insurance_covered);
        $this->assertNull($periodic->sfecCertificationBlockReason());

        // Les factures incluses ne sont plus proposées tant que la facture périodique est active.
        $this->assertCount(0, $statementService->periodicOptions($insurer, '2026-11-01', '2026-12-31')['items']);

        // Une fois annulée, les factures de visite redeviennent éligibles.
        $periodic->update(['status' => 'annulee']);
        $this->assertCount(2, $statementService->periodicOptions($insurer, '2026-11-01', '2026-12-31')['items']);
    }

    public function test_periodic_company_aggregates_non_insured_visit_invoices_and_is_certifiable(): void
    {
        $company = $this->client('entreprise', 'Entreprise TRESSOR');

        $invoiceOne = app(VisitInvoiceService::class)->createFromVisit($this->visit($company, '2026-12-01', 10000));
        $invoiceTwo = app(VisitInvoiceService::class)->createFromVisit($this->visit($company, '2026-12-15', 5000));

        // La facture de visite d'une entreprise n'est pas certifiable directement.
        $this->assertNotNull($invoiceOne->fresh()->sfecCertificationBlockReason());

        $statementService = app(StatementService::class);
        $periodic = $statementService->createPeriodic(
            $company,
            [$invoiceOne->id, $invoiceTwo->id],
            '2026-12-01',
            '2026-12-31'
        );

        $this->assertEquals(15000, $periodic->total);
        $this->assertEquals(15000, $periodic->insurance_covered);
        $this->assertNull($periodic->sfecCertificationBlockReason());

        CompanySetting::instance()->update(['sfec_api_key_sandbox' => 'test-key']);
        Http::fake(['https://sandbox.api.sfec.gouv.cg/*' => Http::response([
            'certification_number' => 'CERT-PERIODIC-001',
            'signature' => 'sig',
            'qr_code' => 'data:image/png;base64,AAAA',
        ], 200)]);

        $data = app(SfecService::class)->certify($periodic->refresh());

        $this->assertSame('CERT-PERIODIC-001', $data['certification_number']);

        $sent = Http::recorded();
        $this->assertNotEmpty($sent);
        $payload = $sent[0][0]->data();
        $this->assertSame('business', $payload['recipient_type']);
        $this->assertEquals(15000, $payload['total_amount']);
        $this->assertEquals(15000, $payload['amount_due']);
        $this->assertCount(2, $payload['items']);
        $this->assertEquals(15000, array_sum(array_column($payload['items'], 'subtotal')));
    }

    public function test_individual_non_insured_visit_invoice_is_certifiable_but_periodic_is_blocked(): void
    {
        $individual = $this->client('particulier', 'Ngoma Pierre');
        $visitInvoice = app(VisitInvoiceService::class)
            ->createFromVisit($this->visit($individual, '2026-12-08', 12000));

        $this->assertNull($visitInvoice->fresh()->sfecCertificationBlockReason());

        $periodic = app(StatementService::class)->createPeriodic(
            $individual,
            [$visitInvoice->id],
            '2026-12-01',
            '2026-12-31'
        );

        $this->assertEquals(12000, $periodic->total);
        $this->assertNotNull($periodic->sfecCertificationBlockReason());

        CompanySetting::instance()->update(['sfec_api_key_sandbox' => 'test-key']);
        Http::fake(['https://sandbox.api.sfec.gouv.cg/*' => Http::response([
            'certification_number' => 'CERT-INDIVIDUAL-001',
            'signature' => 'sig',
            'qr_code' => 'data:image/png;base64,AAAA',
        ], 200)]);

        $visitInvoice->update(['status' => 'envoyee']);
        $data = app(SfecService::class)->certify($visitInvoice->fresh());
        $this->assertSame('CERT-INDIVIDUAL-001', $data['certification_number']);

        $this->expectException(SfecException::class);
        $this->expectExceptionMessage('certifiées directement');
        app(SfecService::class)->certify($periodic->refresh());
    }

    public function test_certification_endpoint_refuses_blocked_periodic_invoice_for_individual(): void
    {
        $user = $this->userWithPermissions();
        $individual = $this->client('particulier', 'Luyeye Marie');
        $visitInvoice = app(VisitInvoiceService::class)
            ->createFromVisit($this->visit($individual, '2026-12-09', 12000));

        $periodic = app(StatementService::class)->createPeriodic(
            $individual,
            [$visitInvoice->id],
            '2026-12-01',
            '2026-12-31'
        );
        $periodic->update(['status' => 'envoyee']);

        $this->actingAs($user)
            ->post(route('invoices.certify', $periodic))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertFalse($periodic->fresh()->sfec_certified);
    }

    public function test_visit_invoice_cannot_be_included_in_two_active_periodic_invoices_and_is_released_when_cancelled(): void
    {
        $individual = $this->client('particulier', 'Ngoma Pierre');
        $visitInvoice = app(VisitInvoiceService::class)
            ->createFromVisit($this->visit($individual, '2026-12-08', 12000));

        $statementService = app(StatementService::class);
        $first = $statementService->createPeriodic($individual, [$visitInvoice->id], '2026-12-01', '2026-12-31');

        $this->assertCount(0, $statementService->periodicOptions($individual, '2026-12-01', '2026-12-31')['items']);

        try {
            $statementService->createPeriodic($individual, [$visitInvoice->id], '2026-12-01', '2026-12-31');
            $this->fail('Une facture déjà incluse ne doit pas pouvoir être regroupée à nouveau.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Aucune facture de visite éligible', $e->getMessage());
        }

        $first->update(['status' => 'annulee']);

        $this->assertCount(1, $statementService->periodicOptions($individual, '2026-12-01', '2026-12-31')['items']);
        $second = $statementService->createPeriodic($individual, [$visitInvoice->id], '2026-12-01', '2026-12-31');
        $this->assertTrue($second->isPeriodic());
    }

    public function test_options_endpoint_lists_periodic_visit_invoices_for_recipient_and_free_dates(): void
    {
        $user = $this->userWithPermissions();
        $individual = $this->client('particulier', 'Ngoma Pierre');
        $visitInvoice = app(VisitInvoiceService::class)
            ->createFromVisit($this->visit($individual, '2026-12-08', 12000));

        $this->actingAs($user)
            ->getJson(route('invoices.statement.options', [
                'recipient_id' => $individual->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
            ]))
            ->assertOk()
            ->assertJsonPath('recipient.id', $individual->id)
            ->assertJsonPath('items.0.id', $visitInvoice->id)
            ->assertJsonPath('items.0.included_amount', 12000)
            ->assertJsonPath('total_included', 12000);

        $this->actingAs($user)
            ->getJson(route('invoices.statement.options', [
                'recipient_id' => $individual->id,
                'start_date' => '2027-01-01',
                'end_date' => '2027-01-31',
            ]))
            ->assertOk()
            ->assertJsonCount(0, 'items');
    }

    public function test_included_visit_invoice_cannot_be_edited_or_deleted_while_periodic_is_active(): void
    {
        $user = $this->userWithPermissions(['edit invoice', 'delete invoice']);
        $individual = $this->client('particulier', 'Ngoma Pierre');
        $visitInvoice = app(VisitInvoiceService::class)
            ->createFromVisit($this->visit($individual, '2026-12-08', 12000));

        $periodic = app(StatementService::class)->createPeriodic(
            $individual,
            [$visitInvoice->id],
            '2026-12-01',
            '2026-12-31'
        );

        $this->assertTrue($visitInvoice->fresh()->isIncludedInActivePeriodic());

        $this->actingAs($user)
            ->get(route('invoices.edit', $visitInvoice))
            ->assertRedirect(route('invoices.show', $visitInvoice))
            ->assertSessionHas('error');

        $this->actingAs($user)
            ->delete(route('invoices.destroy', $visitInvoice))
            ->assertRedirect(route('invoices.show', $visitInvoice))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('invoices', ['id' => $visitInvoice->id]);

        $periodic->update(['status' => 'annulee']);
        $this->assertFalse($visitInvoice->fresh()->isIncludedInActivePeriodic());
        $this->actingAs($user)->get(route('invoices.edit', $visitInvoice))->assertOk();
    }

    public function test_legacy_direct_invoice_without_visit_id_still_marks_visit_as_billed(): void
    {
        $individual = $this->client('particulier', 'Ngoma Pierre');
        $visit = $this->visit($individual, '2026-12-08', 12000);

        $legacyInvoice = Invoice::create([
            'client_id' => $individual->id,
            'recipient_type' => 'individual',
            'date' => '2026-12-08',
            'due_date' => '2027-01-07',
            'status' => 'brouillon',
            'currency' => 'XAF',
            'invoice_type' => 'standard',
            'tax_rate' => 0,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ]);
        $legacyInvoice->items()->create([
            'source_visit_id' => $visit->id,
            'description' => 'Analyse',
            'type' => 'analyse',
            'item_type' => 'service',
            'quantity' => 1,
            'unit_price' => 12000,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ]);
        $legacyInvoice->recalculate();

        $this->assertTrue($visit->fresh()->isBilled());
        $this->assertTrue($visit->fresh()->billingItems()->exists());
        $this->assertCount(0, $visit->fresh()->statementItems);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('déjà facturée');
        app(VisitInvoiceService::class)->createFromVisit($visit->fresh());
    }

    public function test_periodic_invoice_view_renders_free_period_wizard(): void
    {
        $user = $this->userWithPermissions();

        $this->actingAs($user)
            ->get(route('invoices.statement.create'))
            ->assertOk()
            ->assertSee('Regroupement de factures de visite sur une période libre', false)
            ->assertSee('Destinataire');
    }
}
