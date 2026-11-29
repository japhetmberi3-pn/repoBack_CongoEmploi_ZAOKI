<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage : ->middleware('permission:jobs.moderate') */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        foreach ($permissions as $permission) {
            if (! $user?->hasPermission($permission)) {
                return response()->json(['message' => "Permission requise : $permission."], 403);
            }
        }

        return $next($request);
    }
}
