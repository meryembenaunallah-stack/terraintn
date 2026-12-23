<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOwnerOnboardingComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('api.owner.onboarding.*') || $request->is('api/v1/owner/onboarding*')) {
            return $next($request);
        }

        if ($request->user()?->isOwner() && $request->user()->onboarding_completed_at === null) {
            return response()->json(['message' => 'onboarding_required'], 403);
        }

        return $next($request);
    }
}
