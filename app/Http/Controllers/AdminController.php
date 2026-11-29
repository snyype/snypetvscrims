<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameStream;
use App\Models\GameTitle;
use App\Models\Map;
use App\Models\Team;
use App\Models\User;
use App\Services\Announcer;
use App\Services\Discord;
use App\Support\Activity;
use App\Support\CurrentGame;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminController extends Controller
{
    /* ---------- Admin pages (one per area, see layouts/admin) ---------- */

    /** Dashboard: numbers at a glance, the next game's teams and who is not in it yet. */
    public function index(): View
    {
        return view('admin.overview', [
            'counts' => [
                'users' => User::count(),
                'drafted' => count(array_filter(User::pluck('id')->all(), fn ($id) => CurrentGame::teamFor($id))),
                'staff' => User::where('is_moderator', true)->orWhere('is_admin', true)->count(),
                'played' => Game::where('status', 'finished')->count(),
                'upcoming' => Game::where('status', '!=', 'finished')->count(),
            ],
            'game' => CurrentGame::game(),
            'teams' => collect(CurrentGame::teams())->each->loadCount('players')->each->load('captain'),
            'undrafted' => User::latest('id')->get()->reject(fn (User $u) => CurrentGame::teamFor($u->id))->take(6),
            'needsTeams' => Game::whereNull('team_a_id')->where('status', '!=', 'finished')->latest('id')->get(),
            'recentGames' => Game::with(['gameTitle', 'winner'])->latest('id')->take(5)->get(),
        ]);
    }

    public function users(): View
    {
        return view('admin.users', [
            'users' => $this->usersQuery()->get(),
            'suspended' => User::where('suspended_until', '>', now())->orderBy('suspended_until')->get(),
        ]);
    }

    /** Suspend a player: they can't sign up or be put on a team until the date. Taken off unfinished games' teams. */
    public function suspend(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')],
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);
        $user = User::findOrFail($data['user_id']);

        if ($user->is_admin) {
            return back()->with('error', 'Admins can\'t be suspended.');
        }
        if ($user->is($request->user())) {
            return back()->with('error', 'You can\'t suspend yourself.');
        }

        $user->update(['suspended_until' => now()->addDays((int) $data['days']), 'suspension_reason' => $data['reason'] ?: null]);

        // Off every unfinished game's team and sign-up list.
        $teamIds = Game::happening()->get()->flatMap(fn ($g) => [$g->team_a_id, $g->team_b_id])->all();
        $user->teams()->detach($teamIds);
        Team::whereIn('id', $teamIds)->where('captain_id', $user->id)->update(['captain_id' => null]);
        \Illuminate\Support\Facades\DB::table('game_signups')->where('user_id', $user->id)
            ->whereIn('game_id', Game::where('status', '!=', 'finished')->pluck('id'))->delete();
        CurrentGame::flush();

        Activity::log('suspend', "Suspended {$user->name} for {$data['days']} ".Str::plural('day', (int) $data['days']).($user->suspension_reason ? " ({$user->suspension_reason})" : '').'.');

        return back()->with('status', "{$user->name} is suspended until {$user->suspended_until->format('M j, g:i A')}.");
    }

    public function unsuspend(User $user): RedirectResponse
    {
        $user->update(['suspended_until' => null, 'suspension_reason' => null]);
        Activity::log('suspend', "Lifted {$user->name}'s suspension.");

        return back()->with('status', "{$user->name} is no longer suspended.");
    }

    /** Who changed what. ?action= filters, ?game= shows one game. */
    public function activity(Request $request): View
    {
        $action = array_key_exists($request->query('action'), Activity::LABELS) ? $request->query('action') : null;

        $entries = \Illuminate\Support\Facades\DB::table('activity_log')
            ->leftJoin('users', 'users.id', '=', 'activity_log.user_id')
            ->leftJoin('games', 'games.id', '=', 'activity_log.game_id')
            ->select('activity_log.*', 'users.name as user_name', 'games.title as game_title')
            ->when($action, fn ($q) => $q->where('activity_log.action', $action))
            ->when($request->integer('game'), fn ($q, $id) => $q->where('activity_log.game_id', $id))
            ->orderByDesc('activity_log.id')
            ->paginate(50)->withQueryString();

        return view('admin.activity', ['entries' => $entries, 'action' => $action]);
    }

    public function teams(): View
    {
        // Each game has its own two teams: upcoming games first (including ones still waiting for teams), then recent results.
        $with = ['gameTitle', 'teamA.players', 'teamB.players', 'teamA.captain', 'teamB.captain', 'winner'];

        return view('admin.teams', [
            'upcoming' => Game::with($with)->where('status', '!=', 'finished')->latest('id')->get(),
            'finished' => Game::with($with)->where('status', 'finished')->withTeams()->latest('finished_at')->take(10)->get(),
        ]);
    }

    /** Game titles (CS2, Valorant, …): the games matches can be hosted in. */
    public function games(): View
    {
        return view('admin.games', [
            'titles' => GameTitle::withCount(['maps', 'games'])->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    /** Map pools, one per game title, used for pick/ban. ?title= shows one game's maps. */
    public function maps(Request $request): View
    {
        $titles = GameTitle::withCount(['maps', 'maps as active_maps_count' => fn ($q) => $q->where('is_active', true)])
            ->with(['maps' => fn ($q) => $q->orderByDesc('is_active')->orderBy('name')])
            ->orderByDesc('is_default')->orderBy('name')->get();
        $selected = $titles->firstWhere('slug', $request->query('title'));

        return view('admin.maps', [
            'titles' => $titles,
            'selected' => $selected,
            'shown' => $selected ? collect([$selected]) : $titles,
        ]);
    }

    /** Admin → Seasons: each game's current leaderboard season, its top players, and a reset button. */
    public function seasons(): View
    {
        $titles = \App\Models\GameTitle::orderByDesc('is_default')->orderBy('name')->get();

        return view('admin.seasons', [
            'titles' => $titles,
            'boards' => $titles->mapWithKeys(fn ($t) => [$t->id => \App\Support\Leaderboard::forTitle($t)]),
            'played' => \App\Models\Game::where('status', 'finished')->whereNotNull('season')
                ->selectRaw('game_title_id, season, COUNT(*) as n')->groupBy('game_title_id', 'season')->get()
                ->mapWithKeys(fn ($r) => [$r->game_title_id.'-'.$r->season => (int) $r->n]),
            'history' => $titles->mapWithKeys(fn ($t) => [$t->id => \App\Support\Seasons::history($t)]),
        ]);
    }

    /** End a game's current season and start the next (S1 → S2). The season number guards against double clicks. */
    public function resetSeason(Request $request, \App\Models\GameTitle $title): RedirectResponse
    {
        $data = $request->validate(['season' => ['required', 'integer', 'min:1']]);
        $old = \App\Support\Seasons::label((int) $data['season']);

        try {
            $new = \App\Support\Seasons::label(\App\Support\Seasons::reset($title, (int) $data['season'], $request->user()->name));
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        \App\Support\Activity::log('season', "{$title->name} leaderboard reset: {$old} ended, {$new} started.");

        return back()->with('status', "{$title->name}: {$old} ended — {$new} has started with a fresh leaderboard.");
    }

    /** Admin → Badges: rarity, droppable, who holds each, and making redeem codes. */
    public function badges(): View
    {
        $badges = \App\Models\Badge::withCount('users')->get()->sortByDesc(fn ($b) => $b->rarityRank())->values();

        return view('admin.badges', [
            'badges' => $badges,
            'drops' => \Illuminate\Support\Facades\DB::table('badge_drops')->whereNotNull('badge_id')
                ->selectRaw('badge_id, COUNT(*) as n')->groupBy('badge_id')->pluck('n', 'badge_id'),
            'rolls' => \Illuminate\Support\Facades\DB::table('badge_drops')->count(),
            'unusedCodes' => \App\Models\RedeemCode::whereColumn('uses', '<', 'max_uses')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->selectRaw('badge_id, COUNT(*) as n')->groupBy('badge_id')->pluck('n', 'badge_id'),
        ]);
    }

    public function updateBadge(Request $request, \App\Models\Badge $badge): RedirectResponse
    {
        $data = $request->validate([
            'rarity' => ['required', Rule::in(array_keys(\App\Models\Badge::RARITIES))],
            'droppable' => ['nullable', 'boolean'],
        ]);
        $badge->update(['rarity' => $data['rarity'], 'droppable' => $request->boolean('droppable')]);
        Activity::log('badge', "{$badge->name} badge: {$badge->rarityLabel()}".($badge->droppable ? ', droppable after games' : ', not droppable').'.');

        return back()->with('status', "{$badge->name}: {$badge->rarityLabel()}, ".($badge->droppable ? 'can drop after games ('.rtrim(rtrim(number_format($badge->dropChance() * 100, 1), '0'), '.').'% a game).' : "doesn't drop."));
    }

    public function badgeCodes(Request $request, \App\Models\Badge $badge): RedirectResponse
    {
        $data = $request->validate([
            'count' => ['required', 'integer', 'min:1', 'max:100'],
            'uses' => ['required', 'integer', 'min:1', 'max:10000'],
            'note' => ['nullable', 'string', 'max:120'],
        ]);
        $codes = \App\Support\Redeem::makeBadgeCodes($badge, (int) $data['count'], (int) $data['uses'], null, $data['note'] ?? null);
        Activity::log('badge', 'Made '.count($codes)." {$badge->name} ".Str::plural('code', count($codes)).'.');

        return back()->with('status', 'Made '.count($codes)." {$badge->name} ".Str::plural('code', count($codes)).'. Copy them now: they are only shown once.')
            ->with('codes', ['badge' => $badge->name, 'list' => $codes]);
    }

    public function discord(): View
    {
        $webhooks = config('services.discord.webhooks', []);

        return view('admin.discord', [
            'guilds' => Discord::guilds(),
            'webhooks' => [
                'Default (any server)' => filled($webhooks['default'] ?? null),
                ...collect(Discord::guilds())->mapWithKeys(fn ($g, $key) => [$g['label'] => filled($webhooks[$key] ?? null)])->all(),
            ],
        ]);
    }

    public function backups(): View
    {
        return view('admin.backups', [
            'backups' => \App\Models\GameBackup::with(['game', 'author'])->latest('id')->take(50)->get(),
        ]);
    }

    /** Just the users table rows (JSON of rendered HTML) for the 10-second auto-refresh. */
    public function userRows(): JsonResponse
    {
        $users = $this->usersQuery()->get();

        return response()->json([
            'count' => $users->count(),
            'rows' => $users->map(fn (User $u) => [
                'id' => $u->id,
                'html' => view('admin._user-row', ['u' => $u])->render(),
            ])->values(),
        ])->header('Cache-Control', 'no-store');
    }

    private function usersQuery()
    {
        return User::orderByDesc('is_admin')->orderByDesc('is_moderator')->orderBy('name');
    }

    /** Save team / moderator changes for many users at once. */
    public function updateUsers(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'users' => ['required', 'array'],
            // Team in the current game (the dropdown only lists that game's two teams).
            'users.*.team_id' => ['nullable', 'integer', Rule::in(collect(CurrentGame::teams())->pluck('id')->all())],
            'users.*.is_moderator' => ['sometimes', 'boolean'],
            'users.*.discord_id' => ['nullable', 'regex:/^\d{15,22}$/'],
        ], ['users.*.discord_id.regex' => 'A Discord ID is the 17–20 digit number from Discord (Developer Mode → Copy User ID).']);

        $saved = [];
        $errors = [];

        foreach (User::whereIn('id', array_keys($data['users']))->get() as $user) {
            $input = $data['users'][$user->id];

            $teamChanged = array_key_exists('team_id', $input) && (int) ($input['team_id'] ?? 0) !== (int) $user->team_id;

            $user->is_moderator = (bool) ($input['is_moderator'] ?? false);
            if (array_key_exists('discord_id', $input)) {
                $user->discord_id = $input['discord_id'] ?: null;
            }
            // Admin rights are never changed from the web UI — only via `php artisan scrims:admin` on the server.

            $dirty = $user->isDirty();
            if ($dirty) {
                $user->save();
            }
            if ($teamChanged) {
                // Joins that team (leaving the other one); a captain who leaves stops being captain.
                try {
                    $input['team_id'] ? $user->joinTeam(Team::find($input['team_id'])) : $user->leaveCurrentTeam();
                } catch (\RuntimeException $e) {
                    $errors[] = $e->getMessage();
                    continue;
                }
            }
            if ($dirty || $teamChanged) {
                $saved[] = $user->name;
                if ($user->wasChanged('is_moderator')) {
                    Activity::log('user', ($user->is_moderator ? 'Made ' : 'Removed moderator from ').$user->name.'.');
                }
            }
        }

        $response = back()->with('status', $saved
            ? 'Saved '.count($saved).' '.Str::plural('user', count($saved)).': '.implode(', ', $saved).'.'
            : 'No changes to save.');

        return $errors ? $response->with('error', implode(' ', $errors)) : $response;
    }

    /* ---------- Check-in: teams must join within the window or get disqualified ---------- */

    public function startCheckin(Game $game): RedirectResponse
    {
        abort_if($game->status === 'finished', 422, 'This game is already finished.');
        $game->startCheckin();
        Announcer::checkinStarted($game);
        Activity::log('checkin', 'Started check-in.', $game);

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
        Activity::log('checkin', $data['joined'] ? "Marked {$team->name} as joined." : "Marked {$team->name} as not joined.", $game);

        if (! $game->checkin_resolved_at) {
            return back()->with('status', $data['joined'] ? "{$team->name} joined." : "{$team->name} marked as not joined.");
        }

        [$message, $error] = self::checkinComplete($game);
        $response = back()->with('status', $message);

        return $error ? $response->with('error', $error) : $response;
    }

    /**
     * Both teams are in: move everyone into their team voice channels (if Discord is set up for this game).
     * Shared by the admin "joined" buttons and the captains' "We're ready" button.
     *
     * @return array{0:string, 1:?string} [status message, error message]
     */
    public static function checkinComplete(Game $game): array
    {
        $message = 'Both teams joined — check-in complete.';
        Activity::log('checkin', 'Check-in complete: both teams joined.', $game);

        if (Discord::configured() && $game->discord_guild) {
            try {
                $result = app(Discord::class)->moveGamePlayers($game);
                $message .= ' Discord: '.Discord::summarize($result).'.'.ModController::discordDetail($result);
            } catch (\RuntimeException $e) {
                return [$message, 'Discord move failed: '.$e->getMessage()];
            }
        }

        return [$message, null];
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
