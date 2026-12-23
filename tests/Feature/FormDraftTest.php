<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Devis;
use App\Models\FormDraft;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Visit;
use App\Services\FormDraftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FormDraftTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $permissions = []): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_unique($permissions) as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $user = User::factory()->create();

        if ($permissions !== []) {
            $user->givePermissionTo($permissions);
        }

        return $user;
    }

    private function allDraftPermissions(): array
    {
        return [
            'create visit',
            'edit visit',
            'create devis',
            'edit devis',
            'create invoice',
            'edit invoice',
            'create client',
            'edit client',
        ];
    }

    private function payload(string $marker = 'saisie'): array
    {
        return [
            'clientId' => '42',
            'items' => [
                ['description' => 'NFS', 'quantity' => 1, 'unit_price' => 8000],
            ],
            'notes' => $marker,
        ];
    }

    private function makeClient(array $overrides = []): Client
    {
        return Client::create(array_merge([
            'type' => 'particulier',
            'recipient_type' => 'individual',
            'name' => 'Client Test',
            'phone' => '0610000000',
        ], $overrides));
    }

    private function makeVisit(?Client $client = null): Visit
    {
        return Visit::create([
            'client_id' => ($client ?? $this->makeClient())->id,
            'visit_date' => now()->toDateString(),
            'status' => 'realisee',
        ]);
    }

    private function makeDevis(Client $client, string $status = 'brouillon'): Devis
    {
        return Devis::create([
            'client_id' => $client->id,
            'date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => $status,
            'currency' => 'XAF',
        ]);
    }

    private function makeInvoice(array $overrides = []): Invoice
    {
        return Invoice::create(array_merge([
            'date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => 'brouillon',
            'recipient_type' => 'individual',
            'currency' => 'XAF',
            'tax_rate' => 18,
            'discount_type' => 'aucun',
            'discount_value' => 0,
        ], $overrides));
    }

    public function test_guests_receive_401_json_and_are_redirected_in_html(): void
    {
        $this->getJson(route('form-drafts.show', 'devis.create'))
            ->assertStatus(401)
            ->assertJsonPath('message', 'Votre session a expiré. Veuillez vous reconnecter.');

        $this->putJson(route('form-drafts.update', 'devis.create'), ['payload' => []])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Votre session a expiré. Veuillez vous reconnecter.');

        $this->deleteJson(route('form-drafts.destroy', 'devis.create'))
            ->assertStatus(401)
            ->assertJsonPath('message', 'Votre session a expiré. Veuillez vous reconnecter.');

        $this->get(route('form-drafts.show', 'devis.create'))
            ->assertRedirect(route('login'));

        $this->put(route('form-drafts.update', 'devis.create'), ['payload' => []])
            ->assertRedirect(route('login'));

        $this->delete(route('form-drafts.destroy', 'devis.create'))
            ->assertRedirect(route('login'));
    }

    public function test_user_without_permission_receives_403_for_known_keys(): void
    {
        $user = $this->user();

        foreach ([
            'visits.create',
            'visits.grouped.create',
            'devis.create',
            'invoices.create',
            'clients.create',
            'visits.edit.1',
            'devis.edit.1',
            'invoices.edit.1',
            'clients.edit.1',
        ] as $key) {
            $this->actingAs($user)
                ->putJson(route('form-drafts.update', $key), ['payload' => $this->payload()])
                ->assertStatus(403);
        }

        $this->actingAs($user)
            ->getJson(route('form-drafts.show', 'devis.create'))
            ->assertStatus(403);

        $this->actingAs($user)
            ->deleteJson(route('form-drafts.destroy', 'devis.create'))
            ->assertStatus(403);

        $this->assertDatabaseCount('form_drafts', 0);
    }

    public function test_unknown_or_malformed_keys_are_rejected_with_422(): void
    {
        $user = $this->user($this->allDraftPermissions());

        foreach (['foo.bar', 'visits.edit.abc', 'visits.edit.0', 'visits.edit.-1', 'visits.edit.01', 'devis.create.extra'] as $key) {
            $this->actingAs($user)
                ->putJson(route('form-drafts.update', $key), ['payload' => $this->payload()])
                ->assertStatus(422)
                ->assertJsonPath('message', 'Clé de brouillon invalide.');

            $this->actingAs($user)
                ->getJson(route('form-drafts.show', $key))
                ->assertStatus(422);

            $this->actingAs($user)
                ->deleteJson(route('form-drafts.destroy', $key))
                ->assertStatus(422);
        }

        $this->assertDatabaseCount('form_drafts', 0);
    }

    public function test_put_upserts_one_draft_per_user_and_key_and_extends_expiry(): void
    {
        $now = Carbon::parse('2026-12-23 10:00:00');
        $this->travelTo($now);

        $user = $this->user(['create devis']);

        $first = $this->actingAs($user)->putJson(route('form-drafts.update', 'devis.create'), [
            'payload' => $this->payload('premiere version'),
        ]);

        $first->assertOk()
            ->assertJsonPath('form_key', 'devis.create');

        $draft = FormDraft::firstOrFail();
        $this->assertSame($user->id, $draft->user_id);
        $this->assertSame('devis.create', $draft->form_key);
        $this->assertSame($this->payload('premiere version'), $draft->payload);
        $this->assertSame($now->copy()->addDays(7)->timestamp, $draft->expires_at->timestamp);
        $this->assertSame($now->copy()->addDays(7)->timestamp, Carbon::parse($first->json('expires_at'))->timestamp);

        $draftId = $draft->id;

        $this->travel(2)->days();
        $second = $this->actingAs($user)->putJson(route('form-drafts.update', 'devis.create'), [
            'payload' => $this->payload('seconde version'),
        ]);

        $second->assertOk();

        $this->assertDatabaseCount('form_drafts', 1);
        $draft->refresh();
        $this->assertSame($draftId, $draft->id);
        $this->assertSame($this->payload('seconde version'), $draft->payload);
        $this->assertSame($now->copy()->addDays(9)->timestamp, $draft->expires_at->timestamp);
        $this->assertSame(Carbon::now()->timestamp, $draft->updated_at->timestamp);

        $this->actingAs($user)->getJson(route('form-drafts.show', 'devis.create'))
            ->assertOk()
            ->assertJsonPath('form_key', 'devis.create')
            ->assertJsonPath('payload.notes', 'seconde version')
            ->assertJsonPath('is_expired', false);
    }

    public function test_payload_is_encrypted_at_rest_and_restored_for_the_owner(): void
    {
        $user = $this->user(['create client']);
        $payload = $this->payload('KABONGO-TRES-SENSIBLE-42');

        $this->actingAs($user)->putJson(route('form-drafts.update', 'clients.create'), [
            'payload' => $payload,
        ])->assertOk();

        $raw = DB::table('form_drafts')->value('payload');
        $this->assertIsString($raw);
        $this->assertStringNotContainsString('KABONGO-TRES-SENSIBLE-42', $raw);
        $this->assertStringNotContainsString('clientId', $raw);
        $this->assertNotSame(json_encode($payload), $raw);

        $this->assertSame($payload, FormDraft::firstOrFail()->payload);

        $this->actingAs($user)->getJson(route('form-drafts.show', 'clients.create'))
            ->assertOk()
            ->assertJsonPath('payload.notes', 'KABONGO-TRES-SENSIBLE-42');
    }

    public function test_a_draft_is_strictly_private_to_its_owner(): void
    {
        $owner = $this->user(['create devis']);
        $other = $this->user(['create devis']);

        $ownerPayload = $this->payload('proprietaire');
        $this->actingAs($owner)->putJson(route('form-drafts.update', 'devis.create'), [
            'payload' => $ownerPayload,
        ])->assertOk();

        // Un autre utilisateur ne voit pas le brouillon de son collègue.
        $this->actingAs($other)->getJson(route('form-drafts.show', 'devis.create'))
            ->assertNotFound();

        // Son PUT crée son propre brouillon, sans écraser celui du propriétaire.
        $this->actingAs($other)->putJson(route('form-drafts.update', 'devis.create'), [
            'payload' => $this->payload('collegue'),
        ])->assertOk();

        $this->assertDatabaseCount('form_drafts', 2);
        $this->assertSame($ownerPayload, FormDraft::where('user_id', $owner->id)->firstOrFail()->payload);
        $this->assertSame('collegue', FormDraft::where('user_id', $other->id)->firstOrFail()->payload['notes']);

        // Le DELETE de l'autre utilisateur ne supprime que son brouillon.
        $this->actingAs($other)->deleteJson(route('form-drafts.destroy', 'devis.create'))
            ->assertNoContent();

        $this->assertDatabaseHas('form_drafts', ['user_id' => $owner->id, 'form_key' => 'devis.create']);
        $this->assertDatabaseMissing('form_drafts', ['user_id' => $other->id, 'form_key' => 'devis.create']);

        $this->actingAs($owner)->getJson(route('form-drafts.show', 'devis.create'))
            ->assertOk()
            ->assertJsonPath('payload.notes', 'proprietaire');
    }

    public function test_delete_removes_the_draft_and_is_idempotent(): void
    {
        $user = $this->user(['create devis']);

        $this->actingAs($user)->putJson(route('form-drafts.update', 'devis.create'), [
            'payload' => $this->payload(),
        ])->assertOk();

        $this->actingAs($user)->deleteJson(route('form-drafts.destroy', 'devis.create'))
            ->assertNoContent();

        $this->assertDatabaseCount('form_drafts', 0);

        $this->actingAs($user)->deleteJson(route('form-drafts.destroy', 'devis.create'))
            ->assertNoContent();

        $this->actingAs($user)->getJson(route('form-drafts.show', 'devis.create'))
            ->assertNotFound();
    }

    public function test_invalid_or_oversized_payload_is_rejected_with_422(): void
    {
        $user = $this->user(['create devis']);

        $this->actingAs($user)->putJson(route('form-drafts.update', 'devis.create'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('payload');

        $this->actingAs($user)->putJson(route('form-drafts.update', 'devis.create'), ['payload' => 'texte'])
            ->assertStatus(422);

        $this->actingAs($user)->putJson(route('form-drafts.update', 'devis.create'), ['payload' => 123])
            ->assertStatus(422);

        config(['form-drafts.max_payload_bytes' => 120]);

        $this->actingAs($user)->putJson(route('form-drafts.update', 'devis.create'), [
            'payload' => ['texte' => str_repeat('a', 300)],
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Le brouillon dépasse la taille maximale autorisée.');

        $this->assertDatabaseCount('form_drafts', 0);
    }

    public function test_devis_that_leaves_draft_status_is_refused_and_its_draft_is_deleted_on_read(): void
    {
        $user = $this->user(['edit devis']);
        $devis = $this->makeDevis($this->makeClient());

        $this->actingAs($user)->putJson(route('form-drafts.update', 'devis.edit.'.$devis->id), [
            'payload' => $this->payload(),
        ])->assertOk();

        $devis->update(['status' => 'envoye']);

        $this->actingAs($user)->putJson(route('form-drafts.update', 'devis.edit.'.$devis->id), [
            'payload' => $this->payload(),
        ])->assertStatus(409)
            ->assertJsonPath('message', "Ce formulaire n'est plus modifiable.");

        $this->actingAs($user)->getJson(route('form-drafts.show', 'devis.edit.'.$devis->id))
            ->assertStatus(409);

        $this->assertDatabaseCount('form_drafts', 0);
    }

    public function test_invoice_that_is_no_longer_draft_is_refused(): void
    {
        $user = $this->user(['edit invoice']);
        $invoice = $this->makeInvoice();

        $this->actingAs($user)->putJson(route('form-drafts.update', 'invoices.edit.'.$invoice->id), [
            'payload' => $this->payload(),
        ])->assertOk();

        $invoice->update(['status' => 'payee']);

        $this->actingAs($user)->getJson(route('form-drafts.show', 'invoices.edit.'.$invoice->id))
            ->assertStatus(409);

        $this->assertDatabaseCount('form_drafts', 0);
    }

    public function test_billed_visit_is_refused(): void
    {
        $user = $this->user(['edit visit']);
        $visit = $this->makeVisit();

        $this->actingAs($user)->putJson(route('form-drafts.update', 'visits.edit.'.$visit->id), [
            'payload' => $this->payload(),
        ])->assertOk();

        $this->makeInvoice(['visit_id' => $visit->id]);

        $this->actingAs($user)->putJson(route('form-drafts.update', 'visits.edit.'.$visit->id), [
            'payload' => $this->payload(),
        ])->assertStatus(409);

        $this->actingAs($user)->getJson(route('form-drafts.show', 'visits.edit.'.$visit->id))
            ->assertStatus(409);

        $this->assertDatabaseCount('form_drafts', 0);
    }

    public function test_draft_for_a_deleted_client_is_refused(): void
    {
        $user = $this->user(['edit client']);
        $client = $this->makeClient();

        $this->actingAs($user)->putJson(route('form-drafts.update', 'clients.edit.'.$client->id), [
            'payload' => $this->payload(),
        ])->assertOk();

        $client->delete();

        $this->actingAs($user)->putJson(route('form-drafts.update', 'clients.edit.'.$client->id), [
            'payload' => $this->payload(),
        ])->assertStatus(409);

        $this->actingAs($user)->getJson(route('form-drafts.show', 'clients.edit.'.$client->id))
            ->assertStatus(409);

        $this->assertDatabaseCount('form_drafts', 0);
    }

    public function test_expired_draft_is_hidden_deleted_on_read_and_purged(): void
    {
        $now = Carbon::parse('2026-12-23 10:00:00');
        $this->travelTo($now);

        $user = $this->user(['create devis']);
        $service = app(FormDraftService::class);

        $this->actingAs($user)->putJson(route('form-drafts.update', 'devis.create'), [
            'payload' => $this->payload(),
        ])->assertOk();

        $this->assertNotNull($service->metaFor($user, 'devis.create'));
        $this->assertDatabaseCount('form_drafts', 1);

        $this->travel(8)->days();

        $this->assertNull($service->metaFor($user, 'devis.create'));

        $this->actingAs($user)->getJson(route('form-drafts.show', 'devis.create'))
            ->assertNotFound();

        $this->assertDatabaseCount('form_drafts', 0);
    }

    public function test_purge_command_deletes_expired_drafts_and_keeps_active_ones(): void
    {
        $now = Carbon::parse('2026-12-01 10:00:00');
        $this->travelTo($now);

        $user = $this->user(['create client', 'create devis']);

        $this->actingAs($user)->putJson(route('form-drafts.update', 'clients.create'), [
            'payload' => $this->payload('ancien'),
        ])->assertOk();

        $this->travel(4)->days();

        $this->actingAs($user)->putJson(route('form-drafts.update', 'devis.create'), [
            'payload' => $this->payload('recent'),
        ])->assertOk();

        $this->travel(4)->days();

        $exitCode = Artisan::call('form-drafts:purge');
        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('1', Artisan::output());

        $this->assertDatabaseMissing('form_drafts', ['form_key' => 'clients.create']);
        $this->assertDatabaseHas('form_drafts', ['form_key' => 'devis.create']);
        $this->assertDatabaseCount('form_drafts', 1);
    }

    public function test_purge_command_is_scheduled_daily(): void
    {
        Artisan::call('schedule:list');

        $this->assertStringContainsString('form-drafts:purge', Artisan::output());
    }

    public function test_max_per_user_evicts_the_oldest_active_draft(): void
    {
        $now = Carbon::parse('2026-12-23 10:00:00');
        $this->travelTo($now);
        config(['form-drafts.max_per_user' => 2]);

        $user = $this->user(['create client', 'create devis', 'create invoice']);

        $this->actingAs($user)->putJson(route('form-drafts.update', 'clients.create'), [
            'payload' => $this->payload('le plus ancien'),
        ])->assertOk();

        $this->travel(1)->minutes();

        $this->actingAs($user)->putJson(route('form-drafts.update', 'devis.create'), [
            'payload' => $this->payload('second'),
        ])->assertOk();

        $this->travel(1)->minutes();

        $this->actingAs($user)->putJson(route('form-drafts.update', 'invoices.create'), [
            'payload' => $this->payload('troisieme'),
        ])->assertOk();

        $this->assertDatabaseCount('form_drafts', 2);
        $this->assertDatabaseMissing('form_drafts', ['form_key' => 'clients.create']);
        $this->assertDatabaseHas('form_drafts', ['form_key' => 'devis.create']);
        $this->assertDatabaseHas('form_drafts', ['form_key' => 'invoices.create']);
    }

    public function test_saving_drafts_never_creates_or_modifies_business_records(): void
    {
        $user = $this->user($this->allDraftPermissions());
        $client = $this->makeClient(['name' => 'Nom Original']);
        $clientUpdatedAt = $client->fresh()->updated_at->timestamp;

        $this->assertSame(0, Visit::count());
        $this->assertSame(0, Devis::count());
        $this->assertSame(0, Invoice::count());

        foreach (['visits.create', 'visits.grouped.create', 'devis.create', 'invoices.create', 'clients.create'] as $key) {
            $this->actingAs($user)->putJson(route('form-drafts.update', $key), [
                'payload' => $this->payload('brouillon '.$key),
            ])->assertOk();
        }

        $this->actingAs($user)->putJson(route('form-drafts.update', 'clients.edit.'.$client->id), [
            'payload' => ['clientType' => 'entreprise', 'fields' => ['name' => 'Nom Pirate']],
        ])->assertOk();

        $this->assertSame(0, Visit::count());
        $this->assertSame(0, Devis::count());
        $this->assertSame(0, Invoice::count());
        $this->assertSame(1, Client::count());

        $client->refresh();
        $this->assertSame('Nom Original', $client->name);
        $this->assertSame($clientUpdatedAt, $client->updated_at->timestamp);
    }

    public function test_rate_limit_returns_429_after_120_requests_per_minute(): void
    {
        $user = $this->user(['create client']);

        $first = $this->actingAs($user)->getJson(route('form-drafts.show', 'foo.bar'));
        $this->assertSame(422, $first->status());

        for ($i = 1; $i < 120; $i++) {
            $response = $this->actingAs($user)->getJson(route('form-drafts.show', 'foo.bar'));
            if ($i === 119) {
                $this->assertSame(422, $response->status());
            }
        }

        $this->actingAs($user)->getJson(route('form-drafts.show', 'foo.bar'))
            ->assertStatus(429);
    }

    public function test_retention_and_limits_match_configuration(): void
    {
        $this->assertSame(7, config('form-drafts.retention_days'));
        $this->assertSame(524288, config('form-drafts.max_payload_bytes'));
        $this->assertSame(100, config('form-drafts.max_per_user'));
    }

    public function test_the_nine_scoped_forms_render_the_draft_banner_and_metadata(): void
    {
        $this->seed();

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $client = Client::where('type', 'entreprise')->firstOrFail();
        $visit = Visit::create([
            'client_id' => $client->id,
            'visit_date' => now()->toDateString(),
            'status' => 'realisee',
        ]);
        $devis = $this->makeDevis($client);
        $invoice = Invoice::where('status', 'brouillon')->where('is_statement', false)->firstOrFail();

        $forms = [
            'visits.create' => route('visits.create'),
            'visits.grouped.create' => route('visits.grouped.create'),
            'visits.edit.'.$visit->id => route('visits.edit', $visit),
            'devis.create' => route('devis.create'),
            'devis.edit.'.$devis->id => route('devis.edit', $devis),
            'invoices.create' => route('invoices.create'),
            'invoices.edit.'.$invoice->id => route('invoices.edit', $invoice),
            'clients.create' => route('clients.create'),
            'clients.edit.'.$client->id => route('clients.edit', $client),
        ];

        foreach ($forms as $formKey => $url) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertSee('data-draft-key="'.$formKey.'"', false)
                ->assertSee('data-draft-user="'.$admin->id.'"', false)
                ->assertSee('data-draft-server="0"', false)
                ->assertSee('data-draft-suppress="0"', false)
                ->assertSee('Vous avez une saisie en cours')
                ->assertSee('Reprendre ma saisie')
                ->assertSee('draftBannerOpen')
                ->assertSee('initAutoDraft');
        }
    }

    public function test_active_server_draft_metadata_is_exposed_without_automatic_restore(): void
    {
        $this->seed();

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $marker = 'NE-DOIT-PAS-ETRE-RESTAURE-AUTOMATIQUEMENT';

        $this->actingAs($admin)->putJson(route('form-drafts.update', 'devis.create'), [
            'payload' => $this->payload($marker),
        ])->assertOk();

        $draft = FormDraft::firstOrFail();
        $savedAt = $draft->updated_at->toIso8601String();

        $this->actingAs($admin)->get(route('devis.create'))
            ->assertOk()
            ->assertSee('data-draft-server="1"', false)
            ->assertSee('data-draft-saved-at="'.$savedAt.'"', false)
            ->assertSee('Vous avez une saisie en cours')
            ->assertDontSee($marker);
    }

    public function test_validation_errors_suppress_the_banner_while_keeping_the_draft(): void
    {
        $user = $this->user(['view clients', 'create client']);

        $this->actingAs($user)->putJson(route('form-drafts.update', 'clients.create'), [
            'payload' => $this->payload(),
        ])->assertOk();

        $this->actingAs($user)
            ->from(route('clients.create'))
            ->post(route('clients.store'), ['type' => 'particulier', 'recipient_type' => 'individual'])
            ->assertSessionHasErrors('name');

        // En test, le client HTTP ne reporte pas le cookie de session : on
        // rejoue le sac d'erreurs sérialisé (format JSON de session) pour
        // rendre le formulaire en erreur.
        $this->actingAs($user)
            ->withSession(['errors' => [
                'default' => [
                    'format' => ':message',
                    'messages' => ['name' => ['Le champ nom est obligatoire.']],
                ],
            ]])
            ->get(route('clients.create'))
            ->assertOk()
            ->assertSee('data-draft-suppress="1"', false)
            ->assertSee('data-draft-server="1"', false);

        $this->assertDatabaseHas('form_drafts', [
            'user_id' => $user->id,
            'form_key' => 'clients.create',
        ]);
    }

    public function test_successful_client_store_clears_the_draft_and_flashes_cleanup(): void
    {
        $user = $this->user(['view clients', 'create client']);

        $this->actingAs($user)->putJson(route('form-drafts.update', 'clients.create'), [
            'payload' => $this->payload(),
        ])->assertOk();

        $response = $this->actingAs($user)->post(route('clients.store'), [
            'type' => 'particulier',
            'recipient_type' => 'individual',
            'name' => 'Client Créé Depuis Brouillon',
        ]);

        $response->assertRedirect(route('clients.index'))
            ->assertSessionHas('draft_cleared', 'clients.create');

        $this->assertDatabaseMissing('form_drafts', [
            'user_id' => $user->id,
            'form_key' => 'clients.create',
        ]);

        $this->assertDatabaseHas('clients', ['name' => 'Client Créé Depuis Brouillon']);

        // Le layout inclut le script de nettoyage de la copie locale sur la redirection.
        $this->actingAs($user)->get(route('clients.index'))
            ->assertOk()
            ->assertSee('localStorage.removeItem', false)
            ->assertSee('clients.create');
    }

    public function test_successful_client_update_clears_the_edit_draft(): void
    {
        $user = $this->user(['view clients', 'edit client']);
        $client = $this->makeClient(['name' => 'Avant Modification']);

        $key = 'clients.edit.'.$client->id;

        $this->actingAs($user)->putJson(route('form-drafts.update', $key), [
            'payload' => $this->payload(),
        ])->assertOk();

        $response = $this->actingAs($user)->put(route('clients.update', $client), [
            'type' => 'particulier',
            'recipient_type' => 'individual',
            'name' => 'Après Modification',
        ]);

        $response->assertRedirect(route('clients.show', $client))
            ->assertSessionHas('draft_cleared', $key);

        $this->assertSame('Après Modification', $client->fresh()->name);
        $this->assertDatabaseMissing('form_drafts', [
            'user_id' => $user->id,
            'form_key' => $key,
        ]);
    }

    public function test_failed_update_keeps_the_edit_draft(): void
    {
        $user = $this->user(['view clients', 'edit client']);
        $client = $this->makeClient();
        $key = 'clients.edit.'.$client->id;

        $this->actingAs($user)->putJson(route('form-drafts.update', $key), [
            'payload' => $this->payload(),
        ])->assertOk();

        $this->actingAs($user)
            ->from(route('clients.edit', $client))
            ->put(route('clients.update', $client), ['type' => 'particulier', 'recipient_type' => 'individual'])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseHas('form_drafts', [
            'user_id' => $user->id,
            'form_key' => $key,
        ]);
    }
}
