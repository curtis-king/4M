<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\Services\SfecException;
use App\Services\SfecService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SfecPayloadTest extends TestCase
{
    use RefreshDatabase;

    private function payloadFor(Invoice $invoice): array
    {
        $service = app(SfecService::class);
        $method = new \ReflectionMethod($service, 'buildPayload');
        $method->setAccessible(true);

        $invoice->load(['client', 'items', 'payments']);

        return $method->invoke($service, $invoice);
    }

    private function makeInvoice(array $overrides = []): Invoice
    {
        $user = User::factory()->create();

        return Invoice::create(array_merge([
            'number' => 'F-TEST-000001',
            'date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => 'envoyee',
            'recipient_type' => 'individual',
            'currency' => 'XAF',
            'tax_rate' => 18,
            'discount_type' => 'aucun',
            'discount_value' => 0,
            'created_by' => $user->id,
        ], $overrides));
    }

    private function addItem(Invoice $invoice, array $attributes = []): void
    {
        $invoice->items()->create(array_merge([
            'description' => 'Prestation',
            'type' => 'analyse',
            'item_type' => 'service',
            'quantity' => 1,
            'unit_price' => 1000,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ], $attributes));
    }

    private function recalculate(Invoice $invoice): Invoice
    {
        $invoice->load('items');
        $invoice->recalculate();

        return $invoice->fresh();
    }

    private function sum(array $items, string $key): float
    {
        return round(array_sum(array_column($items, $key)), 2);
    }

    private function assertMoney(float $expected, float $actual, string $message = ''): void
    {
        $this->assertSame(round($expected, 2), round($actual, 2), $message);
    }

    public function test_global_discount_is_allocated_on_every_line(): void
    {
        $invoice = $this->makeInvoice([
            'discount_type' => 'montant',
            'discount_value' => 36000,
        ]);

        $this->addItem($invoice, ['description' => 'Sérologie hépatite C', 'quantity' => 2, 'unit_price' => 18000]);
        $this->addItem($invoice, ['description' => 'Dénombrement E. coli', 'quantity' => 3, 'unit_price' => 20000]);
        $this->addItem($invoice, ['description' => 'Scanner (TDM)', 'quantity' => 3, 'unit_price' => 80000]);

        $payload = $this->payloadFor($this->recalculate($invoice));

        // En-tête
        $this->assertMoney(336000, $payload['subtotal']);
        $this->assertMoney(36000, $payload['discount_amount']);
        $this->assertMoney(0, $payload['total_line_discount_amount']);
        $this->assertMoney(54000, $payload['total_tax_amount']);
        $this->assertMoney(354000, $payload['total_amount']);
        $this->assertMoney(354000, $payload['amount_due']);

        // Invariants de la spec SFEC
        $this->assertMoney(336000, $this->sum($payload['items'], 'subtotal'));
        $this->assertMoney(0, $this->sum($payload['items'], 'discount_amount'));
        $this->assertMoney(300000, $this->sum($payload['items'], 'amount_after_discount'));
        $this->assertMoney(54000, $this->sum($payload['items'], 'tax_amount'));
        $this->assertMoney(354000, $this->sum($payload['items'], 'net_amount'));
        $this->assertMoney(354000, $this->sum($payload['items'], 'total_amount'));

        foreach ($payload['items'] as $item) {
            $this->assertMoney($item['amount_after_discount'] + $item['tax_amount'], $item['net_amount']);
            $this->assertMoney($item['net_amount'], $item['total_amount']);
            $this->assertEqualsWithDelta(
                round($item['amount_after_discount'] * 0.18, 2),
                $item['tax_amount'],
                0.01,
                'La TVA de ligne doit correspondre au taux appliqué au HT après remise.'
            );
        }

        // Champs hors schéma retirés
        $this->assertArrayNotHasKey('discount_type', $payload['items'][0]);
        $this->assertArrayNotHasKey('taxpayer_niu', $payload);
    }

    public function test_line_discount_is_deducted_from_item_subtotal(): void
    {
        $invoice = $this->makeInvoice();

        $this->addItem($invoice, [
            'description' => 'ALAT (TGP)',
            'unit_price' => 5500,
            'discount_type' => 'montant',
            'discount_value' => 5000,
        ]);
        $this->addItem($invoice, [
            'description' => 'INR',
            'unit_price' => 7500,
            'discount_type' => 'montant',
            'discount_value' => 5000,
        ]);

        $payload = $this->payloadFor($this->recalculate($invoice));

        // Total avant remise 13 000 − remises de ligne 10 000 = 3 000 HT.
        $this->assertMoney(13000, $payload['subtotal']);
        $this->assertMoney(10000, $payload['total_line_discount_amount']);
        $this->assertMoney(540, $payload['total_tax_amount']);
        $this->assertMoney(3540, $payload['total_amount']);

        $first = $payload['items'][0];
        $this->assertMoney(500, $first['subtotal']);
        $this->assertMoney(5000, $first['discount_amount']);
        $this->assertMoney(500, $first['amount_after_discount']);
        $this->assertMoney(90, $first['tax_amount']);
        $this->assertMoney(590, $first['net_amount']);

        $second = $payload['items'][1];
        $this->assertMoney(2500, $second['subtotal']);
        $this->assertMoney(2500, $second['amount_after_discount']);
        $this->assertMoney(450, $second['tax_amount']);
        $this->assertMoney(2950, $second['net_amount']);

        $this->assertMoney(3000, $this->sum($payload['items'], 'subtotal'));
        $this->assertMoney(3000, $this->sum($payload['items'], 'amount_after_discount'));
        $this->assertMoney(3540, $this->sum($payload['items'], 'net_amount'));
    }

    public function test_amount_due_is_the_invoice_total_even_when_paid(): void
    {
        $invoice = $this->makeInvoice(['paid_amount' => 1180]);

        $this->addItem($invoice, ['unit_price' => 1000]);

        $payload = $this->payloadFor($this->recalculate($invoice));

        $this->assertMoney(1180, $payload['total_amount']);
        $this->assertMoney(1180, $payload['amount_due']);
        $this->assertNull($payload['payment_method']);
    }

    public function test_payment_method_is_mapped_when_a_payment_exists(): void
    {
        $invoice = $this->makeInvoice();

        $this->addItem($invoice, ['unit_price' => 1000]);
        $invoice = $this->recalculate($invoice);

        $invoice->payments()->create([
            'amount' => 1180,
            'payment_date' => now()->toDateString(),
            'method' => 'virement',
            'payer' => 'patient',
            'reference' => 'REF-1',
        ]);

        $payload = $this->payloadFor($invoice->fresh());

        $this->assertSame('bank_transfer', $payload['payment_method']);
        $this->assertSame('REF-1', $payload['payment_reference']);
        $this->assertMoney(1180, $payload['amount_due']);
    }

    public function test_statement_is_certified_on_insurer_share(): void
    {
        $client = Client::create([
            'type' => 'assureur',
            'name' => 'SGAM',
            'phone' => '061234567',
            'niu' => 'M1234567890123456',
            'is_taxable' => true,
        ]);

        $invoice = $this->makeInvoice([
            'client_id' => $client->id,
            'walk_in_name' => null,
            'recipient_type' => 'business',
            'is_statement' => true,
            'tax_rate' => 0,
            'discount_type' => 'pourcentage',
            'discount_value' => 15,
        ]);

        // Relevé : prix complet 13 000 / 20 000, parts assureur 10 400 / 16 000.
        $this->addItem($invoice, [
            'description' => 'Contrôle paludisme',
            'unit_price' => 13000,
            'insurance_part' => 10400,
        ]);
        $this->addItem($invoice, [
            'description' => 'Suivi diabète',
            'unit_price' => 20000,
            'insurance_part' => 16000,
        ]);

        $payload = $this->payloadFor($this->recalculate($invoice));

        // 33 000 − 6 600 (prise en charge) − 3 960 (remise négociée) = 22 440.
        $this->assertMoney(33000, $payload['subtotal']);
        $this->assertMoney(3960, $payload['discount_amount']);
        $this->assertMoney(0, $payload['total_tax_amount']);
        $this->assertMoney(22440, $payload['total_amount']);
        $this->assertMoney(22440, $payload['amount_due']);

        $this->assertMoney(26400, $this->sum($payload['items'], 'subtotal'));
        $this->assertMoney(22440, $this->sum($payload['items'], 'amount_after_discount'));
        $this->assertMoney(22440, $this->sum($payload['items'], 'net_amount'));
        $this->assertMoney(22440, $this->sum($payload['items'], 'total_amount'));

        // La ligne porte le prix complet et la remise de prise en charge
        // (part patient) ; le net est la part assureur.
        $this->assertMoney(13000, $payload['items'][0]['unit_price']);
        $this->assertMoney(2600, $payload['items'][0]['discount_amount']);
        $this->assertMoney(10400, $payload['items'][0]['subtotal']);
        // La remise négociée globale de 15 % est ensuite répartie sur les lignes.
        $this->assertMoney(8840, $payload['items'][0]['amount_after_discount']);
        $this->assertMoney(8840, $payload['items'][0]['net_amount']);
        $this->assertMoney(6600, $payload['total_line_discount_amount']);
    }

    public function test_optional_strings_are_truncated_and_invalid_email_is_dropped(): void
    {
        $client = Client::create([
            'type' => 'entreprise',
            'name' => str_repeat('A', 120),
            'phone' => '061234567',
            'address' => str_repeat('B', 300),
            'rccm' => str_repeat('C', 30),
            'niu' => 'M1234567890123456',
            'email' => 'adresse-tres-longue-qui-depasse-cinquante-caracteres@example.com',
            'is_taxable' => true,
        ]);

        $invoice = $this->makeInvoice([
            'client_id' => $client->id,
            'walk_in_name' => null,
            'recipient_type' => 'business',
            'notes' => str_repeat('N', 600),
        ]);

        $this->addItem($invoice, ['unit_price' => 1000]);

        $payload = $this->payloadFor($this->recalculate($invoice));

        $this->assertSame(100, mb_strlen($payload['recipient_name']));
        $this->assertSame(250, mb_strlen($payload['recipient_address']));
        $this->assertSame(20, mb_strlen($payload['recipient_rccm']));
        $this->assertSame(500, mb_strlen($payload['notes']));
        $this->assertNull($payload['recipient_email']);
    }

    public function test_line_with_zero_price_is_rejected(): void
    {
        $invoice = $this->makeInvoice();

        $this->addItem($invoice, ['unit_price' => 0]);

        $this->expectException(SfecException::class);
        $this->payloadFor($invoice);
    }

    public function test_five_percent_tax_is_reported_as_tax_r(): void
    {
        $invoice = $this->makeInvoice(['tax_rate' => 5]);

        $this->addItem($invoice, ['unit_price' => 1000]);

        $payload = $this->payloadFor($this->recalculate($invoice));

        $this->assertMoney(0, $payload['total_tax_t_amount']);
        $this->assertMoney(50, $payload['total_tax_r_amount']);
        $this->assertMoney(50, $payload['total_tax_amount']);
        $this->assertMoney(1050, $payload['total_amount']);
    }

    public function test_zero_rate_fills_exempt_amount(): void
    {
        $invoice = $this->makeInvoice(['tax_rate' => 0]);

        $this->addItem($invoice, ['unit_price' => 1000]);

        $payload = $this->payloadFor($this->recalculate($invoice));

        $this->assertMoney(1000, $payload['total_exempt_amount']);
        $this->assertMoney(0, $payload['total_tax_amount']);
        $this->assertMoney(1000, $payload['total_amount']);
    }

    public function test_payload_consistency_guard_rejects_inconsistent_totals(): void
    {
        $service = app(SfecService::class);
        $method = new \ReflectionMethod($service, 'assertPayloadConsistency');
        $method->setAccessible(true);

        $payload = [
            'subtotal' => 1000,
            'discount_amount' => 100,
            'total_line_discount_amount' => 0,
            'total_tax_amount' => 162,
            'additional_cent_tax' => 0,
            'electronic_stamp_duty' => 0,
            'total_amount' => 1062,
            'items' => [[
                'subtotal' => 1000,
                'discount_amount' => 0,
                'amount_after_discount' => 900,
                'tax_amount' => 162,
                'net_amount' => 1262, // incohérent : devrait être 1062
                'total_amount' => 1262,
            ]],
        ];

        $this->expectException(SfecException::class);
        $this->expectExceptionMessage('somme des nets de ligne');
        $method->invoke($service, $payload);
    }

    public function test_validation_errors_and_warnings_are_formatted(): void
    {
        $service = app(SfecService::class);
        $method = new \ReflectionMethod($service, 'formatError');
        $method->setAccessible(true);

        $message = $method->invoke($service, 400, [
            'error' => 'Validation failed',
            'errors' => [
                ['field' => 'recipient_name', 'code' => 'REQUIRED', 'message' => 'recipient_name is required'],
            ],
            'warnings' => [
                ['field' => 'notes', 'code' => 'INVALID_VALUE', 'message' => 'notes ignored'],
            ],
        ]);

        $this->assertStringContainsString('recipient_name: recipient_name is required', $message);
        $this->assertStringContainsString('notes: notes ignored', $message);
    }
}
