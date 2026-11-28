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
                $result[$this->movePlayer($guildId, $player, $channelId)][] = $player->name;
            }
        }

        $game->update([
            'discord_synced_at' => now(),
            'discord_sync_summary' => self::summarize($result),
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

    private function movePlayer(string $guildId, User $player, string $channelId): string
    {
        if (! $player->discord_id) {
            return 'no_discord_id';
        }

        $res = $this->send('patch', "/guilds/{$guildId}/members/{$player->discord_id}", ['channel_id' => $channelId]);

        return match (true) {
            $res->successful() => 'moved',
            $res->json('code') === self::NOT_IN_VOICE => 'not_in_voice',
            $res->json('code') === self::UNKNOWN_MEMBER, $res->status() === 404 => 'not_in_server',
            default => $this->logFailure("move {$player->name}", $res),
        };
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
