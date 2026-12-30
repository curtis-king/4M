<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\Visit;
use App\Services\SfecException;
use App\Services\SfecService;
use App\Services\VisitInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Actions groupées — lot B : liste des factures (doc/actions-groupees.md).
 */
class BulkInvoiceActionsTest extends TestCase
{
    use RefreshDatabase;

    private ?Service $service = null;

    private function user(array $permissions = ['view invoices', 'edit invoice', 'delete invoice', 'print invoice']): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function invoice(string $status = 'brouillon', string $date = '2026-12-10'): Invoice
    {
        $this->service ??= Service::create([
            'category_id' => ServiceCategory::firstOrCreate(['name' => 'Analyses'], ['group' => 'medical', 'sort_order' => 1])->id,
            'name' => 'Glycémie',
            'code' => 'GLY01',
            'price' => 10000,
            'is_active' => true,
        ]);

        $client = Client::create([
            'type' => 'particulier',
            'recipient_type' => 'individual',
            'name' => 'Patient '.random_int(1000, 9999),
            'phone' => '06'.random_int(10000000, 99999999),
        ]);

        $visit = Visit::create(['client_id' => $client->id, 'visit_date' => $date, 'status' => 'realisee']);
        $visit->examLines()->create([
            'service_id' => $this->service->id,
            'quantity' => 1,
            'unit_price' => 10000,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ]);
        $visit->recalculate();

        $invoice = app(VisitInvoiceService::class)->createFromVisit($visit);
        if ($status !== 'brouillon') {
            $invoice->update(['status' => $status]);
        }

        return $invoice->fresh();
    }

    private function run_(string $action, array $ids, array $extra = [])
    {
        return $this->post(route('bulk.run', 'invoices'), ['action' => $action, 'mode' => 'ids', 'ids' => $ids] + $extra);
    }

    public function test_send_moves_only_drafts_to_sent(): void
    {
        $draft = $this->invoice();
        $sent = $this->invoice('envoyee');
        $certified = $this->invoice();
        $certified->update(['sfec_certified' => true]);

        $this->actingAs($this->user());
        $this->run_('send', [$draft->id, $sent->id, $certified->id])
            ->assertSessionHas('success', '1 facture marquée envoyée.')
            ->assertSessionHas('bulk_ignored', fn ($ignored) => count($ignored) === 2);

        $this->assertSame('envoyee', $draft->fresh()->status);
        $this->assertSame('brouillon', $certified->fresh()->status);
    }

    public function test_delete_applies_the_unit_rules(): void
    {
        $draft = $this->invoice();
        $sent = $this->invoice('envoyee');
        $certified = $this->invoice('annulee');
        $certified->update(['sfec_certified' => true]);

        $this->actingAs($this->user());
        $preview = $this->postJson(route('bulk.preview', 'invoices'), ['action' => 'delete', 'mode' => 'ids', 'ids' => [$draft->id, $sent->id, $certified->id]]);
        $preview->assertOk()->assertJsonPath('ok', 1)->assertJsonCount(2, 'ignored');
        $this->assertNotNull($draft->fresh(), 'La prévisualisation ne supprime rien.');

        $this->run_('delete', [$draft->id, $sent->id, $certified->id])
            ->assertSessionHas('success', '1 facture supprimée.');

        $this->assertNull(Invoice::find($draft->id));
        $this->assertNotNull(Invoice::find($sent->id));
        $this->assertNotNull(Invoice::find($certified->id));
    }

    public function test_unit_delete_uses_the_same_rule(): void
    {
        $sent = $this->invoice('envoyee');

        $this->actingAs($this->user())->delete(route('invoices.destroy', $sent))
            ->assertSessionHas('error', 'Suppression impossible : seules les factures en brouillon ou annulées peuvent être supprimées.');
        $this->assertNotNull($sent->fresh());
    }

    public function test_cancel_skips_certified_and_cancelled(): void
    {
        $sent = $this->invoice('envoyee');
        $cancelled = $this->invoice('annulee');
        $certified = $this->invoice('envoyee');
        $certified->update(['sfec_certified' => true]);

        $this->actingAs($this->user());
        $this->run_('cancel', [$sent->id, $cancelled->id, $certified->id])
            ->assertSessionHas('success', '1 facture annulée.');

        $this->assertSame('annulee', $sent->fresh()->status);
        $this->assertSame('envoyee', $certified->fresh()->status);
    }

    public function test_certify_continues_after_a_sfec_error_and_is_capped(): void
    {
        $ok = $this->invoice('envoyee');
        $refused = $this->invoice('envoyee');
        $draft = $this->invoice();

        $this->mock(SfecService::class, function ($mock) use ($refused) {
            $mock->shouldReceive('certify')->andReturnUsing(function (Invoice $invoice) use ($refused) {
                if ($invoice->id === $refused->id) {
                    throw new SfecException('NIU du client invalide');
                }

                return ['certification_number' => 'CERT-'.$invoice->id, 'certification_date' => now()];
            });
        });

        $this->actingAs($this->user());
        $this->run_('certify', [$ok->id, $refused->id, $draft->id])
            ->assertSessionHas('success', '1 facture certifiée SFEC.')
            ->assertSessionHas('bulk_ignored', function ($ignored) {
                $reasons = collect($ignored)->pluck('reason')->implode(' | ');

                return count($ignored) === 2
                    && str_contains($reasons, 'refus SFEC : NIU du client invalide')
                    && str_contains($reasons, 'en brouillon');
            });

        $this->assertTrue($ok->fresh()->sfec_certified);
        $this->assertSame('CERT-'.$ok->id, $ok->fresh()->sfec_certification_number);
        $this->assertFalse($refused->fresh()->sfec_certified);

        // Plafond de 20 pour la certification (appel externe).
        $ids = collect(range(1, 21))->map(fn () => $this->invoice('envoyee')->id)->all();
        $this->postJson(route('bulk.preview', 'invoices'), ['action' => 'certify', 'mode' => 'ids', 'ids' => $ids])
            ->assertStatus(422)
            ->assertJsonPath('error', fn ($e) => str_contains($e, '20 factures au maximum'));
    }

    public function test_print_combines_documents_with_page_breaks(): void
    {
        $a = $this->invoice('envoyee');
        $b = $this->invoice('envoyee');

        $html = $this->actingAs($this->user())
            ->post(route('bulk.print', 'invoices'), ['mode' => 'ids', 'ids' => [$a->id, $b->id]])
            ->assertOk()
            ->getContent();

        $this->assertSame(2, substr_count($html, 'class="batch-doc"'));
        $this->assertStringContainsString($a->number, $html);
        $this->assertStringContainsString($b->number, $html);
        $this->assertStringContainsString('page-break-after:always', $html);
        $this->assertStringContainsString('Imprimer les 2 documents', $html);
    }

    public function test_filter_mode_uses_the_invoice_list_filters(): void
    {
        $december = $this->invoice('brouillon', '2026-12-15');
        $november = $this->invoice('brouillon', '2026-11-15');

        $this->actingAs($this->user());
        $this->post(route('bulk.run', 'invoices'), [
            'action' => 'send',
            'mode' => 'filter',
            'filters' => ['status' => 'brouillon', 'date_from' => '2026-12-01', 'date_to' => '2026-12-31'],
        ])->assertSessionHas('success', '1 facture marquée envoyée.');

        $this->assertSame('envoyee', $december->fresh()->status);
        $this->assertSame('brouillon', $november->fresh()->status);
    }

    public function test_permissions_and_list_rendering(): void
    {
        $invoice = $this->invoice();
        $reader = $this->user(['view invoices']);

        $this->actingAs($reader);
        $this->run_('delete', [$invoice->id])->assertForbidden();
        $this->post(route('bulk.print', 'invoices'), ['mode' => 'ids', 'ids' => [$invoice->id]])->assertForbidden();
        $this->get(route('invoices.index'))->assertOk()
            ->assertSee('Exporter (CSV)')
            ->assertDontSee('Certifier SFEC');

        $this->actingAs($this->user())->get(route('invoices.index'))->assertOk()
            ->assertSee('Marquer envoyée')
            ->assertSee('Certifier SFEC');
    }

    public function test_export_lists_selected_invoices(): void
    {
        $invoice = $this->invoice('envoyee');

        $csv = $this->actingAs($this->user(['view invoices', 'view financial data']))
            ->post(route('bulk.export', 'invoices'), ['mode' => 'ids', 'ids' => [$invoice->id]])
            ->assertOk()
            ->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBFNuméro;Date;", $csv);
        $this->assertStringContainsString($invoice->number, $csv);
        $this->assertStringContainsString('Envoyée', $csv);
    }
}
