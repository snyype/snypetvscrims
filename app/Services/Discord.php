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
 * Bot needs, in each server: View Channel, Connect, Move Members, Manage Channels.
 */
class Discord
{
    private const API = 'https://discord.com/api/v10';
    private const VOICE = 2;
    private const CATEGORY = 4;
    private const NOT_IN_VOICE = 40032;   // "Target user is not connected to voice"
    private const UNKNOWN_MEMBER = 10007;
    private const UNKNOWN_VOICE_STATE = 10065;

    /** View Channel + Manage Channels + Connect + Move Members */
    public const INVITE_PERMISSIONS = 1024 | 16 | 1048576 | 16777216;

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

        foreach ([$game->teamA, $game->teamB] as $team) {
            $channelId = $this->ensureTeamChannel($guildId, $team, $categoryId, $channels);

            foreach ($team->players as $player) {
                $result[$this->movePlayer($game, $guildId, $player, $channelId)][] = $player->name;
            }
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
     * After the game: send everyone still sitting in a team channel back to where they were,
     * then delete the team channels (and the category if nothing else is in it).
     *
     * @return array{returned:list<string>, left:list<string>, channels_deleted:int}
     */
    public function returnGamePlayers(Game $game): array
    {
        $guildId = self::guilds()[$game->discord_guild]['id'] ?? null;
        if (! self::configured() || ! $guildId) {
            throw new RuntimeException('Discord is not configured for this game.');
        }

        $result = ['returned' => [], 'left' => [], 'channels_deleted' => 0];
        $channels = collect($this->guildChannels($guildId))->keyBy('id');
        $moves = DB::table('game_discord_moves')->where('game_id', $game->id)->whereNull('moved_back_at')->get();
        $users = User::whereIn('id', $moves->pluck('user_id'))->get()->keyBy('id');

        foreach ($moves as $move) {
            $user = $users[$move->user_id] ?? null;
            if (! $user?->discord_id) {
                continue;
            }

            // Only move people who are still in the team channel we put them in.
            $state = $this->send('get', "/guilds/{$guildId}/voice-states/{$user->discord_id}");
            if ($state->successful() && $state->json('channel_id') === $move->to_channel_id
                && $move->from_channel_id && $channels->has($move->from_channel_id)) {
                $res = $this->send('patch', "/guilds/{$guildId}/members/{$user->discord_id}", ['channel_id' => $move->from_channel_id]);
                $res->successful() ? $result['returned'][] = $user->name : $this->logFailure("move back {$user->name}", $res);
            } else {
                $result['left'][] = $user->name; // already left, moved elsewhere, or their old channel is gone
            }

            DB::table('game_discord_moves')->where('id', $move->id)->update(['moved_back_at' => now(), 'updated_at' => now()]);
        }

        // Clean up the team channels for this server.
        $teamIds = [$game->team_a_id, $game->team_b_id];
        $rows = DB::table('team_discord_channels')->where('guild_id', $guildId)->whereIn('team_id', $teamIds)->get();
        $parents = [];
        foreach ($rows as $row) {
            if ($channels->has($row->channel_id)) {
                $parents[] = $channels[$row->channel_id]['parent_id'] ?? null;
                $del = $this->send('delete', "/channels/{$row->channel_id}");
                $del->successful() ? $result['channels_deleted']++ : $this->logFailure('delete channel '.$row->channel_id, $del);
            }
        }
        DB::table('team_discord_channels')->where('guild_id', $guildId)->whereIn('team_id', $teamIds)->delete();

        // Remove the scrims category if it's now empty.
        $deleted = $rows->pluck('channel_id')->all();
        foreach (array_unique(array_filter($parents)) as $parentId) {
            $stillUsed = $channels->contains(fn ($c) => ($c['parent_id'] ?? null) === $parentId && ! in_array($c['id'], $deleted, true));
            if (! $stillUsed && strcasecmp($channels[$parentId]['name'] ?? '', (string) config('services.discord.category')) === 0) {
                $this->send('delete', "/channels/{$parentId}");
            }
        }

        $game->update(['discord_cleaned_at' => now()]);

        return $result;
    }

    public static function summarizeReturn(array $r): string
    {
        return collect([
            count($r['returned']) ? count($r['returned']).' moved back' : null,
            count($r['left']) ? count($r['left']).' had already left' : null,
            $r['channels_deleted'] ? $r['channels_deleted'].' team '.\Illuminate\Support\Str::plural('channel', $r['channels_deleted']).' deleted' : null,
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

    private function ensureTeamChannel(string $guildId, Team $team, ?string $categoryId, array &$channels): string
    {
        $byId = collect($channels)->keyBy('id');
        $stored = DB::table('team_discord_channels')->where('team_id', $team->id)->where('guild_id', $guildId)->value('channel_id');

        // 1) the channel we created before (rename it if the team was renamed)
        if ($stored && $byId->has($stored)) {
            if ($byId[$stored]['name'] !== $team->name) {
                $this->send('patch', "/channels/{$stored}", ['name' => $team->name]);
            }

            return $stored;
        }

        // 2) an existing voice channel with the team's name
        $existing = collect($channels)->first(fn ($c) => ($c['type'] ?? null) === self::VOICE && strcasecmp($c['name'], $team->name) === 0);

        // 3) otherwise create one
        $channelId = $existing['id'] ?? $this->createChannel($guildId, array_filter([
            'name' => $team->name,
            'type' => self::VOICE,
            'parent_id' => $categoryId,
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
