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

    public function test_guide_explains_the_certified_invoicing_obligation(): void
    {
        $html = $this->actingAs(User::factory()->create())->get(route('guide.index'))->assertOk()
            ->assertSee('id="comprendre-sfec"', false)
            ->assertSee('50&nbsp;000&nbsp;000&nbsp;FCFA', false)
            ->assertSee('31 octobre 2026')
            ->assertSee('Exigez votre facture électronique certifiée')
            ->assertSee('https://sfec.gouv.cg/faq', false)
            ->getContent();

        $this->assertDoesNotMatchRegularExpression('/\b(la|une) SFEC\b/iu', strip_tags($html));
    }

    public function test_guide_summary_numbering_and_images_are_consistent(): void
    {
        $html = $this->actingAs(User::factory()->create())->get(route('guide.index'))->getContent();

        preg_match_all('/<a href="#([a-z-]+)"><span>(\d+)<\/span>/', $html, $toc, PREG_SET_ORDER);
        preg_match_all('/<section id="([a-z-]+)".*?guide-num">(\d+)</s', $html, $sections, PREG_SET_ORDER);
        $pairs = fn (array $matches): array => array_map(fn (array $m): array => [$m[1], (int) $m[2]], $matches);

        $this->assertCount(14, $toc);
        $this->assertSame($pairs($sections), $pairs($toc));
        $this->assertSame(range(1, 14), array_column($pairs($toc), 1));

        preg_match_all('/img\/guide\/([\w-]+\.png)/', $html, $images);
        foreach (array_unique($images[1]) as $image) {
            $this->assertFileExists(public_path('img/guide/'.$image));
        }
    }

    public function test_guide_is_a_book_with_one_sheet_per_section(): void
    {
        $html = $this->actingAs(User::factory()->create())->get(route('guide.index'))->assertOk()
            ->assertSee('aria-label="Feuilleter le guide"', false)
            ->getContent();

        $book = substr($html, strpos($html, 'id="guide-book"'), strpos($html, 'id="guide-pager"') - strpos($html, 'id="guide-book"'));

        $this->assertSame(14, substr_count($book, 'class="guide-card"'));
        // Sans JavaScript, aucune feuille ne doit être masquée.
        $this->assertStringNotContainsString(' hidden', $book);
    }
}
