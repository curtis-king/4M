<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\Finance\BalanceStatementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BalanceStatementTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    protected function client(string $name = 'Client Balance'): Client
    {
        return Client::create([
            'type' => 'entreprise',
            'recipient_type' => 'business',
            'name' => $name,
            'company_name' => $name,
            'email' => 'balance@test.local',
            'phone' => '+242 000',
            'city' => 'Brazzaville',
        ]);
    }

    protected function invoice(Client $client, string $date, float $total, string $status = 'envoyee'): Invoice
    {
        return Invoice::create([
            'client_id' => $client->id,
            'date' => $date,
            'due_date' => $date,
            'status' => $status,
            'recipient_type' => 'business',
            'currency' => 'XAF',
            'total' => $total,
            'tax_rate' => 0,
            'discount_type' => 'aucun',
            'discount_value' => 0,
            'created_by' => $this->user->id,
        ]);
    }

    protected function payment(Invoice $invoice, string $date, float $amount): Payment
    {
        return Payment::create([
            'invoice_id' => $invoice->id,
            'amount' => $amount,
            'payment_date' => $date,
            'method' => 'especes',
            'payer' => 'patient',
            'reference' => 'REG-'.$invoice->id,
        ]);
    }

    public function test_balance_computes_opening_movements_and_closing_balance(): void
    {
        $client = $this->client();

        $previousMonth = now()->startOfMonth()->subMonthNoOverflow();
        $currentMonth = now()->startOfMonth();

        $openingInvoice = $this->invoice($client, $previousMonth->copy()->addDays(4)->toDateString(), 10000);
        $this->payment($openingInvoice, $previousMonth->copy()->addDays(9)->toDateString(), 5000);

        $periodInvoice = $this->invoice($client, $currentMonth->copy()->addDays(2)->toDateString(), 20000);
        $this->payment($periodInvoice, $currentMonth->copy()->addDays(5)->toDateString(), 7000);

        $statement = app(BalanceStatementService::class)->forClient(
            $client,
            $currentMonth->toDateString(),
            $currentMonth->copy()->endOfMonth()->toDateString(),
        );

        $this->assertEqualsWithDelta(5000.0, $statement['opening_balance'], 0.01);
        $this->assertEqualsWithDelta(20000.0, $statement['total_debit'], 0.01);
        $this->assertEqualsWithDelta(7000.0, $statement['total_credit'], 0.01);
        $this->assertEqualsWithDelta(18000.0, $statement['closing_balance'], 0.01);
        $this->assertCount(2, $statement['movements']);

        $this->assertSame('invoice', $statement['movements'][0]['type']);
        $this->assertEqualsWithDelta(25000.0, $statement['movements'][0]['balance'], 0.01);

        $this->assertSame('payment', $statement['movements'][1]['type']);
        $this->assertEqualsWithDelta(18000.0, $statement['movements'][1]['balance'], 0.01);
    }

    public function test_balance_excludes_cancelled_invoices(): void
    {
        $client = $this->client();
        $this->invoice($client, now()->toDateString(), 9999, 'annulee');

        $statement = app(BalanceStatementService::class)->forClient(
            $client,
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
        );

        $this->assertSame(0, $statement['invoice_count']);
        $this->assertEqualsWithDelta(0.0, $statement['total_debit'], 0.01);
        $this->assertEqualsWithDelta(0.0, $statement['closing_balance'], 0.01);
        $this->assertSame([], $statement['movements']);
    }

    public function test_balance_page_and_print_require_financial_permission(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::findOrCreate('view financial data');
        $role = Role::findOrCreate('comptable');
        $role->givePermissionTo('view financial data');

        $this->user->assignRole('comptable');

        $client = $this->client('Clinique Balance');
        $invoice = $this->invoice($client, now()->toDateString(), 15000);

        $this->actingAs($this->user)
            ->get(route('finance.balance.index'))
            ->assertOk()
            ->assertSee('Soldes par client')
            ->assertSee('Clinique Balance');

        $this->actingAs($this->user)
            ->get(route('finance.balance.index', [
                'client_id' => $client->id,
                'date_from' => now()->startOfMonth()->toDateString(),
                'date_to' => now()->endOfMonth()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee($invoice->number)
            ->assertSee('Mouvements du compte');

        $this->actingAs($this->user)
            ->get(route('finance.balance.print', [
                'client_id' => $client->id,
                'date_from' => now()->startOfMonth()->toDateString(),
                'date_to' => now()->endOfMonth()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('BALANCE CLIENT')
            ->assertSee($invoice->number);
    }
}
