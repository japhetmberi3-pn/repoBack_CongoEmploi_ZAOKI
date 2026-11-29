<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Bloque les comptes suspendus ou verrouillés, même s'ils possèdent un jeton valide. */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isActive()) {
            $user->currentAccessToken()?->delete();

            return response()->json([
                'message' => $user->isLocked()
                    ? 'Compte temporairement verrouillé. Réessayez plus tard.'
                    : 'Votre compte est suspendu. Contactez le support.',
            ], 403);
        }

        return $next($request);
    }
}
