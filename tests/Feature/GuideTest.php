<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Guide d'utilisation intégré : accessible à tout utilisateur connecté.
 */
class GuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('guide.index'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_without_permission_can_read_the_guide(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('guide.index'));

        $response->assertOk()
            ->assertSee("Guide d'utilisation")
            ->assertSee('Bienvenue dans votre espace 4M Santé')
            ->assertSee('id="demarrer"', false)
            ->assertSee('id="factures"', false)
            ->assertSee('id="sfec"', false)
            ->assertSee('id="administration"', false)
            ->assertSee('img/guide/02-tableau-de-bord.png')
            ->assertSee('img/guide/24-facture-periodique.png')
            ->assertSee('guide-signature-top', false)
            ->assertSee('guide-signature-end', false)
            ->assertSee('https://topinfocongo.com/', false)
            ->assertSee('TOP INFO');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Guide d\'utilisation');
    }
}
