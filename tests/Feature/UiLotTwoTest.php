<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\InsuranceContract;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Refonte UI — lot 2 : un seul formulaire « Nouvelle visite » qui enregistre,
 * facture et encaisse en une fois, sans changer les règles de calcul.
 */
class UiLotTwoTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $permissions = ['view visits', 'create visit', 'create invoice', 'view invoices', 'manage payments']): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function patient(): Client
    {
        return Client::create([
            'type' => 'particulier',
            'recipient_type' => 'individual',
            'name' => 'MBEMBA Pierre',
            'phone' => '0610000001',
        ]);
    }

    private function contract(Client $client, float $rate = 80): InsuranceContract
    {
        $insurer = Client::create([
            'type' => 'assureur',
            'recipient_type' => 'business',
            'name' => 'OASIS ASSURANCES',
            'phone' => '0610000009',
        ]);

        return InsuranceContract::create([
            'client_id' => $client->id,
            'insurer_id' => $insurer->id,
            'contract_number' => 'CTR-LOT2-0001',
            'coverage_rate' => $rate,
            'start_date' => '2026-01-01',
            'is_active' => true,
        ]);
    }

    private function service(float $price = 10000): Service
    {
        $category = ServiceCategory::firstOrCreate(
            ['name' => 'Analyses médicales'],
            ['group' => 'medical', 'sort_order' => 1]
        );

        return Service::create([
            'category_id' => $category->id,
            'name' => 'Numération formule sanguine',
            'code' => 'NFS01',
            'price' => $price,
            'is_active' => true,
        ]);
    }

    private function payload(Client $client, array $extra = []): array
    {
        $service = $this->service();

        return array_merge([
            'client_id' => $client->id,
            'visit_date' => '2026-12-18',
            'status' => 'realisee',
            'exam_items' => [[
                'designation_mode' => 'service',
                'service_id' => $service->id,
                'description' => $service->name,
                'quantity' => 1,
                'unit_price' => 10000,
                'discount_type' => 'pourcentage',
                'discount_value' => 0,
            ]],
        ], $extra);
    }

    public function test_insured_visit_is_saved_invoiced_and_patient_share_collected_in_one_step(): void
    {
        $patient = $this->patient();
        $contract = $this->contract($patient);

        $response = $this->actingAs($this->user())->post(route('visits.store'), $this->payload($patient, [
            'insurance_contract_id' => $contract->id,
            'after_save' => 'encaisser',
            'payment_amount' => '2 000',
            'payment_method' => 'mobile_money',
            'print_invoice' => '1',
        ]));

        $visit = Visit::firstOrFail();
        $invoice = Invoice::where('visit_id', $visit->id)->firstOrFail();

        $response->assertRedirect(route('invoices.show', [$invoice, 'imprimer' => 1]));

        // Règles inchangées : ticket = part patient (2 000), part assureur en remise de prise en charge.
        $this->assertEqualsWithDelta(2000, (float) $invoice->total, 0.01);
        $this->assertEqualsWithDelta(8000, (float) $invoice->insurance_covered, 0.01);
        $this->assertSame('payee', $invoice->status);
        $this->assertSame(1, $invoice->payments()->count());
        $this->assertSame('mobile_money', $invoice->payments()->first()->method);
        $this->assertSame('patient', $invoice->payments()->first()->payer);
    }

    public function test_partial_collection_leaves_the_invoice_partly_paid(): void
    {
        $patient = $this->patient();

        $this->actingAs($this->user())->post(route('visits.store'), $this->payload($patient, [
            'after_save' => 'encaisser',
            'payment_amount' => '4000',
            'payment_method' => 'especes',
        ]))->assertRedirect();

        $invoice = Invoice::firstOrFail();
        $this->assertSame('partiel', $invoice->status);
        $this->assertEqualsWithDelta(4000, (float) $invoice->paid_amount, 0.01);
    }

    public function test_zero_amount_issues_the_invoice_without_payment(): void
    {
        $this->actingAs($this->user())->post(route('visits.store'), $this->payload($this->patient(), [
            'after_save' => 'encaisser',
            'payment_amount' => '0',
        ]))->assertRedirect();

        $invoice = Invoice::firstOrFail();
        $this->assertSame('envoyee', $invoice->status);
        $this->assertSame(0, $invoice->payments()->count());
    }

    public function test_overpayment_is_refused_but_visit_and_invoice_are_kept(): void
    {
        $this->actingAs($this->user())->post(route('visits.store'), $this->payload($this->patient(), [
            'after_save' => 'encaisser',
            'payment_amount' => '15000',
            'payment_method' => 'especes',
        ]))->assertSessionHas('error');

        $this->assertSame(1, Visit::count());
        $this->assertSame(0, Invoice::firstOrFail()->payments()->count());
    }

    public function test_save_without_collecting_creates_no_invoice(): void
    {
        $this->actingAs($this->user())->post(route('visits.store'), $this->payload($this->patient(), [
            'after_save' => 'enregistrer',
        ]))->assertRedirect(route('visits.show', Visit::query()->latest('id')->value('id') ?? 1));

        $this->assertSame(1, Visit::count());
        $this->assertSame(0, Invoice::count());
    }

    public function test_a_planned_visit_cannot_be_collected(): void
    {
        $this->actingAs($this->user())->post(route('visits.store'), $this->payload($this->patient(), [
            'status' => 'planifiee',
            'after_save' => 'encaisser',
            'payment_amount' => '10000',
            'payment_method' => 'especes',
        ]))->assertSessionHasErrors('after_save');

        $this->assertSame(0, Visit::count());
    }

    public function test_user_without_billing_right_cannot_collect(): void
    {
        $user = $this->user(['view visits', 'create visit']);

        $this->actingAs($user)->post(route('visits.store'), $this->payload($this->patient(), [
            'after_save' => 'encaisser',
            'payment_amount' => '10000',
            'payment_method' => 'especes',
        ]))->assertSessionHasErrors('after_save');

        $this->assertSame(0, Invoice::count());
    }

    public function test_billing_without_payment_right_issues_invoice_but_refuses_cash(): void
    {
        $user = $this->user(['view visits', 'create visit', 'create invoice', 'view invoices']);

        $this->actingAs($user)->post(route('visits.store'), $this->payload($this->patient(), [
            'after_save' => 'encaisser',
            'payment_amount' => '10000',
            'payment_method' => 'especes',
        ]))->assertSessionHasErrors('payment_amount');
        $this->assertSame(0, Visit::count());

        $this->actingAs($user)->post(route('visits.store'), $this->payload($this->patient(), [
            'after_save' => 'encaisser',
            'payment_amount' => '0',
        ]))->assertRedirect();
        $this->assertSame('envoyee', Invoice::firstOrFail()->status);
    }

    public function test_deferred_payment_validates_insured_prestation_and_flags_unpaid_ticket(): void
    {
        $patient = $this->patient();
        $contract = $this->contract($patient);

        $this->actingAs($this->user())->post(route('visits.store'), $this->payload($patient, [
            'insurance_contract_id' => $contract->id,
            'after_save' => 'encaisser',
            'payment_timing' => 'plus_tard',
            'payment_amount' => '0',
        ]))->assertRedirect()->assertSessionHas('success');

        $invoice = Invoice::firstOrFail();
        $this->assertSame('envoyee', $invoice->status);
        $this->assertSame('a_credit', $invoice->payment_status);
        $this->assertSame(0, $invoice->payments()->count());
        $this->assertEqualsWithDelta(2000, (float) $invoice->patient_amount, 0.01);
        $this->assertEqualsWithDelta(8000, (float) $invoice->insurance_covered, 0.01);
        $this->assertStringContainsString('Impayé', session('success'));
    }

    public function test_deferred_payment_refuses_a_non_zero_amount(): void
    {
        $patient = $this->patient();

        $this->actingAs($this->user())->post(route('visits.store'), $this->payload($patient, [
            'after_save' => 'encaisser',
            'payment_timing' => 'plus_tard',
            'payment_amount' => '10000',
            'payment_method' => 'especes',
        ]))->assertSessionHasErrors('payment_amount');

        $this->assertSame(0, Visit::count());
        $this->assertSame(0, Invoice::count());
    }

    public function test_form_defaults_to_realised_and_offers_one_entry_point(): void
    {
        $this->actingAs($this->user())
            ->get(route('visits.create'))
            ->assertOk()
            ->assertSee('Visite individuelle')
            ->assertSee('Visite de groupe (entreprise)')
            ->assertSee('Enregistrer et encaisser')
            ->assertSee('Paiement différé')
            ->assertSee('Valider la prestation — paiement différé')
            ->assertDontSee('Montant reçu du patient')
            ->assertSee('<option value="realisee" selected', false);

        $this->actingAs($this->user())
            ->get(route('visits.index'))
            ->assertDontSee('+ Visite de groupe');
    }

    public function test_editing_a_visit_keeps_the_legacy_received_amount(): void
    {
        Permission::firstOrCreate(['name' => 'edit visit']);
        $user = $this->user(['view visits', 'create visit', 'edit visit']);
        $patient = $this->patient();
        $visit = Visit::create([
            'client_id' => $patient->id,
            'visit_date' => '2026-12-01',
            'status' => 'realisee',
            'patient_paid' => 3000,
        ]);

        $payload = $this->payload($patient);
        $this->actingAs($user)->put(route('visits.update', $visit), $payload)->assertRedirect();

        $this->assertEqualsWithDelta(3000, (float) $visit->fresh()->patient_paid, 0.01);
    }
}
