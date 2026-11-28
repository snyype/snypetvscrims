<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameBackup;
use App\Models\GameStream;
use App\Models\GameTitle;
use App\Models\Map;
use App\Models\Team;
use App\Models\User;
use App\Services\Announcer;
use App\Services\Discord;
use App\Support\Activity;
use App\Support\Leaderboard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class ModController extends Controller
{
    public function index(): View
    {
        return view('mod.index', [
            'games' => Game::with(['gameTitle', 'teamA', 'teamB', 'winner'])->latest('id')->get(),
            'titles' => GameTitle::withCount(['maps', 'games'])->orderByDesc('is_default')->orderBy('name')->get(),
            'discordGuilds' => Discord::guilds(),
        ]);
    }

    public function storeGame(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'game_title_id' => ['required', Rule::exists('game_titles', 'id')],
            'best_of' => ['required', Rule::in([1, 3])],
            'scheduled_at' => ['nullable', 'date'],
            'discord_guild' => ['nullable', Rule::in(array_keys(Discord::guilds()))],
        ]);

        // Teams come next: they are created on the game page, then players are dragged in.
        $game = Game::create($data);
        Activity::log('game', "Created game “{$game->title}”.", $game);

        return redirect()->route('mod.games.show', $game)->withFragment('teams')
            ->with('status', 'Game created. Now create its two teams and drag players into them.');
    }

    public function show(Game $game): View
    {
        $game->load(['gameTitle', 'streams', 'forfeitTeam', 'backups.author', 'teamA.players', 'teamB.players', 'teamA.captain', 'teamB.captain', 'tossWinner', 'vetoStarter', 'winner', 'vetoes.map', 'vetoes.team', 'stats']);

        return view('mod.game', [
            'game' => $game,
            'step' => $game->nextStep(),
            'remaining' => $game->status === 'veto' || $game->status === 'setup' ? $game->remainingMaps() : collect(),
            'allMaps' => $game->mapPool()->get(),
            'titles' => GameTitle::withCount(['maps' => fn ($q) => $q->where('is_active', true)])->orderBy('name')->get(),
            'discordGuilds' => Discord::guilds(),
            'discordReady' => Discord::configured(),
            'stats' => $game->stats->keyBy('user_id'),
            'roster' => $this->rosterData($game),
            'copySource' => $game->hasTeams() ? null : Game::withTeams()->whereKeyNot($game->id)->with(['teamA', 'teamB'])->latest('id')->first(),
        ]);
    }

    /** Everyone who can play, and which side of this game they're on: ['users' => Collection, 'side' => [user_id => 'a'|'b']]. */
    private function rosterData(Game $game): array
    {
        $side = [];
        if ($game->hasTeams()) {
            foreach (DB::table('team_user')->whereIn('team_id', [$game->team_a_id, $game->team_b_id])->get() as $m) {
                $side[$m->user_id] = (int) $m->team_id === $game->team_a_id ? 'a' : 'b';
            }
        }

        $users = User::orderBy('name')->get(['id', 'name', 'avatar', 'is_admin', 'is_moderator', 'suspended_until']);
        $signedUp = DB::table('game_signups')->where('game_id', $game->id)->pluck('user_id')->flip()->all();

        // Scrim Rating for this game's title, for auto-balance (0 = no ranked games yet).
        $ratings = [];
        if ($game->gameTitle) {
            foreach (Leaderboard::forTitle($game->gameTitle) as $row) {
                $ratings[$row->user->id] = $row->rating;
            }
        }

        // Signed-up players first in the "Available" column, then everyone else.
        $users = $users->sortBy(fn ($u) => [isset($signedUp[$u->id]) ? 0 : 1, mb_strtolower($u->name)])->values();

        return [
            'users' => $users,
            'side' => $side,
            // Already on a team in another unfinished game: shown but can't be added here.
            'busy' => $game->status === 'finished' ? [] : Game::busyElsewhere($users->pluck('id'), except: $game),
            'suspended' => $users->filter->isSuspended()->keyBy('id')->all(),
            'signedUp' => $signedUp,
            'ratings' => $ratings,
        ];
    }

    /* ---------- Teams for this game: create both, then drag players in ---------- */

    public function createTeams(Request $request, Game $game): RedirectResponse
    {
        if ($game->hasTeams()) {
            return back()->with('error', 'This game already has its teams.');
        }

        // Start from another game's teams (names, colours, captains and players).
        if ($request->filled('copy_from')) {
            $source = Game::withTeams()->with(['teamA.players', 'teamB.players'])->findOrFail($request->integer('copy_from'));
            // Players still in another unfinished game (including the source, if it's still running) stay out.
            $busy = Game::busyElsewhere($source->teamA->players->merge($source->teamB->players)->pluck('id'), except: $game);
            DB::transaction(function () use ($game, $source, $busy) {
                $ids = [];
                foreach (['a' => $source->teamA, 'b' => $source->teamB] as $key => $from) {
                    $players = $from->players->reject(fn ($p) => isset($busy[$p->id]));
                    $team = $this->makeTeam($game, $key, $from->name, $from->color);
                    $team->players()->sync($players->pluck('id'));
                    $team->update(['captain_id' => $players->contains('id', $from->captain_id) ? $from->captain_id : null]);
                    $ids[$key] = $team->id;
                }
                $game->update(['team_a_id' => $ids['a'], 'team_b_id' => $ids['b']]);
            });
            Announcer::scheduled($game->fresh());

            $skipped = $busy ? ' '.count($busy).' '.Str::plural('player', count($busy)).' left out because they are still playing another game.' : '';
            Activity::log('teams', "Copied teams from “{$source->title}”.", $game);

            return redirect()->route('mod.games.show', $game)->withFragment('teams')
                ->with('status', "Teams copied from {$source->title}. Drag players to change them.{$skipped}");
        }

        $data = $request->validate([
            'team_a_name' => ['required', 'string', 'max:40'],
            'team_b_name' => ['required', 'string', 'max:40', 'different:team_a_name'],
            'team_a_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'team_b_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], ['team_b_name.different' => 'The two teams need different names.']);

        DB::transaction(function () use ($game, $data) {
            $a = $this->makeTeam($game, 'a', trim($data['team_a_name']), $data['team_a_color'] ?? null);
            $b = $this->makeTeam($game, 'b', trim($data['team_b_name']), $data['team_b_color'] ?? null);
            $game->update(['team_a_id' => $a->id, 'team_b_id' => $b->id]);
        });
        Announcer::scheduled($game->fresh()); // announced once the matchup is known (no-op without a start time)
        Activity::log('teams', "Created teams {$data['team_a_name']} vs {$data['team_b_name']}.", $game);

        return redirect()->route('mod.games.show', $game)->withFragment('teams')
            ->with('status', 'Teams created. Drag players into them, then save.');
    }

    private function makeTeam(Game $game, string $key, string $name, ?string $color): Team
    {
        $side = $key === 'a' ? 'red' : 'blue';

        return Team::create([
            'game_id' => $game->id,
            'name' => $name,
            'slug' => "g{$game->id}-{$side}-".Str::lower(Str::random(6)),
            'side' => $side,
            'color' => $color ?: Team::SIDES[$side],
        ]);
    }

    /** Save the drag-and-drop board: roster[user_id] = a | b | '' (not playing). */
    public function saveRoster(Request $request, Game $game): RedirectResponse
    {
        abort_unless($game->hasTeams(), 422, 'Create the two teams first.');
        if ($game->status === 'finished') {
            return back()->with('error', 'This game is finished, so its teams are locked.');
        }

        $data = $request->validate([
            'roster' => ['present', 'array'],
            'roster.*' => ['nullable', Rule::in(['a', 'b', ''])],
        ]);

        $roster = collect($data['roster'])->filter();
        $known = User::whereIn('id', $roster->keys())->pluck('id');
        $a = $roster->filter(fn ($s, $id) => $s === 'a' && $known->contains((int) $id))->keys()->map(fn ($id) => (int) $id)->values();
        $b = $roster->filter(fn ($s, $id) => $s === 'b' && $known->contains((int) $id))->keys()->map(fn ($id) => (int) $id)->values();

        // A player plays one game at a time: nobody who is on a team in another unfinished game.
        if ($busy = Game::busyElsewhere($a->merge($b), except: $game)) {
            $names = User::whereIn('id', array_keys($busy))->orderBy('name')->get()
                ->map(fn ($u) => "{$u->name} ({$busy[$u->id]->title})")->join(', ');

            return redirect()->route('mod.games.show', $game)->withFragment('teams')
                ->with('error', "Nothing saved: already playing in another game — {$names}. Take them off that game first, or wait until it's finished.");
        }

        if ($suspended = User::whereIn('id', $a->merge($b))->get()->filter->isSuspended()) {
            if ($suspended->isNotEmpty()) {
                return redirect()->route('mod.games.show', $game)->withFragment('teams')
                    ->with('error', 'Nothing saved: suspended — '.$suspended->map(fn ($u) => "{$u->name} (until {$u->suspended_until->format('M j')})")->join(', ').'.');
            }
        }

        $before = $this->rosterSnapshot($game);
        $added = ['a' => $a->diff($before['a']), 'b' => $b->diff($before['b'])];

        DB::transaction(function () use ($game, $a, $b, $before) {
            $game->update(['roster_undo' => $before + ['saved_at' => now()->toIso8601String()]]);
            $game->teamA->players()->sync($a);
            $game->teamB->players()->sync($b);
            // A captain who was moved off their team stops being captain.
            foreach ([[$game->teamA, $a], [$game->teamB, $b]] as [$team, $ids]) {
                if ($team->captain_id && ! $ids->contains($team->captain_id)) {
                    $team->update(['captain_id' => null]);
                }
            }
            $game->touch(); // open pages refresh
        });
        \App\Support\CurrentGame::flush();
        Activity::log('roster', "Saved teams: {$game->teamA->name} {$a->count()} · {$game->teamB->name} {$b->count()}.", $game);

        // DM newly placed players on Discord (after the page is sent, so saving stays fast).
        if ($added['a']->isNotEmpty() || $added['b']->isNotEmpty()) {
            $gameId = $game->id;
            \Illuminate\Support\defer(function () use ($gameId, $added) {
                $game = Game::with(['teamA', 'teamB'])->find($gameId);
                if (! $game) {
                    return;
                }
                Discord::notifyTeamPlacement($game, $game->teamA, User::whereIn('id', $added['a'])->get());
                Discord::notifyTeamPlacement($game, $game->teamB, User::whereIn('id', $added['b'])->get());
            });
        }

        return redirect()->route('mod.games.show', $game)->withFragment('teams')
            ->with('status', "Teams saved: {$game->teamA->name} {$a->count()} · {$game->teamB->name} {$b->count()}.");
    }

    /** Who is on each side right now, plus captains (for undo). */
    private function rosterSnapshot(Game $game): array
    {
        $game->loadMissing(['teamA', 'teamB']);

        return [
            'a' => $game->teamA->players()->pluck('users.id')->map(fn ($id) => (int) $id)->values(),
            'b' => $game->teamB->players()->pluck('users.id')->map(fn ($id) => (int) $id)->values(),
            'captain_a' => $game->teamA->captain_id,
            'captain_b' => $game->teamB->captain_id,
        ];
    }

    /** Put the teams back the way they were before the last "Save teams". */
    public function undoRoster(Game $game): RedirectResponse
    {
        $undo = $game->roster_undo;
        if (! $game->hasTeams() || ! $undo) {
            return back()->with('error', 'Nothing to undo.');
        }
        if ($game->status === 'finished') {
            return back()->with('error', 'This game is finished, so its teams are locked.');
        }

        $ids = collect($undo['a'] ?? [])->merge($undo['b'] ?? []);
        if ($busy = Game::busyElsewhere($ids, except: $game)) {
            return back()->with('error', 'Can\'t undo: '.User::whereIn('id', array_keys($busy))->pluck('name')->join(', ').' joined another game since.');
        }

        DB::transaction(function () use ($game, $undo) {
            $game->teamA->players()->sync($undo['a'] ?? []);
            $game->teamB->players()->sync($undo['b'] ?? []);
            $game->teamA->update(['captain_id' => in_array($undo['captain_a'] ?? null, $undo['a'] ?? [], true) ? $undo['captain_a'] : null]);
            $game->teamB->update(['captain_id' => in_array($undo['captain_b'] ?? null, $undo['b'] ?? [], true) ? $undo['captain_b'] : null]);
            $game->update(['roster_undo' => null]);
        });
        \App\Support\CurrentGame::flush();
        Activity::log('roster', 'Undid the last team save.', $game);

        return redirect()->route('mod.games.show', $game)->withFragment('teams')->with('status', 'Teams put back the way they were before the last save.');
    }

    /** Same title, game, format and Discord server as this one; new date, new teams (copied, minus busy players). */
    public function copyGame(Game $game): RedirectResponse
    {
        $copy = Game::create([
            'title' => self::nextTitle($game->title),
            'game_title_id' => $game->game_title_id,
            'best_of' => $game->best_of,
            'discord_guild' => $game->discord_guild,
        ]);
        Activity::log('game', "Copied “{$game->title}” as “{$copy->title}”.", $copy);

        if ($game->hasTeams()) {
            return $this->createTeams(new Request(['copy_from' => $game->id]), $copy);
        }

        return redirect()->route('mod.games.show', $copy)->withFragment('teams')->with('status', "Copied as “{$copy->title}”.");
    }

    /** "Scrim night #3" -> "Scrim night #4"; otherwise " (copy)". */
    public static function nextTitle(string $title): string
    {
        return preg_match('/^(.*?#)(\d+)$/', $title, $m) ? $m[1].((int) $m[2] + 1) : Str::limit($title, 92, '').' (copy)';
    }

    /** Set or clear when the game starts (app timezone). */
    public function schedule(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate(['scheduled_at' => ['nullable', 'date']]);
        $game->update(['scheduled_at' => $request->boolean('clear') ? null : ($data['scheduled_at'] ?? null)]);
        if ($game->wasChanged('scheduled_at') && $game->scheduled_at && $game->status !== 'finished') {
            Announcer::scheduled($game);
        }

        return back()->with('status', $game->scheduled_at
            ? 'Start time set to '.$game->scheduled_at->format('D, M j · g:i A').'.'
            : 'Start time cleared.');
    }

    /* ---------- Where a hosted game is streamed (mods and admins) ---------- */

    public function storeStream(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'url:http,https', 'max:500', function (string $attribute, mixed $value, \Closure $fail) {
                $host = preg_replace('/^(www\.|m\.)/', '', strtolower((string) parse_url(trim((string) $value), PHP_URL_HOST)));
                if (str_ends_with($host, 'tiktok.com') && ! GameStream::detectPlatform((string) $value)) {
                    $fail('TikTok links must be a LIVE link like https://www.tiktok.com/@username/live.');
                } elseif (! GameStream::detectPlatform((string) $value)) {
                    $fail('Only YouTube, Kick, TikTok and Twitch links are allowed — paste the channel or video link.');
                }
            }],
            'label' => ['nullable', 'string', 'max:60'],
        ]);

        $data['url'] = GameStream::normalize($data['url']);
        if ($game->streams()->where('url', $data['url'])->exists()) {
            return back()->with('error', 'That stream link is already added.');
        }
        if ($game->streams()->count() >= 8) {
            return back()->with('error', 'A game can have at most 8 stream links.');
        }

        $stream = $game->streams()->create([
            'url' => $data['url'],
            'label' => $data['label'] ?? null,
            'platform' => GameStream::detectPlatform($data['url']),
        ]);

        Activity::log('stream', "Added {$stream->platformName()} stream {$stream->url}.", $game);

        return back()->with('status', "Added {$stream->platformName()} stream.");
    }

    public function destroyStream(GameStream $stream): RedirectResponse
    {
        $stream->delete();
        Activity::log('stream', "Removed stream {$stream->url}.", $stream->game);

        return back()->with('status', 'Stream link removed.');
    }

    /* ---------- Discord: which server + move players into team voice channels ---------- */

    public function setDiscordGuild(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate(['discord_guild' => ['nullable', Rule::in(array_keys(Discord::guilds()))]]);
        $game->update(['discord_guild' => $data['discord_guild'] ?? null]);

        return back()->with('status', $game->discord_guild
            ? 'Game is on the '.Discord::guildLabel($game->discord_guild).' Discord server.'
            : 'Discord server cleared.');
    }

    public function moveToChannels(Game $game, Discord $discord): RedirectResponse
    {
        try {
            $result = $discord->moveGamePlayers($game);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Discord: '.Discord::summarize($result).'.'.self::discordDetail($result));
    }

    public function returnFromChannels(Game $game, Discord $discord): RedirectResponse
    {
        try {
            $result = $discord->returnGamePlayers($game);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Discord: '.Discord::summarizeReturn($result).'.');
    }

    /** "Not in voice: A, B" style detail for the flash message. */
    public static function discordDetail(array $r): string
    {
        return collect(['not_in_voice' => 'Not in voice', 'not_in_server' => 'Not in server', 'no_discord_id' => 'No Discord ID', 'failed' => 'Failed'])
            ->filter(fn ($label, $key) => ! empty($r[$key]))
            ->map(fn ($label, $key) => " {$label}: ".implode(', ', $r[$key]).'.')
            ->join('');
    }

    /** Reset the game to the start; everything is backed up first. */
    public function restart(Request $request, Game $game): RedirectResponse
    {
        $game->restartFromStart($request->user());
        Activity::log('backup', 'Restarted the game from the start (backup saved).', $game);

        return back()->with('status', 'Game restarted from the start. A backup was saved — restore it below if needed.');
    }

    public function restoreBackup(Request $request, Game $game, GameBackup $backup): RedirectResponse
    {
        $game->restoreBackup($backup, $request->user());
        Activity::log('backup', 'Restored the backup from '.$backup->created_at->format('M j, g:i A').'.', $game);

        return redirect()->route('mod.games.show', $game)
            ->with('status', 'Restored the backup from '.$backup->created_at->format('M j, g:i A').'. The previous state was backed up too.');
    }

    public function destroyGame(Game $game): RedirectResponse
    {
        DB::transaction(function () use ($game) {
            // Its own teams go with it (the original shared teams are kept).
            $teamIds = $game->teams()->pluck('id');
            Activity::log('game', "Deleted game “{$game->title}”.");
            $game->delete();
            Team::whereIn('id', $teamIds)->delete();
        });

        return redirect()->route('mod.index')->with('status', 'Game deleted.');
    }

    /** Coin toss: random team wins and (by default) starts the veto. */
    public function toss(Game $game): RedirectResponse
    {
        abort_unless($game->status === 'setup', 422, 'The toss can only be done before the veto starts.');

        $winner = random_int(0, 1) ? $game->team_a_id : $game->team_b_id;
        $game->update(['toss_winner_id' => $winner, 'veto_starter_id' => $winner]);
        Activity::log('veto', ($winner === $game->team_a_id ? $game->teamA->name : $game->teamB->name).' won the toss.', $game);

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

        $pool = $game->mapPool()->count();
        $min = (int) $game->best_of === 3 ? 3 : 2;

        if ($pool < $min) {
            return back()->with('error', "At least {$min} active {$game->gameTitle?->name} maps are needed for a BO{$game->best_of} veto. Add maps in /admin.");
        }
        if (! $game->veto_starter_id) {
            return back()->with('error', 'Run the toss (or choose who starts) first.');
        }

        $game->vetoes()->delete();
        $game->update(['status' => 'veto', 'map_pool_size' => $pool]);
        Activity::log('veto', 'Opened the map veto.', $game);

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
            ? $game->mapPool()->inRandomOrder()->first()
            : $game->mapPool()->findOrFail($data['map_id']);

        if (! $map) {
            return back()->with('error', 'No active maps for this game. Add some in /admin.');
        }

        $game->vetoes()->delete();
        $game->vetoes()->create(['map_id' => $map->id, 'action' => 'decider', 'position' => 1]);
        $game->update(['status' => 'live', 'map_pool_size' => null]);
        Activity::log('veto', "Set the map to {$map->name} (skipped the veto).", $game);

        return back()->with('status', "Map set to {$map->name}. Game is live.");
    }

    public function resetVeto(Game $game): RedirectResponse
    {
        abort_if($game->status === 'finished', 422);
        $game->vetoes()->delete();
        $game->update(['status' => 'setup', 'map_pool_size' => null]);
        Activity::log('veto', 'Reset the veto.', $game);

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

        $players = DB::table('team_user')->whereIn('team_id', [$game->team_a_id, $game->team_b_id])->pluck('team_id', 'user_id');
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
        Leaderboard::scoreGame($game); // re-score if the game is already finished
        $wins = $game->fresh(['vetoes'])->mapWins();
        Activity::log('score', "Saved scores ({$wins[$game->team_a_id]}–{$wins[$game->team_b_id]} in maps).", $game);

        return back()->with('status', $game->status === 'finished' ? 'Scores saved — leaderboard updated.' : 'Scores saved.');
    }

    public function setWinner(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate(['winner_id' => ['nullable', Rule::in([$game->team_a_id, $game->team_b_id])]]);

        $game->update(empty($data['winner_id'])
            ? ['winner_id' => null, 'forfeit_team_id' => null, 'status' => $game->vetoes()->exists() ? 'live' : 'setup', 'finished_at' => null]
            : ['winner_id' => $data['winner_id'], 'forfeit_team_id' => null, 'status' => 'finished', 'finished_at' => now()]);
        $newWinner = $game->status === 'finished' && $game->wasChanged('winner_id');

        // Game over -> score every player for the leaderboard (or clear scores if the winner was removed).
        Leaderboard::scoreGame($game);

        // ...and send everyone back from the Discord team channels, then delete those channels.
        $discord = $game->status === 'finished' ? Discord::afterGameFinished($game) : null;

        // Post the result once per (new) winner, not on every re-save.
        if ($newWinner) {
            Announcer::finished($game);
        }
        Activity::log('winner', $game->winner ? "Declared {$game->winner->name} the winner." : 'Cleared the winner.', $game);

        return back()->with('status', ($game->winner ? $game->winner->name.' wins! Leaderboard updated.' : 'Winner cleared.')
            .($discord ? " Discord: {$discord}." : ''));
    }

    /** Mods/admins: set team name and captain. */
    public function updateTeam(Request $request, Team $team): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', self::uniqueTeamName($team)],
            'captain_id' => ['nullable', Rule::exists('team_user', 'user_id')->where('team_id', $team->id)],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], ['captain_id.exists' => 'The captain must be on the team.']);

        $team->update(array_filter(['name' => trim($data['name']), 'color' => $data['color'] ?? null])
            + ['captain_id' => $data['captain_id'] ?? null]);
        $team->game?->touch();
        Activity::log('teams', "Saved team {$team->name}".($team->captain ? " (captain {$team->captain->name})" : '').'.', $team->game);

        return back()->with('status', "{$team->sideLabel()} saved: {$team->name}".($team->captain ? ", captain {$team->captain->name}." : ', no captain.'));
    }

    /** Two teams in the same game can't share a name (teams in different games can). */
    public static function uniqueTeamName(Team $team): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($team) {
            $clash = Team::whereKeyNot($team->id)
                ->where(fn ($q) => $team->game_id ? $q->where('game_id', $team->game_id) : $q->whereNull('game_id'))
                ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $value))])
                ->exists();
            if ($clash) {
                $fail('The other team in this game already has that name.');
            }
        };
    }

    /* ---------- Game titles (CS2, Valorant, Dota 2, …) ---------- */

    public function storeTitle(Request $request): RedirectResponse
    {
        $data = $this->validateTitle($request);

        $title = GameTitle::create([
            'name' => $data['name'],
            'slug' => $this->uniqueSlug($data['name']),
            'short' => strtoupper($data['short']),
            'color' => $data['color'] ?? '#ff2e88',
            'icon' => $request->hasFile('icon') ? $this->storeIcon($request->file('icon'), $data['name']) : null,
        ]);

        return back()->with('status', "Added {$title->name}. Add its maps in /admin.");
    }

    public function updateTitle(Request $request, GameTitle $title): RedirectResponse
    {
        $data = $this->validateTitle($request, $title);

        $title->fill([
            'name' => $data['name'],
            'short' => strtoupper($data['short']),
            'color' => $data['color'] ?? $title->color,
        ]);

        if ($request->hasFile('icon')) {
            $this->deleteUploadedIcon($title->icon);
            $title->icon = $this->storeIcon($request->file('icon'), $data['name']);
        }

        $title->save();

        return back()->with('status', "Updated {$title->name}.");
    }

    public function destroyTitle(GameTitle $title): RedirectResponse
    {
        if ($title->is_default) {
            return back()->with('error', "{$title->name} is a built-in game and can't be deleted.");
        }
        if ($title->games()->exists()) {
            return back()->with('error', "{$title->name} has hosted games — move or delete those first.");
        }

        $this->deleteUploadedIcon($title->icon);
        $title->delete(); // its maps are deleted with it

        return back()->with('status', "Deleted {$title->name}.");
    }

    /** Assign (or change) which title a hosted game is played in. Clears any veto in progress. */
    public function assignTitle(Request $request, Game $game): RedirectResponse
    {
        abort_if($game->status === 'finished', 422, 'Finished games are locked.');
        $data = $request->validate(['game_title_id' => ['required', Rule::exists('game_titles', 'id')]]);

        if ((int) $data['game_title_id'] !== $game->game_title_id) {
            $game->vetoes()->delete();
            $game->update(['game_title_id' => $data['game_title_id'], 'status' => 'setup', 'map_pool_size' => null]);
        }

        return back()->with('status', "Game set to {$game->gameTitle->name}.");
    }

    private function validateTitle(Request $request, ?GameTitle $title = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('game_titles', 'name')->ignore($title?->id)],
            'short' => ['required', 'string', 'max:12'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // Raster only: SVG uploads could carry scripts.
            'icon' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:1024'],
        ]);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'game';
        $slug = $base;
        for ($i = 2; GameTitle::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** Stored straight under public/ so it works on shared hosting without storage:link. */
    private function storeIcon(UploadedFile $file, string $name): string
    {
        $dir = 'uploads/titles';
        $filename = Str::slug($name).'-'.Str::random(8).'.'.$file->extension();
        $file->move(public_path($dir), $filename);

        return "{$dir}/{$filename}";
    }

    private function deleteUploadedIcon(?string $icon): void
    {
        if ($icon && str_starts_with($icon, 'uploads/titles/')) {
            File::delete(public_path($icon));
        }
    }
}
