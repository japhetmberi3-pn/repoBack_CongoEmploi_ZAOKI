<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active' => EnsureAccountIsActive::class,
            'role' => RequireRole::class,
            'permission' => RequirePermission::class,
        ]);

        $middleware->api(append: [SecurityHeaders::class]);

        // Limite globale de l'API (limiteur « api » : 120 requêtes/min par utilisateur ou par IP).
        // Indispensable : sans elle, une rafale de requêtes peut saturer PHP et MySQL.
        $middleware->throttleApi();

        // Le frontend Next (proxy /bff, même machine) transmet l'IP réelle du visiteur dans X-Forwarded-For.
        // Seuls les appels venant de la machine locale sont crus : l'API ne doit pas être exposée directement sur Internet.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        // Pas de redirection vers une page de connexion : c'est une API
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Réponses JSON cohérentes et en français, sans fuite d'informations internes
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Authentification requise.'], 401);
            }
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                $message = $e->getMessage();

                return response()->json([
                    'message' => $message && ! str_starts_with($message, 'This action') ? $message : 'Action non autorisée.',
                ], 403);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                $message = $e->getPrevious() instanceof ModelNotFoundException || ! $e->getMessage()
                    ? 'Ressource introuvable.'
                    : $e->getMessage();

                return response()->json(['message' => $message], 404);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Trop de requêtes. Réessayez dans quelques instants.'], 429, $e->getHeaders());
            }
        });
    })->create();
