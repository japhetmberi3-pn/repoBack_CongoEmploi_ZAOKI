<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Bloque les comptes suspendus, verrouillés ou bloqués, même s'ils possèdent un jeton valide. */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isActive()) {
            $user->currentAccessToken()?->delete();

            return response()->json([
                'message' => match (true) {
                    $user->isBlocked() => 'Compte bloqué après trop de tentatives de connexion. Utilisez « Mot de passe oublié » pour le débloquer.',
                    $user->isLocked() => 'Compte temporairement verrouillé. Réessayez dans une minute.',
                    default => 'Votre compte est suspendu. Contactez le support.',
                },
            ], 403);
        }

        return $next($request);
    }
}
