<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameTitle;
use App\Support\MatchCard;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Public detail page for one game: result, pick/ban, round scores and K/D/A. */
class MatchController extends Controller
{
    /** All games: live & upcoming first, then results. ?status=upcoming|finished, ?title=slug. */
    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ['upcoming', 'finished'], true) ? $request->query('status') : null;
        $title = GameTitle::where('slug', $request->query('title'))->first();
        $with = ['gameTitle', 'streams', 'teamA', 'teamB', 'winner', 'vetoes.map'];

        $base = fn () => Game::withTeams()->with($with)->when($title, fn ($q) => $q->where('game_title_id', $title->id));

        return view('matches.index', [
            'status' => $status,
            'title' => $title,
            'titles' => GameTitle::orderByDesc('is_default')->orderBy('name')->get(),
            'upcoming' => $status === 'finished' ? collect() : $base()->where('status', '!=', 'finished')
                ->orderByRaw("case when status = 'live' then 0 when status = 'veto' then 1 else 2 end")
                ->orderByRaw('scheduled_at is null')->orderBy('scheduled_at')->orderBy('id')->get(),
            'finished' => $status === 'upcoming' ? null : $base()->where('status', 'finished')
                ->orderByDesc('finished_at')->orderByDesc('id')->paginate(12)->withQueryString(),
        ]);
    }

    /** The preview image shown when a match link is shared (1200×630 PNG). */
    public function card(Game $game): BinaryFileResponse
    {
        abort_unless($game->hasTeams(), 404);

        return response()->file(MatchCard::path($game), [
            'Content-Type' => 'image/png',
            // The URL carries ?v=<version>, so a changed card gets a new URL; old ones can be cached.
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function show(Game $game): View
    {
        abort_unless($game->hasTeams(), 404); // still being set up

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
