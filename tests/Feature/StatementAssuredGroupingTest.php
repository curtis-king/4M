<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class StatementAssuredGroupingTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_assured_is_grouped_into_a_single_cell(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['view invoices', 'print invoice', 'view financial data'] as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo(['view invoices', 'print invoice', 'view financial data']);

        $client = Client::create([
            'type' => 'entreprise',
            'name' => 'Société groupée',
            'phone' => '0000000003',
        ]);

        $invoice = Invoice::create([
            'client_id' => $client->id,
            'number' => 'F-TEST-GROUPE-000001',
            'date' => now(),
            'due_date' => now()->addDays(30),
            'status' => 'envoyee',
            'subtotal' => 30000,
            'total' => 30000,
            'is_statement' => true,
            'created_by' => $user->id,
        ]);

        // Les deux prestations de Jean Dupont ne sont pas consécutives :
        // le regroupement doit malgré tout produire une seule cellule.
        foreach ([
            ['assured' => 'Alice Martin', 'description' => 'Analyse A', 'amount' => 10000],
            ['assured' => 'Jean Dupont', 'description' => 'Analyse B', 'amount' => 10000],
            ['assured' => 'Jean Dupont', 'description' => 'Analyse C', 'amount' => 10000],
        ] as $row) {
            $invoice->items()->create([
                'description' => $row['description'],
                'company_name' => 'Société groupée',
                'assured_name' => $row['assured'],
                'coverage_rate' => 80,
                'unit_price' => $row['amount'],
                'net_amount' => $row['amount'],
                'insurance_part' => $row['amount'] * 0.8,
            ]);
        }

        $show = $this->actingAs($user)
            ->get(route('invoices.show', $invoice))
            ->assertOk();

        $show->assertSee('rowspan="2"', false);
        $this->assertSame(1, substr_count($show->getContent(), 'Jean Dupont'));

        $print = $this->actingAs($user)
            ->get(route('invoices.print', $invoice))
            ->assertOk();

        $print->assertSee('rowspan="2"', false);
        $this->assertSame(1, substr_count($print->getContent(), 'Jean Dupont'));
    }
}
