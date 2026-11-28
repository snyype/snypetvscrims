<?php

namespace App\Http\Middleware;

use App\Models\Game;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Toss, veto, check-in, scores…: only once the game's two teams exist. */
class EnsureGameHasTeams
{
    public function handle(Request $request, Closure $next): Response
    {
        $game = $request->route('game');

        if ($game instanceof Game && ! $game->hasTeams()) {
            return redirect()->route('mod.games.show', $game)->withFragment('teams')
                ->with('error', 'Create the two teams for this game first.');
        }

        return $next($request);
    }
}
