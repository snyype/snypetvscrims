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
    /** Seats in the lobby (5-a-side for CS2, Valorant and Dota 2). Teams with subs show everyone. */
    public const LOBBY_SIZE = 5;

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
        // The game this player is in (several can run at once); staff without a team see the featured one.
        $game = \App\Support\CurrentGame::gameFor($request->user()->id) ?? Game::current();
        $game?->load(['gameTitle', 'streams', 'forfeitTeam', 'teamA.players', 'teamB.players', 'tossWinner', 'vetoStarter', 'winner', 'vetoes.map', 'vetoes.team', 'stats.user']);

        $user = $request->user();
        $step = $game?->nextStep();

        return [
            'game' => $game,
            'user' => $user,
            'step' => $step,
            'myTurn' => $step && $user->isCaptain() && $step['team_id'] === $user->team_id,
            'remaining' => $game && $game->status === 'veto' ? $game->remainingMaps() : collect(),
        ];
    }

    /** /game/lobby: your team's players side by side, like a game's pre-match lobby. */
    public function lobby(Request $request): View
    {
        $data = $this->lobbyData($request);

        return view('game.lobby', $data + [
            'lobbyHash' => md5(view('game._lobby', $data)->render()),
        ]);
    }

    /** The lobby cards as HTML, polled every 5 seconds. Returns {unchanged:true} when nothing moved. */
    public function lobbyLive(Request $request): JsonResponse
    {
        Game::resolveDueCheckins();

        $html = view('game._lobby', $this->lobbyData($request))->render();
        $hash = md5($html);

        return response()->json(
            $request->query('hash') === $hash ? ['unchanged' => true, 'hash' => $hash] : ['hash' => $hash, 'html' => $html]
        )->header('Cache-Control', 'no-store');
    }

    private function lobbyData(Request $request): array
    {
        $user = $request->user();
        $team = $user->team?->load(['players.badges', 'captain']);
        $game = \App\Support\CurrentGame::gameFor($user->id);
        $game?->load(['gameTitle', 'streams', 'teamA', 'teamB']);

        // This season's rank on the game's leaderboard, per player.
        $ranks = $game?->gameTitle
            ? \App\Support\Leaderboard::forTitle($game->gameTitle)->keyBy(fn ($r) => $r->user->id)
            : collect();

        // Like a Valorant lobby: the captain in the middle, teammates filling outwards (left, right, left, right),
        // and an empty slot for every open seat up to LOBBY_SIZE. null = empty slot.
        $slots = collect();
        if ($team) {
            $size = max(self::LOBBY_SIZE, $team->players->count());
            $centre = $team->players->firstWhere('id', $team->captain_id)
                ?? $team->players->firstWhere('id', $user->id)   // no captain yet: you take the middle
                ?? $team->players->first();
            // You sit right next to the captain; everyone else by name.
            $others = $team->players->reject(fn ($p) => $p->is($centre))
                ->sortBy(fn ($p) => [$p->id === $user->id ? 0 : 1, mb_strtolower($p->name)])->values();

            $mid = intdiv($size - 1, 2);
            $order = [$mid];
            for ($step = 1; count($order) < $size; $step++) {
                if ($mid - $step >= 0) {
                    $order[] = $mid - $step;
                }
                if ($mid + $step < $size) {
                    $order[] = $mid + $step;
                }
            }

            $seated = array_fill(0, $size, null);
            foreach ($centre ? [$centre, ...$others] : [] as $i => $p) {
                $seated[$order[$i]] = $p;
            }
            $slots = collect($seated);
        }

        return [
            'user' => $user,
            'team' => $team,
            'game' => $game,
            'opponent' => $game && $team ? ($team->id === $game->team_a_id ? $game->teamB : $game->teamA) : null,
            'slots' => $slots,
            'players' => $slots->filter()->values(),
            'ranks' => $ranks,
            'checkedIn' => $game && $team && $game->hasJoined($team->id),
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

    /** Captain presses "We're ready" during check-in: marks their team as joined. */
    public function ready(Request $request, Game $game): RedirectResponse
    {
        $user = $request->user();
        $team = collect([$game->teamA, $game->teamB])->first(fn ($t) => $t && $t->hasPlayer($user->id));

        if (! $team) {
            return back()->with('error', 'You are not on a team in this game.');
        }
        // The captain checks the team in; a team without a captain can be checked in by any of its players.
        if ($team->captain_id && $team->captain_id !== $user->id) {
            return back()->with('error', 'Only your captain can check the team in.');
        }

        $game->resolveCheckin(); // time may already be up
        if (! $game->checkinOpen()) {
            return back()->with('error', 'Check-in is closed.');
        }
        if ($game->hasJoined($team->id)) {
            return back()->with('status', "{$team->name} is already checked in.");
        }

        $game->markJoined($team->id, true);
        \App\Support\Activity::log('checkin', "{$user->name} checked {$team->name} in (We're ready).", $game);

        if (! $game->checkin_resolved_at) {
            return back()->with('status', "{$team->name} is checked in. Waiting for the other team…");
        }

        [$message, $error] = AdminController::checkinComplete($game);
        $response = back()->with('status', $message);

        return $error ? $response->with('error', $error) : $response;
    }

    /** "I'm in" / "Leave" for an upcoming game: mods draft from the sign-up list first. */
    public function signup(Request $request, Game $game): RedirectResponse
    {
        $user = $request->user();

        if ($game->status === 'finished') {
            return back()->with('error', 'This game is already finished.');
        }

        $signedUp = $game->signups()->whereKey($user->id)->exists();

        if ($request->boolean('leave')) {
            if ($signedUp) {
                $game->signups()->detach($user->id);
                \App\Support\Activity::log('signup', "{$user->name} left the sign-up list.", $game);
            }

            return back()->with('status', "You're off the list for {$game->title}.");
        }

        if ($user->isSuspended()) {
            return back()->with('error', "You're suspended until {$user->suspended_until->format('M j')}".($user->suspension_reason ? " ({$user->suspension_reason})" : '').'.');
        }
        if ($signedUp) {
            return back()->with('status', "You're already signed up for {$game->title}.");
        }

        $game->signups()->attach($user->id);
        $game->touch();
        \App\Support\Activity::log('signup', "{$user->name} signed up.", $game);

        return back()->with('status', "You're signed up for {$game->title}! A mod will put you on a team.");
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
            'name' => ['required', 'string', 'max:40', ModController::uniqueTeamName($team)],
        ]);

        $team->update(['name' => trim($data['name'])]);
        $team->game?->touch() ?? Game::current()?->touch(); // nudges open pages to refresh

        return back()->with('status', "Your team is now called {$team->name}.");
    }
}
