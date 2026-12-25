<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\Insurer;
use App\Models\User;
use App\Services\Import\ClientImporter;
use App\Support\ClientFields;
use App\Support\SfecRecipient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Champs obligatoires des clients (doc/champs-clients-configurables.md). */
class ClientFieldsTest extends TestCase
{
    use RefreshDatabase;

    private const VALID = [
        'phone' => '+242 06 111 22 33',
        'email' => 'contact@exemple.test',
        'city' => 'Brazzaville',
        'address' => '12 avenue de la Paix',
        'niu' => 'M1234567890123456',
        'rccm' => 'CG-BZV-01',
        'contact_name' => 'Awa Moko',
        'contact_phone' => '066000000',
        'company_name' => 'Moko SA',
        'company_nif' => 'NIF-1',
        'company_rcs' => 'RC-1',
    ];

    private function user(array $permissions = ['view clients', 'create client', 'edit client', 'manage insurers', 'manage settings']): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        return User::factory()->create()->givePermissionTo($permissions);
    }

    private function configure(array $required): void
    {
        CompanySetting::instance()->update(['client_required_fields' => $required]);
    }

    private function payload(string $type, array $overrides = []): array
    {
        return array_merge([
            'type' => $type,
            'recipient_type' => $type === 'particulier' ? 'individual' : 'business',
            'name' => 'Client fictif',
        ], $overrides);
    }

    private function client(string $type, array $attributes = []): Client
    {
        return Client::create($this->payload($type, $attributes));
    }

    public static function configurableFields(): array
    {
        $cases = [];

        foreach (array_keys(ClientFields::TYPES) as $type) {
            foreach (ClientFields::fieldsFor($type) as $field) {
                $cases["$type/$field"] = [$type, $field];
            }
        }

        return $cases;
    }

    public function test_original_setting_requires_only_name_and_type(): void
    {
        // Réglage d'origine assoupli (25/12/2026) : NIU, RCCM, e-mail et
        // téléphone restent proposés mais facultatifs — le laboratoire n'a pas
        // toujours de contact direct avec les entreprises liées à un assureur.
        $this->assertSame(
            ['particulier' => [], 'entreprise' => [], 'assureur' => []],
            ClientFields::required()
        );

        $this->actingAs($this->user());
        $this->post(route('clients.store'), $this->payload('particulier'))->assertSessionHasNoErrors();
        $this->post(route('clients.store'), $this->payload('entreprise'))->assertSessionHasNoErrors();
        $this->post(route('clients.store'), $this->payload('assureur'))->assertSessionHasNoErrors();

        $bare = Client::where('name', 'Client fictif')->latest('id')->firstOrFail();
        $this->assertNull($bare->phone);
        $this->assertNull($bare->email);
        $this->assertNull($bare->niu);
    }

    #[DataProvider('configurableFields')]
    public function test_field_is_required_or_optional_on_every_creation_path(string $type, string $field): void
    {
        $this->actingAs($this->user());
        $others = array_diff_key(self::VALID, [$field => true]);
        $all = self::VALID;

        foreach ([true, false] as $isRequired) {
            $this->configure([$type => $isRequired ? [$field] : []] + ['particulier' => [], 'entreprise' => [], 'assureur' => []]);

            $full = $this->post(route('clients.store'), $this->payload($type, $others));
            $isRequired ? $full->assertSessionHasErrors([$field]) : $full->assertSessionHasNoErrors();
            $quick = $this->postJson(route('clients.quick.store'), $this->payload($type, $others));
            $isRequired ? $quick->assertJsonValidationErrors([$field]) : $quick->assertCreated();

            if ($type === 'assureur') {
                $prefixed = fn (array $values) => collect($values)->mapWithKeys(fn ($v, $k) => ["new_insurer_$k" => $v])->all();
                $base = ['new_insurer_name' => 'Assureur fictif', 'coverage_rate' => 80, 'start_date' => '2026-01-01'];
                $contract = fn (array $values) => $this->postJson(
                    route('clients.contracts.quick.store', $this->client('particulier')),
                    $base + $prefixed($values)
                );
                $isRequired
                    ? $contract($others)->assertJsonValidationErrors(["new_insurer_$field"])
                    : $contract($others)->assertCreated();
                $contract($all)->assertCreated();
                $this->assertSame($all[$field], Insurer::latest('id')->first()->{$field});
            }

            if ($type === 'particulier') {
                $insurer = Insurer::create($this->payload('assureur'));
                $assured = fn (array $values) => $this->post(route('assureurs.assures.store', $insurer), [
                    'mode' => 'new', 'new_name' => 'Assuré fictif', 'coverage_rate' => 80,
                ] + collect($values)->mapWithKeys(fn ($v, $k) => ["new_$k" => $v])->all());
                $isRequired
                    ? $assured($others)->assertSessionHasErrors(["new_$field"])
                    : $assured($others)->assertSessionHasNoErrors();
                $assured($all)->assertSessionHasNoErrors();
                $this->assertSame($all[$field], Client::latest('id')->first()->{$field});
            }
        }

        $this->configure([$type => [$field]] + ['particulier' => [], 'entreprise' => [], 'assureur' => []]);
        $this->postJson(route('clients.quick.store'), $this->payload($type, $all))->assertCreated();
        $this->assertSame($all[$field], Client::latest('id')->first()->{$field});
    }

    public function test_settings_page_saves_and_restores_the_choice(): void
    {
        $this->actingAs($this->user());

        $this->get(route('settings.client-fields.edit'))->assertOk()
            ->assertSee('Appliquer les exigences SFEC')->assertDontSee("Rétablir le réglage d'origine", false);

        $this->put(route('settings.client-fields.update'), ['submitted' => 1, 'required' => ['entreprise' => ['address']]])
            ->assertSessionHasNoErrors()->assertRedirect(route('settings.client-fields.edit'));
        $this->assertSame(['particulier' => [], 'entreprise' => ['address'], 'assureur' => []], ClientFields::required());
        $this->get(route('settings.client-fields.edit'))->assertSee("Rétablir le réglage d'origine", false);

        $this->delete(route('settings.client-fields.reset'))->assertRedirect();
        $this->assertSame(ClientFields::DEFAULTS, ClientFields::required());
    }

    public function test_settings_refuse_unknown_fields_and_types(): void
    {
        $this->actingAs($this->user());

        foreach ([['entreprise' => ['name']], ['particulier' => ['rccm']], ['inconnu' => ['phone']], 'texte'] as $required) {
            $this->put(route('settings.client-fields.update'), ['required' => $required])->assertSessionHasErrors();
        }

        $this->assertNull(CompanySetting::instance()->client_required_fields);
    }

    public function test_settings_are_forbidden_without_permission(): void
    {
        $this->actingAs($this->user(['view clients', 'create client']));

        $this->get(route('settings.client-fields.edit'))->assertForbidden();
        $this->put(route('settings.client-fields.update'), [])->assertForbidden();
        $this->delete(route('settings.client-fields.reset'))->assertForbidden();
    }

    public function test_unknown_or_unreadable_saved_setting_is_ignored(): void
    {
        $this->configure(['entreprise' => ['address', 'inconnu', 'name'], 'particulier' => 'texte']);
        $this->assertSame(
            ['particulier' => [], 'entreprise' => ['address'], 'assureur' => []],
            ClientFields::required()
        );

        DB::table('company_settings')->update(['client_required_fields' => '"illisible"']);
        app()->forgetInstance('company-settings.current');
        $this->assertSame(ClientFields::DEFAULTS, ClientFields::required());
    }

    public function test_old_incomplete_record_stays_editable_but_values_cannot_be_cleared(): void
    {
        // Le réglage d'origine n'exige plus rien en dehors du nom : ce test
        // vérifie le comportement quand l'administrateur a rendu des champs
        // obligatoires.
        $this->configure(['particulier' => [], 'entreprise' => ['phone', 'email'], 'assureur' => []]);
        $this->actingAs($this->user());
        $client = $this->client('entreprise', ['phone' => '-', 'address' => 'Avant']);

        $this->put(route('clients.update', $client), $this->payload('entreprise', ['phone' => '-', 'address' => 'Après']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Fiche incomplète pour la facturation SFEC : téléphone manquant, e-mail manquant, NIU manquant.'));
        $this->assertSame('Après', $client->fresh()->address);

        $client->update(['email' => 'contact@exemple.test']);
        $this->put(route('clients.update', $client), $this->payload('entreprise', ['email' => '']))
            ->assertSessionHasErrors(['email'])->assertSessionDoesntHaveErrors(['phone']);
        $this->assertSame('contact@exemple.test', $client->fresh()->email);
    }

    public function test_changing_client_type_applies_the_rules_of_the_new_type(): void
    {
        // Le changement de type applique les exigences du nouveau type comme
        // à une création : ici, l'administrateur exige le téléphone des
        // entreprises.
        $this->configure(['particulier' => [], 'entreprise' => ['phone'], 'assureur' => []]);
        $this->actingAs($this->user());
        $client = $this->client('particulier');

        $this->put(route('clients.update', $client), $this->payload('entreprise'))->assertSessionHasErrors(['phone']);
        $this->assertSame('particulier', $client->fresh()->type);
    }

    public function test_company_can_be_created_without_sfec_fields_and_is_flagged(): void
    {
        $this->actingAs($this->user());
        $this->configure(['particulier' => [], 'entreprise' => [], 'assureur' => []]);

        $this->post(route('clients.store'), $this->payload('entreprise', ['name' => 'Entreprise incomplète']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'NIU manquant'));
        $incomplete = Client::firstWhere('name', 'Entreprise incomplète');
        $this->client('entreprise', ['name' => 'Entreprise complète'] + self::VALID);
        $this->client('particulier', ['name' => 'Particulier simple']);

        $this->assertSame([$incomplete->id], SfecRecipient::incompleteClientIds());
        $this->get(route('clients.index', ['sfec' => 'incomplet']))->assertOk()
            ->assertSee('Entreprise incomplète')->assertDontSee('Entreprise complète')->assertDontSee('Particulier simple');
        $this->get(route('clients.show', $incomplete))->assertOk()->assertSee('Incomplet pour la facturation SFEC');
    }

    public function test_import_keeps_incomplete_rows_and_reports_them(): void
    {
        $this->configure(['particulier' => ['address'], 'entreprise' => [], 'assureur' => []]);

        $result = (new ClientImporter)->importFile(['Nom', 'Type', 'Téléphone', 'Email', 'NIU'], [
            ['Entreprise vide', 'entreprise', '', '', ''],
            ['Entreprise fautive', 'entreprise', '066000000', 'pas-un-email', 'M123'],
            ['Particulier sans adresse', 'particulier', '-', '', ''],
        ]);

        $this->assertSame([3, 0], [$result->created, count($result->errors)]);
        $this->assertNull(Client::firstWhere('name', 'Entreprise vide')->phone);
        $this->assertNull(Client::firstWhere('name', 'Entreprise fautive')->email);

        $this->assertSame([
            [2, '« Entreprise vide » : fiche incomplète pour la facturation SFEC — téléphone manquant, e-mail manquant, NIU manquant.'],
            [3, 'E-mail « pas-un-email » mal formé, non enregistré.'],
            [3, 'NIU « M123 » invalide (16 ou 17 caractères commençant par M ou P), non enregistré.'],
            [3, '« Entreprise fautive » : fiche incomplète pour la facturation SFEC — e-mail manquant, NIU manquant.'],
            [4, '« Particulier sans adresse » : champ(s) obligatoire(s) à compléter — adresse.'],
        ], array_map(fn (array $warning) => [$warning['line'], $warning['message']], $result->warnings));
    }
}
