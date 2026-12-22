<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoiceNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InvoiceNumberGeneratorTest extends TestCase
{
    use RefreshDatabase;

    private function makeInvoice(array $overrides = []): Invoice
    {
        $user = User::factory()->create();

        return Invoice::create(array_merge([
            'date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => 'brouillon',
            'recipient_type' => 'individual',
            'currency' => 'XAF',
            'tax_rate' => 18,
            'discount_type' => 'aucun',
            'discount_value' => 0,
            'created_by' => $user->id,
        ], $overrides));
    }

    public function test_number_format_contains_sequence_time_and_random_suffix(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 22)->setTime(14, 32));

        $invoice = $this->makeInvoice();
        $year = now()->year;

        $this->assertMatchesRegularExpression(
            '/^F-4M-'.$year.'-\d{6}-1432-[A-Z0-9]{4}$/',
            $invoice->number
        );
    }

    public function test_sequence_is_incremented_and_never_reused_after_deletion(): void
    {
        $first = $this->makeInvoice();
        $second = $this->makeInvoice();

        preg_match('/^F-4M-\d{4}-(\d{6})/', $first->number, $m1);
        preg_match('/^F-4M-\d{4}-(\d{6})/', $second->number, $m2);

        $this->assertSame((int) $m1[1] + 1, (int) $m2[1]);

        $first->delete();

        $third = $this->makeInvoice();
        preg_match('/^F-4M-\d{4}-(\d{6})/', $third->number, $m3);

        $this->assertSame((int) $m2[1] + 1, (int) $m3[1]);
        $this->assertNotSame($first->number, $third->number);
    }

    public function test_sequence_is_tracked_per_year(): void
    {
        $invoice2026 = $this->makeInvoice(['date' => '2026-12-22']);
        $invoice2027 = $this->makeInvoice(['date' => '2027-01-05']);

        $this->assertStringStartsWith('F-4M-2026-000001-', $invoice2026->number);
        $this->assertStringStartsWith('F-4M-2027-000001-', $invoice2027->number);
    }

    public function test_sequence_resumes_after_legacy_invoice_numbers(): void
    {
        $this->makeInvoice(['number' => 'F-4M-2026-000015', 'date' => '2026-12-01']);

        $invoice = $this->makeInvoice(['date' => '2026-12-22']);

        $this->assertStringStartsWith('F-4M-2026-000016-', $invoice->number);
    }

    public function test_generated_number_is_unique_against_existing_invoice(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 22)->setTime(14, 32));

        $existing = $this->makeInvoice(['number' => 'F-4M-2026-000001-1432-ABCD']);

        DB::table('invoice_sequences')->insert([
            'year' => 2026,
            'last_number' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Force le premier tirage aléatoire à collisionner avec un numéro existant.
        // Le générateur doit retenter avec le tirage suivant.
        $generator = new class extends InvoiceNumberGenerator
        {
            public array $draws = ['ABCD', 'WXYZ'];

            protected function randomSuffix(): string
            {
                return array_shift($this->draws) ?? 'ZZZZ';
            }
        };

        $number = $generator->next(2026);

        $this->assertNotSame($existing->number, $number);
        $this->assertStringEndsWith('-WXYZ', $number);
    }
}
