<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\InsuranceContract;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\Visit;
use App\Services\PaymentRecorder;
use App\Services\VisitInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Refonte UI — lot 3 : écran « À facturer », onglets des factures, historique.
 */
class UiLotThreeTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permissions = ['view invoices', 'create invoice', 'view visits', 'view financial data'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function company(string $name): Client
    {
        return Client::create([
            'type' => 'entreprise',
            'recipient_type' => 'business',
            'name' => $name,
            'phone' => '06'.random_int(10000000, 99999999),
        ]);
    }

    private function billedVisit(Client $client, float $price, ?InsuranceContract $contract = null, string $date = '2026-12-05'): Invoice
    {
        $category = ServiceCategory::firstOrCreate(['name' => 'Analyses'], ['group' => 'medical', 'sort_order' => 1]);
        $service = Service::create([
            'category_id' => $category->id,
            'name' => 'Examen '.$price,
            'code' => 'EX'.random_int(1000, 9999),
            'price' => $price,
            'is_active' => true,
        ]);

        $visit = Visit::create([
            'client_id' => $client->id,
            'insurance_contract_id' => $contract?->id,
            'visit_date' => $date,
            'status' => 'realisee',
        ]);
        $visit->examLines()->create([
            'service_id' => $service->id,
            'quantity' => 1,
            'unit_price' => $price,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ]);
        $visit->recalculate();

        return app(VisitInvoiceService::class)->createFromVisit($visit);
    }

    public function test_to_bill_screen_groups_insurer_share_and_uninsured_companies(): void
    {
        $insured = $this->company('BETD SARL');
        $insurer = Client::create(['type' => 'assureur', 'recipient_type' => 'business', 'name' => 'OASIS ASSURANCES', 'phone' => '0610000009']);
        $contract = InsuranceContract::create([
            'client_id' => $insured->id,
            'insurer_id' => $insurer->id,
            'contract_number' => 'CTR-LOT3',
            'coverage_rate' => 80,
            'start_date' => '2026-01-01',
            'is_active' => true,
        ]);
        $this->billedVisit($insured, 10000, $contract);
        $this->billedVisit($insured, 5000, $contract);
        $this->billedVisit($this->company('ECOBANK CONGO'), 20000);
        $this->billedVisit($this->company('HORS PERIODE'), 7000, null, '2026-11-20');

        $response = $this->actingAs($this->user())
            ->get(route('invoices.to-bill', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('OASIS ASSURANCES')
            ->assertSee('ECOBANK CONGO')
            ->assertDontSee('HORS PERIODE')
            ->assertSee('Préparer la facture');

        // Part assureur : 80 % de 15 000 = 12 000 ; entreprise non assurée : 20 000.
        $response->assertSee("12\u{202F}000 FCFA", false)
            ->assertSee("20\u{202F}000 FCFA", false)
            ->assertSee('recipient_id='.$insurer->id.'&amp;start_date=2026-12-01&amp;end_date=2026-12-31&amp;visit_invoice_ids', false);
    }

    public function test_overdue_tab_lists_issued_unpaid_invoices_past_due(): void
    {
        $late = $this->billedVisit($this->company('EN RETARD SA'), 10000);
        $late->update(['status' => 'envoyee', 'due_date' => now()->subDays(3)->toDateString()]);
        $notDue = $this->billedVisit($this->company('A JOUR SA'), 10000);
        $notDue->update(['status' => 'envoyee', 'due_date' => now()->addDays(3)->toDateString()]);

        $this->actingAs($this->user())
            ->get(route('invoices.index', ['overdue' => 1]))
            ->assertOk()
            ->assertSee($late->number)
            ->assertDontSee($notDue->number);
    }

    public function test_periodic_tab_includes_invoices_from_the_new_circuit(): void
    {
        $periodic = Invoice::create([
            'client_id' => $this->company('RECIPIENT SA')->id,
            'date' => '2026-12-31',
            'due_date' => '2027-01-30',
            'status' => 'brouillon',
            'document_type' => 'periodic',
            'currency' => 'XAF',
        ]);
        $visitInvoice = $this->billedVisit($this->company('AUTRE SA'), 10000);

        $this->actingAs($this->user())
            ->get(route('invoices.index', ['statement' => 1]))
            ->assertOk()
            ->assertSee($periodic->number)
            ->assertDontSee($visitInvoice->number);
    }

    public function test_invoice_page_shows_its_history(): void
    {
        $invoice = $this->billedVisit($this->company('HISTO SA'), 10000);
        $invoice->update(['status' => 'envoyee']);
        app(PaymentRecorder::class)->record($invoice, [
            'amount' => 4000,
            'payment_date' => '2026-12-06',
            'method' => 'mobile_money',
            'payer' => 'patient',
        ]);

        $this->actingAs($this->user())
            ->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Historique')
            ->assertSee('Générée depuis la visite du 05/12/2026')
            ->assertSee("Paiement de 4\u{202F}000 FCFA", false)
            ->assertSee('Mobile Money');
    }

    public function test_menu_offers_to_bill_entry_without_double_highlight(): void
    {
        $this->actingAs($this->user())
            ->get(route('invoices.to-bill'))
            ->assertOk()
            ->assertSeeInOrder(['Facturation', 'À facturer']);
    }
}
