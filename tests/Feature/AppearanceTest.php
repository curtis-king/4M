<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Models\User;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Menu et identité configurables (doc/menu-et-identite-configurables.md § 9.2).
 */
class AppearanceTest extends TestCase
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

    private function saveMenu(array $groups): TestResponse
    {
        return $this->put(route('settings.appearance.menu'), ['navigation' => json_encode($groups)]);
    }

    /** @return array<string, array<int, string>> libellés visibles, par groupe */
    private function menu(): array
    {
        return collect(Navigation::visibleGroups())
            ->mapWithKeys(fn ($group) => [$group['label'] => array_column($group['items'], 'label')])
            ->all();
    }

    public function test_default_menu_is_unchanged_without_configuration(): void
    {
        $this->actingAs($this->user([
            'view visits', 'view clients', 'manage insurers', 'view invoices', 'create invoice', 'print invoice', 'manage payments',
            'view devis', 'manage services', 'manage reagents', 'view financial data', 'export financial data',
            'import financial data', 'manage users', 'manage roles', 'manage settings',
        ]));

        $this->assertSame([
            "Aujourd'hui" => ['Tableau du jour'],
            'Accueil' => ['Visites', 'Patients & clients'],
            'Facturation' => ['Factures', 'À facturer', 'Prestations de services', 'Encaissements', 'Caisse du jour', 'Devis'],
            'Laboratoire' => ["Catalogue d'examens", 'Stock & réactifs'],
            'Comptabilité' => ['Balance clients', 'Exports Sage', 'Imports Excel'],
            'Administration' => ['Utilisateurs', 'Rôles & permissions', 'Paramètres du centre'],
            'Aide' => ["Guide d'utilisation"],
        ], $this->menu());
    }

    public function test_admin_renames_moves_hides_and_adds_entries(): void
    {
        $this->actingAs($this->user(['manage settings', 'view visits', 'view clients', 'view devis']));

        $this->saveMenu([
            ['key' => 'custom-1', 'label' => 'Raccourcis', 'items' => [
                ['route' => 'visits.calendar', 'label' => 'Agenda', 'icon' => 'home'],
                ['route' => 'devis.index', 'label' => 'Devis'],
            ]],
            ['key' => 'reception', 'label' => 'Réception', 'items' => [
                ['route' => 'visits.index', 'label' => 'Consultations'],
                ['route' => 'clients.index', 'label' => 'Patients & clients', 'hidden' => true],
            ]],
        ])->assertRedirect(route('settings.appearance.edit'))->assertSessionHasNoErrors();

        $menu = $this->menu();
        $this->assertSame(['Raccourcis', 'Réception'], array_slice(array_keys($menu), 0, 2));
        $this->assertSame(['Agenda', 'Devis'], $menu['Raccourcis']);
        $this->assertSame(['Consultations'], $menu['Réception']);

        // Seuls les écarts avec le catalogue sont enregistrés.
        $saved = CompanySetting::instance()->navigation['groups'];
        $this->assertSame(['route' => 'devis.index'], $saved[0]['items'][1]);
        $this->assertSame(['route' => 'clients.index', 'hidden' => true], $saved[1]['items'][1]);

        $this->get(route('visits.index'))
            ->assertOk()
            ->assertSeeInOrder(['Raccourcis', 'Agenda', 'Réception', 'Consultations'])
            ->assertSee('aria-label="Fil d\'Ariane"', false);
        $this->assertSame(['Réception', 'Consultations'], array_column(Navigation::breadcrumb(), 'label'));
    }

    public function test_adding_a_page_never_grants_access(): void
    {
        $this->actingAs($this->user(['manage settings', 'manage users']));
        $this->saveMenu([['key' => 'custom-1', 'label' => 'Raccourcis', 'items' => [['route' => 'users.create']]]])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Nouvel utilisateur'], $this->menu()['Raccourcis']);

        $this->actingAs($this->user(['view visits']));
        $this->assertArrayNotHasKey('Raccourcis', $this->menu());
        $this->get(route('users.create'))->assertForbidden();
    }

    public function test_menu_requires_every_permission_of_the_page(): void
    {
        $this->actingAs($this->user(['create invoice', 'create visit']));
        $labels = array_merge(...array_values($this->menu()));

        $this->assertNotContains('À facturer', $labels);
        $this->assertNotContains('Visites', $labels);
    }

    public function test_invalid_menus_are_refused(): void
    {
        $this->actingAs($this->user(['manage settings']));
        $group = fn (array $items) => [['key' => 'a', 'label' => 'A', 'items' => $items]];

        $invalid = [
            'page inconnue' => $group([['route' => 'login']]),
            'doublon' => $group([['route' => 'devis.index'], ['route' => 'devis.index']]),
            'paramètres masqués' => $group([['route' => 'settings.edit', 'hidden' => true]]),
            'icône inconnue' => $group([['route' => 'devis.index', 'icon' => 'inconnue']]),
            'nom trop long' => $group([['route' => 'devis.index', 'label' => str_repeat('a', 41)]]),
            'groupe sans nom' => [['key' => 'a', 'label' => ' ', 'items' => []]],
            'entrée illisible' => $group(['devis.index']),
            'trop de groupes' => array_map(fn ($i) => ['key' => "g$i", 'label' => 'G', 'items' => []], range(1, 13)),
            'menu vide' => [],
        ];

        foreach ($invalid as $case => $groups) {
            $this->saveMenu($groups)->assertSessionHasErrors();
            $this->assertNull(CompanySetting::instance()->navigation, $case);
        }

        $this->put(route('settings.appearance.menu'), ['navigation' => '{pas du json'])->assertSessionHasErrors();
    }

    public function test_refused_menu_is_shown_again_for_correction(): void
    {
        $this->actingAs($this->user(['manage settings']));

        $this->followingRedirects()
            ->saveMenu([['key' => 'custom-1', 'label' => 'MonGroupeSaisi', 'items' => [['route' => 'devis.index', 'label' => str_repeat('a', 41)]]]])
            ->assertOk()
            ->assertSee('40 caractères')
            ->assertSee('MonGroupeSaisi');
    }

    public function test_pages_missing_from_the_configuration_are_added(): void
    {
        $this->actingAs($this->user(['manage settings', 'view devis']));

        // « Devis » simule une page apportée par une nouvelle version ;
        // « ancienne.page » une page retirée de l'application.
        CompanySetting::instance()->update(['navigation' => ['version' => 1, 'groups' => [
            ['key' => 'help', 'items' => [['route' => 'guide.index'], ['route' => 'ancienne.page']]],
        ]]]);

        $menu = $this->menu();
        $this->assertSame('Aide', array_key_first($menu));
        $this->assertSame(["Guide d'utilisation"], $menu['Aide']);
        $this->assertSame(['Devis'], $menu['Facturation']);
        $this->assertSame(['Paramètres du centre'], $menu['Administration']);
    }

    public function test_unreadable_configuration_falls_back_to_the_default_menu(): void
    {
        $this->actingAs($this->user(['view devis']));
        CompanySetting::instance();
        Log::spy();

        foreach (['{cassé', '{"groups":"x"}', '{"groups":[{"key":"a","items":["x"]}]}'] as $value) {
            DB::table('company_settings')->update(['navigation' => $value]);
            app()->forgetInstance('company-settings.current');

            $this->assertSame(['Devis'], $this->menu()['Facturation']);
        }

        Log::shouldHaveReceived('warning')->times(3);
    }

    public function test_only_the_most_specific_entry_is_active(): void
    {
        $this->actingAs($this->user(['manage settings', 'view visits', 'create visit']));
        $this->saveMenu([['key' => 'reception', 'label' => 'Accueil', 'items' => [
            ['route' => 'visits.index'], ['route' => 'visits.create'],
        ]]])->assertSessionHasNoErrors();

        $content = $this->get(route('visits.create'))->assertOk()->getContent();
        $menu = substr($content, strpos($content, 'aria-label="Menu principal"'), strpos($content, '</aside>') - strpos($content, 'aria-label="Menu principal"'));

        $this->assertSame(1, substr_count($menu, 'aria-current="page"'));
        $this->assertSame('visits.create', Navigation::activeRoute(Navigation::visibleGroups()));

        $this->get(route('visits.calendar'))->assertOk();
        $this->assertSame('visits.index', Navigation::activeRoute(Navigation::visibleGroups()));
    }

    public function test_hidden_page_keeps_its_breadcrumb(): void
    {
        $this->actingAs($this->user(['manage settings', 'view devis']));
        $this->saveMenu([['key' => 'billing', 'label' => 'Ventes', 'items' => [['route' => 'devis.index', 'label' => 'Proformas', 'hidden' => true]]]]);

        $this->get(route('devis.index'))->assertOk();
        $this->assertSame(['Facturation', 'Devis'], array_column(Navigation::breadcrumb(), 'label'));
    }

    public function test_administrator_sees_the_insurers_entry_unless_it_is_hidden(): void
    {
        Role::firstOrCreate(['name' => 'administrateur']);
        $admin = $this->user(['manage settings', 'view clients', 'manage insurers'])->assignRole('administrateur');
        $this->actingAs($admin);
        $this->assertSame(['Patients & clients', 'Assureurs'], $this->menu()['Accueil']);

        $this->get(route('assureurs.index'))->assertOk();
        $this->assertSame('assureurs.index', Navigation::activeRoute(Navigation::visibleGroups()));

        $this->saveMenu([['key' => 'reception', 'label' => 'Accueil', 'items' => [
            ['route' => 'clients.index'], ['route' => 'assureurs.index', 'hidden' => true],
        ]]]);
        $this->assertSame(['Patients & clients'], $this->menu()['Accueil']);
    }

    public function test_insurers_entry_can_always_be_shown(): void
    {
        $this->actingAs($this->user(['manage settings', 'view clients', 'manage insurers']));
        $this->assertSame(['Patients & clients'], $this->menu()['Accueil']);

        $this->saveMenu([['key' => 'reception', 'label' => 'Accueil', 'items' => [
            ['route' => 'clients.index'], ['route' => 'assureurs.index', 'always' => true],
        ]]]);
        $this->assertSame(['Patients & clients', 'Assureurs'], $this->menu()['Accueil']);
    }

    public function test_reset_restores_the_menu_but_not_the_identity(): void
    {
        $this->actingAs($this->user(['manage settings', 'view devis']));
        CompanySetting::instance()->update(['app_name' => 'Labo Test']);
        $this->saveMenu([['key' => 'billing', 'label' => 'Ventes', 'items' => [['route' => 'devis.index']]]]);
        $this->assertArrayHasKey('Ventes', $this->menu());

        $this->delete(route('settings.appearance.menu.reset'))->assertRedirect();

        $this->assertArrayHasKey('Facturation', $this->menu());
        $this->assertSame('Labo Test', CompanySetting::instance()->app_name);
    }

    public function test_labels_are_escaped(): void
    {
        $this->actingAs($this->user(['manage settings', 'view devis']));
        $this->saveMenu([['key' => 'a', 'label' => '<b>G</b>', 'items' => [['route' => 'devis.index', 'label' => '<script>x()</script>']]]])
            ->assertSessionHasNoErrors();

        foreach ([route('devis.index'), route('settings.appearance.edit')] as $url) {
            $this->get($url)->assertOk()->assertDontSee('<script>x()', false)->assertDontSee('<b>G</b>', false);
        }
    }

    public function test_identity_is_shown_everywhere_and_can_be_replaced(): void
    {
        Storage::fake('local');
        $this->actingAs($this->user(['manage settings', 'view financial data']));
        $url = route('settings.appearance.identity');

        $this->put($url, ['app_name' => 'Labo Test', 'app_tagline' => 'Analyses', 'logo' => UploadedFile::fake()->image('logo.png', 200, 100)])
            ->assertSessionHasNoErrors();
        $first = CompanySetting::instance()->logo_path;
        Storage::disk('local')->assertExists($first);

        $this->get(route('settings.edit'))->assertOk()
            ->assertSee('<title>Labo Test</title>', false)
            ->assertSee('Analyses')
            ->assertSee('identite/logo/'.basename($first));
        $this->assertStringEndsWith('identite/logo/'.basename($first), CompanySetting::instance()->logoUrl());
        $firstUrl = CompanySetting::instance()->logoUrl();

        $this->put($url, ['logo' => UploadedFile::fake()->image('autre.jpg', 300, 300)])->assertSessionHasNoErrors();
        $second = CompanySetting::instance()->logo_path;
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);

        // Visible sans connexion ; l'ancien logo ne l'est plus.
        auth()->logout();
        $response = $this->get(CompanySetting::instance()->logoUrl())->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame([], $response->headers->getCookies());
        $this->get($firstUrl)->assertNotFound();
        $this->get('/identite/logo/.gitignore')->assertNotFound();
        $this->actingAs($this->user(['manage settings', 'view financial data']));

        $this->put($url, ['remove_logo' => '1'])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($second);
        $this->assertStringEndsWith('img/logo.png', CompanySetting::instance()->logoUrl());

        // Nom et sous-titre laissés vides : textes d'origine.
        $this->get(route('settings.edit'))->assertSee('4M Santé')->assertSee('Diagnostic & expertise');
    }

    public function test_login_page_uses_the_identity(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('img/logo.png')->assertSee('Centre 4M de Santé');

        CompanySetting::instance()->update(['name' => 'LABORATOIRE TEST', 'logo' => 'https://exemple.test/logo.png']);

        $this->get(route('login'))->assertOk()
            ->assertSee('LABORATOIRE TEST')
            ->assertSee('https://exemple.test/logo.png')
            ->assertDontSee('Centre 4M de Santé');
    }

    public function test_unsafe_or_oversized_logos_are_refused(): void
    {
        Storage::fake('local');
        $this->actingAs($this->user(['manage settings']));
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>x()</script></svg>');
        $disguised = UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;');

        foreach ([$svg, $disguised, UploadedFile::fake()->image('g.png', 200, 200)->size(1100), UploadedFile::fake()->image('p.png', 20, 20)] as $file) {
            $this->put(route('settings.appearance.identity'), ['logo' => $file])->assertSessionHasErrors('logo');
        }

        $this->assertNull(CompanySetting::instance()->logo_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_saving_the_center_settings_keeps_the_existing_logo(): void
    {
        $this->actingAs($this->user(['manage settings']));
        CompanySetting::instance()->update(['logo' => 'https://exemple.test/logo.png']);

        $this->put(route('settings.update'), [
            'name' => 'Centre', 'niu' => 'M'.str_repeat('1', 16), 'address' => 'Rue', 'phone' => '06', 'email' => 'a@exemple.test',
            'rc' => 'RC', 'sfec_environment' => 'sandbox',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Centre', CompanySetting::instance()->name);
        $this->assertSame('https://exemple.test/logo.png', CompanySetting::instance()->logo);
    }

    public function test_screen_requires_the_settings_permission(): void
    {
        $this->actingAs($this->user(['view visits']));

        $this->get(route('settings.appearance.edit'))->assertForbidden();
        $this->put(route('settings.appearance.identity'))->assertForbidden();
        $this->put(route('settings.appearance.menu'))->assertForbidden();
        $this->delete(route('settings.appearance.menu.reset'))->assertForbidden();
    }

    public function test_editor_lists_the_catalogue(): void
    {
        $this->actingAs($this->user(['manage settings']))
            ->get(route('settings.appearance.edit'))
            ->assertOk()
            ->assertSee('Apparence et menu')
            ->assertSee('Calendrier des visites')
            ->assertSee('agenda planning');
        $this->assertSame(['Administration', 'Paramètres du centre', 'Apparence et menu'], array_column(Navigation::breadcrumb(), 'label'));
    }
}
