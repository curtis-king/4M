<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Tests\TestCase;

class SessionExpirationTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_session_redirects_to_login_with_message(): void
    {
        $response = $this->followingRedirects()->get(route('invoices.statement.create'));

        $response->assertOk();
        $response->assertSee('Votre session a expiré');
    }

    public function test_intended_url_is_preserved_for_get_requests(): void
    {
        $this->get(route('invoices.index'))->assertRedirect(route('login'));

        $this->assertSame(route('invoices.index'), session('url.intended'));
    }

    public function test_user_is_redirected_to_intended_url_after_login(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('password'),
        ]);

        $this->get(route('invoices.index'))->assertRedirect(route('login'));

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('invoices.index'));
    }

    public function test_ajax_request_receives_json_401(): void
    {
        $response = $this->getJson(route('invoices.statement.options'));

        $response->assertUnauthorized();
        $response->assertJson([
            'message' => 'Votre session a expiré. Veuillez vous reconnecter.',
        ]);
    }

    public function test_expired_csrf_token_redirects_to_login(): void
    {
        $request = Request::create('/invoices', 'POST');
        $session = app('session.store');
        $session->start();
        $request->setLaravelSession($session);

        $response = app(ExceptionHandler::class)
            ->render($request, new TokenMismatchException);

        $this->assertTrue($response->isRedirect(route('login')));
    }
}
