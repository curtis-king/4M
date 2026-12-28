<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Devis;
use App\Models\Invoice;
use App\Models\Reagent;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\Visit;
use App\Support\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AuditHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(array $permissions, string $name = 'Auteur Test'): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        return Audit::without(function () use ($permissions, $name) {
            $user = User::factory()->create(['name' => $name]);
            $user->givePermissionTo($permissions);

            return $user;
        });
    }

    private function client(): Client
    {
        return Client::create([
            'type' => 'entreprise',
            'recipient_type' => 'business',
            'name' => 'CLIENT HISTORIQUE',
            'phone' => '0610000000',
        ]);
    }

    public function test_service_edit_shows_audit_timeline_only_with_permission(): void
    {
        $actor = $this->userWithPermissions(['manage services', 'view audit log'], 'Amina Audit');
        $this->actingAs($actor);

        $category = ServiceCategory::create(['name' => 'Biochimie', 'sort_order' => 1]);
        $service = Service::create([
            'category_id' => $category->id,
            'name' => 'Glycémie',
            'price' => 2500,
            'is_active' => true,
        ]);
        $service->update(['price' => 3200]);

        $this->get(route('services.edit', $service))
            ->assertOk()
            ->assertSee('Historique des modifications')
            ->assertSee('Modification')
            ->assertSee('Amina Audit')
            ->assertSee("Tout l'historique", false)
            ->assertSee('entity_id='.$service->id, false);

        $without = $this->userWithPermissions(['manage services'], 'Sans Audit');
        $this->actingAs($without)
            ->get(route('services.edit', $service))
            ->assertOk()
            ->assertDontSee('Historique des modifications')
            ->assertDontSee("Tout l'historique");
    }

    public function test_dashboard_shows_recent_activity_only_with_permission(): void
    {
        $actor = $this->userWithPermissions(['view audit log'], 'Amina Audit');
        $this->actingAs($actor);

        Audit::log('action', null, ['fichier' => 'stock.xlsx'], 'Import Excel stock');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dernières modifications')
            ->assertSee('Import Excel stock')
            ->assertSee("Journal d'activité");

        $without = $this->userWithPermissions([]);
        $this->actingAs($without)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Dernières modifications')
            ->assertDontSee("Journal d'activité");
    }

    public function test_invoice_history_includes_audit_updates_and_link_without_duplicates(): void
    {
        $actor = $this->userWithPermissions(['view invoices', 'view clients', 'view audit log'], 'Amina Audit');
        $this->actingAs($actor);
        $client = $this->client();
        $invoice = Invoice::create([
            'client_id' => $client->id,
            'number' => 'F-4M-2026-910001',
            'date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'recipient_type' => 'business',
            'currency' => 'XAF',
            'status' => 'brouillon',
            'created_by' => $actor->id,
        ]);
        $invoice->update(['status' => 'envoyee']);

        $this->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Historique')
            ->assertSee('Modification par Amina Audit')
            ->assertSee('Statut')
            ->assertSee("Tout l'historique", false)
            ->assertSee('entity_id='.$invoice->id, false)
            ->assertSee('Facture créée');

        $without = $this->userWithPermissions(['view invoices', 'view clients'], 'Sans Audit');
        $this->actingAs($without)
            ->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Facture créée')
            ->assertDontSee('Modification par')
            ->assertDontSee("Tout l'historique");
    }

    public function test_entity_timelines_render_on_main_pages(): void
    {
        $actor = $this->userWithPermissions([
            'view devis',
            'view visits',
            'view clients',
            'manage reagents',
            'manage users',
            'view audit log',
        ], 'Amina Audit');
        $this->actingAs($actor);

        $client = $this->client();
        $devis = Devis::create([
            'client_id' => $client->id,
            'date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'status' => 'brouillon',
            'currency' => 'XAF',
            'created_by' => $actor->id,
        ]);
        $devis->update(['status' => 'envoye']);

        $visit = Visit::create([
            'client_id' => $client->id,
            'visit_date' => '2026-12-01',
            'status' => 'planifiee',
        ]);
        $visit->update(['status' => 'realisee']);

        $reagent = Reagent::create([
            'name' => 'Réactif test',
            'unit' => 'ml',
            'quantity' => 10,
            'min_quantity' => 2,
        ]);
        $reagent->update(['quantity' => 3]);

        $target = User::factory()->create(['name' => 'Cible Audit']);
        Audit::log('login', $target, [], null, $target);

        $this->get(route('clients.show', $client))
            ->assertOk()
            ->assertSee('Historique des modifications');
        $this->get(route('devis.show', $devis))
            ->assertOk()
            ->assertSee('Historique des modifications')
            ->assertSee('Amina Audit');
        $this->get(route('visits.show', $visit))
            ->assertOk()
            ->assertSee('Historique des modifications');
        $this->get(route('reagents.edit', $reagent))
            ->assertOk()
            ->assertSee('Historique des modifications')
            ->assertSee('Amina Audit');
        $this->get(route('users.edit', $target))
            ->assertOk()
            ->assertSee('Connexions et modifications')
            ->assertSee('Connexion');
    }

    public function test_catalogue_lists_show_last_modification_column(): void
    {
        $actor = $this->userWithPermissions(['manage services', 'manage reagents', 'view audit log'], 'Amina Audit');
        $this->actingAs($actor);

        $category = ServiceCategory::create(['name' => 'Biochimie', 'sort_order' => 1]);
        $service = Service::create([
            'category_id' => $category->id,
            'name' => 'Glycémie',
            'price' => 2500,
            'is_active' => true,
        ]);
        $service->update(['price' => 2800]);

        $reagent = Reagent::create([
            'name' => 'Réactif test',
            'unit' => 'ml',
            'quantity' => 10,
            'min_quantity' => 2,
        ]);
        $reagent->update(['quantity' => 4]);

        $this->get(route('services.index'))
            ->assertOk()
            ->assertSee('Dernière modification')
            ->assertSee('Amina Audit');

        $this->get(route('reagents.index'))
            ->assertOk()
            ->assertSee('Dernière modification')
            ->assertSee('Amina Audit');
    }
}
