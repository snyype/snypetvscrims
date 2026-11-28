<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Map;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class ModController extends Controller
{
    public function index(): View
    {
        return view('mod.index', [
            'games' => Game::with(['teamA', 'teamB', 'winner'])->latest('id')->get(),
            'teams' => Team::with(['players', 'captain'])->get(),
            'mapCount' => Map::active()->count(),
        ]);
    }

    public function storeGame(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'best_of' => ['required', Rule::in([1, 3])],
        ]);

        $teams = Team::orderBy('id')->take(2)->pluck('id');
        if ($teams->count() < 2) {
            return back()->with('error', 'Two teams are needed to create a game.');
        }

        $game = Game::create($data + ['team_a_id' => $teams[0], 'team_b_id' => $teams[1]]);

        return redirect()->route('mod.games.show', $game)->with('status', 'Game created. Run the toss next.');
    }

    public function show(Game $game): View
    {
        $game->load(['teamA.players', 'teamB.players', 'teamA.captain', 'teamB.captain', 'tossWinner', 'vetoStarter', 'winner', 'vetoes.map', 'vetoes.team', 'stats']);

        return view('mod.game', [
            'game' => $game,
            'step' => $game->nextStep(),
            'remaining' => $game->status === 'veto' || $game->status === 'setup' ? $game->remainingMaps() : collect(),
            'allMaps' => Map::active()->get(),
            'stats' => $game->stats->keyBy('user_id'),
        ]);
    }

    public function destroyGame(Game $game): RedirectResponse
    {
        $game->delete();

        return redirect()->route('mod.index')->with('status', 'Game deleted.');
    }

    /** Coin toss: random team wins and (by default) starts the veto. */
    public function toss(Game $game): RedirectResponse
    {
        abort_unless($game->status === 'setup', 422, 'The toss can only be done before the veto starts.');

        $winner = random_int(0, 1) ? $game->team_a_id : $game->team_b_id;
        $game->update(['toss_winner_id' => $winner, 'veto_starter_id' => $winner]);

        return back()->with('status', $game->tossWinner->name.' won the toss!');
    }

    /** Toss winner's choice: start the veto themselves or hand first ban to the opponent. */
    public function setStarter(Request $request, Game $game): RedirectResponse
    {
        abort_unless($game->status === 'setup', 422);
        $data = $request->validate(['veto_starter_id' => ['required', Rule::in([$game->team_a_id, $game->team_b_id])]]);
        $game->update($data);

        return back()->with('status', 'Veto starter updated.');
    }

    public function startVeto(Game $game): RedirectResponse
    {
        abort_unless($game->status === 'setup', 422);

        $pool = Map::active()->count();
        $min = (int) $game->best_of === 3 ? 3 : 2;

        if ($pool < $min) {
            return back()->with('error', "At least {$min} active maps are needed for a BO{$game->best_of} veto.");
        }
        if (! $game->veto_starter_id) {
            return back()->with('error', 'Run the toss (or choose who starts) first.');
        }

        $game->vetoes()->delete();
        $game->update(['status' => 'veto', 'map_pool_size' => $pool]);

        return back()->with('status', 'Map veto is open. Captains can ban/pick on /game.');
    }

    /** Moderator acts on behalf of the team whose turn it is. */
    public function veto(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate(['map_id' => ['required', Rule::exists('maps', 'id')]]);
        $step = $game->load('vetoes')->nextStep();

        try {
            $game->applyVeto(Map::findOrFail($data['map_id']), $step['team_id'] ?? 0, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }

    /** Random map select: perform the current veto step with a random remaining map. */
    public function randomVeto(Request $request, Game $game): RedirectResponse
    {
        $step = $game->load('vetoes')->nextStep();
        $map = $game->remainingMaps()->shuffle()->first();

        if (! $step || ! $map) {
            return back()->with('error', 'The veto is not open.');
        }

        try {
            $game->applyVeto($map, $step['team_id'] ?? 0, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Random: {$map->name}.");
    }

    /** Skip the veto and pick the map(s) directly. */
    public function setMap(Request $request, Game $game): RedirectResponse
    {
        abort_if($game->status === 'finished', 422);
        $data = $request->validate([
            'map_id' => ['nullable', Rule::exists('maps', 'id')],
            'random' => ['sometimes', 'boolean'],
        ]);

        $map = $request->boolean('random') || empty($data['map_id'])
            ? Map::active()->inRandomOrder()->first()
            : Map::findOrFail($data['map_id']);

        if (! $map) {
            return back()->with('error', 'No active maps. Add some in /admin.');
        }

        $game->vetoes()->delete();
        $game->vetoes()->create(['map_id' => $map->id, 'action' => 'decider', 'position' => 1]);
        $game->update(['status' => 'live', 'map_pool_size' => null]);

        return back()->with('status', "Map set to {$map->name}. Game is live.");
    }

    public function resetVeto(Game $game): RedirectResponse
    {
        abort_if($game->status === 'finished', 422);
        $game->vetoes()->delete();
        $game->update(['status' => 'setup', 'map_pool_size' => null]);

        return back()->with('status', 'Veto reset.');
    }

    public function updateScores(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate([
            'rounds' => ['array'],
            'rounds.*.a' => ['nullable', 'integer', 'min:0', 'max:99'],
            'rounds.*.b' => ['nullable', 'integer', 'min:0', 'max:99'],
            'stats' => ['array'],
            'stats.*.kills' => ['nullable', 'integer', 'min:0', 'max:999'],
            'stats.*.deaths' => ['nullable', 'integer', 'min:0', 'max:999'],
            'stats.*.assists' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        foreach ($data['rounds'] ?? [] as $gameMapId => $r) {
            $game->vetoes()->whereKey($gameMapId)->whereIn('action', ['pick', 'decider'])
                ->update(['team_a_rounds' => $r['a'] ?? null, 'team_b_rounds' => $r['b'] ?? null]);
        }

        $players = User::whereIn('team_id', [$game->team_a_id, $game->team_b_id])->pluck('team_id', 'id');
        foreach ($data['stats'] ?? [] as $userId => $s) {
            if (! $players->has($userId)) {
                continue;
            }
            $game->stats()->updateOrCreate(['user_id' => $userId], [
                'team_id' => $players[$userId],
                'kills' => (int) ($s['kills'] ?? 0),
                'deaths' => (int) ($s['deaths'] ?? 0),
                'assists' => (int) ($s['assists'] ?? 0),
            ]);
        }

        $game->touch();

        return back()->with('status', 'Scores saved.');
    }

    public function setWinner(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate(['winner_id' => ['nullable', Rule::in([$game->team_a_id, $game->team_b_id])]]);

        $game->update(empty($data['winner_id'])
            ? ['winner_id' => null, 'status' => $game->vetoes()->exists() ? 'live' : 'setup', 'finished_at' => null]
            : ['winner_id' => $data['winner_id'], 'status' => 'finished', 'finished_at' => now()]);

        return back()->with('status', $game->winner ? $game->winner->name.' wins!' : 'Winner cleared.');
    }

    public function setCaptain(Request $request, Team $team): RedirectResponse
    {
        $data = $request->validate([
            'captain_id' => ['nullable', Rule::exists('users', 'id')->where('team_id', $team->id)],
        ]);

        $team->update(['captain_id' => $data['captain_id'] ?? null]);

        return back()->with('status', $team->captain ? "{$team->captain->name} is captain of {$team->name}." : "{$team->name} has no captain now.");
    }
}
