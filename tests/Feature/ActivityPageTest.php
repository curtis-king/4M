<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\PermissionSyncService;
use App\Support\Audit;
use App\Support\Ui;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ActivityPageTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(array $permissions): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        return Audit::without(function () use ($permissions) {
            $user = User::factory()->create();
            $user->givePermissionTo($permissions);

            return $user;
        });
    }

    public function test_activity_page_requires_view_audit_log_permission(): void
    {
        $without = $this->userWithPermissions(['view invoices']);

        $this->actingAs($without)
            ->get(route('activity.index'))
            ->assertForbidden();

        $allowed = $this->userWithPermissions(['view audit log']);

        $this->actingAs($allowed)
            ->get(route('activity.index'))
            ->assertOk()
            ->assertSee("Journal d'activité")
            ->assertSee('Aucune activité ne correspond à ces critères.');
    }

    public function test_filters_and_formatted_diff_are_displayed(): void
    {
        $actor = $this->userWithPermissions(['view audit log', 'manage services']);
        $this->actingAs($actor);

        $category = ServiceCategory::create(['name' => 'Biochimie', 'sort_order' => 1]);
        $service = Service::create([
            'category_id' => $category->id,
            'name' => 'Glycémie',
            'price' => 2500,
            'is_active' => true,
        ]);
        $service->update(['name' => 'Glycémie à jeun', 'price' => 3000]);

        $other = Service::create([
            'category_id' => $category->id,
            'name' => 'Créatinine',
            'price' => 1800,
            'is_active' => true,
        ]);

        $response = $this->get(route('activity.index', [
            'type' => Service::class,
            'entity_id' => $service->id,
        ]));

        $response->assertOk()
            ->assertSee('Examen Glycémie à jeun')
            ->assertSee('Modification')
            ->assertSee(Ui::money(2500).' FCFA')
            ->assertSee(Ui::money(3000).' FCFA')
            ->assertSee('Glycémie')
            ->assertDontSee('Créatinine');

        $filtered = $this->get(route('activity.index', [
            'type' => Service::class,
            'event' => 'created',
            'search' => 'Glycémie',
            'causer_id' => $actor->id,
            'from' => now()->subDay()->toDateString(),
            'to' => now()->addDay()->toDateString(),
            'entity_id' => $service->id,
        ]));

        $filtered->assertOk()
            ->assertSee('Création')
            ->assertSee('Glycémie')
            ->assertDontSee('Créatinine');

        $this->get(route('activity.index', ['search' => 'introuvable-xyz']))
            ->assertOk()
            ->assertSee('Aucune activité ne correspond à ces critères.');

        $this->get(route('activity.index', ['causer_id' => $other->id + 999]))
            ->assertOk()
            ->assertSee('Aucune activité ne correspond à ces critères.');

        $this->get(route('activity.index', ['from' => now()->addYear()->toDateString()]))
            ->assertOk()
            ->assertSee('Aucune activité ne correspond à ces critères.');
    }

    public function test_activity_page_is_read_only(): void
    {
        $actor = $this->userWithPermissions(['view audit log']);
        $this->actingAs($actor);
        AuditLog::query()->create([
            'event' => 'action',
            'auditable_type' => null,
            'auditable_id' => null,
            'auditable_label' => 'Import Excel',
            'causer_id' => $actor->id,
            'causer_name' => $actor->name,
            'changes' => ['fichier' => 'stock.xlsx'],
            'ip_address' => '127.0.0.1',
        ]);

        $response = $this->get(route('activity.index'));

        $response->assertOk()
            ->assertSee('Import Excel')
            ->assertSee('stock.xlsx')
            ->assertDontSee('Supprimer le journal');
        $this->assertSame(1, AuditLog::query()->count());
    }

    public function test_view_audit_log_permission_is_catalogue_and_given_to_administrator(): void
    {
        $this->assertArrayHasKey('view audit log', config('permissions'));
        $this->assertContains('view audit log', app(PermissionSyncService::class)->allPermissions());
        $this->assertContains('view audit log', app(PermissionSyncService::class)->defaultRoles()['administrateur']['permissions']);

        $this->assertNotNull(Permission::query()->where('name', 'view audit log')->first());
    }
}
