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
        $data = $this->liveData($request);

        return view('game.show', $data + [
            'liveHash' => md5(view('game._live', $data)->render()),
        ]);
    }

    /** The live part of /game as HTML, polled every 3 seconds. Returns {unchanged:true} when nothing moved. */
    public function live(Request $request): JsonResponse
    {
        Game::resolveDueCheckins();

        $data = $this->liveData($request);
        $html = view('game._live', $data)->render();
        $hash = md5($html);
        $status = $data['game']?->status;

        return response()->json(
            $request->query('hash') === $hash
                ? ['unchanged' => true, 'hash' => $hash, 'status' => $status]
                : ['hash' => $hash, 'html' => $html, 'status' => $status]
        )->header('Cache-Control', 'no-store');
    }

    private function liveData(Request $request): array
    {
        $game = Game::current();
        $game?->load(['gameTitle', 'streams', 'forfeitTeam', 'teamA.players', 'teamB.players', 'tossWinner', 'vetoStarter', 'winner', 'vetoes.map', 'vetoes.team', 'stats.user']);

        $user = $request->user()->load('team');
        $step = $game?->nextStep();

        return [
            'game' => $game,
            'user' => $user,
            'step' => $step,
            'myTurn' => $step && $user->isCaptain() && $step['team_id'] === $user->team_id,
            'remaining' => $game && $game->status === 'veto' ? $game->remainingMaps() : collect(),
        ];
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

    /** Captains can rename their own team. */
    public function renameTeam(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->isCaptain()) {
            return back()->with('error', 'Only the team captain can rename the team.');
        }

        $team = $user->team;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('teams', 'name')->ignore($team->id)],
        ]);

        $team->update(['name' => trim($data['name'])]);
        Game::current()?->touch(); // nudges open pages to refresh

        return back()->with('status', "Your team is now called {$team->name}.");
    }
}
