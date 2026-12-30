<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Models\Visit;
use App\Services\CreditNoteService;
use App\Services\Finance\AccountExportService;
use App\Services\Finance\BalanceStatementService;
use App\Services\PaymentRecorder;
use App\Services\SfecService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Avoirs, lot A (doc/avoirs.md) : création d'un avoir total ou partiel sur
 * une facture certifiée, règles, numérotation et cohérence avec SFEC.
 */
class CreditNoteTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = ['view invoices', 'edit invoice', 'print invoice', 'delete invoice', 'create credit note', 'manage payments', 'view financial data'];

    private function user(array $permissions = self::PERMISSIONS): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    /** Ticket patient d'une visite assurée à 80 % : 2 examens, remise de prise en charge par ligne. */
    private function certifiedTicket(array $overrides = []): Invoice
    {
        $client = Client::create(['type' => 'particulier', 'recipient_type' => 'individual', 'name' => 'NGOMA Pierre', 'phone' => '061234567']);
        $visit = Visit::create(['client_id' => $client->id, 'visit_date' => '2026-12-10', 'status' => 'realisee']);

        $invoice = Invoice::create(array_merge([
            'number' => 'F-TEST-'.random_int(100000, 999999),
            'client_id' => $client->id,
            'date' => '2026-12-10',
            'due_date' => '2027-01-10',
            'status' => 'envoyee',
            'recipient_type' => 'individual',
            'currency' => 'XAF',
            'tax_rate' => 0,
            'discount_type' => 'aucun',
            'discount_value' => 0,
            'sfec_certified' => true,
            'sfec_certification_number' => 'SFEC-ORIGINE-123',
        ], $overrides));

        foreach ([['NFS', 2, 5000], ['Glycémie', 1, 3000]] as [$label, $qty, $price]) {
            $gross = $qty * $price;
            $invoice->items()->create([
                'source_visit_id' => $visit->id,
                'description' => $label,
                'type' => 'analyse',
                'item_type' => 'service',
                'quantity' => $qty,
                'unit_price' => $price,
                'discount_type' => 'aucun',
                'discount_value' => 0,
                'discount_amount' => 0,
                'coverage_rate' => 80,
                'coverage_discount_rate' => 80,
                'coverage_discount_amount' => $gross * 0.8,
                'net_amount' => $gross * 0.2,
            ]);
        }

        $invoice->load('items');
        $invoice->recalculate();

        return $invoice->fresh('items');
    }

    private function payloadTotal(Invoice $invoice): float
    {
        $service = app(SfecService::class);
        $method = new \ReflectionMethod($service, 'buildPayload');
        $method->setAccessible(true);
        $invoice->load(['client', 'items', 'payments']);

        return (float) $method->invoke($service, $invoice)['total_amount'];
    }

    private function full(Invoice $invoice): array
    {
        return $invoice->items->mapWithKeys(fn ($i) => [$i->id => (float) $i->quantity])->all();
    }

    public function test_full_credit_note_mirrors_the_certified_invoice(): void
    {
        $origin = $this->certifiedTicket();
        $this->assertSame(2600.0, (float) $origin->total); // (10 000 + 3 000) × 20 %

        $note = app(CreditNoteService::class)->create($origin, $this->full($origin), 'doublon', null, null, $this->user());

        $this->assertTrue($note->isCreditNote());
        $this->assertMatchesRegularExpression('/^AV-4M-\d{4}-\d{6}-\d{4}-[A-Z0-9]{4}$/', $note->number);
        $this->assertNull($note->voucher_number);
        $this->assertSame('brouillon', $note->status);
        $this->assertSame($origin->id, $note->credited_invoice_id);
        $this->assertCount(2, $note->items);
        $this->assertSame(2600.0, (float) $note->total);
        $this->assertSame(2600.0, (float) $note->patient_amount);
        $this->assertSame((float) $note->total, $this->payloadTotal($note));
        $this->assertSame($note->id, $origin->fresh()->creditNote->id);
    }

    public function test_partial_credit_note_is_prorated_and_consistent_with_sfec(): void
    {
        $origin = $this->certifiedTicket();
        $nfs = $origin->items->firstWhere('description', 'NFS');

        $note = app(CreditNoteService::class)->create($origin, [$nfs->id => 1], 'erreur_prix', null, null, $this->user());

        $this->assertCount(1, $note->items);
        $line = $note->items->first();
        $this->assertSame(1.0, (float) $line->quantity);
        $this->assertSame(5000.0, (float) $line->unit_price);
        $this->assertSame(4000.0, (float) $line->coverage_discount_amount);
        $this->assertSame(1000.0, (float) $line->net_amount);
        $this->assertSame(1000.0, (float) $note->total);
        $this->assertSame((float) $note->total, $this->payloadTotal($note));
    }

    public function test_partial_credit_note_prorates_global_discount_and_tax(): void
    {
        $origin = $this->certifiedTicket(['tax_rate' => 18, 'discount_type' => 'montant', 'discount_value' => 260]);
        $glycemie = $origin->items->firstWhere('description', 'Glycémie');

        $note = app(CreditNoteService::class)->create($origin, [$glycemie->id => 1], 'examen_non_realise', null, null, $this->user());

        // Ligne : 600 net sur 2 600 → remise 260 × 600 / 2 600 = 60 ; (600 − 60) × 1,18 = 637,20.
        $this->assertSame(60.0, (float) $note->discount_amount);
        $this->assertSame(637.2, (float) $note->total);
        $this->assertSame((float) $note->total, $this->payloadTotal($note));
    }

    public function test_credit_note_rules(): void
    {
        $service = app(CreditNoteService::class);
        $user = $this->user();

        $draft = $this->certifiedTicket(['sfec_certified' => false]);
        try {
            $service->create($draft, $this->full($draft), 'doublon', null, null, $user);
            $this->fail('Une facture non certifiée ne doit pas recevoir d\'avoir.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('certifiées SFEC', $e->getMessage());
        }

        $origin = $this->certifiedTicket();
        $note = $service->create($origin, $this->full($origin), 'doublon', null, null, $user);

        foreach ([[$origin->fresh(), 'un avoir existe déjà'], [$note, 'un avoir ne peut pas']] as [$invoice, $expected]) {
            try {
                $service->create($invoice, [], 'doublon', null, null, $user);
                $this->fail('Avoir refusé attendu.');
            } catch (DomainException $e) {
                $this->assertStringContainsString($expected, $e->getMessage());
            }
        }

        $other = $this->certifiedTicket();
        $nfs = $other->items->firstWhere('description', 'NFS');
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('plus que la quantité facturée');
        $service->create($other, [$nfs->id => 3], 'doublon', null, null, $user);
    }

    public function test_reason_other_requires_a_detail(): void
    {
        $origin = $this->certifiedTicket();
        $this->expectException(DomainException::class);
        app(CreditNoteService::class)->create($origin, $this->full($origin), 'autre', ' ', null, $this->user());
    }

    public function test_screen_store_and_menu_entry(): void
    {
        $origin = $this->certifiedTicket();
        $user = $this->user();

        $this->actingAs($user)->get(route('invoices.show', $origin))->assertOk()->assertSee('Créer un avoir');
        $this->actingAs($user)->get(route('invoices.credit-note.create', $origin))
            ->assertOk()
            ->assertSee('Un seul avoir par facture.')
            ->assertSee('NFS');

        $response = $this->actingAs($user)->post(route('invoices.credit-note.store', $origin), [
            'mode' => 'total',
            'credit_reason' => 'doublon',
        ]);

        $note = Invoice::where('document_type', 'credit_note')->firstOrFail();
        $response->assertRedirect(route('invoices.show', $note));

        $this->actingAs($user)->get(route('invoices.show', $note))
            ->assertOk()
            ->assertSee('Avoir '.$note->number)
            ->assertSee($origin->number)
            ->assertSee('Facture en double')
            ->assertDontSee('Créer un avoir');

        $this->actingAs($user)->get(route('invoices.show', $origin))->assertSee($note->number)->assertDontSee('Créer un avoir');
        $this->actingAs($user)->get(route('invoices.print', $note))->assertOk()->assertSee('AVOIR')->assertSee('Avoir sur la facture n° '.$origin->number);
        $this->actingAs($user)->get(route('invoices.index', ['credit_notes' => 1]))->assertOk()->assertSee($note->number)->assertDontSee($origin->number);
    }

    public function test_paid_invoice_requires_a_settlement_choice(): void
    {
        $origin = $this->certifiedTicket(['paid_amount' => 2600]);
        $user = $this->user();

        $this->actingAs($user)->post(route('invoices.credit-note.store', $origin), ['mode' => 'total', 'credit_reason' => 'doublon'])
            ->assertSessionHasErrors('credit_settlement');

        $this->actingAs($user)->post(route('invoices.credit-note.store', $origin), ['mode' => 'total', 'credit_reason' => 'doublon', 'credit_settlement' => 'refund'])
            ->assertSessionHasNoErrors();

        $this->assertSame('refund', Invoice::where('document_type', 'credit_note')->value('credit_settlement'));
    }

    public function test_rights_are_required(): void
    {
        $origin = $this->certifiedTicket();
        $user = $this->user(['view invoices', 'edit invoice', 'print invoice']);

        $this->actingAs($user)->get(route('invoices.show', $origin))->assertOk()->assertDontSee('Créer un avoir');
        $this->actingAs($user)->get(route('invoices.credit-note.create', $origin))->assertForbidden();
        $this->actingAs($user)->post(route('invoices.credit-note.store', $origin), ['mode' => 'total', 'credit_reason' => 'doublon'])->assertForbidden();
    }

    public function test_credit_note_neither_bills_the_visit_nor_takes_payments(): void
    {
        $origin = $this->certifiedTicket();
        $visitId = $origin->items->first()->source_visit_id;
        $note = app(CreditNoteService::class)->create($origin, $this->full($origin), 'doublon', null, null, $this->user());

        $this->assertSame(2, Visit::find($visitId)->billingItems()->count());
        $this->assertFalse(Invoice::periodic()->whereKey($note->id)->exists());

        $this->expectException(ValidationException::class);
        app(PaymentRecorder::class)->record($note->fresh(), ['amount' => 100, 'payment_date' => now()->toDateString(), 'method' => 'especes', 'payer' => 'patient']);
    }

    public function test_draft_credit_note_cannot_be_edited_but_can_be_deleted(): void
    {
        $origin = $this->certifiedTicket();
        $user = $this->user();
        $note = app(CreditNoteService::class)->create($origin, $this->full($origin), 'doublon', null, null, $user);

        $this->actingAs($user)->get(route('invoices.edit', $note))->assertRedirect(route('invoices.show', $note));
        $this->actingAs($user)->delete(route('invoices.destroy', $note))->assertRedirect();

        $this->assertNull(Invoice::find($note->id));
        $this->assertNull($origin->creditNoteBlocker());
    }

    // ---- Lot B : certification SFEC ----

    private function fakeSfec(int $status = 201, array $body = []): void
    {
        CompanySetting::instance()->update(['sfec_environment' => 'sandbox', 'sfec_api_key_sandbox' => 'test-key']);
        Http::fake(['https://sandbox.api.sfec.gouv.cg/*' => Http::response($body ?: [
            'certification_number' => 'SFEC-AVOIR-001',
            'signature' => 'SFEC-AVOIR-001',
            'short_signature' => 'AV001',
            'identifier' => 'AV001',
            'certification_date' => '2026-12-30T10:00:00Z',
            'qr_code' => 'data:image/png;base64,AAAA',
        ], $status)]);
    }

    public function test_certifying_a_full_credit_note_sends_credit_note_and_cancels_origin(): void
    {
        $origin = $this->certifiedTicket();
        $user = $this->user();
        $note = app(CreditNoteService::class)->create($origin, $this->full($origin), 'doublon', null, null, $user);
        $this->fakeSfec();

        // Certification directe depuis le brouillon.
        $this->assertNull($note->certificationBlocker());
        $this->actingAs($user)->from(route('invoices.show', $note))
            ->post(route('invoices.certify', $note))
            ->assertRedirect(route('invoices.show', $note))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'est annulée par cet avoir'));

        $payload = Http::recorded()[0][0]->data();
        $this->assertSame('creditNote', $payload['invoice_type']);
        $this->assertSame($note->number, $payload['invoice_id']);
        $this->assertSame($note->number, $payload['external_credit_note_number']);
        $this->assertSame($origin->number, $payload['reference_invoice_id']);
        $this->assertSame('SFEC-ORIGINE-123', $payload['original_sfec_invoice_number']);
        $this->assertEquals(2600, $payload['total_amount']);
        $this->assertNull($payload['payment_method']);

        $note->refresh();
        $origin->refresh();
        $this->assertTrue($note->sfec_certified);
        $this->assertSame('envoyee', $note->status);
        $this->assertSame('annulee', $origin->status);
        $this->assertTrue($origin->sfec_certified);
        $this->assertSame(2600.0, (float) $origin->credited_amount);
        $this->assertSame(0.0, $origin->amountDue);
        $this->assertSame('annulee', $origin->payment_status);
        $this->assertTrue($origin->isCancelledByCreditNote());

        $this->actingAs($user)->get(route('invoices.show', $origin))->assertOk()->assertSee('Annulée par avoir');
        $this->assertNotNull($note->deletionBlocker());
    }

    public function test_certifying_a_partial_credit_note_reduces_amount_due(): void
    {
        $origin = $this->certifiedTicket();
        $nfs = $origin->items->firstWhere('description', 'NFS');
        $note = app(CreditNoteService::class)->create($origin, [$nfs->id => 1], 'erreur_prix', null, null, $this->user());
        $this->fakeSfec();

        $note->load(['client', 'items', 'payments']);
        $note->storeSfecCertification(app(SfecService::class)->certify($note));

        $origin->refresh();
        $this->assertSame('envoyee', $origin->status);
        $this->assertSame(1000.0, (float) $origin->credited_amount);
        $this->assertSame(1600.0, $origin->amountDue);
        $this->assertSame(1600.0, $origin->patientRemaining);
        $this->assertFalse(Invoice::overdue()->whereKey($origin->id)->exists());
    }

    public function test_sfec_refusal_of_a_credit_note_is_explained_and_changes_nothing(): void
    {
        $origin = $this->certifiedTicket();
        $user = $this->user();
        $note = app(CreditNoteService::class)->create($origin, $this->full($origin), 'doublon', null, null, $user);
        $this->fakeSfec(409, ['message' => 'credit note already exists for referenced invoice']);

        $this->actingAs($user)->from(route('invoices.show', $note))
            ->post(route('invoices.certify', $note))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'un seul avoir par facture'));

        $this->assertFalse($note->fresh()->sfec_certified);
        $this->assertSame('envoyee', $origin->fresh()->status);
        $this->assertSame(0.0, (float) $origin->fresh()->credited_amount);
    }

    public function test_credit_note_on_uncertified_origin_is_blocked_before_any_call(): void
    {
        $origin = $this->certifiedTicket();
        $note = app(CreditNoteService::class)->create($origin, $this->full($origin), 'doublon', null, null, $this->user());
        $origin->update(['sfec_certified' => false]);
        $this->fakeSfec();

        $this->assertNotNull($note->fresh()->sfecCertificationBlockReason());
        Http::assertNothingSent();
    }

    // ---- Lot C : effets (remboursement, soldes, chiffre d'affaires, Sage) ----

    /** Facture payée, avoir total certifié (SFEC simulé). */
    private function paidOriginWithCertifiedFullNote(string $settlement = 'refund'): array
    {
        $origin = $this->certifiedTicket();
        app(PaymentRecorder::class)->record($origin, ['amount' => 2600, 'payment_date' => '2026-12-10', 'method' => 'especes', 'payer' => 'patient']);
        $this->assertSame('payee', $origin->fresh()->status);

        $user = $this->user();
        $note = app(CreditNoteService::class)->create($origin->fresh('items'), $this->full($origin), 'doublon', null, $settlement, $user);
        $this->fakeSfec();
        $note->load(['client', 'items', 'payments']);
        $note->storeSfecCertification(app(SfecService::class)->certify($note));

        return [$origin->fresh(), $note->fresh(), $user];
    }

    public function test_refund_is_a_negative_payment_and_keeps_origin_cancelled(): void
    {
        [$origin, $note, $user] = $this->paidOriginWithCertifiedFullNote();
        $this->assertSame('annulee', $origin->status);
        $this->assertSame(2600.0, $origin->refundableAmount());

        $this->actingAs($user)->get(route('invoices.show', $note))->assertOk()->assertSee('Trop-perçu du client')->assertSee('Rembourser');

        $this->actingAs($user)->post(route('invoices.credit-note.refund', $note), [
            'amount' => 3000, 'payment_date' => now()->toDateString(), 'method' => 'especes', 'payer' => 'patient',
        ])->assertSessionHasErrors('refund');

        $this->actingAs($user)->post(route('invoices.credit-note.refund', $note), [
            'amount' => 2600, 'payment_date' => now()->toDateString(), 'method' => 'especes', 'payer' => 'patient',
        ])->assertSessionHasNoErrors();

        $origin->refresh();
        $this->assertSame('annulee', $origin->status);
        $this->assertSame(0.0, (float) $origin->paid_amount);
        $this->assertSame(0.0, $origin->refundableAmount());
        $refund = Payment::where('amount', '<', 0)->sole();
        $this->assertSame(-2600.0, (float) $refund->amount);
        $this->assertSame($note->number, $refund->reference);

        // Solde client : vente 2 600 − avoir 2 600 − (encaissé 2 600 − remboursé 2 600) = 0.
        $client = $origin->client;
        $this->assertSame(0.0, app(BalanceStatementService::class)->balanceFor($client));
        $statement = app(BalanceStatementService::class)->forClient($client, '2026-12-01', now()->addDay()->toDateString());
        $this->assertSame(0.0, round($statement['closing_balance'], 2));
        $this->assertCount(4, $statement['movements']);

        // Caisse : encaissement 2 600, remboursement −2 600.
        $this->assertSame(0.0, (float) Payment::sum('amount'));
    }

    public function test_kept_credit_shows_as_client_credit(): void
    {
        [$origin] = $this->paidOriginWithCertifiedFullNote('credit');

        $this->assertSame(-2600.0, app(BalanceStatementService::class)->balanceFor($origin->client));
        $row = app(BalanceStatementService::class)->clientBalances()->firstWhere('client.id', $origin->client_id);
        $this->assertSame(0.0, $row['invoiced']);
        $this->assertSame(-2600.0, $row['balance']);
    }

    public function test_revenue_is_net_of_certified_credit_notes_only(): void
    {
        $origin = $this->certifiedTicket();
        $nfs = $origin->items->firstWhere('description', 'NFS');
        $note = app(CreditNoteService::class)->create($origin, [$nfs->id => 1], 'erreur_prix', null, null, $this->user());

        // Brouillon : ne compte pas.
        $this->assertSame(2600.0, Invoice::netRevenue(Invoice::query()));
        $this->assertFalse(Invoice::overdue()->whereKey($note->id)->exists());

        $this->fakeSfec();
        $note->load(['client', 'items', 'payments']);
        $note->storeSfecCertification(app(SfecService::class)->certify($note));

        $this->assertSame(1600.0, Invoice::netRevenue(Invoice::query()));
        $this->assertSame(0.0, $note->fresh()->amountDue);
        $this->travelTo(now()->addMonths(3));
        $this->assertFalse(Invoice::overdue()->whereKey($note->id)->exists());
    }

    public function test_paying_the_rest_after_partial_credit_marks_invoice_paid(): void
    {
        $origin = $this->certifiedTicket();
        $nfs = $origin->items->firstWhere('description', 'NFS');
        $note = app(CreditNoteService::class)->create($origin, [$nfs->id => 1], 'erreur_prix', null, null, $this->user());
        $this->fakeSfec();
        $note->load(['client', 'items', 'payments']);
        $note->storeSfecCertification(app(SfecService::class)->certify($note));

        app(PaymentRecorder::class)->record($origin->fresh(), ['amount' => 1600, 'payment_date' => now()->toDateString(), 'method' => 'especes', 'payer' => 'patient']);

        $origin->refresh();
        $this->assertSame('payee', $origin->status);
        $this->assertSame(0.0, $origin->amountDue);
    }

    public function test_sage_export_reverses_credit_note_and_refund(): void
    {
        [$origin, $note, $user] = $this->paidOriginWithCertifiedFullNote();
        app(CreditNoteService::class)->refund($note, ['amount' => 2600, 'payment_date' => now()->toDateString(), 'method' => 'especes', 'payer' => 'patient'], $user);

        $export = app(AccountExportService::class);
        $sales = $export->exportSales('2026-01-01', now()->addDay()->toDateString());
        $this->assertStringContainsString($origin->number, $sales);
        $this->assertStringContainsString('Avoir '.$note->number, $sales);

        $rows = fn (string $csv, string $needle) => collect(explode(PHP_EOL, $csv))->filter(fn ($l) => str_contains($l, $needle))->values();
        $originClient = $rows($sales, $origin->number.' - ')->first(fn ($l) => ! str_contains($l, 'Avoir') && ! str_contains($l, '(ventes)'));
        $noteClient = $rows($sales, 'Avoir '.$note->number)->first(fn ($l) => ! str_contains($l, '(ventes)'));
        $o = str_getcsv($originClient, ';');
        $n = str_getcsv($noteClient, ';');
        $this->assertSame([$o[5], $o[6]], [$n[6], $n[5]]);

        $receipts = $export->exportReceipts('2026-01-01', now()->addDay()->toDateString());
        $this->assertStringContainsString('Remboursement', $receipts);
    }
}
