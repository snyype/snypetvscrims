<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * role:admin  -> admins only
 * role:staff  -> admins + moderators
 * role:player -> logged-in users who are on a team
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();

        $allowed = match ($role) {
            'admin' => (bool) $user?->is_admin,
            'staff' => (bool) $user?->isStaff(),
            'player' => $user?->team_id !== null,
            default => false,
        };

        if (! $allowed) {
            $message = $role === 'player'
                ? 'You need to be on a team to open the game page. Ask an admin to add you to a team.'
                : 'You do not have access to that page.';

            return redirect()->route('home')->with('error', $message);
        }

        return $next($request);
    }
}
