<?php

namespace App\Services;

use App\Models\Game;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Discord bot helper: creates a voice channel per team (under a "Scrims" category)
 * and moves each team's players into it. Runs on demand — no queue or scheduler.
 *
 * Each team in a game gets its own role ("game-scrim-<id>-a" / "game-scrim-<id>-b"), given to its players.
 * A team channel is visible to everyone but only its own team's role can join it; everyone else, including the
 * other team, can only see it.
 *
 * Bot needs, in each server: View Channel, Connect, Move Members, Manage Channels, Manage Roles.
 * Its own role must sit above the game roles it creates (new roles go to the bottom, so that's the default).
 */
class Discord
{
    private const API = 'https://discord.com/api/v10';
    private const VOICE = 2;
    private const CATEGORY = 4;
    private const NOT_IN_VOICE = 40032;   // "Target user is not connected to voice"
    private const UNKNOWN_MEMBER = 10007;
    private const UNKNOWN_VOICE_STATE = 10065;

    private const VIEW_CHANNEL = 1024;
    private const MANAGE_CHANNELS = 16;
    private const CONNECT = 1048576;
    private const MOVE_MEMBERS = 16777216;
    private const MANAGE_ROLES = 268435456;

    /** View Channel + Manage Channels + Connect + Move Members + Manage Roles */
    public const INVITE_PERMISSIONS = self::VIEW_CHANNEL | self::MANAGE_CHANNELS | self::CONNECT | self::MOVE_MEMBERS | self::MANAGE_ROLES;

    /**
     * Names of the game's two team roles.
     *
     * @return array{a:string, b:string}
     */
    public static function roleNames(Game $game): array
    {
        return ['a' => 'game-scrim-'.$game->id.'-a', 'b' => 'game-scrim-'.$game->id.'-b'];
    }

    /** Bot application id: DISCORD_CLIENT_ID, or decoded from the first part of the bot token. */
    public static function clientId(): ?string
    {
        if ($id = config('services.discord.client_id')) {
            return (string) $id;
        }

        $first = explode('.', (string) config('services.discord.token'))[0] ?? '';
        $decoded = base64_decode(strtr($first, '-_', '+/').str_repeat('=', (4 - strlen($first) % 4) % 4), true);

        return $decoded !== false && ctype_digit($decoded) ? $decoded : null;
    }

    /** "Add to server" link with exactly the permissions the bot needs. Pre-selects a server when given. */
    public static function inviteUrl(?string $guildId = null): ?string
    {
        $clientId = self::clientId();
        if (! $clientId) {
            return null;
        }

        return 'https://discord.com/oauth2/authorize?'.http_build_query(array_filter([
            'client_id' => $clientId,
            'permissions' => self::INVITE_PERMISSIONS,
            'scope' => 'bot',
            'guild_id' => $guildId,
            'disable_guild_select' => $guildId ? 'true' : null,
        ]));
    }

    /** Ids of the servers the bot is in (cached for a minute). Null if Discord can't be reached. */
    public static function botGuildIds(): ?array
    {
        if (blank(config('services.discord.token'))) {
            return null;
        }

        return \Illuminate\Support\Facades\Cache::remember('discord:bot-guilds', 60, function () {
            $res = (new self)->send('get', '/users/@me/guilds');

            return $res->successful() ? collect($res->json())->pluck('id')->map(fn ($id) => (string) $id)->all() : null;
        });
    }

    /** Configured servers with whether the bot has joined and an invite link for each. */
    public static function serverStatus(): array
    {
        $joined = self::botGuildIds();

        return collect(self::guilds())->map(fn ($g, $key) => [
            'key' => $key,
            'label' => $g['label'],
            'id' => $g['id'],
            'joined' => $joined === null ? null : in_array((string) $g['id'], $joined, true),
            'invite' => self::inviteUrl($g['id']),
        ])->values()->all();
    }

    public static function configured(): bool
    {
        return filled(config('services.discord.token')) && ! empty(config('services.discord.guilds'));
    }

    /** @return array<string, array{label:string,id:string}> */
    public static function guilds(): array
    {
        return config('services.discord.guilds', []);
    }

    public static function guildLabel(?string $key): ?string
    {
        return $key ? (self::guilds()[$key]['label'] ?? $key) : null;
    }

    /** Pull a Discord user id out of a Discord CDN avatar URL. */
    public static function idFromAvatar(?string $url): ?string
    {
        return $url && preg_match('#cdn\.discordapp\.com/avatars/(\d{15,22})/#', $url, $m) ? $m[1] : null;
    }

    /**
     * Make sure both team channels exist (and carry the current team names), then move every
     * team player who is in voice in that server into their team's channel.
     *
     * @return array{moved:list<string>, not_in_voice:list<string>, not_in_server:list<string>, no_discord_id:list<string>, failed:list<string>}
     */
    public function moveGamePlayers(Game $game): array
    {
        if (! self::configured()) {
            throw new RuntimeException('Discord is not configured. Set DISCORD_BOT_TOKEN and a server id in .env.');
        }

        $guildId = self::guilds()[$game->discord_guild]['id'] ?? null;
        if (! $guildId) {
            throw new RuntimeException('Pick which Discord server this game is on first.');
        }

        $game->loadMissing(['teamA.players', 'teamB.players']);
        $result = ['moved' => [], 'not_in_voice' => [], 'not_in_server' => [], 'no_discord_id' => [], 'failed' => []];

        $channels = $this->guildChannels($guildId);
        $categoryId = $this->ensureCategory($guildId, $channels);
        $roles = $this->ensureGameRoles($guildId, $game);
        $botId = self::clientId() ?? $this->send('get', '/users/@me')->json('id');

        // Hand out the roles first, so each locked channel is open to its team before anyone is moved.
        $placed = [];
        foreach (['a' => $game->teamA, 'b' => $game->teamB] as $side => $team) {
            $overwrites = $this->lockedOverwrites($guildId, $roles[$side], $roles[$side === 'a' ? 'b' : 'a'], $botId);
            $channelId = $this->ensureTeamChannel($guildId, $team, $categoryId, $channels, $overwrites);

            foreach ($team->players as $player) {
                $placed[] = [$player, $channelId, $this->giveRole($guildId, $player, $roles[$side])];
            }
        }

        foreach ($placed as [$player, $channelId, $roleOutcome]) {
            $outcome = $roleOutcome ?? $this->movePlayer($game, $guildId, $player, $channelId);
            $result[$outcome][] = $player->name;
        }

        $game->update([
            'discord_synced_at' => now(),
            'discord_sync_summary' => self::summarize($result),
            'discord_cleaned_at' => null,
        ]);

        return $result;
    }

    public static function summarize(array $r): string
    {
        return collect([
            count($r['moved']) ? count($r['moved']).' moved' : null,
            count($r['not_in_voice']) ? count($r['not_in_voice']).' not in voice' : null,
            count($r['not_in_server']) ? count($r['not_in_server']).' not in server' : null,
            count($r['no_discord_id']) ? count($r['no_discord_id']).' without Discord ID' : null,
            count($r['failed']) ? count($r['failed']).' failed' : null,
        ])->filter()->join(', ') ?: 'no players on the teams';
    }

    /* ---------------------------------------------------------------- */

    /**
     * The game's two team roles, created if they don't exist yet.
     *
     * @return array{a:string, b:string}
     */
    private function ensureGameRoles(string $guildId, Game $game): array
    {
        $found = $this->findGameRoles($guildId, $game);
        $roles = [];

        foreach (self::roleNames($game) as $side => $name) {
            if (isset($found[$side])) {
                $roles[$side] = $found[$side];

                continue;
            }

            $res = $this->send('post', "/guilds/{$guildId}/roles", [
                'name' => $name,
                'permissions' => '0',
                'mentionable' => false,
                'hoist' => false,
            ]);
            if ($res->failed() || ! $res->json('id')) {
                $this->logFailure('create role '.$name, $res);
                throw new RuntimeException('Discord couldn\'t create the "'.$name.'" role ('.$res->status().'). Give the bot Manage Roles.');
            }
            $roles[$side] = (string) $res->json('id');
        }

        return $roles;
    }

    /** @return array<string, string> side ("a"/"b") => role id, for the roles that exist */
    private function findGameRoles(string $guildId, Game $game): array
    {
        $res = $this->send('get', "/guilds/{$guildId}/roles");
        if ($res->failed()) {
            $this->logFailure('list roles', $res);

            return [];
        }

        $byName = collect($res->json())->mapWithKeys(fn ($r) => [strtolower($r['name'] ?? '') => (string) $r['id']]);

        return collect(self::roleNames($game))
            ->map(fn ($name) => $byName[strtolower($name)] ?? null)
            ->filter()
            ->all();
    }

    /**
     * Give a player the game role. Returns null when that worked (or failed for a reason that shouldn't stop
     * the move), or an outcome key when the player can't be handled at all.
     */
    private function giveRole(string $guildId, User $player, string $roleId): ?string
    {
        if (! $player->discord_id) {
            return 'no_discord_id';
        }

        $res = $this->send('put', "/guilds/{$guildId}/members/{$player->discord_id}/roles/{$roleId}");
        if ($res->successful()) {
            return null;
        }
        if ($res->json('code') === self::UNKNOWN_MEMBER) {
            return 'not_in_server';
        }
        $this->logFailure("give role to {$player->name}", $res);

        return null;
    }

    /**
     * Everyone can see the channel but only the team's own role can join (the opposing team's role is denied too),
     * and the bot keeps full access.
     */
    private function lockedOverwrites(string $guildId, string $ownRoleId, string $otherRoleId, ?string $botId): array
    {
        $overwrites = [
            ['id' => $guildId, 'type' => 0, 'allow' => '0', 'deny' => (string) self::CONNECT],
            ['id' => $ownRoleId, 'type' => 0, 'allow' => (string) (self::VIEW_CHANNEL | self::CONNECT), 'deny' => '0'],
            ['id' => $otherRoleId, 'type' => 0, 'allow' => (string) self::VIEW_CHANNEL, 'deny' => (string) self::CONNECT],
        ];

        // Without this the bot would lock itself out of its own channel (unless it's an administrator).
        if ($botId) {
            $overwrites[] = ['id' => (string) $botId, 'type' => 1, 'allow' => (string) (self::VIEW_CHANNEL | self::CONNECT | self::MOVE_MEMBERS | self::MANAGE_CHANNELS), 'deny' => '0'];
        }

        return $overwrites;
    }

    private function movePlayer(Game $game, string $guildId, User $player, string $channelId): string
    {
        if (! $player->discord_id) {
            return 'no_discord_id';
        }

        // Where are they now? (also tells us if they're in voice / in the server at all)
        $state = $this->send('get', "/guilds/{$guildId}/voice-states/{$player->discord_id}");
        if ($state->status() === 404) {
            return $state->json('code') === self::UNKNOWN_MEMBER ? 'not_in_server' : 'not_in_voice';
        }
        $from = $state->successful() ? $state->json('channel_id') : null;
        if ($state->successful() && ! $from) {
            return 'not_in_voice';
        }

        $res = $this->send('patch', "/guilds/{$guildId}/members/{$player->discord_id}", ['channel_id' => $channelId]);

        $outcome = match (true) {
            $res->successful() => 'moved',
            $res->json('code') === self::NOT_IN_VOICE => 'not_in_voice',
            $res->json('code') === self::UNKNOWN_MEMBER, $res->status() === 404 => 'not_in_server',
            default => $this->logFailure("move {$player->name}", $res),
        };

        if ($outcome === 'moved') {
            // Keep the very first "from" channel if they get moved again during the same game.
            $existing = DB::table('game_discord_moves')->where('game_id', $game->id)->where('user_id', $player->id)->first();
            DB::table('game_discord_moves')->updateOrInsert(
                ['game_id' => $game->id, 'user_id' => $player->id],
                [
                    'guild_id' => $guildId,
                    'from_channel_id' => ($existing && ! $existing->moved_back_at && $existing->from_channel_id !== $channelId) ? $existing->from_channel_id : ($from !== $channelId ? $from : null),
                    'to_channel_id' => $channelId,
                    'moved_back_at' => null,
                    'updated_at' => now(),
                    'created_at' => $existing->created_at ?? now(),
                ],
            );
        }

        return $outcome;
    }

    /**
     * After the game: send everyone still sitting in a team channel back to where they were.
     * If their old channel can't be used (bot has no access, or it's gone), drop them in the lobby.
     * Team channels are only deleted when none of our players is left inside — deleting a channel
     * disconnects whoever is in it.
     *
     * @return array{returned:list<string>, lobby:list<string>, left:list<string>, stuck:list<string>, channels_deleted:int, channels_kept:int}
     */
    public function returnGamePlayers(Game $game): array
    {
        $guild = self::guilds()[$game->discord_guild] ?? null;
        $guildId = $guild['id'] ?? null;
        if (! self::configured() || ! $guildId) {
            throw new RuntimeException('Discord is not configured for this game.');
        }

        $result = ['returned' => [], 'lobby' => [], 'left' => [], 'stuck' => [], 'channels_deleted' => 0, 'channels_kept' => 0];
        $channels = collect($this->guildChannels($guildId))->keyBy('id');
        $teamIds = [$game->team_a_id, $game->team_b_id];
        $teamChannelIds = DB::table('team_discord_channels')->where('guild_id', $guildId)->whereIn('team_id', $teamIds)->pluck('channel_id')->all();
        $lobbyId = $this->lobbyChannel($guild, $channels, $teamChannelIds);

        $moves = DB::table('game_discord_moves')->where('game_id', $game->id)->whereNull('moved_back_at')->get();
        $users = User::whereIn('id', $moves->pluck('user_id'))->get()->keyBy('id');
        $stuckIn = []; // team channel id => true

        foreach ($moves as $move) {
            $user = $users[$move->user_id] ?? null;
            if (! $user?->discord_id) {
                continue;
            }

            $state = $this->send('get', "/guilds/{$guildId}/voice-states/{$user->discord_id}");
            $current = $state->successful() ? $state->json('channel_id') : null;

            if ($state->status() === 404 || ($state->successful() && $current !== $move->to_channel_id)) {
                $result['left'][] = $user->name; // disconnected or already moved somewhere else
            } else {
                // Still in the team channel (or we couldn't tell): try their old channel, then the lobby.
                $target = null;
                foreach (array_unique(array_filter([$move->from_channel_id, $lobbyId])) as $candidate) {
                    $res = $this->send('patch', "/guilds/{$guildId}/members/{$user->discord_id}", ['channel_id' => $candidate]);
                    if ($res->successful()) {
                        $target = $candidate;
                        break;
                    }
                    $this->logFailure("move {$user->name} to {$candidate}", $res);
                }

                if ($target && $target === $move->from_channel_id) {
                    $result['returned'][] = $user->name;
                } elseif ($target) {
                    $result['lobby'][] = $user->name;
                } else {
                    $result['stuck'][] = $user->name;
                    $stuckIn[$move->to_channel_id] = true;
                }
            }

            DB::table('game_discord_moves')->where('id', $move->id)->update(['moved_back_at' => now(), 'updated_at' => now()]);
        }

        // Delete the team channels nobody of ours is stuck in.
        $deleted = [];
        $parents = [];
        foreach ($teamChannelIds as $channelId) {
            if (isset($stuckIn[$channelId])) {
                $result['channels_kept']++;

                continue;
            }
            if ($channels->has($channelId)) {
                $parents[] = $channels[$channelId]['parent_id'] ?? null;
                $del = $this->send('delete', "/channels/{$channelId}");
                $del->successful() ? $result['channels_deleted']++ : $this->logFailure('delete channel '.$channelId, $del);
            }
            $deleted[] = $channelId;
        }
        DB::table('team_discord_channels')->where('guild_id', $guildId)->whereIn('channel_id', $deleted)->delete();

        // Drop the team roles once their channels are gone (keep them while someone is still inside one).
        if (! $result['channels_kept']) {
            foreach ($this->findGameRoles($guildId, $game) as $roleId) {
                $del = $this->send('delete', "/guilds/{$guildId}/roles/{$roleId}");
                if ($del->failed()) {
                    $this->logFailure('delete role '.$roleId, $del);
                }
            }
        }

        // Remove the scrims category if it's now empty.
        foreach (array_unique(array_filter($parents)) as $parentId) {
            $stillUsed = $channels->contains(fn ($c) => ($c['parent_id'] ?? null) === $parentId && ! in_array($c['id'], $deleted, true));
            if (! $stillUsed && strcasecmp($channels[$parentId]['name'] ?? '', (string) config('services.discord.category')) === 0) {
                $this->send('delete', "/channels/{$parentId}");
            }
        }

        $game->update(['discord_cleaned_at' => now()]);

        return $result;
    }

    /** Lobby for players whose old channel can't be used: the configured one, else the first open voice channel. */
    private function lobbyChannel(array $guild, \Illuminate\Support\Collection $channels, array $teamChannelIds): ?string
    {
        if (filled($guild['lobby'] ?? null)) {
            return (string) $guild['lobby'];
        }

        $categoryIds = $channels->filter(fn ($c) => ($c['type'] ?? null) === self::CATEGORY
            && strcasecmp($c['name'], (string) config('services.discord.category')) === 0)->keys()->all();

        return $channels
            ->filter(fn ($c) => ($c['type'] ?? null) === self::VOICE
                && ! in_array($c['id'], $teamChannelIds, true)
                && ! in_array($c['parent_id'] ?? null, $categoryIds, true))
            ->sortBy('position')
            ->keys()
            ->first();
    }

    public static function summarizeReturn(array $r): string
    {
        return collect([
            count($r['returned']) ? count($r['returned']).' moved back' : null,
            count($r['lobby'] ?? []) ? count($r['lobby']).' moved to the lobby (no access to their old channel)' : null,
            count($r['left']) ? count($r['left']).' had already left' : null,
            count($r['stuck'] ?? []) ? count($r['stuck']).' could not be moved ('.implode(', ', $r['stuck']).')' : null,
            $r['channels_deleted'] ? $r['channels_deleted'].' team '.\Illuminate\Support\Str::plural('channel', $r['channels_deleted']).' deleted' : null,
            ($r['channels_kept'] ?? 0) ? $r['channels_kept'].' team '.\Illuminate\Support\Str::plural('channel', $r['channels_kept']).' kept so nobody gets disconnected' : null,
        ])->filter()->join(', ') ?: 'nothing to clean up';
    }

    /** Run the post-game return + cleanup if this game used Discord; never throws. */
    public static function afterGameFinished(Game $game): ?string
    {
        if (! self::configured() || ! $game->discord_guild || $game->discord_cleaned_at || ! $game->discord_synced_at) {
            return null;
        }

        try {
            return self::summarizeReturn(app(self::class)->returnGamePlayers($game));
        } catch (\Throwable $e) {
            Log::warning('Discord cleanup failed', ['game' => $game->id, 'error' => $e->getMessage()]);

            return 'cleanup failed: '.$e->getMessage();
        }
    }

    private function guildChannels(string $guildId): array
    {
        $res = $this->send('get', "/guilds/{$guildId}/channels");
        if ($res->failed()) {
            $this->logFailure('list channels', $res);
            throw new RuntimeException('Discord refused to list channels ('.$res->status().'). Is the bot in that server with View Channel permission?');
        }

        return $res->json();
    }

    private function ensureCategory(string $guildId, array &$channels): ?string
    {
        $name = config('services.discord.category');
        if (blank($name)) {
            return null;
        }

        foreach ($channels as $c) {
            if (($c['type'] ?? null) === self::CATEGORY && strcasecmp($c['name'], $name) === 0) {
                return $c['id'];
            }
        }

        return $this->createChannel($guildId, ['name' => $name, 'type' => self::CATEGORY], $channels);
    }

    private function ensureTeamChannel(string $guildId, Team $team, ?string $categoryId, array &$channels, array $overwrites): string
    {
        $byId = collect($channels)->keyBy('id');
        $stored = DB::table('team_discord_channels')->where('team_id', $team->id)->where('guild_id', $guildId)->value('channel_id');

        // 1) the channel we created before, or 2) an existing voice channel with the team's name
        $existingId = ($stored && $byId->has($stored)) ? $stored
            : (collect($channels)->first(fn ($c) => ($c['type'] ?? null) === self::VOICE && strcasecmp($c['name'], $team->name) === 0)['id'] ?? null);

        if ($existingId) {
            // Rename it if the team was renamed, and lock it to this game's role.
            $res = $this->send('patch', "/channels/{$existingId}", ['name' => $team->name, 'permission_overwrites' => $overwrites]);
            if ($res->failed()) {
                $this->logFailure("lock channel {$existingId}", $res);
                throw new RuntimeException('Discord couldn\'t lock the "'.$team->name.'" channel to the game role ('.$res->status().'). Give the bot Manage Roles.');
            }
            if ($existingId === $stored) {
                return $stored;
            }
        }

        // 3) otherwise create one
        $channelId = $existingId ?? $this->createChannel($guildId, array_filter([
            'name' => $team->name,
            'type' => self::VOICE,
            'parent_id' => $categoryId,
            'permission_overwrites' => $overwrites,
        ]), $channels);

        DB::table('team_discord_channels')->updateOrInsert(
            ['team_id' => $team->id, 'guild_id' => $guildId],
            ['channel_id' => $channelId, 'updated_at' => now(), 'created_at' => now()],
        );

        return $channelId;
    }

    private function createChannel(string $guildId, array $payload, array &$channels): string
    {
        $res = $this->send('post', "/guilds/{$guildId}/channels", $payload);
        if ($res->failed()) {
            $this->logFailure('create channel '.$payload['name'], $res);
            throw new RuntimeException("Discord couldn't create the \"{$payload['name']}\" channel ({$res->status()}). Give the bot Manage Channels.");
        }
        $channels[] = $res->json();

        return $res->json('id');
    }

    /**
     * DM players that they were put on a team. Only players with a Discord ID; failures are logged, never thrown
     * (people can have DMs from server members turned off).
     *
     * @param  iterable<User>  $players
     * @return int how many DMs were sent
     */
    public static function notifyTeamPlacement(Game $game, Team $team, iterable $players): int
    {
        if (! filled(config('services.discord.token'))) {
            return 0;
        }

        $self = app(self::class);
        $when = $game->scheduled_at ? ' · starts <t:'.$game->scheduled_at->getTimestamp().':F>' : '';
        $sent = 0;

        foreach ($players as $player) {
            if (! $player->discord_id) {
                continue;
            }
            try {
                $dm = $self->send('post', '/users/@me/channels', ['recipient_id' => (string) $player->discord_id]);
                if (! $dm->successful() || ! $dm->json('id')) {
                    $self->logFailure("open DM with {$player->name}", $dm);
                    continue;
                }
                $msg = $self->send('post', '/channels/'.$dm->json('id').'/messages', [
                    'content' => "🎮 You're on **{$team->name}** for **{$game->title}**{$when}.\nOpen your game page: ".route('game'),
                    'allowed_mentions' => ['parse' => []],
                ]);
                $msg->successful() ? $sent++ : $self->logFailure("DM {$player->name}", $msg);
            } catch (\Throwable $e) {
                Log::warning('Discord: team DM failed', ['player' => $player->id, 'error' => $e->getMessage()]);
            }
        }

        return $sent;
    }

    private function send(string $method, string $path, array $data = []): Response
    {
        $res = $this->http()->{$method}(self::API.$path, $data ?: null);

        // Respect one rate-limit retry.
        if ($res->status() === 429) {
            usleep((int) min(5, (float) $res->json('retry_after', 1)) * 1_000_000 + 100_000);
            $res = $this->http()->{$method}(self::API.$path, $data ?: null);
        }

        return $res;
    }

    private function http(): PendingRequest
    {
        return Http::withHeaders([
            'Authorization' => 'Bot '.config('services.discord.token'),
            'User-Agent' => 'DiscordBot (scrims, 1.0)',
        ])->acceptJson()->asJson()->timeout(10);
    }

    private function logFailure(string $what, Response $res): string
    {
        Log::warning("Discord: {$what} failed", ['status' => $res->status(), 'body' => $res->body()]);

        return 'failed';
    }
}
