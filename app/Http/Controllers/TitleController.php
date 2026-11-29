<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use App\Support\Leaderboard;
use Illuminate\View\View;

/** Public page per game title: what's happening + leaderboard. */
class TitleController extends Controller
{
    public function show(Request $request, GameTitle $title): View
    {
        $with = ['teamA', 'teamB', 'winner', 'streams', 'vetoes.map', 'gameTitle'];
        // ?season=2 shows an ended season's board; anything else shows the current one.
        $season = $request->integer('season');
        $season = $season >= 1 && $season <= $title->season ? $season : $title->season;

        return view('titles.show', [
            'season' => $season,
            'seasons' => range($title->season, 1),
            'title' => $title,
            'happening' => $title->games()->with($with)->whereNot('status', 'finished')
                ->orderByRaw('scheduled_at IS NULL')->orderBy('scheduled_at')->latest('id')->get(),
            'results' => $title->games()->with($with)->where('status', 'finished')
                ->latest('finished_at')->take(10)->get(),
            'leaderboard' => Leaderboard::forTitle($title, null, $season),
        ]);
    }

    /** Every finished game for this title, newest first, filterable by winner and month. */
    public function history(Request $request, GameTitle $title): View
    {
        $filters = $request->validate([
            'team' => ['nullable', 'integer'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        $finished = $title->games()->where('status', 'finished');

        // Months that actually have results, for the filter dropdown.
        $months = (clone $finished)->whereNotNull('finished_at')->pluck('finished_at')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m'))->unique()->sortDesc()->values();

        $games = (clone $finished)
            ->with(['teamA', 'teamB', 'winner', 'forfeitTeam', 'streams', 'vetoes.map', 'gameTitle'])
            ->when($filters['team'] ?? null, fn ($q, $team) => $q->where('winner_id', $team))
            ->when($filters['month'] ?? null, function ($q, $month) {
                $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
                $q->whereBetween('finished_at', [$start, $start->copy()->endOfMonth()]);
            })
            ->orderByDesc('finished_at')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return view('titles.history', [
            'title' => $title,
            'games' => $games,
            // Teams that have won a game of this title (each game has its own teams).
            'teams' => Team::whereIn('id', (clone $finished)->whereNotNull('winner_id')->pluck('winner_id'))->orderBy('name')->get(),
            'months' => $months,
            'filters' => $filters,
        ]);
    }
}
