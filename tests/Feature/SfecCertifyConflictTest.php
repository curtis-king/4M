<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Models\User;
use App\Services\SfecException;
use App\Services\SfecService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SfecCertifyConflictTest extends TestCase
{
    use RefreshDatabase;

    private function makeInvoice(): Invoice
    {
        $user = User::factory()->create();

        $client = Client::create([
            'type' => 'entreprise',
            'recipient_type' => 'business',
            'name' => 'CONGOLAISE DE RAFFINAGE',
            'niu' => 'M240000006642060',
            'phone' => '+242067022907',
            'email' => 'sfec@coraf.cg',
            'is_taxable' => true,
        ]);

        $invoice = Invoice::create([
            'client_id' => $client->id,
            'date' => '2026-12-22',
            'due_date' => '2027-01-21',
            'status' => 'envoyee',
            'recipient_type' => 'business',
            'currency' => 'XAF',
            'tax_rate' => 18,
            'discount_type' => 'aucun',
            'discount_value' => 0,
            'created_by' => $user->id,
        ]);

        $invoice->items()->create([
            'description' => 'AC ANTI MUSK',
            'type' => 'analyse',
            'item_type' => 'service',
            'quantity' => 1,
            'unit_price' => 71500,
        ]);

        $invoice->load('items');
        $invoice->recalculate();

        return $invoice->fresh(['client', 'items', 'payments']);
    }

    private function fakeSfec(array $remoteInvoice, int $getStatus = 200): void
    {
        CompanySetting::instance()->update([
            'sfec_environment' => 'sandbox',
            'sfec_api_key_sandbox' => 'test-key',
        ]);

        Http::fake(function (Request $request) use ($remoteInvoice, $getStatus) {
            if ($request->method() === 'POST') {
                return Http::response(['message' => 'Invoice already exists'], 409);
            }

            return Http::response($remoteInvoice, $getStatus);
        });
    }

    private function remoteMatching(Invoice $invoice): array
    {
        return [
            'invoice_number' => $invoice->number,
            'certification_status' => 'certified',
            'certification_signature' => str_repeat('a', 64),
            'certification_short_signature' => str_repeat('A', 20),
            'certification_qr_code' => 'data:image/png;base64,AAAA',
            'certification_date' => '2026-12-22T14:35:00.000Z',
            'buyer_name' => 'CONGOLAISE DE RAFFINAGE',
            'buyer_niu' => 'M240000006642060',
            'total_ttc' => '84370.00',
            'item_count' => 1,
        ];
    }

    public function test_409_with_identical_remote_invoice_resumes_certification(): void
    {
        $invoice = $this->makeInvoice();
        $this->fakeSfec($this->remoteMatching($invoice));

        $data = app(SfecService::class)->certify($invoice);

        $this->assertSame(str_repeat('a', 64), $data['signature']);
        $this->assertSame($invoice->number, $data['invoice_number']);
    }

    public function test_409_with_different_remote_invoice_throws_and_does_not_certify(): void
    {
        $invoice = $this->makeInvoice();

        $this->fakeSfec(array_merge($this->remoteMatching($invoice), [
            'buyer_name' => 'Bolongo Sarah',
            'buyer_niu' => 'P776655443322115',
            'total_ttc' => '35388.20',
            'item_count' => 2,
        ]));

        try {
            app(SfecService::class)->certify($invoice);
            $this->fail('Une SfecException était attendue pour un conflit de numéro.');
        } catch (SfecException $e) {
            $this->assertStringContainsString('déjà utilisé dans la facturation SFEC par une autre facture', $e->getMessage());
            $this->assertStringContainsString('Bolongo Sarah', $e->getMessage());
        }

        $this->assertFalse($invoice->fresh()->sfec_certified);
    }

    public function test_409_when_fetch_fails_still_throws_original_conflict(): void
    {
        $invoice = $this->makeInvoice();
        $this->fakeSfec([], 404);

        $this->expectException(SfecException::class);
        $this->expectExceptionMessage('Facture déjà certifiée côté SFEC');

        app(SfecService::class)->certify($invoice);
    }

    public function test_409_with_different_buyer_only_is_rejected(): void
    {
        $invoice = $this->makeInvoice();

        $this->fakeSfec(array_merge($this->remoteMatching($invoice), [
            'buyer_name' => 'Autre Société',
        ]));

        $this->expectException(SfecException::class);
        $this->expectExceptionMessage('acheteur Autre Société');

        app(SfecService::class)->certify($invoice);
    }

    public function test_409_with_different_total_only_is_rejected(): void
    {
        $invoice = $this->makeInvoice();

        $this->fakeSfec(array_merge($this->remoteMatching($invoice), [
            'total_ttc' => '99999.00',
        ]));

        $this->expectException(SfecException::class);
        $this->expectExceptionMessage('total TTC 99999.00');

        app(SfecService::class)->certify($invoice);
    }
}
