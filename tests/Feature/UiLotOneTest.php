<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Support\Navigation;
use App\Support\Ui;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Refonte UI — lot 1 : socle visuel, menu, fil d'Ariane, confirmations.
 */
class UiLotOneTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(array $permissions): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function test_menu_shows_only_permitted_entries_with_labels(): void
    {
        $user = $this->userWithPermissions(['view visits', 'create visit', 'view clients', 'view devis']);
        $this->actingAs($user);

        $labels = collect(Navigation::visibleGroups())
            ->flatMap(fn ($group) => collect($group['items'])->pluck('label'))
            ->all();

        $this->assertSame(['Tableau du jour', 'Visites', 'Patients & clients', 'Devis', "Guide d'utilisation"], $labels);

        $groups = collect(Navigation::visibleGroups())->pluck('label')->all();
        $this->assertNotContains('Laboratoire', $groups);
        $this->assertNotContains('Administration', $groups);
        $this->assertContains('Aide', $groups);
    }

    public function test_breadcrumb_names_section_and_page(): void
    {
        $user = $this->userWithPermissions(['view visits', 'create visit']);

        $this->actingAs($user)
            ->get(route('visits.create'))
            ->assertOk()
            ->assertSee('aria-label="Fil d\'Ariane"', false)
            ->assertSeeInOrder(['Accueil', 'Visites', 'Création']);
    }

    public function test_destructive_actions_use_the_shared_confirmation(): void
    {
        $user = $this->userWithPermissions(['view clients', 'delete client']);
        Client::create([
            'type' => 'particulier',
            'recipient_type' => 'individual',
            'name' => 'PATIENT À SUPPRIMER',
            'phone' => '0610000002',
        ]);

        $this->actingAs($user)
            ->get(route('clients.index'))
            ->assertOk()
            ->assertSee('data-confirm-action="Supprimer"', false)
            ->assertSee('x-data="confirmHost()"', false)
            ->assertDontSee('return confirm(', false);
    }

    public function test_status_tones_and_money_format(): void
    {
        $this->assertSame('success', Ui::tone('realisee'));
        $this->assertSame('info', Ui::tone('envoyee'));
        $this->assertSame('danger', Ui::tone('annulee'));
        $this->assertSame('warning', Ui::tone('a_facturer'));
        $this->assertSame('neutral', Ui::tone('inconnu'));
        $this->assertSame("80\u{202F}000", Ui::money(80000));
        $this->assertSame("\u{2212}\u{202F}80\u{202F}000", Ui::money(-80000));
    }

    public function test_root_is_no_longer_a_public_marketing_page(): void
    {
        $this->get('/')->assertRedirect(route('login'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Pointe-Noire')
            ->assertDontSee('facturation simplifiée');
    }
}
