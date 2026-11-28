<?php

namespace App\Http\Controllers;

use App\Models\Game;
use Illuminate\View\View;

/** Public detail page for one game: result, pick/ban, round scores and K/D/A. */
class MatchController extends Controller
{
    public function show(Game $game): View
    {
        $game->load([
            'gameTitle', 'teamA', 'teamB', 'winner', 'forfeitTeam', 'tossWinner', 'vetoStarter',
            'streams', 'vetoes.map', 'vetoes.team', 'stats.user',
        ]);

        // K/D/A grouped by the team the player played for in this game, best first.
        $statsByTeam = $game->stats
            ->sortByDesc(fn ($s) => [$s->points ?? -1, $s->kills])
            ->groupBy('team_id');

        return view('matches.show', [
            'game' => $game,
            'statsByTeam' => $statsByTeam,
            'wins' => $game->mapWins(),
        ]);
    }
}
