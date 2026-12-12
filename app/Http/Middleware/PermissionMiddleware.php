<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;

class PermissionMiddleware
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        // Chaque paramètre peut contenir plusieurs permissions séparées par « | » :
        // l'utilisateur doit alors en posséder au moins une.
        $allowed = $user && collect($permissions)->every(
            fn (string $permission) => $user->hasAnyPermission(explode('|', $permission))
        );

        if (! $allowed) {
            throw UnauthorizedException::forPermissions($permissions);
        }

        return $next($request);
    }
}
