<?php

namespace App\Support;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\PlayerStat;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Scrim Rating (SR) — our own ranking.
 *
 * Per finished game, each player earns match points:
 *   points = 3·kills + 1.5·assists − 2·deaths + 5 (played) + 20 (team won) + 10 (MVP), never below 0
 * MVP = the player with the best impact (kills + 0.5·assists − 0.5·deaths) in that game.
 *
 * Per game title, a player's rating smooths their average over how many games they've played,
 * so one lucky game doesn't top the board:
 *   SR = round( average points × games / (games + 2) × 10 )
 */
class Leaderboard
{
    public const KILL = 3.0;
    public const ASSIST = 1.5;
    public const DEATH = -2.0;
    public const PLAYED = 5;
    public const WIN = 20;
    public const MVP = 10;
    public const SMOOTHING = 2;

    /** Score every player in a finished game; clears scores if the game is not finished. */
    public static function scoreGame(Game $game): void
    {
        $stats = $game->stats()->get();

        if ($game->status !== 'finished' || ! $game->winner_id || $stats->isEmpty()) {
            $game->stats()->update(['points' => null, 'is_mvp' => false]);

            return;
        }

        $mvp = $stats->sortByDesc(fn (PlayerStat $s) => [self::impact($s), $s->kills])->first();

        DB::transaction(function () use ($stats, $game, $mvp) {
            foreach ($stats as $s) {
                $isMvp = $s->is($mvp);
                $s->forceFill([
                    'is_mvp' => $isMvp,
                    'points' => self::points($s->kills, $s->deaths, $s->assists, $s->team_id === $game->winner_id, $isMvp),
                ])->saveQuietly();
            }
        });

        // Everyone who played gets one roll for a droppable badge (once per game; never throws).
        BadgeDrops::rollFor($game);
    }

    public static function impact(PlayerStat $s): float
    {
        return $s->kills + 0.5 * $s->assists - 0.5 * $s->deaths;
    }

    public static function points(int $k, int $d, int $a, bool $won, bool $mvp): int
    {
        $p = self::KILL * $k + self::ASSIST * $a + self::DEATH * $d + self::PLAYED
            + ($won ? self::WIN : 0) + ($mvp ? self::MVP : 0);

        return (int) max(0, round($p));
    }

    public static function rating(float $avgPoints, int $games): int
    {
        return (int) round($avgPoints * $games / ($games + self::SMOOTHING) * 10);
    }

    /**
     * Ranked players for one game title (finished games only), for its current season unless $season is given.
     *
     * @return Collection<int, object{rank:int,user:User,games:int,wins:int,kills:int,deaths:int,assists:int,mvps:int,kda:float,win_rate:int,avg_points:float,rating:int}>
     */
    public static function forTitle(GameTitle $title, ?int $limit = null, ?int $season = null): Collection
    {
        $rows = PlayerStat::query()
            ->join('games', 'games.id', '=', 'player_stats.game_id')
            ->where('games.status', 'finished')
            ->where('games.game_title_id', $title->id)
            ->where('games.season', $season ?? $title->season ?? 1)
            ->whereNotNull('player_stats.points')
            ->groupBy('player_stats.user_id')
            ->selectRaw('player_stats.user_id,
                COUNT(*) as games,
                SUM(CASE WHEN player_stats.team_id = games.winner_id THEN 1 ELSE 0 END) as wins,
                SUM(player_stats.kills) as kills, SUM(player_stats.deaths) as deaths, SUM(player_stats.assists) as assists,
                SUM(CASE WHEN player_stats.is_mvp THEN 1 ELSE 0 END) as mvps,
                AVG(player_stats.points) as avg_points')
            ->get();

        $users = User::whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id');

        $ranked = $rows
            ->filter(fn ($r) => $users->has($r->user_id))
            ->map(function ($r) use ($users) {
                $games = (int) $r->games;
                $avg = (float) $r->avg_points;

                return (object) [
                    'user' => $users[$r->user_id],
                    'games' => $games,
                    'wins' => (int) $r->wins,
                    'kills' => (int) $r->kills,
                    'deaths' => (int) $r->deaths,
                    'assists' => (int) $r->assists,
                    'mvps' => (int) $r->mvps,
                    'kda' => round(($r->kills + $r->assists) / max(1, $r->deaths), 2),
                    'win_rate' => (int) round($r->wins / max(1, $games) * 100),
                    'avg_points' => round($avg, 1),
                    'rating' => self::rating($avg, $games),
                ];
            })
            ->sortBy([['rating', 'desc'], ['kda', 'desc'], ['kills', 'desc']])
            ->values()
            ->map(function ($row, $i) {
                $row->rank = $i + 1;

                return $row;
            });

        return $limit ? $ranked->take($limit) : $ranked;
    }
}
