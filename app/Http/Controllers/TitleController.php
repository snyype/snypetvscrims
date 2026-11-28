<?php

namespace App\Http\Controllers;

use App\Models\GameTitle;
use App\Support\Leaderboard;
use Illuminate\View\View;

/** Public page per game title: what's happening + leaderboard. */
class TitleController extends Controller
{
    public function show(GameTitle $title): View
    {
        $with = ['teamA', 'teamB', 'winner', 'streams', 'vetoes.map', 'gameTitle'];

        return view('titles.show', [
            'title' => $title,
            'happening' => $title->games()->with($with)->whereNot('status', 'finished')
                ->orderByRaw('scheduled_at IS NULL')->orderBy('scheduled_at')->latest('id')->get(),
            'results' => $title->games()->with($with)->where('status', 'finished')
                ->latest('finished_at')->take(10)->get(),
            'leaderboard' => Leaderboard::forTitle($title),
        ]);
    }
}
