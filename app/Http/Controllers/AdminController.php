<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameStream;
use App\Models\GameTitle;
use App\Models\Map;
use App\Models\Team;
use App\Models\User;
use App\Services\Discord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(): View
    {
        return view('admin.index', [
            'users' => $this->usersQuery()->get(),
            'backups' => \App\Models\GameBackup::with(['game', 'author'])->latest('id')->take(20)->get(),
            'teams' => Team::withCount('players')->with('captain')->get(),
            'titles' => GameTitle::with(['maps' => fn ($q) => $q->orderByDesc('is_active')->orderBy('name')])->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    /** Just the users table rows (JSON of rendered HTML) for the 10-second auto-refresh. */
    public function userRows(): JsonResponse
    {
        $users = $this->usersQuery()->get();
        $teams = Team::all();

        return response()->json([
            'count' => $users->count(),
            'rows' => $users->map(fn (User $u) => [
                'id' => $u->id,
                'html' => view('admin._user-row', ['u' => $u, 'teams' => $teams])->render(),
            ])->values(),
        ])->header('Cache-Control', 'no-store');
    }

    private function usersQuery()
    {
        return User::with('team')->orderByDesc('is_admin')->orderByDesc('is_moderator')->orderBy('name');
    }

    /** Save team / moderator changes for many users at once. */
    public function updateUsers(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'users' => ['required', 'array'],
            'users.*.team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')],
            'users.*.is_moderator' => ['sometimes', 'boolean'],
            'users.*.discord_id' => ['nullable', 'regex:/^\d{15,22}$/'],
        ], ['users.*.discord_id.regex' => 'A Discord ID is the 17–20 digit number from Discord (Developer Mode → Copy User ID).']);

        $saved = [];

        foreach (User::whereIn('id', array_keys($data['users']))->get() as $user) {
            $input = $data['users'][$user->id];

            $user->team_id = $input['team_id'] ?? null;
            $user->is_moderator = (bool) ($input['is_moderator'] ?? false);
            if (array_key_exists('discord_id', $input)) {
                $user->discord_id = $input['discord_id'] ?: null;
            }
            // Admin rights are never changed from the web UI — only via `php artisan scrims:admin` on the server.

            if ($user->isDirty()) {
                $user->save();
                $saved[] = $user->name;
            }

            // A captain who leaves their team stops being its captain.
            Team::where('captain_id', $user->id)->where('id', '!=', $user->team_id ?? 0)->update(['captain_id' => null]);
        }

        return back()->with('status', $saved
            ? 'Saved '.count($saved).' '.Str::plural('user', count($saved)).': '.implode(', ', $saved).'.'
            : 'No changes to save.');
    }

    /* ---------- Check-in: teams must join within the window or get disqualified ---------- */

    public function startCheckin(Game $game): RedirectResponse
    {
        abort_if($game->status === 'finished', 422, 'This game is already finished.');
        $game->startCheckin();

        return back()->with('status', 'Check-in started — both teams have '.Game::CHECKIN_MINUTES.' minutes to join.');
    }

    public function markJoined(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate([
            'team_id' => ['required', Rule::in([$game->team_a_id, $game->team_b_id])],
            'joined' => ['required', 'boolean'],
        ]);

        $game->resolveCheckin(); // time may already be up
        if (! $game->checkinOpen()) {
            return back()->with('error', 'Check-in is closed.');
        }

        $game->markJoined((int) $data['team_id'], (bool) $data['joined']);
        $team = (int) $data['team_id'] === $game->team_a_id ? $game->teamA : $game->teamB;

        if (! $game->checkin_resolved_at) {
            return back()->with('status', $data['joined'] ? "{$team->name} joined." : "{$team->name} marked as not joined.");
        }

        // Both teams in -> move everyone into their team voice channels (if Discord is set up for this game).
        $message = 'Both teams joined — check-in complete.';
        if (Discord::configured() && $game->discord_guild) {
            try {
                $result = app(Discord::class)->moveGamePlayers($game);
                $message .= ' Discord: '.Discord::summarize($result).'.'.ModController::discordDetail($result);
            } catch (\RuntimeException $e) {
                return back()->with('status', $message)->with('error', 'Discord move failed: '.$e->getMessage());
            }
        }

        return back()->with('status', $message);
    }

    public function addBuffer(Game $game): RedirectResponse
    {
        if (! $game->checkinOpen()) {
            return back()->with('error', 'Check-in is closed.');
        }

        $game->addBuffer();

        return back()->with('status', 'Added '.Game::BUFFER_MINUTES.' minutes — new deadline '.$game->checkin_deadline->format('g:i:s A').'.');
    }

    public function cancelCheckin(Game $game): RedirectResponse
    {
        abort_if($game->status === 'finished', 422);
        $game->cancelCheckin();

        return back()->with('status', 'Check-in cancelled.');
    }

    /* ---------- Where a hosted game is streamed ---------- */

    public function storeStream(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'url:http,https', 'max:500'],
            'label' => ['nullable', 'string', 'max:60'],
        ]);

        if ($game->streams()->count() >= 8) {
            return back()->with('error', 'A game can have at most 8 stream links.');
        }

        $stream = $game->streams()->create([
            'url' => $data['url'],
            'label' => $data['label'] ?? null,
            'platform' => GameStream::detectPlatform($data['url']),
        ]);

        return back()->with('status', "Added {$stream->platformName()} stream.");
    }

    public function destroyStream(GameStream $stream): RedirectResponse
    {
        $stream->delete();

        return back()->with('status', 'Stream link removed.');
    }

    public function storeMap(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'game_title_id' => ['required', Rule::exists('game_titles', 'id')],
            'name' => ['required', 'string', 'max:60', Rule::unique('maps', 'name')->where('game_title_id', $request->input('game_title_id'))],
            'image_url' => ['nullable', 'url', 'max:500'],
        ]);

        $map = Map::create($data + ['is_active' => true]);

        return back()->with('status', "Added {$map->name} to the {$map->gameTitle->name} map pool.");
    }

    public function updateMap(Request $request, Map $map): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('maps', 'name')->where('game_title_id', $map->game_title_id)->ignore($map->id)],
            'image_url' => ['nullable', 'url', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $map->update([
            'name' => $data['name'],
            'image_url' => $data['image_url'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('status', "Updated {$map->name}.");
    }

    public function destroyMap(Map $map): RedirectResponse
    {
        $name = $map->name;
        $map->delete();

        return back()->with('status', "Deleted {$name}.");
    }
}
