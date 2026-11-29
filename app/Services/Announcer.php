<?php

namespace App\Services;

use App\Models\Game;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Posts game announcements to a Discord channel through a webhook
 * (Channel settings → Integrations → Webhooks → New webhook → Copy URL).
 *
 * Uses the webhook of the game's Discord server (DISCORD_WEBHOOK_SNYPETV / DISCORD_WEBHOOK_ZENO),
 * falling back to DISCORD_ANNOUNCE_WEBHOOK. Nothing is sent when no webhook is set.
 * Never throws: a Discord outage must not break running the game.
 */
class Announcer
{
    private const ORANGE = 0xFF7A18;
    private const CYAN = 0x22D3FF;
    private const GREEN = 0x53FC18;

    public static function scheduled(Game $game): void
    {
        if (! $game->scheduled_at) {
            return;
        }

        $at = $game->scheduled_at->getTimestamp();
        self::send($game, [
            'title' => "📅 {$game->title} is scheduled",
            'description' => self::matchup($game)."\nStarts <t:{$at}:F> (<t:{$at}:R>)",
            'color' => self::CYAN,
        ]);
    }

    public static function checkinStarted(Game $game): void
    {
        $deadline = $game->checkin_deadline?->getTimestamp();
        self::send($game, [
            'title' => "🔔 Check-in is open: {$game->title}",
            'description' => self::matchup($game)."\nBoth teams must join"
                .($deadline ? " before <t:{$deadline}:t> (<t:{$deadline}:R>)" : '')
                .'. A team that doesn\'t show up is disqualified.',
            'color' => self::ORANGE,
        ]);
    }

    public static function finished(Game $game): void
    {
        $game->loadMissing(['teamA', 'teamB', 'winner', 'forfeitTeam']);
        if (! $game->winner) {
            return;
        }

        if ($game->forfeitTeam) {
            $result = "**{$game->winner->name}** wins — {$game->forfeitTeam->name} didn't check in.";
        } else {
            $wins = $game->mapWins();
            $score = ($wins[$game->team_a_id] ?? 0) + ($wins[$game->team_b_id] ?? 0) > 0
                ? " ({$game->teamA->name} {$wins[$game->team_a_id]} – {$wins[$game->team_b_id]} {$game->teamB->name})"
                : '';
            $result = "**{$game->winner->name}** wins{$score}!";
        }

        self::send($game, [
            'title' => "🏆 Result: {$game->title}",
            'description' => $result,
            'color' => self::GREEN,
        ]);
    }

    public static function webhookFor(Game $game): ?string
    {
        $perServer = $game->discord_guild ? config("services.discord.webhooks.{$game->discord_guild}") : null;

        return filled($perServer) ? $perServer : (config('services.discord.webhooks.default') ?: null);
    }

    private static function matchup(Game $game): string
    {
        $game->loadMissing(['teamA', 'teamB', 'gameTitle']);

        return ($game->hasTeams() ? "**{$game->teamA->name}** vs **{$game->teamB->name}**" : 'Teams to be announced')
            .($game->gameTitle ? " · {$game->gameTitle->name}" : '')
            .($game->best_of ? " · Bo{$game->best_of}" : '');
    }

    private static function send(Game $game, array $embed): void
    {
        $url = self::webhookFor($game);
        if (! $url) {
            return;
        }

        try {
            $res = Http::timeout(5)->asJson()->post($url, [
                'username' => mb_substr(\App\Support\Site::get('layout.brand_name'), 0, 80), // Discord caps webhook names at 80
                'allowed_mentions' => ['parse' => []], // team names can't ping @everyone
                'embeds' => [$embed + [
                    'url' => route('matches.show', $game),
                    'timestamp' => now()->toIso8601String(),
                    'footer' => ['text' => \App\Support\Site::get('layout.brand_name')],
                ]],
            ]);

            if ($res->failed()) {
                Log::warning('Discord announcement failed', ['game' => $game->id, 'status' => $res->status(), 'body' => $res->body()]);
            }
        } catch (Throwable $e) {
            Log::warning('Discord announcement failed', ['game' => $game->id, 'error' => $e->getMessage()]);
        }
    }
}
