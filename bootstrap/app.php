<?php

use App\Http\Middleware\PermissionMiddleware;
use App\Http\Middleware\RoleMiddleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Session expirée ou cookie invalide : retour clair vers la connexion.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            $message = 'Votre session a expiré. Veuillez vous reconnecter.';
            $wantsJson = $request->expectsJson() || $request->is('api/*');

            if ($wantsJson) {
                return response()->json(['message' => $message], 401);
            }

            if ($request->isMethod('GET')) {
                return redirect()->guest(route('login'))->with('status', $message);
            }

            return redirect()->route('login')->with('status', $message);
        });

        // Jeton CSRF expiré (formulaire soumis après expiration de la session).
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null;
            }

            $message = 'Votre session a expiré. Veuillez vous reconnecter.';

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => $message], 419);
            }

            return redirect()->route('login')->with('status', $message);
        });
    })->create();
