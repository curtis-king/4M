<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\InsuranceContract;
use App\Models\Invoice;
use App\Models\InvoicePeriodItem;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\Visit;
use App\Services\SfecService;
use App\Services\StatementService;
use App\Services\VisitInvoiceService;
use App\Services\VisitReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Facturation par entreprise, assuré ou employé et relevé détaillé (doc/facturation-flexible.md). */
class FlexibleBillingTest extends TestCase
{
    use RefreshDatabase;

    private const PERIOD = ['2031-03-01', '2031-03-31'];

    private function user(array $permissions = ['view invoices', 'create invoice', 'edit invoice', 'print invoice']): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        return User::factory()->create()->givePermissionTo($permissions);
    }

    private function client(string $type, string $name): Client
    {
        $isCompany = $type !== 'particulier';

        return Client::create([
            'type' => $type,
            'recipient_type' => $isCompany ? 'business' : 'individual',
            'name' => $name,
            'phone' => '066000000',
            'email' => $isCompany ? 'facturation@exemple.test' : null,
            'niu' => $isCompany ? 'M1234567890123456' : null,
        ]);
    }

    private function contract(Client $client, Client $insurer, float $rate = 80): InsuranceContract
    {
        return InsuranceContract::create([
            'client_id' => $client->id, 'insurer_id' => $insurer->id, 'contract_number' => 'CTR-'.$client->id,
            'coverage_rate' => $rate, 'start_date' => '2031-01-01', 'is_active' => true,
        ]);
    }

    /** Visite réalisée, avec sa facture de visite sauf si $invoiced est faux. */
    private function visit(Client $client, array $agents = [], array $attributes = [], float $price = 10000, bool $invoiced = true): Visit
    {
        $category = ServiceCategory::firstOrCreate(['name' => 'Analyses'], ['group' => 'medical', 'sort_order' => 1]);
        $service = Service::firstOrCreate(['code' => 'FLX'], ['category_id' => $category->id, 'name' => 'Bilan', 'price' => 10000, 'is_active' => true]);

        $visit = Visit::create($attributes + [
            'client_id' => $client->id, 'agent_id' => $agents[0]->id ?? null, 'visit_date' => '2031-03-10', 'status' => 'realisee',
        ]);
        $visit->agents()->sync(array_map(fn (Agent $agent) => $agent->id, $agents));
        $visit->examLines()->create(['service_id' => $service->id, 'quantity' => 1, 'unit_price' => $price, 'discount_type' => 'aucun', 'discount_value' => 0]);
        $visit->load('examLines', 'insuranceContract')->recalculate();

        if ($invoiced) {
            app(VisitInvoiceService::class)->createFromVisit($visit);
        }

        return $visit->fresh();
    }

    private function billable(Client $recipient): array
    {
        return app(StatementService::class)->periodicOptions($recipient, ...self::PERIOD)['items'];
    }

    private function batch(Client $recipient, array $visits, string $groupBy = 'none', float $discount = 0, array $mission = []): array
    {
        $ids = array_map(fn (Visit $visit) => $visit->visitInvoice->id, $visits);

        return app(StatementService::class)->createPeriodicBatch($recipient, $ids, ...self::PERIOD, discountValue: $discount, mission: $mission, groupBy: $groupBy);
    }

    private function report(Client $recipient, array $companies = [], array $beneficiaries = [], string $billing = 'all'): array
    {
        return app(VisitReportService::class)->build($recipient, self::PERIOD[0], self::PERIOD[1], $companies, $beneficiaries, $billing);
    }

    /** @return array{insurer: Client, a: Client, b: Client, visits: array<int, Visit>} */
    private function insurerWithTwoCompanies(): array
    {
        $insurer = $this->client('assureur', 'Assureur fictif');
        $a = $this->client('entreprise', 'Société A');
        $b = $this->client('entreprise', 'Société B');
        $contractA = $this->contract($a, $insurer);
        $contractB = $this->contract($b, $insurer, 50);
        $awa = $a->agents()->create(['name' => 'Awa']);
        $jean = $a->agents()->create(['name' => 'Jean']);

        return compact('insurer', 'a', 'b') + ['visits' => [
            $this->visit($a, [$awa], ['insurance_contract_id' => $contractA->id]),
            $this->visit($a, [$awa], ['insurance_contract_id' => $contractA->id], 3333),
            $this->visit($a, [$jean], ['insurance_contract_id' => $contractA->id]),
            $this->visit($b, [], ['insurance_contract_id' => $contractB->id], 20000),
        ]];
    }

    public function test_options_distinguish_each_kind_of_beneficiary(): void
    {
        $company = $this->client('entreprise', 'Société A');
        $first = $company->agents()->create(['name' => 'Jean Moko', 'matricule' => 'M1']);
        $second = $company->agents()->create(['name' => 'Jean Moko', 'matricule' => 'M2']);

        $this->visit($company, [$first]);
        $this->visit($company, [$second]);
        $this->visit($company, [], ['beneficiary_name' => 'Awa  Ngoma']);
        $this->visit($company, [], ['beneficiary_name' => 'awa ngoma ']);
        $this->visit($company, [$first, $second]);
        $this->visit($company);

        $items = $this->billable($company);

        $this->assertSame([
            ['agent:'.$first->id, 'Jean Moko (M1)'],
            ['agent:'.$second->id, 'Jean Moko (M2)'],
            ["name:{$company->id}:awa ngoma", 'Awa Ngoma (nom libre)'],
            ["name:{$company->id}:awa ngoma", 'awa ngoma (nom libre)'],
            ['collective:'.$company->id, 'Visite collective'],
            ['client:'.$company->id, 'Société A'],
        ], array_map(fn (array $item) => [$item['beneficiary_key'], $item['beneficiary_label']], $items));
        $this->assertTrue($items[4]['collective']);
        $this->assertSame(['agent:'.$first->id, 'agent:'.$second->id], array_keys($items[4]['beneficiary_options']));
    }

    public function test_one_invoice_by_default_and_only_the_selected_visits(): void
    {
        ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();

        [$invoice] = $created = $this->batch($insurer, [$visits[0], $visits[1]]);

        $this->assertCount(1, $created);
        $this->assertEqualsWithDelta(8000 + 2666.4, $invoice->total, 0.01);
        $this->assertStringContainsString('Clients retenus : Société A. Assurés retenus : Awa.', $invoice->notes);
        $this->assertSame([$visits[2]->visitInvoice->id, $visits[3]->visitInvoice->id], array_column($this->billable($insurer), 'id'));

        [$rest] = $this->batch($insurer, [$visits[2], $visits[3]]);
        $this->assertEqualsWithDelta(18000, $rest->total, 0.01);
    }

    public function test_note_is_unchanged_when_every_visit_is_billed(): void
    {
        ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();

        $this->assertStringNotContainsString('retenus', $this->batch($insurer, $visits)[0]->notes);
    }

    public function test_separate_invoices_add_up_and_keep_the_same_recipient(): void
    {
        foreach (['company' => 2, 'beneficiary' => 3] as $groupBy => $expected) {
            ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();

            $invoices = $this->batch($insurer, $visits, $groupBy, 0, ['subject' => 'Mission', 'preauthorization_code' => 'PA-1', 'preauthorization_total' => 5]);

            $this->assertCount($expected, $invoices);
            $this->assertEqualsWithDelta(8000 + 2666.4 + 8000 + 10000, array_sum(array_map(fn (Invoice $i) => (float) $i->total, $invoices)), 0.01);
            $this->assertCount($expected, array_unique(array_map(fn (Invoice $i) => $i->number, $invoices)));

            foreach ($invoices as $invoice) {
                $this->assertSame([$insurer->id, 'Mission', null, null], [$invoice->client_id, $invoice->subject, $invoice->preauthorization_code, $invoice->preauthorization_total]);
            }

            $included = InvoicePeriodItem::whereIn('periodic_invoice_id', array_map(fn (Invoice $i) => $i->id, $invoices))->pluck('visit_invoice_id');
            $this->assertCount(4, $included);
            $this->assertCount(4, $included->unique());
        }
    }

    public function test_preauthorization_is_kept_for_a_single_invoice(): void
    {
        ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();

        $this->assertSame('PA-1', $this->batch($insurer, [$visits[3]], 'company', 0, ['preauthorization_code' => 'PA-1'])[0]->preauthorization_code);
    }

    public function test_nothing_is_created_when_one_group_fails(): void
    {
        ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        $visits[3]->visitInvoice->update(['insurance_covered' => 0]);

        try {
            $this->batch($insurer, $visits, 'company');
            $this->fail('Une erreur était attendue.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, Invoice::where('document_type', 'periodic')->count());
            $this->assertSame(0, InvoicePeriodItem::count());
        }
    }

    public function test_foreign_billed_and_cancelled_visits_are_refused(): void
    {
        ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        $other = $this->client('assureur', 'Autre assureur');
        $this->batch($insurer, [$visits[0]]);
        $visits[1]->visitInvoice->update(['status' => 'annulee']);

        $this->assertSame([$visits[2]->visitInvoice->id, $visits[3]->visitInvoice->id], array_column($this->billable($insurer), 'id'));

        foreach ([[$insurer, [$visits[0], $visits[2]]], [$insurer, [$visits[1], $visits[2]]], [$other, [$visits[2]]]] as [$recipient, $selection]) {
            try {
                $this->batch($recipient, $selection);
                $this->fail('Une erreur était attendue.');
            } catch (InvalidArgumentException) {
                $this->assertSame(1, Invoice::where('document_type', 'periodic')->count());
            }
        }
    }

    public function test_grouping_depends_on_the_recipient(): void
    {
        $company = $this->client('entreprise', 'Société A');
        $person = $this->client('particulier', 'Awa');

        foreach ([[$company, 'company'], [$person, 'beneficiary']] as [$recipient, $groupBy]) {
            try {
                $this->batch($recipient, [$this->visit($recipient)], $groupBy);
                $this->fail('Une erreur était attendue.');
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('regroupement', $e->getMessage());
            }
        }
    }

    public function test_company_can_be_billed_for_chosen_employees_from_the_screen(): void
    {
        $company = $this->client('entreprise', 'Société A');
        $agents = array_map(fn ($name) => $company->agents()->create(['name' => $name]), ['Awa', 'Jean', 'Paul']);
        $visits = array_map(fn (Agent $agent) => $this->visit($company, [$agent]), $agents);
        $payload = fn (array $chosen) => [
            'recipient_id' => $company->id, 'start_date' => self::PERIOD[0], 'end_date' => self::PERIOD[1],
            'visit_invoice_ids' => array_map(fn (Visit $visit) => $visit->visitInvoice->id, $chosen),
        ];
        $this->actingAs($this->user());

        $response = $this->followingRedirects()->post(route('invoices.statement.store'), $payload([$visits[0], $visits[2]]) + ['group_by' => 'beneficiary']);
        $periodic = Invoice::where('document_type', 'periodic')->get();
        $this->assertCount(2, $periodic);
        $response->assertOk()->assertSee('Factures créées')->assertSee($periodic[0]->number)->assertSee(route('invoices.print', $periodic[1]), false);

        $this->post(route('invoices.statement.store'), $payload([$visits[1]]))
            ->assertRedirect(route('invoices.show', Invoice::where('document_type', 'periodic')->latest('id')->first()));
        $this->post(route('invoices.statement.store'), $payload([$visits[1]]) + ['group_by' => 'inconnu'])->assertSessionHasErrors('group_by');
    }

    public function test_cancelled_periodic_cannot_be_restored_once_its_visits_are_billed_again(): void
    {
        ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        $this->actingAs($this->user());
        [$first] = $this->batch($insurer, [$visits[0]]);
        $status = fn (Invoice $invoice, string $value) => $this->patch(route('invoices.status', $invoice), ['status' => $value]);

        $status($first, 'annulee');
        $status($first, 'brouillon')->assertSessionHas('success');
        $status($first, 'annulee');
        [$second] = $this->batch($insurer, [$visits[0]]);

        $status($first, 'brouillon')->assertSessionHas('error');
        $this->assertSame('annulee', $first->fresh()->status);

        $status($second, 'annulee');
        $status($first, 'brouillon')->assertSessionHas('success');
    }

    public function test_filtered_insurer_invoice_is_sent_for_sfec_billing(): void
    {
        ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        CompanySetting::instance()->update(['sfec_api_key_sandbox' => 'test-key']);
        Http::fake(['https://sandbox.api.sfec.gouv.cg/*' => Http::response(['certification_number' => 'CERT-FLX'], 200)]);

        foreach ($this->batch($insurer, $visits, 'company', 10) as $invoice) {
            $this->assertSame('CERT-FLX', app(SfecService::class)->certify($invoice->fresh())['certification_number']);
        }

        $this->assertEqualsWithDelta(16799.76 + 9000, Http::recorded()->sum(fn ($call) => $call[0]->data()['total_amount']), 0.02);
    }

    public function test_insurer_report_shows_billed_and_unbilled_visits(): void
    {
        ['insurer' => $insurer, 'a' => $a, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        $this->visit($a); // Non assurée : ne concerne pas l'assureur.
        [$invoice] = $this->batch($insurer, [$visits[0]]);

        $report = $this->report($insurer);
        $this->assertSame(['Société A', 'Société B'], $report['groups']->pluck('name')->all());
        $this->assertEquals(['count' => 4, 'total' => 43333.0, 'insurer_part' => 28666.4, 'patient_part' => 14666.6, 'amount' => 28666.4, 'billed' => 8000.0, 'unbilled' => 20666.4], $report['totals']);
        $this->assertSame($invoice->number, $report['groups'][0]['beneficiaries'][0]['rows'][0]['billed_by']);

        $this->assertSame(1, $this->report($insurer, billing: 'billed')['totals']['count']);
        $this->assertSame(3, $this->report($insurer, billing: 'unbilled')['totals']['count']);
        $this->assertSame(3, $this->report($insurer, [$a->id])['totals']['count']);
        $this->assertSame(2, $this->report($insurer, [$a->id], ['agent:'.$visits[0]->agent_id])['totals']['count']);
        $this->assertSame(4, $this->report($insurer, [999999], ['agent:999999'])['totals']['count']);

        $invoice->update(['status' => 'annulee']);
        $this->assertSame(0.0, $this->report($insurer)['totals']['billed']);
    }

    public function test_company_report_includes_insured_visits_and_flags_collective_ones(): void
    {
        ['insurer' => $insurer, 'a' => $a, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        [$awa, $jean] = [$visits[0]->agent, $visits[2]->agent];
        $this->visit($a, [$awa, $jean], [], 6000, invoiced: false);
        $this->visit($a, [$awa], ['status' => 'planifiee'], 10000, invoiced: false);
        [$invoice] = $this->batch($insurer, [$visits[0]]);

        $report = $this->report($a, [], ['agent:'.$awa->id]);

        $this->assertSame([], $report['companies']);
        $this->assertSame(3, $report['totals']['count']);
        $this->assertTrue($report['has_collective']);
        $this->assertEqualsWithDelta(19333, $report['totals']['amount'], 0.01);
        $this->assertEqualsWithDelta(10000, $report['totals']['billed'], 0.01);
        $this->assertCount(0, $this->billable($a));
        $this->assertNotNull($invoice->number);
    }

    public function test_individual_report_uses_the_visit_invoice(): void
    {
        $person = $this->client('particulier', 'Awa');
        $visit = $this->visit($person);
        $this->visit($person, invoiced: false);

        $report = $this->report($person);
        $this->assertSame([], $report['beneficiaries']);
        $this->assertSame([$visit->visitInvoice->number, null], $report['groups'][0]['beneficiaries'][0]['rows']->pluck('billed_by')->all());
        $this->assertEquals([20000.0, 10000.0], [$report['totals']['amount'], $report['totals']['billed']]);
    }

    public function test_report_screens_are_read_only_and_not_an_invoice(): void
    {
        ['insurer' => $insurer, 'a' => $a, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        $this->batch($insurer, [$visits[0]]);
        CompanySetting::instance();
        $this->actingAs($this->user());
        $query = ['recipient_id' => $insurer->id, 'start_date' => self::PERIOD[0], 'end_date' => self::PERIOD[1], 'companies' => [$a->id]];

        $writes = 0;
        DB::listen(function ($event) use (&$writes) {
            $writes += preg_match('/^\s*(insert|update|delete)\s/i', $event->sql);
        });

        $this->get(route('invoices.report.index'))->assertOk()->assertDontSee('Imprimer le relevé');
        $this->get(route('invoices.report.index', $query))->assertOk()->assertSee('Imprimer le relevé')->assertSee('Non facturée');
        $this->get(route('invoices.report.print', $query))->assertOk()
            ->assertSee("ce document n'est pas une facture", false)
            ->assertSee('Clients : Société A')->assertDontSee('Société B')->assertDontSee('qr');
        $this->assertSame(0, $writes);

        $this->get(route('invoices.report.print'))->assertSessionHasErrors('recipient_id');
        $this->get(route('invoices.report.index', ['end_date' => '2031-01-01'] + $query))->assertSessionHasErrors('end_date');
    }

    public function test_report_requires_the_print_permission(): void
    {
        $this->actingAs($this->user(['view invoices', 'create invoice']));
        $this->get(route('invoices.report.index'))->assertForbidden();
        $this->get(route('invoices.report.print'))->assertForbidden();
        $this->get(route('invoices.index'))->assertOk()->assertDontSee('Relevé détaillé');
        $this->get(route('invoices.statement.create'))->assertOk()->assertDontSee('Imprimer un relevé détaillé');
    }
}
