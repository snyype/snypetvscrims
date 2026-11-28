<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Map;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class GameController extends Controller
{
    public function show(Request $request): View
    {
        $game = Game::current();
        $game?->load(['teamA.players', 'teamB.players', 'tossWinner', 'vetoStarter', 'winner', 'vetoes.map', 'vetoes.team', 'stats.user']);

        $user = $request->user()->load('team');
        $step = $game?->nextStep();

        return view('game.show', [
            'game' => $game,
            'user' => $user,
            'step' => $step,
            'myTurn' => $step && $user->isCaptain() && $step['team_id'] === $user->team_id,
            'remaining' => $game && $game->status === 'veto' ? $game->remainingMaps() : collect(),
        ]);
    }

    public function veto(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate(['map_id' => ['required', Rule::exists('maps', 'id')]]);
        $user = $request->user();

        if (! $user->isCaptain() || ! $game->involves($user->team_id)) {
            return back()->with('error', 'Only team captains can ban or pick maps.');
        }

        try {
            $game->applyVeto(Map::findOrFail($data['map_id']), $user->team_id, $user);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }

    /** Lightweight poll endpoint so open pages refresh when the veto moves on. */
    public function state(Request $request): JsonResponse
    {
        $game = $request->filled('game') ? Game::find($request->integer('game')) : Game::current();

        return response()->json(['id' => $game?->id, 'stamp' => $game?->stamp()]);
    }
}
