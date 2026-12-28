<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Models\User;
use App\Support\InvoiceTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Modèles de factures (doc/modeles-factures-configurables.md). */
class InvoiceTemplateTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $permissions = ['manage settings', 'print invoice', 'view invoices', 'view financial data']): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function config(string $type, array $changes = []): array
    {
        return array_replace(InvoiceTemplate::make($type, null)->toArray(), $changes);
    }

    private function save(string $type, array $config): TestResponse
    {
        return $this->put(route('settings.invoice-templates.update', $type), ['template' => json_encode($config)]);
    }

    private function invoice(string $clientType = 'assureur'): Invoice
    {
        $client = Client::create(['name' => 'Destinataire fictif', 'type' => $clientType, 'phone' => '060000000']);

        return Invoice::create([
            'client_id' => $client->id, 'date' => '2031-03-31', 'due_date' => '2031-04-30', 'status' => 'envoyee',
            'document_type' => 'periodic', 'is_statement' => true, 'subtotal' => 10000, 'total' => 8000, 'currency' => 'XAF',
        ]);
    }

    /** @return array<string, array{0: string}> */
    public static function types(): array
    {
        return array_combine(array_keys(InvoiceTemplate::TYPES), array_map(fn (string $type) => [$type], array_keys(InvoiceTemplate::TYPES)));
    }

    #[DataProvider('types')]
    public function test_each_type_can_be_edited_and_previewed_without_writing(string $type): void
    {
        $this->actingAs($this->user());

        $this->get(route('settings.invoice-templates.edit', $type))->assertOk()
            ->assertSee('Modèles de factures')->assertSee('Ajouter un bloc');

        $blocks = $this->config($type)['blocks'];
        array_unshift($blocks, ['type' => 'text', 'title' => 'Merci', 'body' => "Ligne 1\n<script>alert(1)</script>", 'align' => 'center', 'boxed' => true]);
        $hidden = array_keys(InvoiceTemplate::elementsFor($type));

        $this->post(route('settings.invoice-templates.preview', $type), [
            'template' => json_encode(['labels' => ['title' => 'TITRE ESSAI'], 'hidden' => $hidden, 'blocks' => $blocks]),
        ])->assertOk()
            ->assertSee('TITRE ESSAI')->assertSee('Merci')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('Signature et cachet');

        $this->assertDatabaseCount('invoices', 0);
        $this->assertNull(CompanySetting::query()->first()?->invoice_templates);
    }

    public function test_saved_template_applies_only_to_its_type(): void
    {
        $this->actingAs($this->user());
        $insurer = $this->invoice();
        $company = $this->invoice('entreprise');

        $this->save('assureur', $this->config('assureur', ['labels' => ['title' => 'NOTE DE FRAIS', 'total_due' => 'À RÉGLER', 'date' => 'Date']]))
            ->assertSessionHasNoErrors()->assertRedirect();

        // Un texte identique à l'origine n'est pas enregistré.
        $this->assertSame(['title' => 'NOTE DE FRAIS', 'total_due' => 'À RÉGLER'],
            collect(CompanySetting::first()->invoice_templates['assureur']['labels'])->sortKeys()->all());

        $this->get(route('invoices.print', $insurer))->assertOk()
            ->assertSee('NOTE DE FRAIS')->assertSee('À RÉGLER')->assertSee('8 000')->assertDontSee('FACTURE DE VENTE');
        $this->get(route('invoices.print', $company))->assertOk()
            ->assertSee('FACTURE ENTREPRISE')->assertDontSee('NOTE DE FRAIS');

        $this->delete(route('settings.invoice-templates.reset', 'assureur'))->assertRedirect();
        $this->assertNull(CompanySetting::first()->invoice_templates);
        $this->get(route('invoices.print', $insurer))->assertSee('FACTURE DE VENTE');
    }

    /** Montants et impression du bloc : FlexibleBillingTest. */
    public function test_ticket_block_can_be_added_moved_and_removed(): void
    {
        $this->actingAs($this->user());
        $title = 'Situation du ticket modérateur (part patient)';
        $blocks = $this->config('assureur')['blocks'];
        $preview = fn (array $blocks) => $this->post(route('settings.invoice-templates.preview', 'assureur'), [
            'template' => json_encode($this->config('assureur', ['blocks' => $blocks])),
        ])->assertOk();

        $preview($blocks)->assertDontSee($title);
        $preview([['type' => 'ticket'], ...$blocks])->assertSeeInOrder([$title, 'Références de facturation', 'NET À PAYER']);

        $this->save('assureur', $this->config('assureur', ['blocks' => [['type' => 'ticket'], ...$blocks]]))->assertSessionHasNoErrors();
        $this->assertSame('ticket', CompanySetting::first()->invoice_templates['assureur']['blocks'][0]['type']);

        $this->save('assureur', $this->config('assureur', ['blocks' => $blocks]))->assertSessionHasNoErrors();
        $this->assertNotContains('ticket', array_column(CompanySetting::first()->invoice_templates['assureur']['blocks'], 'type'));
    }

    public function test_invalid_templates_are_refused(): void
    {
        $this->actingAs($this->user());
        $config = $this->config('assureur');
        $without = array_values(array_filter($config['blocks'], fn (array $block) => $block['type'] !== 'totals'));

        foreach ([
            ['blocks' => $without],
            ['blocks' => [...$config['blocks'], ['type' => 'meta']]],
            ['blocks' => [...$config['blocks'], ['type' => 'inconnu']]],
            ['blocks' => []],
        ] as $changes) {
            $this->save('assureur', array_replace($config, $changes))->assertSessionHasErrors();
        }
        $this->save('assureur', ['hidden' => ['total_due']] + $config)->assertSessionHasErrors('hidden.0');
        $this->save('assureur', ['labels' => ['title' => str_repeat('a', 81)]] + $config)->assertSessionHasErrors('labels.title');
        $this->put(route('settings.invoice-templates.update', 'assureur'), ['template' => 'illisible'])->assertSessionHasErrors('blocks');
        $this->get(route('settings.invoice-templates.edit', 'inconnu'))->assertNotFound();

        $this->assertNull(CompanySetting::query()->first()?->invoice_templates);
    }

    public function test_damaged_setting_never_removes_a_mandatory_block(): void
    {
        $types = array_column(InvoiceTemplate::make('assureur', ['blocks' => ['x', ['type' => 'nope'], ['type' => 'text']], 'labels' => 'x', 'hidden' => 'items'])->blocks(), 'type');

        $this->assertSame(['text', 'meta', 'parties', 'items', 'totals', 'sfec'], $types);
    }

    public function test_templates_require_the_settings_permission(): void
    {
        $this->actingAs($this->user(['print invoice']));

        $this->get(route('settings.invoice-templates.index'))->assertForbidden();
        $this->save('assureur', $this->config('assureur'))->assertForbidden();
        $this->delete(route('settings.invoice-templates.reset', 'assureur'))->assertForbidden();
        $this->post(route('settings.invoice-templates.preview', 'assureur'))->assertForbidden();
    }
}
