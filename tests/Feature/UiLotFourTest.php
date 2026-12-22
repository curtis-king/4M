<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Reagent;
use App\Models\User;
use App\Models\Visit;
use App\Services\PaymentRecorder;
use App\Support\Navigation;
use App\Support\Todo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Refonte UI — lot 4 : « À traiter », annuaire, fiche client, recherche, caisse du jour.
 */
class UiLotFourTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $permissions): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function client(string $name = 'NGOMA Pierre', string $type = 'particulier'): Client
    {
        return Client::create([
            'type' => $type,
            'recipient_type' => $type === 'particulier' ? 'individual' : 'business',
            'name' => $name,
            'phone' => '06'.random_int(10000000, 99999999),
        ]);
    }

    private function invoice(Client $client, array $attributes = []): Invoice
    {
        return Invoice::create(array_merge([
            'client_id' => $client->id,
            'date' => now()->subDays(40),
            'due_date' => now()->subDays(10),
            'status' => 'envoyee',
            'subtotal' => 10000,
            'total' => 10000,
            'currency' => 'XAF',
        ], $attributes));
    }

    public function test_todo_lists_only_pending_items_the_user_may_see(): void
    {
        $client = $this->client();
        Visit::create(['client_id' => $client->id, 'visit_date' => now()->toDateString(), 'status' => 'realisee']);
        $this->invoice($client);
        Reagent::create(['name' => 'Réactif X', 'quantity' => 1, 'min_quantity' => 5, 'unit' => 'flacon']);

        $secretary = $this->user(['view visits', 'create visit']);
        $labels = collect(Todo::items($secretary))->pluck('label')->all();
        $this->assertSame(['visite réalisée sans facture'], $labels);

        $accountant = $this->user(['view visits', 'view invoices', 'view financial data', 'manage reagents']);
        $items = collect(Todo::items($accountant))->keyBy('label');
        $this->assertTrue($items->has('facture en retard de paiement'));
        $this->assertSame("10\u{202F}000 FCFA", $items['facture en retard de paiement']['detail']);
        $this->assertTrue($items->has('réactif en stock bas'));
    }

    public function test_client_page_lists_visits_balance_and_new_visit_action(): void
    {
        $user = $this->user(['view clients', 'view visits', 'create visit', 'view financial data', 'view invoices']);
        $client = $this->client();
        Visit::create(['client_id' => $client->id, 'visit_date' => '2026-12-10', 'status' => 'realisee']);
        $this->invoice($client);

        $this->actingAs($user)
            ->get(route('clients.show', $client))
            ->assertOk()
            ->assertSee('Visites')
            ->assertSee('10/12/2026')
            ->assertSee("Solde dû : 10\u{202F}000 FCFA", false)
            ->assertSee(route('visits.create', ['client_id' => $client->id]));

        $this->actingAs($user)
            ->get(route('visits.create', ['client_id' => $client->id]))
            ->assertOk()
            ->assertSee("clientId: '{$client->id}'", false);
    }

    public function test_global_search_covers_employees_visits_and_respects_rights(): void
    {
        $company = $this->client('AIRTEL CONGO', 'entreprise');
        Agent::create(['client_id' => $company->id, 'name' => 'MOUKALA Didier', 'matricule' => 'M-042']);
        Visit::create(['client_id' => $company->id, 'beneficiary_name' => 'MOUKALA Didier', 'visit_date' => '2026-12-11', 'status' => 'realisee']);

        $full = $this->user(['view clients', 'view visits']);
        $groups = collect($this->actingAs($full)->getJson(route('search', ['q' => 'MOUKALA']))->assertOk()->json('groups'))
            ->pluck('label')->all();
        $this->assertContains('Employés (patients d\'entreprise)', $groups);
        $this->assertContains('Visites', $groups);

        $limited = $this->user(['view visits']);
        $groups = collect($this->actingAs($limited)->getJson(route('search', ['q' => 'MOUKALA']))->json('groups'))
            ->pluck('label')->all();
        $this->assertSame(['Visites'], $groups);
    }

    public function test_daily_cash_totals_by_method(): void
    {
        $user = $this->user(['manage payments', 'view invoices']);
        $invoice = $this->invoice($this->client(), ['due_date' => now()->addDays(10), 'total' => 30000, 'subtotal' => 30000, 'patient_amount' => 30000]);
        $recorder = app(PaymentRecorder::class);
        $recorder->record($invoice, ['amount' => 10000, 'payment_date' => now()->toDateString(), 'method' => 'especes', 'payer' => 'patient']);
        $recorder->record($invoice, ['amount' => 5000, 'payment_date' => now()->toDateString(), 'method' => 'mobile_money', 'payer' => 'patient']);
        $recorder->record($invoice, ['amount' => 2000, 'payment_date' => now()->subDay()->toDateString(), 'method' => 'especes', 'payer' => 'patient']);

        $this->actingAs($user)
            ->get(route('payments.daily'))
            ->assertOk()
            ->assertSee('Caisse du jour')
            ->assertSee("15\u{202F}000", false)
            ->assertSee('Mobile Money')
            ->assertSee('Imprimer la clôture');
    }

    public function test_insurers_live_in_the_directory_menu_entry(): void
    {
        $this->actingAs($this->user(['view clients', 'manage insurers']));
        $labels = collect(Navigation::visibleGroups())->flatMap(fn ($g) => collect($g['items'])->pluck('label'))->all();
        $this->assertContains('Patients & clients', $labels);
        $this->assertNotContains('Assureurs', $labels);

        $this->actingAs($this->user(['manage insurers']));
        $labels = collect(Navigation::visibleGroups())->flatMap(fn ($g) => collect($g['items'])->pluck('label'))->all();
        $this->assertContains('Assureurs', $labels);
    }
}
