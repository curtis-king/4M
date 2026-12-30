<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Devis;
use App\Models\InsuranceContract;
use App\Models\Reagent;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Actions groupées — lot C : devis, clients, catalogue d'examens, réactifs
 * (doc/actions-groupees.md).
 */
class BulkCatalogueActionsTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $permissions): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function client(string $name, string $type = 'particulier'): Client
    {
        return Client::create([
            'type' => $type,
            'recipient_type' => $type === 'particulier' ? 'individual' : 'business',
            'name' => $name,
            'phone' => '06'.random_int(10000000, 99999999),
        ]);
    }

    private function devis(string $status = 'brouillon'): Devis
    {
        return Devis::create([
            'client_id' => $this->client('Client devis '.random_int(100, 999))->id,
            'date' => '2026-12-10',
            'due_date' => '2026-12-31',
            'status' => $status,
            'currency' => 'XAF',
        ]);
    }

    private function service(string $code, bool $active = true): Service
    {
        return Service::create([
            'category_id' => ServiceCategory::firstOrCreate(['name' => 'Analyses'], ['group' => 'medical', 'sort_order' => 1])->id,
            'name' => 'Examen '.$code,
            'code' => $code,
            'price' => 5000,
            'is_active' => $active,
        ]);
    }

    private function run_(string $list, string $action, array $ids)
    {
        return $this->post(route('bulk.run', $list), ['action' => $action, 'mode' => 'ids', 'ids' => $ids]);
    }

    public function test_devis_send_refuse_delete_follow_the_unit_rules(): void
    {
        $draft = $this->devis();
        $sent = $this->devis('envoye');
        $converted = $this->devis('converti');

        $this->actingAs($this->user(['view devis', 'edit devis', 'delete devis']));

        $this->run_('devis', 'send', [$draft->id, $sent->id])->assertSessionHas('success', '1 devis marqué envoyé.');
        $this->assertSame('envoye', $draft->fresh()->status);

        $this->run_('devis', 'refuse', [$sent->id, $converted->id])->assertSessionHas('success', '1 devis marqué refusé.');
        $this->assertSame('refuse', $sent->fresh()->status);
        $this->assertSame('converti', $converted->fresh()->status);

        $other = $this->devis();
        $this->run_('devis', 'delete', [$other->id, $sent->id])->assertSessionHas('success', '1 devis supprimé.');
        $this->assertNull(Devis::find($other->id));
        $this->assertNotNull(Devis::find($sent->id));
    }

    public function test_devis_batch_print_requires_print_permission(): void
    {
        $a = $this->devis('envoye');
        $b = $this->devis('envoye');

        $this->actingAs($this->user(['view devis']))
            ->post(route('bulk.print', 'devis'), ['mode' => 'ids', 'ids' => [$a->id]])
            ->assertForbidden();

        $html = $this->actingAs($this->user(['view devis', 'print devis']))
            ->post(route('bulk.print', 'devis'), ['mode' => 'ids', 'ids' => [$a->id, $b->id]])
            ->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'class="batch-doc"'));
    }

    public function test_client_delete_keeps_clients_with_documents_or_insured_people(): void
    {
        $free = $this->client('Libre');
        $withVisit = $this->client('Avec visite');
        Visit::create(['client_id' => $withVisit->id, 'visit_date' => '2026-12-01', 'status' => 'planifiee']);
        $insurer = $this->client('NSIA', 'assureur');
        InsuranceContract::create([
            'client_id' => $this->client('Assuré')->id,
            'insurer_id' => $insurer->id,
            'contract_number' => 'CTR-1',
            'coverage_rate' => 80,
            'start_date' => '2026-01-01',
            'is_active' => true,
        ]);

        $this->actingAs($this->user(['view clients', 'delete client']));
        $this->run_('clients', 'delete', [$free->id, $withVisit->id, $insurer->id])
            ->assertSessionHas('success', '1 fiche supprimée.')
            ->assertSessionHas('bulk_ignored', fn ($ignored) => count($ignored) === 2
                && str_contains(collect($ignored)->pluck('reason')->implode('|'), "prise(s) en charge d'assurés"));

        $this->assertNull(Client::find($free->id));
        $this->assertNotNull(Client::find($insurer->id));

        // La suppression unitaire applique la même garde.
        $this->delete(route('clients.destroy', $insurer))->assertSessionHas('error');
        $this->assertNotNull(Client::find($insurer->id));
    }

    public function test_used_exam_cannot_be_deleted_unit_or_bulk(): void
    {
        $used = $this->service('USED');
        $unused = $this->service('FREE');
        $visit = Visit::create(['client_id' => $this->client('Patient')->id, 'visit_date' => '2026-12-01', 'status' => 'realisee']);
        $visit->examLines()->create(['service_id' => $used->id, 'quantity' => 1, 'unit_price' => 5000, 'discount_type' => 'aucun', 'discount_value' => 0]);

        $this->actingAs($this->user(['manage services']));

        $this->delete(route('services.destroy', $used))->assertSessionHas('error');
        $this->assertNotNull(Service::find($used->id));
        $this->assertSame(1, $visit->examLines()->count(), 'Les lignes de la visite ne sont pas effacées.');

        $this->run_('services', 'delete', [$used->id, $unused->id])
            ->assertSessionHas('success', '1 examen supprimé.')
            ->assertSessionHas('bulk_ignored', fn ($ignored) => str_contains($ignored[0]['reason'], 'désactivez-le plutôt'));
        $this->assertNotNull(Service::find($used->id));
        $this->assertNull(Service::find($unused->id));
    }

    public function test_exams_activate_and_deactivate(): void
    {
        $active = $this->service('A1');
        $inactive = $this->service('A2', false);

        $this->actingAs($this->user(['manage services']));
        $this->run_('services', 'deactivate', [$active->id, $inactive->id])->assertSessionHas('success', '1 examen désactivé.');
        $this->assertFalse($active->fresh()->is_active);

        $this->run_('services', 'activate', [$active->id, $inactive->id])->assertSessionHas('success', '2 examens activés.');
        $this->assertTrue($inactive->fresh()->is_active);

        $this->get(route('services.index'))->assertOk()
            ->assertSee('Tout sélectionner dans la famille Analyses', false)
            ->assertSee('Désactiver');
    }

    public function test_reagents_delete_and_export(): void
    {
        $a = Reagent::create(['name' => 'Tampon PBS', 'reference' => 'PBS-1', 'unit' => 'ml', 'quantity' => 2, 'min_quantity' => 5, 'max_quantity' => 50]);
        $b = Reagent::create(['name' => 'Éthanol', 'reference' => 'ETH-1', 'unit' => 'l', 'quantity' => 20, 'min_quantity' => 5, 'max_quantity' => 50]);

        $this->actingAs($this->user(['manage reagents']));

        $csv = $this->post(route('bulk.export', 'reagents'), ['mode' => 'filter', 'filters' => ['low_stock' => '1']])
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('Tampon PBS', $csv);
        $this->assertStringNotContainsString('Éthanol', $csv);

        $this->run_('reagents', 'delete', [$a->id])->assertSessionHas('success', '1 réactif supprimé.');
        $this->assertNull(Reagent::find($a->id));
        $this->assertNotNull(Reagent::find($b->id));
    }

    public function test_lists_show_selection_only_with_rights(): void
    {
        $this->client('Fiche');
        $this->devis();

        $this->actingAs($this->user(['view clients', 'view devis']));
        $this->get(route('clients.index'))->assertOk()->assertSee('bulkSelect', false)->assertDontSee('>Supprimer</button>', false);
        $this->get(route('devis.index'))->assertOk()->assertSee('Exporter (CSV)')->assertDontSee('Marquer envoyé');

        $this->post(route('bulk.run', 'clients'), ['action' => 'delete', 'mode' => 'ids', 'ids' => [1]])->assertForbidden();
        $this->post(route('bulk.run', 'unknown'), ['action' => 'delete', 'mode' => 'ids', 'ids' => [1]])->assertNotFound();
    }
}
