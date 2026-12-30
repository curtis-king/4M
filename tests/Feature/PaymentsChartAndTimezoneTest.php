<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\Services\PaymentRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * doc/corrections-30-12-2026.md, lot 1 : fuseau du Congo et graphique des
 * encaissements (par jour / par mois, patients et assurances séparés).
 */
class PaymentsChartAndTimezoneTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['manage payments', 'view invoices'] as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }
        $user = User::factory()->create();
        $user->givePermissionTo(['manage payments', 'view invoices']);

        return $user;
    }

    private function invoice(): Invoice
    {
        $client = Client::create(['type' => 'particulier', 'recipient_type' => 'individual', 'name' => 'NGOMA Pierre', 'phone' => '061234567']);

        return Invoice::create([
            'client_id' => $client->id,
            'date' => now(),
            'due_date' => now()->addDays(30),
            'status' => 'envoyee',
            'subtotal' => 500000,
            'total' => 500000,
            'patient_amount' => 250000,
            'insurance_covered' => 250000,
            'currency' => 'XAF',
        ]);
    }

    public function test_application_runs_on_brazzaville_time(): void
    {
        $this->assertSame('Africa/Brazzaville', config('app.timezone'));

        // 00:30 à Brazzaville = 23:30 UTC la veille : la caisse est celle du jour même.
        Carbon::setTestNow(Carbon::parse('2026-12-30 00:30', 'Africa/Brazzaville'));
        $this->assertSame('2026-12-30', now()->toDateString());

        $invoice = $this->invoice();
        app(PaymentRecorder::class)->record($invoice, ['amount' => 7000, 'payment_date' => now()->toDateString(), 'method' => 'especes', 'payer' => 'patient']);

        $this->actingAs($this->user())
            ->get(route('payments.daily'))
            ->assertOk()
            ->assertSee('30 décembre 2026')
            ->assertSee("7\u{202F}000", false);
    }

    public function test_chart_is_daily_for_a_short_period_and_splits_payers(): void
    {
        $invoice = $this->invoice();
        $recorder = app(PaymentRecorder::class);
        $recorder->record($invoice, ['amount' => 10000, 'payment_date' => '2026-12-02', 'method' => 'especes', 'payer' => 'patient']);
        $recorder->record($invoice, ['amount' => 4000, 'payment_date' => '2026-12-02', 'method' => 'especes', 'payer' => 'assurance']);
        $recorder->record($invoice, ['amount' => 6000, 'payment_date' => '2026-12-05', 'method' => 'especes', 'payer' => 'patient']);

        $chart = $this->actingAs($this->user())
            ->get(route('payments.index', ['date_from' => '2026-12-01', 'date_to' => '2026-12-31']))
            ->assertOk()
            ->assertSee('Jour par jour')
            ->assertSee('Répartition par payeur')
            ->viewData('chart');

        $this->assertSame('day', $chart['granularity']);
        $this->assertCount(31, $chart['labels']);
        $this->assertSame([0.0, 10000.0, 0.0, 0.0, 6000.0], array_slice($chart['patient'], 0, 5));
        $this->assertSame([0.0, 4000.0, 0.0, 0.0, 0.0], array_slice($chart['insurer'], 0, 5));
        $this->assertSame(['Patients' => 16000.0, 'Assurances' => 4000.0], $chart['byPayer']);
    }

    public function test_chart_is_monthly_for_a_long_period(): void
    {
        $invoice = $this->invoice();
        $recorder = app(PaymentRecorder::class);
        $recorder->record($invoice, ['amount' => 1000, 'payment_date' => '2026-09-10', 'method' => 'especes', 'payer' => 'patient']);
        $recorder->record($invoice, ['amount' => 2000, 'payment_date' => '2026-12-10', 'method' => 'especes', 'payer' => 'assurance']);

        $chart = $this->actingAs($this->user())
            ->get(route('payments.index', ['date_from' => '2026-09-01', 'date_to' => '2026-12-31']))
            ->assertOk()
            ->assertSee('Mois par mois')
            ->viewData('chart');

        $this->assertSame('month', $chart['granularity']);
        $this->assertCount(4, $chart['labels']);
        $this->assertSame([1000.0, 0.0, 0.0, 0.0], $chart['patient']);
        $this->assertSame([0.0, 0.0, 0.0, 2000.0], $chart['insurer']);
    }

    public function test_empty_period_shows_a_clear_message(): void
    {
        $this->actingAs($this->user())
            ->get(route('payments.index', ['date_from' => '2026-01-01', 'date_to' => '2026-01-31']))
            ->assertOk()
            ->assertSee('Aucun encaissement sur cette période.')
            ->assertDontSee('id="paymentsChart"', false);
    }
}
