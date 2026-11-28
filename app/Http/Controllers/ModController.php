<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameBackup;
use App\Models\GameTitle;
use App\Models\Map;
use App\Models\Team;
use App\Models\User;
use App\Services\Discord;
use App\Support\Leaderboard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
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
            'teams' => Team::with(['players', 'captain'])->get(),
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

        $teams = Team::orderBy('id')->take(2)->pluck('id');
        if ($teams->count() < 2) {
            return back()->with('error', 'Two teams are needed to create a game.');
        }

        $game = Game::create($data + ['team_a_id' => $teams[0], 'team_b_id' => $teams[1]]);

        return redirect()->route('mod.games.show', $game)->with('status', 'Game created. Run the toss next.');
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
        ]);
    }

    /** Set or clear when the game starts (app timezone). */
    public function schedule(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate(['scheduled_at' => ['nullable', 'date']]);
        $game->update(['scheduled_at' => $request->boolean('clear') ? null : ($data['scheduled_at'] ?? null)]);

        return back()->with('status', $game->scheduled_at
            ? 'Start time set to '.$game->scheduled_at->format('D, M j · g:i A').'.'
            : 'Start time cleared.');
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

        return back()->with('status', 'Game restarted from the start. A backup was saved — restore it below if needed.');
    }

    public function restoreBackup(Request $request, Game $game, GameBackup $backup): RedirectResponse
    {
        $game->restoreBackup($backup, $request->user());

        return redirect()->route('mod.games.show', $game)
            ->with('status', 'Restored the backup from '.$backup->created_at->format('M j, g:i A').'. The previous state was backed up too.');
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
        Leaderboard::scoreGame($game); // re-score if the game is already finished

        return back()->with('status', $game->status === 'finished' ? 'Scores saved — leaderboard updated.' : 'Scores saved.');
    }

    public function setWinner(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate(['winner_id' => ['nullable', Rule::in([$game->team_a_id, $game->team_b_id])]]);

        $game->update(empty($data['winner_id'])
            ? ['winner_id' => null, 'forfeit_team_id' => null, 'status' => $game->vetoes()->exists() ? 'live' : 'setup', 'finished_at' => null]
            : ['winner_id' => $data['winner_id'], 'forfeit_team_id' => null, 'status' => 'finished', 'finished_at' => now()]);

        // Game over -> score every player for the leaderboard (or clear scores if the winner was removed).
        Leaderboard::scoreGame($game);

        // ...and send everyone back from the Discord team channels, then delete those channels.
        $discord = $game->status === 'finished' ? Discord::afterGameFinished($game) : null;

        return back()->with('status', ($game->winner ? $game->winner->name.' wins! Leaderboard updated.' : 'Winner cleared.')
            .($discord ? " Discord: {$discord}." : ''));
    }

    /** Mods/admins: set team name and captain. */
    public function updateTeam(Request $request, Team $team): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('teams', 'name')->ignore($team->id)],
            'captain_id' => ['nullable', Rule::exists('users', 'id')->where('team_id', $team->id)],
        ]);

        $team->update(['name' => trim($data['name']), 'captain_id' => $data['captain_id'] ?? null]);

        return back()->with('status', "{$team->sideLabel()} saved: {$team->name}".($team->captain ? ", captain {$team->captain->name}." : ', no captain.'));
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
