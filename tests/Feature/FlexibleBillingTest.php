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
use App\Services\PaymentRecorder;
use App\Services\SfecService;
use App\Services\StatementService;
use App\Services\VisitInvoiceService;
use App\Services\VisitReportService;
use App\Support\InvoiceTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Facturation par entreprise, assuré ou employé et relevé des prestations (doc/facturation-flexible.md). */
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
        $this->assertEquals([
            'count' => 4,
            'billed_count' => 1,
            'certified_count' => 0,
            'uncertified_count' => 1,
            'unbilled_count' => 3,
            'total' => 43333.0,
            'insurer_part' => 28666.4,
            'patient_part' => 14666.6,
            'coverage_discount' => 14666.6,
            'coverage_rate' => 66.15,
            'coverage_discount_rate' => 33.85,
            'net' => 28666.4,
            'ticket_due' => 14666.6,
            'ticket_paid' => 0.0,
            'ticket_remaining' => 14666.6,
            'ticket_paid_count' => 0,
            'ticket_partial_count' => 0,
            'ticket_unpaid_count' => 4,
            'amount' => 28666.4,
            'billed' => 8000.0,
            'unbilled' => 20666.4,
        ], $report['totals']);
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

    public function test_insurer_invoice_screens_show_detailed_totals_without_writes(): void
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

        $this->get(route('invoices.report.index'))->assertOk()->assertDontSee("Imprimer l'aperçu", false)->assertDontSee('Imprimer le relevé');
        $this->get(route('invoices.report.index', $query))->assertOk()
            ->assertSee('Relevé des prestations')
            ->assertSee('Générer la facture (2)')
            ->assertSee("Imprimer l'aperçu", false)
            ->assertSee('2 prestation(s) non facturée(s) affichée(s)', false)
            ->assertSee('Total général')
            ->assertSee('Acompte (part patient)')
            ->assertSee('Non facturée');
        $this->get(route('invoices.report.print', $query))->assertOk()
            ->assertSee('FACTURE DE VENTE')
            ->assertDontSee('FACTURE ASSUREUR')
            ->assertSee('Sous-total Société A')
            ->assertSee('Acompte (part patient)')
            ->assertDontSee('Remise prise en charge')
            ->assertDontSee('Montant complet')
            ->assertSee('NET À PAYER')
            ->assertSee('Aperçu — 2 prestation(s) non facturée(s) à générer pour certification', false)
            ->assertSee('Clients : Société A')
            ->assertDontSee('Société B')
            ->assertDontSee("ce document n'est pas une facture", false)
            ->assertDontSee('Déjà facturé (part assureur)')
            ->assertDontSee('Pas encore facturé (part assureur)')
            ->assertDontSee('Facture certifiée SFEC')
            ->assertDontSee('QR code SFEC');
        $this->assertSame(0, $writes);

        $this->get(route('invoices.report.print'))->assertSessionHasErrors('recipient_id');
        $this->get(route('invoices.report.index', ['end_date' => '2031-01-01'] + $query))->assertSessionHasErrors('end_date');
    }

    public function test_generating_insurer_invoice_creates_a_numbered_invoice_certifiable_from_its_page(): void
    {
        ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        $this->batch($insurer, [$visits[0]]); // Première prestation déjà facturée : exclue.
        CompanySetting::instance()->update(['sfec_api_key_sandbox' => 'test-key']);
        Http::fake(['https://sandbox.api.sfec.gouv.cg/*' => Http::response([
            'certification_number' => 'CERT-RELEVE-001',
            'signature' => 'sig-releve',
            'short_signature' => 'SHORT-RELEVE',
            'certification_date' => '2031-03-31T10:00:00Z',
            'qr_code' => 'data:image/png;base64,AAAA',
        ], 200)]);

        $this->actingAs($this->user());
        $query = ['recipient_id' => $insurer->id, 'start_date' => self::PERIOD[0], 'end_date' => self::PERIOD[1], 'billing' => 'unbilled'];

        // La génération crée la facture sans la certifier et ouvre sa fiche.
        $response = $this->post(route('invoices.report.generate'), $query);

        // Le batch initial reste en brouillon ; la facture générée passe en envoyee.
        $invoice = Invoice::where('document_type', 'periodic')->where('status', 'envoyee')->firstOrFail();
        $response->assertRedirect(route('invoices.show', $invoice));
        $this->assertDatabaseCount('invoices', 6); // 4 visites + batch + générée.
        $this->assertFalse((bool) $invoice->sfec_certified);
        $this->assertSame('envoyee', $invoice->status);
        $this->assertEqualsWithDelta(20666.4, (float) $invoice->total, 0.01);
        $this->assertCount(3, InvoicePeriodItem::where('periodic_invoice_id', $invoice->id)->get());
        $this->assertCount(0, $this->billable($insurer));

        // La certification SFEC est une étape explicite depuis la fiche.
        $this->post(route('invoices.certify', $invoice))->assertRedirect();

        $invoice = $invoice->fresh();
        $this->assertTrue((bool) $invoice->sfec_certified);
        $this->assertSame('CERT-RELEVE-001', $invoice->sfec_certification_number);
        $this->assertSame('AAAA', $invoice->sfec_qr_code);

        // Le relevé fait connaître les prestations déjà certifiées : badge
        // vert pour les trois prestations du certificat, badge « À certifier »
        // pour celle du batch resté en brouillon.
        $this->get(route('invoices.report.index', ['recipient_id' => $insurer->id, 'start_date' => self::PERIOD[0], 'end_date' => self::PERIOD[1]]))
            ->assertOk()
            ->assertSee('Certifiée SFEC')
            ->assertSee('À certifier')
            ->assertSee('4 facturée(s) : 3 certifiée(s) SFEC · 1 à certifier · 0 non facturée(s)');

        $this->get(route('invoices.report.print', $query + ['invoice' => $invoice->id]))->assertOk()
            ->assertSee('FACTURE DE VENTE')
            ->assertDontSee('FACTURE ASSUREUR')
            ->assertSee($invoice->number)
            ->assertSee('Facture certifiée SFEC')
            ->assertSee('CERT-RELEVE-001')
            ->assertSee('data:image/png;base64,AAAA', false)
            ->assertDontSee('Déjà facturé (part assureur)')
            ->assertDontSee('Pas encore facturé (part assureur)');
    }

    public function test_generating_invoice_creates_missing_individual_invoices(): void
    {
        $insurer = $this->client('assureur', 'Assureur fictif');
        $a = $this->client('entreprise', 'Société A');
        $contract = $this->contract($a, $insurer);
        $awa = $a->agents()->create(['name' => 'Awa']);
        // Prestations non facturées, sans facture individuelle : le bouton
        // « Générer la facture » doit les transformer en facture périodique.
        $first = $this->visit($a, [$awa], ['insurance_contract_id' => $contract->id], invoiced: false);
        $second = $this->visit($a, [$awa], ['insurance_contract_id' => $contract->id], 5000, invoiced: false);
        CompanySetting::instance();
        $this->actingAs($this->user());

        $query = ['recipient_id' => $insurer->id, 'start_date' => self::PERIOD[0], 'end_date' => self::PERIOD[1], 'billing' => 'unbilled'];

        $response = $this->post(route('invoices.report.generate'), $query);

        $invoice = Invoice::where('document_type', 'periodic')->firstOrFail();
        $response->assertRedirect(route('invoices.show', $invoice));

        // Chaque prestation a reçu sa facture individuelle au passage.
        $this->assertNotNull($first->fresh()->visitInvoice);
        $this->assertNotNull($second->fresh()->visitInvoice);

        $invoice = Invoice::where('document_type', 'periodic')->firstOrFail();
        $this->assertSame('envoyee', $invoice->status);
        $this->assertFalse((bool) $invoice->sfec_certified);
        $this->assertCount(2, $invoice->items);
        // Couverture 80 % : 10 000 + 5 000 → part assureur 12 000.
        $this->assertEqualsWithDelta(12000.0, (float) $invoice->total, 0.01);
        $this->assertCount(0, $this->billable($insurer));

        // Une seconde génération n'a plus rien à facturer : le message guide
        // selon l'état réel (rien d'affiché, puis prestations en attente de
        // certification).
        $this->post(route('invoices.report.generate'), $query)
            ->assertRedirect(route('invoices.report.index', $query))
            ->assertSessionHas('error', 'Aucune prestation de services ne correspond à ces choix ; élargissez la période ou affichez « Toutes » pour retrouver les prestations déjà facturées.');

        $allQuery = ['recipient_id' => $insurer->id, 'start_date' => self::PERIOD[0], 'end_date' => self::PERIOD[1], 'billing' => 'all'];
        $this->get(route('invoices.report.index', $allQuery))->assertOk()
            ->assertSee('À certifier')
            ->assertDontSee('Non facturée')
            ->assertDontSee('Générer la facture')
            ->assertSee('Imprimer le relevé');

        // Tout est déjà facturé : l'impression est un relevé de consultation,
        // plus un aperçu de facture à générer, et les numéros y figurent.
        $this->get(route('invoices.report.print', $allQuery))->assertOk()
            ->assertSee('RELEVÉ DES PRESTATIONS')
            ->assertSee('Prestations déjà facturées')
            ->assertSee('Déjà facturé')
            ->assertSee('Voir les factures ci-dessous')
            ->assertSee('Facture : '.$invoice->number)
            ->assertDontSee('Aperçu — à générer pour certification')
            ->assertDontSee('Attribué à la génération');

        $this->post(route('invoices.report.generate'), $allQuery)
            ->assertRedirect(route('invoices.report.index', $allQuery))
            ->assertSessionHas('error', 'Toutes les prestations affichées sont déjà facturées : 0 certifiée(s) SFEC, 2 en attente de certification — certifiez leur facture depuis sa fiche, ou annulez-la pour reprendre ces prestations.');
    }

    public function test_preview_leaves_out_services_already_billed(): void
    {
        ['insurer' => $insurer, 'a' => $a, 'b' => $b, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        CompanySetting::instance();
        $service = app(VisitReportService::class);
        $before = $service->build($insurer, ...self::PERIOD);
        $companyA = array_values(array_filter($before['groups']->all(), fn (array $group) => $group['name'] === 'Société A'))[0];
        $billed = $this->batch($insurer, collect($visits)->where('client_id', $a->id)->all());
        $this->actingAs($this->user());
        $query = ['recipient_id' => $insurer->id, 'start_date' => self::PERIOD[0], 'end_date' => self::PERIOD[1], 'companies' => [$a->id, $b->id]];

        // L'aperçu ne réclame que ce que la génération facturera.
        $response = $this->get(route('invoices.report.print', $query))->assertOk()
            ->assertSee('FACTURE DE VENTE')
            ->assertSee('NET À PAYER')
            ->assertSee('Sous-total Société B')
            ->assertSee('Clients : Société B')
            ->assertDontSee('Société A')
            ->assertSee($companyA['totals']['count'].' prestation(s) de la période déjà facturée(s), non reprise(s) ici : '.$billed[0]->number);
        $preview = $response->viewData('report')['totals'];
        $this->assertSame(0, $preview['billed_count']);
        $this->assertEqualsWithDelta($before['totals']['net'] - $companyA['totals']['net'], $preview['net'], 0.01);

        $this->post(route('invoices.report.generate'), $query);
        $invoice = Invoice::where('document_type', 'periodic')->where('status', 'envoyee')->firstOrFail();
        $this->assertEqualsWithDelta($preview['net'], (float) $invoice->total, 0.01);

        // Tout est facturé : un relevé, sans montant à payer.
        $this->get(route('invoices.report.print', $query))->assertOk()
            ->assertSee('RELEVÉ DES PRESTATIONS')
            ->assertSee('TOTAL DÉJÀ FACTURÉ')
            ->assertSee('Sous-total Société A')
            ->assertDontSee('NET À PAYER');
    }

    private function useTemplate(string $type, array $changes): void
    {
        $template = InvoiceTemplate::make($type, array_replace(InvoiceTemplate::make($type, null)->toArray(), $changes));
        CompanySetting::instance()->update(['invoice_templates' => [$type => $template->toArray()]]);
    }

    /** Chaque ligne d'un tableau de prestations doit couvrir exactement les colonnes de l'en-tête. */
    private function assertItemTablesAligned(string $html): void
    {
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8">'.$html);
        $xpath = new \DOMXPath($document);
        $tables = $xpath->query('//table[@class="items"]');
        $this->assertGreaterThan(0, $tables->length);

        foreach ($tables as $table) {
            $columns = $xpath->query('.//thead/tr/th', $table)->length;
            $carried = 0; // Cellule « Assuré » étendue sur les lignes suivantes.

            foreach ($xpath->query('.//tbody/tr|.//tfoot/tr', $table) as $row) {
                $width = $carried > 0 ? 1 : 0;
                $carried = max(0, $carried - 1);

                foreach ($xpath->query('./td', $row) as $cell) {
                    $width += (int) ($cell->getAttribute('colspan') ?: 1);
                    $carried = max($carried, (int) $cell->getAttribute('rowspan') - 1);
                }
                $this->assertSame($columns, $width, trim($row->textContent));
            }
        }
    }

    public function test_ticket_block_shows_the_same_amounts_on_preview_and_saved_invoice(): void
    {
        ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        $visits[0]->visitInvoice->payments()->create(['amount' => 2000, 'payment_date' => '2031-03-20', 'method' => 'especes', 'payer' => 'patient']);
        $visits[1]->visitInvoice->payments()->create(['amount' => 300, 'payment_date' => '2031-03-20', 'method' => 'especes', 'payer' => 'patient']);
        CompanySetting::instance();
        $this->actingAs($this->user());
        $query = ['recipient_id' => $insurer->id, 'start_date' => self::PERIOD[0], 'end_date' => self::PERIOD[1]];
        $title = 'Situation du ticket modérateur (part patient)';
        $blocks = InvoiceTemplate::make('assureur', null)->blocks();

        $preview = $this->report($insurer);
        $this->get(route('invoices.report.print', $query))->assertOk()->assertDontSee($title);

        // Remis en tête du document, avec un texte libre.
        $this->useTemplate('assureur', ['blocks' => [['type' => 'ticket'], ...$blocks, ['type' => 'text', 'title' => 'Merci', 'body' => '<b>Confiance</b>', 'boxed' => true]]]);
        $this->get(route('invoices.report.print', $query))->assertOk()
            ->assertSeeInOrder([$title, 'Références de facturation', 'NET À PAYER', 'Merci'])
            ->assertSee('&lt;b&gt;Confiance&lt;/b&gt;', false);

        $this->post(route('invoices.report.generate'), $query);
        $invoice = Invoice::where('document_type', 'periodic')->firstOrFail();
        $summary = app(VisitReportService::class)->ticketSummary($invoice);
        $this->assertSame(['Société A', 'Société B'], array_column($summary['rows'], 'name'));

        foreach (['count', 'ticket_due', 'ticket_paid', 'ticket_remaining', 'ticket_paid_count', 'ticket_partial_count', 'ticket_unpaid_count'] as $key) {
            $this->assertEqualsWithDelta($preview['totals'][$key], $summary['total'][$key], 0.01, $key);
        }
        $this->get(route('invoices.print', $invoice))->assertOk()
            ->assertSeeInOrder([$title, '1 / 1 / 2', 'Références de facturation', 'NET À PAYER', 'Merci']);

        // Supprimé à nouveau.
        $this->useTemplate('assureur', ['blocks' => $blocks]);
        $this->get(route('invoices.print', $invoice))->assertOk()->assertDontSee($title);
    }

    public function test_hidden_columns_keep_tables_aligned_and_amounts_unchanged(): void
    {
        ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        CompanySetting::instance();
        $this->actingAs($this->user());
        $query = ['recipient_id' => $insurer->id, 'start_date' => self::PERIOD[0], 'end_date' => self::PERIOD[1]];
        $invoice = $this->batch($insurer, [$visits[0], $visits[1]])[0];
        $periodic = array_keys(InvoiceTemplate::elementsFor('assureur'));
        $detail = array_keys(InvoiceTemplate::elementsFor('patient'));

        foreach ([[], ['col_date'], ['col_rate'], ['col_deposit'], ['deposit_line'], $periodic] as $hidden) {
            $this->useTemplate('assureur', ['hidden' => $hidden]);
            $this->assertItemTablesAligned($this->get(route('invoices.report.print', $query))->assertOk()->assertSee('10 000')->getContent());
            $this->assertItemTablesAligned($this->get(route('invoices.print', $invoice))->assertOk()->assertSee('10 666')->getContent());
        }
        $this->get(route('invoices.print', $invoice))->assertDontSee('Signature et cachet')->assertDontSee('iso 9001.jpg');

        foreach ([[], ['col_discount'], ['col_coverage'], $detail] as $hidden) {
            $this->useTemplate('patient', ['hidden' => $hidden]);
            $this->assertItemTablesAligned($this->get(route('invoices.print', $visits[0]->visitInvoice))->assertOk()->assertSee('2 000')->getContent());
        }
    }

    public function test_labels_apply_only_to_their_type_of_invoice(): void
    {
        ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        CompanySetting::instance();
        $this->actingAs($this->user());
        $invoice = $this->batch($insurer, [$visits[0]])[0];
        $this->useTemplate('assureur', ['labels' => ['title' => 'NOTE ASSUREUR', 'col_net' => 'À votre charge', 'total_due' => 'À RÉGLER']]);

        $this->get(route('invoices.print', $invoice))->assertOk()
            ->assertSee('NOTE ASSUREUR')->assertSee('À votre charge')->assertSee('À RÉGLER')
            ->assertDontSee('FACTURE DE VENTE')->assertDontSee('NET À PAYER');
        $this->get(route('invoices.print', $visits[0]->visitInvoice))->assertOk()
            ->assertSee('FACTURE PATIENT')->assertSee('TOTAL TTC')->assertDontSee('NOTE ASSUREUR');
    }

    public function test_certified_invoice_is_reprinted_with_the_template_of_its_certification(): void
    {
        ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        CompanySetting::instance()->update(['sfec_api_key_sandbox' => 'test-key']);
        $certified = Http::response(['certification_number' => 'CERT-MODELE', 'signature' => 'sig', 'short_signature' => 'S', 'certification_date' => '2031-03-31T10:00:00Z', 'qr_code' => 'data:image/png;base64,AAAA'], 200);
        Http::fake(['https://sandbox.api.sfec.gouv.cg/*' => Http::sequence()->push(['message' => 'refus'], 422)->pushResponse($certified)->pushResponse($certified)]);
        $this->actingAs($this->user());
        $invoices = [$this->batch($insurer, [$visits[0]])[0], $this->batch($insurer, [$visits[1]])[0], $visits[2]->visitInvoice];
        foreach ($invoices as $invoice) {
            $invoice->update(['status' => 'envoyee']);
        }
        [$invoice, $older, $visitInvoice] = $invoices;
        $older->update(['sfec_certified' => true, 'sfec_certification_number' => 'CERT-ANCIEN']); // Avant les modèles.
        $print = fn (Invoice $invoice) => $this->get(route('invoices.print', $invoice))->assertOk();
        $normalize = fn (string $html) => preg_replace('/\s+/', ' ', $html);

        $blocks = [['type' => 'ticket'], ...InvoiceTemplate::make('assureur', null)->blocks()];
        $this->useTemplate('assureur', ['labels' => ['title' => 'PREMIER TITRE'], 'hidden' => ['iso'], 'blocks' => $blocks]);

        // Une certification refusée ne fige rien.
        $this->post(route('invoices.certify', $invoice));
        $this->assertFalse((bool) $invoice->fresh()->sfec_certified);
        $this->assertNull($invoice->fresh()->print_template);

        $this->post(route('invoices.certify', $invoice));
        $this->assertTrue($invoice->fresh()->sfec_certified);
        $this->assertSame('assureur', $invoice->fresh()->print_template['type']);
        $before = $normalize($print($invoice)->assertSee('PREMIER TITRE')->assertSee('CERT-MODELE')->getContent());

        // Certifiée sans aucun réglage : la présentation d'origine est figée.
        $this->post(route('invoices.certify', $visitInvoice));
        $this->assertTrue($visitInvoice->fresh()->sfec_certified);

        // Nouveaux modèles, et destinataire devenu une entreprise.
        $labels = fn (string $title) => InvoiceTemplate::make('assureur', ['labels' => ['title' => $title]])->toArray();
        CompanySetting::instance()->update(['invoice_templates' => [
            'assureur' => $labels('SECOND TITRE'), 'entreprise' => $labels('SECOND TITRE'), 'patient' => $labels('SECOND TITRE'),
        ]]);
        $query = ['recipient_id' => $insurer->id, 'start_date' => self::PERIOD[0], 'end_date' => self::PERIOD[1], 'invoice' => $invoice->id];

        $this->assertSame($before, $normalize($print($invoice)->getContent()));
        $this->get(route('invoices.report.print', $query))->assertOk()->assertSee('PREMIER TITRE')->assertDontSee('SECOND TITRE');
        $print($older)->assertSee('FACTURE DE VENTE')->assertDontSee('SECOND TITRE');
        $print($visitInvoice)->assertSee('FACTURE PATIENT')->assertDontSee('SECOND TITRE');
        $print($this->batch($insurer, [$visits[3]])[0])->assertSee('SECOND TITRE');

        $insurer->update(['type' => 'entreprise']);
        $print($invoice)->assertSee('PREMIER TITRE')->assertDontSee('SECOND TITRE');
    }

    public function test_generating_for_individual_creates_only_missing_visit_invoices(): void
    {
        $person = $this->client('particulier', 'Awa');
        $first = $this->visit($person, invoiced: false);
        $second = $this->visit($person, price: 5000, invoiced: false);
        CompanySetting::instance();
        $this->actingAs($this->user());

        $query = ['recipient_id' => $person->id, 'start_date' => self::PERIOD[0], 'end_date' => self::PERIOD[1]];

        // Le relevé propose la génération des deux factures de visite manquantes.
        $this->get(route('invoices.report.index', $query))->assertOk()
            ->assertSee('Générer la facture (2)')
            ->assertSee('2 prestation(s) non facturée(s) affichée(s)');

        $response = $this->post(route('invoices.report.generate'), $query);

        // Document définitif d'un particulier = sa facture de visite : aucune
        // facture périodique n'est créée.
        $response->assertRedirect(route('invoices.index', ['client_id' => $person->id]))
            ->assertSessionHas('success', '2 factures de visite générées. Vérifiez-les, puis certifiez-les SFEC depuis leur fiche.');
        $this->assertDatabaseCount('invoices', 2);
        $this->assertSame(0, Invoice::where('document_type', 'periodic')->count());
        $this->assertSame(2, Invoice::where('document_type', 'visit')->where('status', 'envoyee')->count());
        $this->assertSame(2, Invoice::where('document_type', 'visit')->where('client_id', $person->id)->count());
        $this->assertNotNull($first->fresh()->visitInvoice);
        $this->assertNotNull($second->fresh()->visitInvoice);

        // Tout est facturé : plus de bouton de génération, relevé imprimable.
        $this->get(route('invoices.report.index', $query))->assertOk()
            ->assertDontSee('Générer la facture')
            ->assertSee('Imprimer le relevé')
            ->assertSee('À certifier')
            ->assertDontSee('Non facturée');
        $this->get(route('invoices.report.print', $query))->assertOk()
            ->assertSee('RELEVÉ DES PRESTATIONS')
            ->assertSee('Prestations déjà facturées')
            ->assertSee('Facture : '.$first->fresh()->visitInvoice->number);

        // Une seconde génération ne crée rien.
        $this->post(route('invoices.report.generate'), $query)
            ->assertRedirect(route('invoices.report.index', $query))
            ->assertSessionHas('error', 'Toutes les prestations affichées sont déjà facturées : 0 certifiée(s) SFEC, 2 en attente de certification — certifiez leur facture depuis sa fiche, ou annulez-la pour reprendre ces prestations.');
        $this->assertDatabaseCount('invoices', 2);
    }

    public function test_insured_company_without_contact_details_bills_and_certifies_through_insurer(): void
    {
        // Entreprise liée à un assureur, sans NIU, RCCM, e-mail ni téléphone :
        // le laboratoire n'a pas de contact direct avec elle. La facture
        // périodique adressée à l'assureur est certifiable sans ses coordonnées ;
        // une facture adressée directement à l'entreprise reste bloquée.
        $insurer = $this->client('assureur', 'Assureur fictif');
        $a = Client::create([
            'type' => 'entreprise',
            'recipient_type' => 'business',
            'name' => 'Société sans contact',
        ]);
        $contract = $this->contract($a, $insurer);
        $awa = $a->agents()->create(['name' => 'Awa']);
        $insuredVisit = $this->visit($a, [$awa], ['insurance_contract_id' => $contract->id]);
        $directVisit = $this->visit($a, [$awa]);
        CompanySetting::instance()->update(['sfec_api_key_sandbox' => 'test-key']);
        Http::fake(['https://sandbox.api.sfec.gouv.cg/*' => Http::response([
            'certification_number' => 'CERT-CO-001',
            'signature' => 'sig-co',
            'short_signature' => 'SHORT-CO',
            'certification_date' => '2031-03-31T10:00:00Z',
            'qr_code' => 'data:image/png;base64,AAAA',
        ], 200)]);

        $this->actingAs($this->user());

        // Facture périodique adressée à l'assureur : générable et certifiable
        // sans les coordonnées de l'entreprise.
        $periodic = app(StatementService::class)->createPeriodic(
            $insurer,
            [$insuredVisit->visitInvoice->id],
            ...self::PERIOD
        );
        $periodic->update(['status' => 'envoyee']);

        $this->post(route('invoices.certify', $periodic))
            ->assertSessionHas('success', 'Facture certifiée SFEC avec succès.');

        $this->assertTrue((bool) $periodic->fresh()->sfec_certified);

        // Facture adressée directement à cette entreprise : bloquée tant que
        // sa fiche est incomplète (comportement intentionnel, message clair).
        $direct = app(StatementService::class)->createPeriodic(
            $a,
            [$directVisit->visitInvoice->id],
            ...self::PERIOD
        );
        $direct->update(['status' => 'envoyee']);

        $this->post(route('invoices.certify', $direct))->assertSessionHas(
            'error',
            'Certification impossible : téléphone manquant, e-mail manquant, NIU manquant pour « Société sans contact ». Complétez sa fiche client puis réessayez.'
        );

        $this->assertFalse((bool) $direct->fresh()->sfec_certified);
    }

    public function test_insurer_invoice_details_ticket_moderateur_payment_status(): void
    {
        ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        CompanySetting::instance();
        $visits[0]->visitInvoice->update(['status' => 'envoyee']);
        $visits[1]->visitInvoice->update(['status' => 'envoyee']);
        app(PaymentRecorder::class)->record($visits[0]->visitInvoice, [
            'amount' => 2000,
            'payment_date' => '2031-03-20',
            'method' => 'mobile_money',
            'payer' => 'patient',
        ]);
        app(PaymentRecorder::class)->record($visits[1]->visitInvoice, [
            'amount' => 300,
            'payment_date' => '2031-03-21',
            'method' => 'especes',
            'payer' => 'patient',
        ]);

        $report = $this->report($insurer);
        $this->assertSame('payee', $report['groups'][0]['beneficiaries'][0]['rows'][0]['ticket_status']);
        $this->assertEqualsWithDelta(2000, (float) $report['groups'][0]['beneficiaries'][0]['rows'][0]['ticket_paid'], 0.01);
        $this->assertEqualsWithDelta(0, (float) $report['groups'][0]['beneficiaries'][0]['rows'][0]['ticket_remaining'], 0.01);
        $this->assertSame('2031-03-20', $report['groups'][0]['beneficiaries'][0]['rows'][0]['ticket_payment_date']->toDateString());
        $this->assertSame('mobile_money', $report['groups'][0]['beneficiaries'][0]['rows'][0]['ticket_payment_method']);
        $this->assertSame(1, $report['totals']['ticket_paid_count']);
        $this->assertSame(1, $report['totals']['ticket_partial_count']);
        $this->assertSame(2, $report['totals']['ticket_unpaid_count']);
        $this->assertEqualsWithDelta(2300, (float) $report['totals']['ticket_paid'], 0.01);
        $this->assertEqualsWithDelta(14666.6 - 2300, (float) $report['totals']['ticket_remaining'], 0.01);

        $this->actingAs($this->user());
        $query = ['recipient_id' => $insurer->id, 'start_date' => self::PERIOD[0], 'end_date' => self::PERIOD[1]];
        $this->get(route('invoices.report.print', $query))->assertOk()
            ->assertSee('FACTURE DE VENTE')
            ->assertDontSee('FACTURE ASSUREUR')
            ->assertDontSee('Situation du ticket modérateur')
            ->assertSee('TICKET PAYÉ')
            ->assertSee('PARTIEL')
            ->assertSee('IMPAYÉ')
            ->assertSee('Encaissé 2 000')
            ->assertSee('le 20/03/2031')
            ->assertSee('Mobile Money')
            ->assertDontSee('visite');
        $this->get(route('invoices.report.index', $query))->assertOk()
            ->assertSee('Ticket modérateur')
            ->assertSee('Encaissé 2 000')
            ->assertSee('1 payé(s) · 1 partiel(s) · 2 impayé(s)');
    }

    public function test_late_ticket_payment_updates_display_without_changing_certified_insurer_invoice(): void
    {
        ['insurer' => $insurer, 'visits' => $visits] = $this->insurerWithTwoCompanies();
        CompanySetting::instance();
        [$periodic] = $this->batch($insurer, [$visits[0]]);
        $periodic->storeSfecCertification([
            'certification_number' => 'CERT-TARDIF',
            'signature' => 'sig',
            'short_signature' => 'SHORT',
            'certification_date' => '2031-03-25T10:00:00Z',
            'qr_code' => 'data:image/png;base64,AAAA',
        ]);

        $this->actingAs($this->user());
        $query = ['recipient_id' => $insurer->id, 'start_date' => self::PERIOD[0], 'end_date' => self::PERIOD[1]];
        $this->get(route('invoices.report.print', $query + ['invoice' => $periodic->id]))
            ->assertOk()->assertSee('IMPAYÉ')->assertSee('Encaissé 0');

        $visits[0]->visitInvoice->update(['status' => 'envoyee']);
        app(PaymentRecorder::class)->record($visits[0]->visitInvoice, [
            'amount' => 2000,
            'payment_date' => '2031-03-28',
            'method' => 'virement',
            'payer' => 'patient',
        ]);

        $this->get(route('invoices.report.print', $query + ['invoice' => $periodic->id]))
            ->assertOk()
            ->assertSee('TICKET PAYÉ')
            ->assertSee('Encaissé 2 000')
            ->assertSee('le 28/03/2031')
            ->assertSee('Virement')
            ->assertSee('Facture certifiée SFEC')
            ->assertSee('CERT-TARDIF')
            ->assertSee('1 prestation(s) de services')
            ->assertDontSee('Société B')
            ->assertDontSee('Jean');
        $this->assertTrue((bool) $periodic->fresh()->sfec_certified);
        $this->assertSame(0, $periodic->fresh()->payments()->count());
        $this->assertEqualsWithDelta(8000, (float) $periodic->fresh()->total, 0.01);
    }

    public function test_report_requires_the_print_permission(): void
    {
        $this->actingAs($this->user(['view invoices', 'create invoice']));
        $this->get(route('invoices.report.index'))->assertForbidden();
        $this->get(route('invoices.report.print'))->assertForbidden();
        $this->get(route('invoices.index'))->assertOk()->assertDontSee('Relevé des prestations');
        $this->get(route('invoices.statement.create'))->assertOk()->assertDontSee('Relevé des prestations');
        $this->post(route('invoices.report.generate'))->assertForbidden();
    }
}
