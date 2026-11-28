<?php

namespace App\Http\Middleware;

use App\Models\Game;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies check-in deadlines (disqualifications) without needing a cron job:
 * any page view or the 3-second page poll resolves games whose time is up.
 */
class ResolveCheckins
{
    public function handle(Request $request, Closure $next): Response
    {
        // At most once every few seconds across all requests.
        if (Cache::add('scrims:resolve-checkins', true, 3)) {
            Game::resolveDueCheckins();
        }

        return $next($request);
    }
}
