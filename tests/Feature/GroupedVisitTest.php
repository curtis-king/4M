<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Client;
use App\Models\InsuranceContract;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use App\Services\StatementService;
use App\Services\VisitInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupedVisitTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::where('email', 'admin@example.com')->firstOrFail();
    }

    private function moko(): Client
    {
        return Client::where('name', 'Entreprise MOKO')->firstOrFail();
    }

    private function mokoContract(): InsuranceContract
    {
        return InsuranceContract::where('contract_number', 'CTR-2026-0003')->firstOrFail();
    }

    private function mokoAgents(): array
    {
        return Agent::where('client_id', $this->moko()->id)->orderBy('id')->get()->all();
    }

    private function service(string $code): Service
    {
        return Service::where('code', $code)->firstOrFail();
    }

    private function examItem(Service $service, array $overrides = []): array
    {
        return array_merge([
            'designation_mode' => 'service',
            'service_id' => $service->id,
            'description' => $service->name,
            'quantity' => 1,
            'unit_price' => (float) $service->price,
            'discount_type' => 'pourcentage',
            'discount_value' => 0,
        ], $overrides);
    }

    private function entry(?int $agentId = null, ?string $beneficiaryName = null, array $overrides = []): array
    {
        return array_merge([
            'agent_id' => $agentId,
            'beneficiary_name' => $beneficiaryName,
            'visit_date' => '2031-01-15',
            'status' => 'realisee',
            'exam_items' => [],
        ], $overrides);
    }

    private function postGrouped(array $assureds, ?int $contractId = null, ?Client $client = null)
    {
        $client ??= $this->moko();

        return $this->actingAs($this->admin())
            ->from(route('visits.grouped.create'))
            ->post(route('visits.grouped.store'), [
                'client_id' => $client->id,
                'insurance_contract_id' => $contractId,
                'default_date' => '2031-01-15',
                'assureds' => $assureds,
            ]);
    }

    public function test_grouped_create_page_renders_for_authorized_user(): void
    {
        $this->seed();

        $this->actingAs($this->admin())
            ->get(route('visits.grouped.create'))
            ->assertOk()
            ->assertSee('Nouvelle prestation groupée', false)
            ->assertSee('Agents / employés de la prestation', false)
            ->assertSee('+ Ajouter un agent/employé', false)
            ->assertSee('+ Créer un agent de la société', false);
    }

    public function test_grouped_create_page_hides_inline_agent_creation_without_edit_client_permission(): void
    {
        $this->seed();

        $user = User::factory()->create();
        $user->givePermissionTo(['view visits', 'create visit']);

        $this->actingAs($user)
            ->get(route('visits.grouped.create'))
            ->assertOk()
            ->assertSee('Agents / employés de la prestation', false)
            ->assertDontSee('+ Créer un agent de la société', false);
    }

    public function test_grouped_create_page_does_not_require_hidden_inline_agent_name(): void
    {
        $this->seed();

        $html = $this->actingAs($this->admin())
            ->get(route('visits.grouped.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('x-model="entry.newAgent.name"', $html);
        $this->assertDoesNotMatchRegularExpression(
            '/<input[^>]*x-model="entry\.newAgent\.name"[^>]*\srequired(?:\s|>|=)/',
            $html
        );
    }

    public function test_grouped_create_page_requires_create_visit_permission(): void
    {
        $this->seed();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('visits.grouped.create'))
            ->assertForbidden();
    }

    public function test_grouped_store_agent_creates_company_agent_and_returns_json(): void
    {
        $this->seed();

        $moko = $this->moko();

        $response = $this->actingAs($this->admin())
            ->postJson(route('visits.grouped.agents.store'), [
                'client_id' => $moko->id,
                'name' => 'Nouvel Agent MOKO',
                'matricule' => 'MOKO-999',
                'phone' => '+242 06 111 22 33',
            ]);

        $response->assertCreated()
            ->assertJsonPath('agent.name', 'Nouvel Agent MOKO')
            ->assertJsonPath('agent.matricule', 'MOKO-999')
            ->assertJsonPath('agent.phone', '+242 06 111 22 33');

        $agent = Agent::where('client_id', $moko->id)->where('name', 'Nouvel Agent MOKO')->firstOrFail();

        $this->assertSame((string) $agent->id, $response->json('agent.id'));

        $nfs = $this->service('HEM001');

        $this->postGrouped([
            $this->entry($agent->id, null, [
                'exam_items' => [$this->examItem($nfs)],
            ]),
        ], $this->mokoContract()->id)->assertSessionHasNoErrors();

        $visit = Visit::where('agent_id', $agent->id)->firstOrFail();
        $this->assertSame($agent->id, $visit->agents()->firstOrFail()->id);
    }

    public function test_grouped_store_agent_rejects_individual_client(): void
    {
        $this->seed();

        $individual = Client::where('type', 'particulier')->firstOrFail();
        $before = Agent::count();

        $this->actingAs($this->admin())
            ->postJson(route('visits.grouped.agents.store'), [
                'client_id' => $individual->id,
                'name' => 'Agent interdit',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_id');

        $this->assertSame($before, Agent::count());
    }

    public function test_grouped_store_agent_requires_create_visit_and_edit_client_permissions(): void
    {
        $this->seed();

        $moko = $this->moko();
        $before = Agent::count();

        $createVisitOnly = User::factory()->create();
        $createVisitOnly->givePermissionTo(['view visits', 'create visit']);

        $this->actingAs($createVisitOnly)
            ->postJson(route('visits.grouped.agents.store'), [
                'client_id' => $moko->id,
                'name' => 'Agent sans permission client',
            ])
            ->assertForbidden();

        $editClientOnly = User::factory()->create();
        $editClientOnly->givePermissionTo(['view clients', 'edit client']);

        $this->actingAs($editClientOnly)
            ->postJson(route('visits.grouped.agents.store'), [
                'client_id' => $moko->id,
                'name' => 'Agent sans permission visite',
            ])
            ->assertForbidden();

        $this->assertSame($before, Agent::count());
    }

    public function test_grouped_store_agent_validates_name(): void
    {
        $this->seed();

        $this->actingAs($this->admin())
            ->postJson(route('visits.grouped.agents.store'), [
                'client_id' => $this->moko()->id,
                'name' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_store_creates_one_visit_per_employee_in_same_batch(): void
    {
        $this->seed();

        $moko = $this->moko();
        $contract = $this->mokoContract();
        [$agent1, $agent2] = $this->mokoAgents();
        $nfs = $this->service('HEM001');
        $glycemie = $this->service('BIO001');

        $response = $this->postGrouped([
            $this->entry($agent1->id, null, [
                'objet' => 'Lot test — Jean',
                'exam_items' => [
                    $this->examItem($nfs, ['discount_value' => 10]),
                ],
            ]),
            $this->entry($agent2->id, null, [
                'objet' => 'Lot test — Alice',
                'exam_items' => [
                    $this->examItem($glycemie, ['quantity' => 2]),
                ],
            ]),
        ], $contract->id);

        $response->assertSessionHasNoErrors()->assertRedirect();

        $visits = Visit::with(['agents', 'examLines'])
            ->whereIn('agent_id', [$agent1->id, $agent2->id])
            ->whereDate('visit_date', '2031-01-15')
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $visits);
        $this->assertNotNull($visits[0]->collective_batch_id);
        $this->assertSame($visits[0]->collective_batch_id, $visits[1]->collective_batch_id);
        $this->assertSame($moko->id, $visits[0]->client_id);
        $this->assertSame($contract->id, $visits[0]->insurance_contract_id);

        $this->assertSame($agent1->id, $visits[0]->agent_id);
        $this->assertCount(1, $visits[0]->agents);
        $this->assertSame($agent1->id, $visits[0]->agents->first()->id);
        $this->assertCount(1, $visits[0]->examLines);
        $this->assertSame($nfs->id, $visits[0]->examLines->first()->service_id);
        $this->assertEquals(round($nfs->price * 0.9, 2), (float) $visits[0]->total);

        $this->assertSame($agent2->id, $visits[1]->agent_id);
        $this->assertCount(1, $visits[1]->agents);
        $this->assertSame($agent2->id, $visits[1]->agents->first()->id);
        $this->assertCount(1, $visits[1]->examLines);
        $this->assertSame($glycemie->id, $visits[1]->examLines->first()->service_id);
        $this->assertEquals(round($glycemie->price * 2, 2), (float) $visits[1]->total);
        $this->assertNotEquals($visits[0]->total, $visits[1]->total);

        $response->assertRedirect(route('visits.batch.show', $visits[0]->collective_batch_id));
    }

    public function test_each_visit_keeps_its_own_date_for_monthly_statement_period(): void
    {
        $this->seed();

        $contract = $this->mokoContract();
        $insurer = $contract->insurer;
        [$agent1, $agent2] = $this->mokoAgents();
        $nfs = $this->service('HEM001');

        $this->postGrouped([
            $this->entry($agent1->id, null, [
                'visit_date' => '2031-01-30',
                'exam_items' => [$this->examItem($nfs)],
            ]),
            $this->entry($agent2->id, null, [
                'visit_date' => '2031-02-01',
                'exam_items' => [$this->examItem($nfs)],
            ]),
        ], $contract->id)->assertSessionHasNoErrors();

        $visits = Visit::whereIn('agent_id', [$agent1->id, $agent2->id])
            ->whereYear('visit_date', 2031)
            ->get()
            ->keyBy('agent_id');

        $this->assertSame('2031-01-30', $visits[$agent1->id]->visit_date->toDateString());
        $this->assertSame('2031-02-01', $visits[$agent2->id]->visit_date->toDateString());

        $service = app(StatementService::class);

        $january = $service->options($insurer, $this->moko()->id, '2031-01');
        $february = $service->options($insurer, $this->moko()->id, '2031-02');

        $januaryIds = collect($january['agents'])->pluck('visits')->flatten(1)->pluck('id')->all();
        $februaryIds = collect($february['agents'])->pluck('visits')->flatten(1)->pluck('id')->all();

        $this->assertSame([$visits[$agent1->id]->id], $januaryIds);
        $this->assertSame([$visits[$agent2->id]->id], $februaryIds);
    }

    public function test_grouped_store_refuses_individual_client(): void
    {
        $this->seed();

        $individual = Client::where('type', 'particulier')->firstOrFail();

        $this->postGrouped([
            $this->entry(null, 'Personne libre'),
        ], null, $individual)->assertSessionHasErrors('client_id');

        $this->assertSame(0, Visit::whereNotNull('collective_batch_id')->count());
    }

    public function test_grouped_store_rejects_agent_from_another_company(): void
    {
        $this->seed();

        $foreignAgent = Agent::where('client_id', '!=', $this->moko()->id)->firstOrFail();

        $this->postGrouped([
            $this->entry($foreignAgent->id),
        ], $this->mokoContract()->id)->assertSessionHasErrors('assureds.0.agent_id');

        $this->assertSame(0, Visit::whereNotNull('collective_batch_id')->count());
    }

    public function test_grouped_store_rejects_duplicate_agent(): void
    {
        $this->seed();

        $agent = $this->mokoAgents()[0];

        $this->postGrouped([
            $this->entry($agent->id),
            $this->entry($agent->id),
        ], $this->mokoContract()->id)->assertSessionHasErrors('assureds.1.agent_id');

        $this->assertSame(0, Visit::whereNotNull('collective_batch_id')->count());
    }

    public function test_grouped_store_rejects_contract_from_another_client(): void
    {
        $this->seed();

        $foreignContract = InsuranceContract::where('client_id', '!=', $this->moko()->id)->firstOrFail();
        $agent = $this->mokoAgents()[0];

        $this->postGrouped([
            $this->entry($agent->id),
        ], $foreignContract->id)->assertSessionHasErrors('insurance_contract_id');

        $this->assertSame(0, Visit::whereNotNull('collective_batch_id')->count());
    }

    public function test_grouped_store_requires_identifiable_assured_and_no_both_identities(): void
    {
        $this->seed();

        $agent = $this->mokoAgents()[0];

        $this->postGrouped([
            $this->entry(null, null),
        ], $this->mokoContract()->id)->assertSessionHasErrors('assureds.0.agent_id');

        $this->postGrouped([
            $this->entry($agent->id, 'Nom en trop'),
        ], $this->mokoContract()->id)->assertSessionHasErrors('assureds.0.beneficiary_name');

        $this->assertSame(0, Visit::whereNotNull('collective_batch_id')->count());
    }

    public function test_grouped_store_accepts_referenced_agent_and_free_name_in_same_batch(): void
    {
        $this->seed();

        $contract = $this->mokoContract();
        $agent = $this->mokoAgents()[0];
        $nfs = $this->service('HEM001');

        $this->postGrouped([
            $this->entry($agent->id, null, [
                'exam_items' => [$this->examItem($nfs)],
            ]),
            $this->entry(null, 'Employé Externe', [
                'visit_date' => '2031-01-20',
                'exam_items' => [[
                    'designation_mode' => 'libre',
                    'description' => 'Analyse externe',
                    'quantity' => 1,
                    'unit_price' => 7000,
                    'discount_type' => 'pourcentage',
                    'discount_value' => 0,
                ]],
            ]),
        ], $contract->id)->assertSessionHasNoErrors();

        $referenced = Visit::where('agent_id', $agent->id)->whereDate('visit_date', '2031-01-15')->firstOrFail();
        $free = Visit::where('beneficiary_name', 'Employé Externe')->whereDate('visit_date', '2031-01-20')->firstOrFail();

        $this->assertSame($referenced->collective_batch_id, $free->collective_batch_id);
        $this->assertNull($free->agent_id);
        $this->assertCount(0, $free->agents);
        $this->assertCount(1, $free->examLines);
        $this->assertNull($free->examLines->first()->service_id);
        $this->assertSame('Analyse externe', $free->examLines->first()->description);
        $this->assertEquals(7000.0, (float) $free->total);
        $this->assertSame('Employé Externe', $free->assured_name);
    }

    public function test_food_control_fields_are_stored_per_employee(): void
    {
        $this->seed();

        $contract = $this->mokoContract();
        [$agent1, $agent2] = $this->mokoAgents();

        $this->postGrouped([
            $this->entry($agent1->id, null, [
                'produit_alimentaire' => 'Eau minérale',
                'numero_lot' => 'LOT-2031-01',
                'origine_produit' => 'Brazzaville',
                'date_prelevement' => '2031-01-14',
                'type_controle' => 'surveillance',
                'statut_resultat' => 'en_attente',
            ]),
            $this->entry($agent2->id),
        ], $contract->id)->assertSessionHasNoErrors();

        $withFood = Visit::where('agent_id', $agent1->id)->whereDate('visit_date', '2031-01-15')->where('produit_alimentaire', 'Eau minérale')->firstOrFail();
        $withoutFood = Visit::where('agent_id', $agent2->id)->whereDate('visit_date', '2031-01-15')->firstOrFail();

        $this->assertSame('Eau minérale', $withFood->produit_alimentaire);
        $this->assertSame('LOT-2031-01', $withFood->numero_lot);
        $this->assertSame('Brazzaville', $withFood->origine_produit);
        $this->assertSame('2031-01-14', $withFood->date_prelevement->toDateString());
        $this->assertSame('surveillance', $withFood->type_controle);
        $this->assertSame('en_attente', $withFood->statut_resultat);
        $this->assertTrue($withFood->is_controle_alimentaire);

        $this->assertNull($withoutFood->produit_alimentaire);
        $this->assertNull($withoutFood->numero_lot);
        $this->assertNull($withoutFood->statut_resultat);
        $this->assertFalse($withoutFood->is_controle_alimentaire);
    }

    public function test_statement_contains_one_item_per_employee_with_distinct_assured_names(): void
    {
        $this->seed();

        $contract = $this->mokoContract();
        $insurer = $contract->insurer;
        [$agent1, $agent2] = $this->mokoAgents();
        $nfs = $this->service('HEM001');

        $this->postGrouped([
            $this->entry($agent1->id, null, [
                'visit_date' => '2031-03-10',
                'exam_items' => [$this->examItem($nfs)],
            ]),
            $this->entry($agent2->id, null, [
                'visit_date' => '2031-03-18',
                'exam_items' => [$this->examItem($nfs)],
            ]),
        ], $contract->id)->assertSessionHasNoErrors();

        $visitIds = Visit::whereIn('agent_id', [$agent1->id, $agent2->id])
            ->where('visit_date', '>=', '2031-03-01')
            ->where('visit_date', '<=', '2031-03-31')
            ->pluck('id')
            ->all();

        $invoice = app(StatementService::class)->create($insurer, $visitIds, '2031-03', 0);

        $items = $invoice->items()->get();
        $this->assertCount(2, $items);
        $this->assertSame(
            collect([$agent1->name, $agent2->name])->sort()->values()->all(),
            $items->pluck('assured_name')->sort()->values()->all()
        );
    }

    public function test_visit_detail_shows_other_employees_of_same_batch(): void
    {
        $this->seed();

        $contract = $this->mokoContract();
        [$agent1, $agent2] = $this->mokoAgents();
        $nfs = $this->service('HEM001');

        $this->postGrouped([
            $this->entry($agent1->id, null, [
                'exam_items' => [$this->examItem($nfs)],
            ]),
            $this->entry($agent2->id, null, [
                'exam_items' => [$this->examItem($nfs)],
            ]),
        ], $contract->id)->assertSessionHasNoErrors();

        $visits = Visit::whereIn('agent_id', [$agent1->id, $agent2->id])
            ->whereDate('visit_date', '2031-01-15')
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $visits);
        $this->assertSame($visits[0]->collective_batch_id, $visits[1]->collective_batch_id);

        $this->actingAs($this->admin())
            ->get(route('visits.show', $visits[0]))
            ->assertOk()
            ->assertSee('Prestation groupée')
            ->assertSee($agent2->name)
            ->assertSee(route('visits.show', $visits[1]), false);
    }

    public function test_direct_invoice_without_insurance_keeps_single_agent(): void
    {
        $this->seed();

        $agent = $this->mokoAgents()[0];
        $nfs = $this->service('HEM001');

        $this->postGrouped([
            $this->entry($agent->id, null, [
                'exam_items' => [$this->examItem($nfs)],
            ]),
        ], null)->assertSessionHasNoErrors();

        $visit = Visit::where('agent_id', $agent->id)->whereDate('visit_date', '2031-01-15')->firstOrFail();
        $invoice = app(VisitInvoiceService::class)->createFromVisit($visit);

        $this->assertSame($agent->id, $invoice->agent_id);
        $this->assertCount(1, $invoice->items);
        $this->assertTrue($visit->refresh()->isBilled());
    }

    public function test_invalid_second_entry_creates_no_visit(): void
    {
        $this->seed();

        $contract = $this->mokoContract();
        $agent = $this->mokoAgents()[0];
        $nfs = $this->service('HEM001');

        $this->postGrouped([
            $this->entry($agent->id, null, [
                'exam_items' => [$this->examItem($nfs)],
            ]),
            $this->entry(null, null, [
                // Employé manquant sur la deuxième carte : toute la création doit échouer.
                'exam_items' => [$this->examItem($nfs)],
            ]),
        ], $contract->id)->assertSessionHasErrors('assureds.1.agent_id');

        $this->assertSame(0, Visit::whereNotNull('collective_batch_id')->count());
    }

    public function test_batch_page_lists_all_visits_and_offers_bulk_billing(): void
    {
        $this->seed();

        $contract = $this->mokoContract();
        [$agent1, $agent2] = $this->mokoAgents();
        $nfs = $this->service('HEM001');

        $this->postGrouped([
            $this->entry($agent1->id, null, [
                'visit_date' => '2031-01-15',
                'exam_items' => [$this->examItem($nfs)],
            ]),
            $this->entry($agent2->id, null, [
                'visit_date' => '2031-01-16',
                'exam_items' => [$this->examItem($nfs)],
            ]),
        ], $contract->id)->assertSessionHasNoErrors();

        $visits = Visit::whereIn('agent_id', [$agent1->id, $agent2->id])
            ->whereDate('visit_date', '>=', '2031-01-15')
            ->whereDate('visit_date', '<=', '2031-01-16')
            ->orderBy('visit_date')
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $visits);

        $this->actingAs($this->admin())
            ->get(route('visits.batch.show', $visits[0]->collective_batch_id))
            ->assertOk()
            ->assertSee('Prestation groupée — Entreprise MOKO', false)
            ->assertSee($agent1->name)
            ->assertSee($agent2->name)
            ->assertSee('15/01/2031')
            ->assertSee('16/01/2031')
            ->assertSee('Facturer toutes les prestations réalisées (2)', false)
            ->assertSee('Montant du lot')
            ->assertDontSee('Créer la facture périodique du lot', false);
    }

    public function test_batch_invoice_generates_one_visit_invoice_per_realised_unbilled_visit(): void
    {
        $this->seed();

        $contract = $this->mokoContract();
        [$agent1, $agent2, $agent3] = $this->mokoAgents();
        $nfs = $this->service('HEM001');

        $this->postGrouped([
            $this->entry($agent1->id, null, ['exam_items' => [$this->examItem($nfs)]]),
            $this->entry($agent2->id, null, ['exam_items' => [$this->examItem($nfs)]]),
            $this->entry($agent3->id, null, ['exam_items' => [$this->examItem($nfs)]]),
        ], $contract->id)->assertSessionHasNoErrors();

        $visits = Visit::whereIn('agent_id', [$agent1->id, $agent2->id, $agent3->id])
            ->whereDate('visit_date', '2031-01-15')
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $visits);
        $batch = $visits[0]->collective_batch_id;

        // Un déjà facturé et un non réalisé doivent être ignorés.
        app(VisitInvoiceService::class)->createFromVisit($visits[0]);
        $visits[2]->update(['status' => 'planifiee']);

        $response = $this->actingAs($this->admin())
            ->post(route('visits.batch.invoice', $batch));

        $response->assertRedirect(route('visits.batch.show', $batch))
            ->assertSessionHas('success', '1 facture de visite générée — 2 prestations ignorées (déjà facturées ou non réalisées).');

        $this->assertTrue($visits[0]->fresh()->isBilled());
        $this->assertTrue($visits[1]->fresh()->isBilled());
        $this->assertFalse($visits[2]->fresh()->isBilled());
        $this->assertNull($visits[2]->fresh()->visitInvoice);

        $invoice = $visits[1]->fresh()->visitInvoice;
        $this->assertNotNull($invoice);
        $this->assertSame('visit', $invoice->document_type);
        $this->assertSame($visits[1]->id, $invoice->visit_id);
        $this->assertCount(1, $invoice->items);

        $batchInvoiceCount = Invoice::whereIn('visit_id', $visits->pluck('id'))->count();
        $this->assertSame(2, $batchInvoiceCount);

        $this->actingAs($this->admin())
            ->post(route('visits.batch.invoice', $batch))
            ->assertRedirect(route('visits.batch.show', $batch))
            ->assertSessionHas('error', 'Aucune facture générée : les prestations du lot sont déjà facturées ou ne sont pas réalisées.');

        $this->assertSame(2, Invoice::whereIn('visit_id', $visits->pluck('id'))->count());
    }

    public function test_batch_invoice_requires_create_invoice_permission_and_known_batch(): void
    {
        $this->seed();

        $contract = $this->mokoContract();
        $agent = $this->mokoAgents()[0];
        $nfs = $this->service('HEM001');

        $this->postGrouped([
            $this->entry($agent->id, null, ['exam_items' => [$this->examItem($nfs)]]),
        ], $contract->id)->assertSessionHasNoErrors();

        $visit = Visit::where('agent_id', $agent->id)->whereDate('visit_date', '2031-01-15')->firstOrFail();
        $batch = $visit->collective_batch_id;

        $viewer = User::factory()->create();
        $viewer->givePermissionTo('view visits');

        $this->actingAs($viewer)
            ->get(route('visits.batch.show', $batch))
            ->assertOk()
            ->assertDontSee('Montant du lot', false)
            ->assertDontSee('Facturer toutes les prestations réalisées', false);

        $this->actingAs($viewer)
            ->post(route('visits.batch.invoice', $batch))
            ->assertForbidden();

        $this->assertFalse($visit->fresh()->isBilled());

        $this->actingAs($this->admin())
            ->get(route('visits.batch.show', 'lot-inexistant'))
            ->assertNotFound();
    }

    public function test_batch_page_offers_prefilled_periodic_invoice_after_billing(): void
    {
        $this->seed();

        $contract = $this->mokoContract();
        [$agent1, $agent2] = $this->mokoAgents();
        $nfs = $this->service('HEM001');

        $this->postGrouped([
            $this->entry($agent1->id, null, [
                'visit_date' => '2031-01-15',
                'exam_items' => [$this->examItem($nfs)],
            ]),
            $this->entry($agent2->id, null, [
                'visit_date' => '2031-02-10',
                'exam_items' => [$this->examItem($nfs)],
            ]),
        ], $contract->id)->assertSessionHasNoErrors();

        $visits = Visit::whereIn('agent_id', [$agent1->id, $agent2->id])
            ->whereYear('visit_date', 2031)
            ->orderBy('visit_date')
            ->orderBy('id')
            ->get();

        $batch = $visits[0]->collective_batch_id;

        $this->actingAs($this->admin())
            ->post(route('visits.batch.invoice', $batch))
            ->assertSessionHas('success');

        $invoiceIds = $visits->map(fn (Visit $visit) => (int) $visit->fresh()->visitInvoice->id)->all();

        $expectedUrl = route('invoices.statement.create', [
            'recipient_id' => $contract->insurer_id,
            'start_date' => '2031-01-15',
            'end_date' => '2031-02-10',
            'visit_invoice_ids' => $invoiceIds,
        ]);

        $this->actingAs($this->admin())
            ->get(route('visits.batch.show', $batch))
            ->assertOk()
            ->assertSee('Créer la facture périodique du lot', false)
            ->assertSee('SGAM')
            ->assertSee($expectedUrl);

        $this->actingAs($this->admin())
            ->get($expectedUrl)
            ->assertOk()
            ->assertSee('selectedVisitInvoiceIds: '.json_encode($invoiceIds), false);
    }
}
