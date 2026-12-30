<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Visit;
use App\Services\CreditNoteService;
use App\Services\PaymentRecorder;
use App\Services\SfecService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
