<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Header search: players and games (titles + hosted games). Public; only shows what's already public. */
class SearchController extends Controller
{
    public function __invoke(Request $request): View
    {
        $q = trim(mb_substr((string) $request->query('q', ''), 0, 60));
        // "%" and "_" are searched literally ("!" is the escape character: same on MySQL and SQLite).
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
        $match = fn ($query, string $column) => $query->whereRaw("{$column} like ? escape '!'", [$like]);

        $results = ['players' => collect(), 'games' => collect(), 'titles' => collect()];
        if (mb_strlen($q) >= 2) {
            $results = [
                'players' => $match(User::query(), 'name')->orderBy('name')->take(20)->get(['id', 'name', 'avatar']),
                // Only games that are public (teams made).
                'games' => Game::withTeams()->with(['gameTitle', 'teamA', 'teamB', 'winner'])
                    ->where(fn ($w) => $match($w, 'title')
                        ->orWhereHas('teamA', fn ($t) => $match($t, 'name'))
                        ->orWhereHas('teamB', fn ($t) => $match($t, 'name')))
                    ->latest('id')->take(20)->get(),
                'titles' => GameTitle::where(fn ($w) => $match($w, 'name')->orWhereRaw("short like ? escape '!'", [$like]))->orderBy('name')->get(),
            ];
        }

        return view('search', ['q' => $q] + $results);
    }
}
