<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\InsuranceContract;
use App\Models\Insurer;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\Visit;
use App\Services\StatementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class StatementWithoutAdvanceTest extends TestCase
{
    use RefreshDatabase;

    private function insurer(): Insurer
    {
        return Insurer::create([
            'name' => 'Assureur sans avance',
            'phone' => '0000000001',
            'discount_rate' => 0,
        ]);
    }

    private function client(): Client
    {
        return Client::create([
            'type' => 'entreprise',
            'name' => 'Société sans avance',
            'phone' => '0000000002',
        ]);
    }

    private function contract(Insurer $insurer, Client $client): InsuranceContract
    {
        return InsuranceContract::create([
            'insurer_id' => $insurer->id,
            'client_id' => $client->id,
            'coverage_rate' => 80,
            'is_active' => true,
        ]);
    }

    private function visit(Client $client, InsuranceContract $contract, float $advance): Visit
    {
        $category = ServiceCategory::firstOrCreate(['name' => 'Analyses médicales'], ['group' => 'medical']);
        $service = Service::firstOrCreate(
            ['code' => 'TEST-SANS-AVANCE'],
            ['category_id' => $category->id, 'name' => 'Analyse test', 'price' => 10000, 'is_active' => true]
        );

        $visit = Visit::create([
            'client_id' => $client->id,
            'insurance_contract_id' => $contract->id,
            'visit_date' => now()->toDateString(),
            'status' => 'realisee',
        ]);

        $visit->examLines()->create([
            'service_id' => $service->id,
            'quantity' => 1,
            'unit_price' => 10000,
            'discount_type' => 'aucun',
            'discount_value' => 0,
            'item_type' => 'service',
        ]);

        $visit->recalculate();
        $visit->update(['patient_paid' => $advance]);

        return $visit;
    }

    public function test_visit_without_patient_advance_is_listed_and_billable(): void
    {
        User::factory()->create(); // utilisateur pour le champ created_by de la facture

        $insurer = $this->insurer();
        $client = $this->client();
        $contract = $this->contract($insurer, $client);

        $withoutAdvance = $this->visit($client, $contract, 0);
        $withAdvance = $this->visit($client, $contract, 2000);

        $options = app(StatementService::class)->options($insurer, $client->id, now()->format('Y-m'));

        $visits = collect($options['agents'])->flatMap(fn ($group) => $group['visits'])->keyBy('id');

        $this->assertTrue($visits->has($withoutAdvance->id), 'La prestation sans avance doit apparaître.');
        $this->assertTrue($visits->has($withAdvance->id));
        $this->assertSame(0.0, $visits->get($withoutAdvance->id)['patient_paid']);
        $this->assertSame(8000.0, $visits->get($withoutAdvance->id)['insurance_covered']);
        $this->assertSame(2000.0, $visits->get($withoutAdvance->id)['patient_amount']);

        $invoice = app(StatementService::class)->create(
            $insurer,
            [$withoutAdvance->id, $withAdvance->id],
            now()->format('Y-m'),
            0
        );

        $this->assertCount(2, $invoice->items);
        $this->assertEqualsWithDelta(16000.0, (float) $invoice->items->sum('insurance_part'), 0.01);
    }

    public function test_options_endpoint_exposes_patient_advance(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'view invoices']);
        Permission::firstOrCreate(['name' => 'create invoice']);

        $user = User::factory()->create();
        $user->givePermissionTo(['view invoices', 'create invoice']);

        $insurer = $this->insurer();
        $client = $this->client();
        $contract = $this->contract($insurer, $client);
        $visit = $this->visit($client, $contract, 0);

        $this->actingAs($user)->getJson(route('invoices.statement.options', [
            'insurer_id' => $insurer->id,
            'company_id' => $client->id,
            'month' => now()->format('Y-m'),
        ]))->assertOk()
            ->assertJsonPath('agents.0.visits.0.id', $visit->id)
            ->assertJsonPath('agents.0.visits.0.patient_paid', 0)
            ->assertJsonPath('agents.0.visits.0.patient_amount', 2000);
    }
}
