<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cohérence des listes et onglets (factures, visites, clients, encaissements,
 * devis, catalogue, tableaux de bord).
 */
class UiTabsConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::where('email', 'admin@example.com')->firstOrFail();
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

    public function test_invoices_index_has_no_duplicate_draft_tab_and_reset_keeps_category(): void
    {
        $this->seed();

        $this->actingAs($this->admin())
            ->get(route('invoices.index', ['status' => 'brouillon']))
            ->assertOk()
            ->assertSee('value="brouillon"', false)
            ->assertDontSee('À émettre')
            ->assertDontSee('onchange="this.form.submit()"', false);

        $this->actingAs($this->admin())
            ->get(route('invoices.index', ['overdue' => 1, 'search' => 'ZORRO']))
            ->assertOk()
            ->assertSee('Réinitialiser')
            ->assertSee(e(route('invoices.index', ['overdue' => 1])), false);

        $this->actingAs($this->admin())
            ->get(route('invoices.index', ['overdue' => 1]))
            ->assertOk()
            ->assertDontSee('Réinitialiser');
    }

    public function test_visits_index_removes_duplicate_quick_filters_and_keeps_client(): void
    {
        $this->seed();
        $client = $this->client('VISITE CLIENT');

        $this->actingAs($this->admin())
            ->get(route('visits.index', ['client_id' => $client->id, 'status' => 'realisee']))
            ->assertOk()
            ->assertDontSee('Filtres rapides')
            ->assertDontSee('onchange="this.form.submit()"', false)
            ->assertSee('name="client_id" value="'.$client->id.'"', false)
            ->assertSee('placeholder="Du jj/mm/aaaa"', false)
            ->assertSee('placeholder="Au jj/mm/aaaa"', false)
            ->assertSee('Réinitialiser')
            ->assertSee(e(route('visits.index', ['client_id' => $client->id])), false);
    }

    public function test_clients_index_uses_accessible_type_links_and_keeps_search(): void
    {
        $this->seed();
        $this->client('CLIENT RECHERCHE', 'entreprise');

        $this->actingAs($this->admin())
            ->get(route('clients.index', ['type' => 'entreprise', 'search' => 'RECHERCHE']))
            ->assertOk()
            ->assertSee('aria-label="Types de clients"', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('Identification fiscale')
            ->assertDontSee('ID. Fiscale')
            ->assertSee(e(route('clients.index', ['type' => 'particulier', 'search' => 'RECHERCHE'])), false);
    }

    public function test_client_page_tabs_have_aria_roles_and_depend_on_type(): void
    {
        $this->seed();

        $particulier = $this->client('PARTICULIER TEST');
        $particulier->update(['contact_name' => 'Jean Contact']);

        $this->actingAs($this->admin())
            ->get(route('clients.show', $particulier))
            ->assertOk()
            ->assertSee('role="tablist"', false)
            ->assertSee('role="tabpanel"', false)
            ->assertSee('id="tab-contracts"', false)
            ->assertDontSee('id="tab-agents"', false)
            ->assertDontSee('id="tab-sites"', false)
            ->assertSee('>Coordonnées</h3>', false)
            ->assertSee('>Personne de contact</h3>', false)
            ->assertDontSee('>Contact</h3>', false);

        $entreprise = $this->client('ENTREPRISE TEST', 'entreprise');
        $this->actingAs($this->admin())
            ->get(route('clients.show', $entreprise))
            ->assertOk()
            ->assertSee('id="tab-agents"', false)
            ->assertSee('id="tab-sites"', false)
            ->assertSee('id="tab-contracts"', false);

        $assureur = $this->client('ASSUREUR TEST', 'assureur');
        $this->actingAs($this->admin())
            ->get(route('clients.show', $assureur))
            ->assertOk()
            ->assertDontSee('id="tab-agents"', false)
            ->assertDontSee('id="tab-sites"', false)
            ->assertDontSee('id="tab-contracts"', false);
    }

    public function test_payments_index_clarifies_status_filter_and_uses_shared_flash(): void
    {
        $this->seed();

        $this->actingAs($this->admin())
            ->get(route('payments.index'))
            ->assertOk()
            ->assertSee('aria-label="Statut de la facture"', false)
            ->assertSee('Tous les statuts de facture')
            ->assertSee('placeholder="Du jj/mm/aaaa"', false)
            ->assertSee('placeholder="Au jj/mm/aaaa"', false)
            ->assertDontSee('onchange="this.form.submit()"', false)
            ->assertDontSee('bg-green-100 border border-green-400', false)
            ->assertDontSee('Restes à payer');
    }

    public function test_devis_index_preserves_status_while_filtering(): void
    {
        $this->seed();

        $this->actingAs($this->admin())
            ->get(route('devis.index', ['status' => 'envoye', 'search' => 'DEV']))
            ->assertOk()
            ->assertSee('aria-label="Statuts des devis"', false)
            ->assertSee('name="status" value="envoye"', false)
            ->assertSee('Réinitialiser')
            ->assertViewHas('statusCounts', fn ($counts) => $counts->every(fn ($count) => is_int($count)))
            ->assertDontSee('onchange="this.form.submit()"', false);
    }

    public function test_services_index_groups_pills_and_reset_keeps_group(): void
    {
        $this->seed();

        $this->actingAs($this->admin())
            ->get(route('services.index', ['group' => 'alimentaire', 'search' => 'XXX']))
            ->assertOk()
            ->assertSee("aria-label=\"Groupes d'examens\"", false)
            ->assertSee('name="group" value="alimentaire"', false)
            ->assertSee('Réinitialiser')
            ->assertSee(e(route('services.index', ['group' => 'alimentaire'])), false)
            ->assertDontSee('onchange="this.form.submit()"', false);
    }

    public function test_dashboard_labels_total_revenue_with_its_period(): void
    {
        $this->seed();

        $this->actingAs($this->admin())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee("Chiffre d'affaires cumulé", false)
            ->assertDontSee("Chiffre d'affaires total", false);
    }
}
