<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\InsuranceContract;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\Visit;
use App\Support\Bulk\Actions\Visits\InvoiceVisits;
use App\Support\Bulk\BulkRunner;
use App\Support\Bulk\Lists\VisitBulkList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Actions groupées — lot A : sélection et actions sur la liste des visites
 * (doc/actions-groupees.md).
 */
class BulkVisitActionsTest extends TestCase
{
    use RefreshDatabase;

    private ?Service $service = null;

    private function user(array $permissions = ['view visits', 'create invoice', 'view invoices', 'edit visit', 'delete visit']): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function patient(string $name = 'MBEMBA Pierre'): Client
    {
        return Client::create([
            'type' => 'particulier',
            'recipient_type' => 'individual',
            'name' => $name,
            'phone' => '06'.random_int(10000000, 99999999),
        ]);
    }

    private function visit(array $attributes = [], bool $withExam = true, float $price = 10000): Visit
    {
        $this->service ??= Service::create([
            'category_id' => ServiceCategory::firstOrCreate(['name' => 'Analyses'], ['group' => 'medical', 'sort_order' => 1])->id,
            'name' => 'Glycémie',
            'code' => 'GLY01',
            'price' => $price,
            'is_active' => true,
        ]);

        $visit = Visit::create($attributes + [
            'client_id' => $this->patient()->id,
            'visit_date' => '2026-12-10',
            'status' => 'realisee',
        ]);

        if ($withExam) {
            $visit->examLines()->create([
                'service_id' => $this->service->id,
                'quantity' => 1,
                'unit_price' => $price,
                'discount_type' => 'aucun',
                'discount_value' => 0,
            ]);
            $visit->recalculate();
        }

        return $visit;
    }

    public function test_preview_reports_ignored_visits_without_changing_anything(): void
    {
        $ok = $this->visit();
        $planned = $this->visit(['status' => 'planifiee']);
        $empty = $this->visit([], false);

        $response = $this->actingAs($this->user())->postJson(route('bulk.preview', 'visits'), [
            'action' => 'invoice',
            'mode' => 'ids',
            'ids' => [$ok->id, $planned->id, $empty->id],
        ]);

        $response->assertOk()
            ->assertJsonPath('total', 3)
            ->assertJsonPath('ok', 1)
            ->assertJsonPath('confirm_label', 'Facturer 1 visite')
            ->assertJsonCount(2, 'ignored');

        $this->assertStringContainsString('aucun examen', json_encode($response->json('ignored'), JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, Invoice::count());
    }

    public function test_bulk_invoice_creates_one_patient_invoice_per_visit_with_same_amounts(): void
    {
        $patient = $this->patient('NGOMA Alice');
        $insurer = Client::create(['type' => 'assureur', 'recipient_type' => 'business', 'name' => 'NSIA', 'phone' => '0610000099']);
        $contract = InsuranceContract::create([
            'client_id' => $patient->id,
            'insurer_id' => $insurer->id,
            'contract_number' => 'CTR-BULK-1',
            'coverage_rate' => 80,
            'start_date' => '2026-01-01',
            'is_active' => true,
        ]);

        $insured = $this->visit(['client_id' => $patient->id, 'insurance_contract_id' => $contract->id]);
        $plain = $this->visit();
        $billed = $this->visit();
        $this->actingAs($this->user())->post(route('visits.invoice', $billed));

        $response = $this->post(route('bulk.run', 'visits'), [
            'action' => 'invoice',
            'mode' => 'ids',
            'ids' => [$insured->id, $plain->id, $billed->id],
            'options' => ['emit' => '1'],
        ]);

        $response->assertRedirect()
            ->assertSessionHas('success', '2 visites facturées (2 factures patient créées).')
            ->assertSessionHas('bulk_ignored', fn ($ignored) => count($ignored) === 1 && $ignored[0]['reason'] === 'déjà facturée')
            ->assertSessionHas('bulk_links');

        $ticket = Invoice::where('visit_id', $insured->id)->firstOrFail();
        $this->assertSame('envoyee', $ticket->status);
        // Ticket assuré : part patient 20 % de 10 000, comme la facturation unitaire.
        $this->assertEqualsWithDelta(2000, (float) $ticket->total, 0.01);
        $this->assertEqualsWithDelta(10000, (float) Invoice::where('visit_id', $plain->id)->value('total'), 0.01);
        $this->assertSame(3, Invoice::count());

        $this->assertTrue(AuditLog::where('auditable_label', 'like', 'Action groupée : Facturer%')->exists());
    }

    public function test_bulk_invoice_without_emit_keeps_drafts(): void
    {
        $visit = $this->visit();

        $this->actingAs($this->user())->post(route('bulk.run', 'visits'), [
            'action' => 'invoice',
            'mode' => 'ids',
            'ids' => [$visit->id],
            'options' => ['emit' => '0'],
        ])->assertSessionHas('success');

        $this->assertSame('brouillon', Invoice::where('visit_id', $visit->id)->value('status'));
    }

    public function test_filter_mode_replays_the_list_filter(): void
    {
        $inDecember = $this->visit(['visit_date' => '2026-12-05']);
        $inNovember = $this->visit(['visit_date' => '2026-11-20']);
        $planned = $this->visit(['visit_date' => '2026-12-06', 'status' => 'planifiee']);

        $this->actingAs($this->user())->post(route('bulk.run', 'visits'), [
            'action' => 'invoice',
            'mode' => 'filter',
            'filters' => ['billing' => 'a_facturer', 'date_from' => '2026-12-01', 'date_to' => '2026-12-31', 'unknown' => 'x'],
            'options' => ['emit' => '1'],
        ])->assertSessionHas('success', '1 visite facturée (1 facture patient créée).');

        $this->assertTrue(Invoice::where('visit_id', $inDecember->id)->exists());
        $this->assertFalse(Invoice::where('visit_id', $inNovember->id)->exists());
        $this->assertFalse(Invoice::where('visit_id', $planned->id)->exists());
    }

    public function test_selection_above_cap_is_refused(): void
    {
        $ids = collect(range(1, 3))->map(fn () => $this->visit()->id)->all();

        $action = new class extends InvoiceVisits
        {
            public function maxItems(): int
            {
                return 2;
            }
        };
        $list = new class($action) extends VisitBulkList
        {
            public function __construct(private $custom) {}

            public function actions(): array
            {
                return [$this->custom];
            }
        };

        $resolved = app(BulkRunner::class)->resolveIds($list, ['mode' => 'ids', 'ids' => $ids], 2);
        $this->assertCount(3, $resolved, 'Le plafond + 1 permet de détecter le dépassement.');
    }

    public function test_delete_and_cancel_skip_billed_visits(): void
    {
        $free = $this->visit();
        $billed = $this->visit();
        $user = $this->user();
        $this->actingAs($user)->post(route('visits.invoice', $billed));

        $this->post(route('bulk.run', 'visits'), ['action' => 'cancel', 'mode' => 'ids', 'ids' => [$free->id, $billed->id]])
            ->assertSessionHas('success', '1 visite annulée.');
        $this->assertSame('annulee', $free->fresh()->status);
        $this->assertSame('realisee', $billed->fresh()->status);

        $this->post(route('bulk.run', 'visits'), ['action' => 'delete', 'mode' => 'ids', 'ids' => [$free->id, $billed->id]])
            ->assertSessionHas('success', '1 visite supprimée.');
        $this->assertNull(Visit::find($free->id));
        $this->assertNotNull(Visit::find($billed->id));
    }

    public function test_realise_marks_planned_visits(): void
    {
        $planned = $this->visit(['status' => 'planifiee']);
        $cancelled = $this->visit(['status' => 'annulee']);

        $this->actingAs($this->user())->post(route('bulk.run', 'visits'), [
            'action' => 'realise', 'mode' => 'ids', 'ids' => [$planned->id, $cancelled->id],
        ])->assertSessionHas('success', '1 visite marquée réalisée.');

        $this->assertSame('realisee', $planned->fresh()->status);
        $this->assertSame('annulee', $cancelled->fresh()->status);
    }

    public function test_actions_require_the_unit_permission(): void
    {
        $visit = $this->visit();
        $reader = $this->user(['view visits']);

        $this->actingAs($reader)->post(route('bulk.run', 'visits'), [
            'action' => 'invoice', 'mode' => 'ids', 'ids' => [$visit->id],
        ])->assertForbidden();

        $this->post(route('bulk.run', 'visits'), [
            'action' => 'delete', 'mode' => 'ids', 'ids' => [$visit->id],
        ])->assertForbidden();

        $this->assertNotNull($visit->fresh());

        // La liste n'affiche que l'export pour ce profil.
        $this->get(route('visits.index'))->assertOk()
            ->assertSee('Exporter (CSV)')
            ->assertDontSee('Marquer réalisée');
    }

    public function test_list_shows_selection_and_export_streams_csv(): void
    {
        $visit = $this->visit();
        $user = $this->user(['view visits', 'create invoice', 'view financial data']);

        $this->actingAs($user)->get(route('visits.index', ['billing' => 'a_facturer']))
            ->assertOk()
            ->assertSee('bulkSelect', false)
            ->assertSee('Sélectionner les', false);

        $response = $this->post(route('bulk.export', 'visits'), ['mode' => 'ids', 'ids' => [$visit->id]]);
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFDate;Client;", $csv);
        $this->assertStringContainsString('10/12/2026', $csv);
        $this->assertStringContainsString('10000', $csv);
    }

    public function test_batch_invoicing_no_longer_rolls_back_the_whole_batch(): void
    {
        $good = $this->visit(['collective_batch_id' => 'lot-1']);
        $empty = $this->visit(['collective_batch_id' => 'lot-1'], false);

        $this->actingAs($this->user())->post(route('visits.batch.invoice', 'lot-1'))
            ->assertSessionHas('success')
            ->assertSessionHas('error');

        $this->assertTrue(Invoice::where('visit_id', $good->id)->exists());
        $this->assertFalse(Invoice::where('visit_id', $empty->id)->exists());
    }
}
