<?php

namespace App\Support;

use App\Models\Badge;
use App\Models\Game;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Random badge drops after a game.
 *
 * When a game is finished (winner declared), every player who played (has a stats row) gets ONE roll.
 * Droppable badges they don't have yet are tried rarest first, each at its rarity's chance
 * (Badge::RARITIES); the first hit is theirs, so at most one badge per player per game.
 * The roll is stored in badge_drops, so clearing and re-declaring the winner never rolls again.
 * A dropped badge is unseen until the player's next page, which plays the "Badge drop!" reveal.
 */
class BadgeDrops
{
    /** Swap in a fixed roller for tests: fn (): float in [0, 1). */
    public static ?Closure $roller = null;

    private static function roll(): float
    {
        return self::$roller ? (self::$roller)() : random_int(0, 999_999) / 1_000_000;
    }

    /**
     * Roll for everyone who played in this finished game.
     *
     * @return array<int, Badge> user id => badge they got (only those who got one)
     */
    public static function rollFor(Game $game): array
    {
        if ($game->status !== 'finished' || ! $game->winner_id) {
            return [];
        }

        try {
            $pool = Badge::where('droppable', true)->get()->sortByDesc(fn (Badge $b) => $b->rarityRank())->values();
            $userIds = $game->stats()->pluck('user_id')->unique()->values();
            $already = DB::table('badge_drops')->where('game_id', $game->id)->whereIn('user_id', $userIds)->pluck('user_id')->all();
            $owned = DB::table('badge_user')->whereIn('user_id', $userIds)->get(['user_id', 'badge_id'])->groupBy('user_id')
                ->map(fn ($rows) => $rows->pluck('badge_id')->all());

            $won = [];
            foreach ($userIds->diff($already) as $userId) {
                $badge = null;
                foreach ($pool as $candidate) {
                    if (in_array($candidate->id, $owned[$userId] ?? [], true)) {
                        continue;
                    }
                    if (self::roll() < $candidate->dropChance()) {
                        $badge = $candidate;
                        break;
                    }
                }

                DB::transaction(function () use ($game, $userId, $badge) {
                    DB::table('badge_drops')->insertOrIgnore([
                        'game_id' => $game->id, 'user_id' => $userId, 'badge_id' => $badge?->id, 'rolled_at' => now(),
                    ]);
                    if ($badge) {
                        DB::table('badge_user')->insertOrIgnore([
                            'badge_id' => $badge->id, 'user_id' => $userId, 'source' => 'drop',
                            'awarded_at' => now(), 'seen_at' => null, 'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                });

                if ($badge) {
                    $won[$userId] = $badge;
                }
            }

            if ($won) {
                $names = \App\Models\User::whereIn('id', array_keys($won))->pluck('name', 'id');
                Activity::log('badge', 'Badge drops: '.collect($won)->map(fn ($b, $uid) => "{$names[$uid]} got {$b->name} ({$b->rarityLabel()})")->join(', ').'.', $game);
            }

            return $won;
        } catch (Throwable $e) {
            // A drop must never break finishing a game.
            Log::warning('Badge drops failed', ['game' => $game->id, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Badges this user got but hasn't seen the reveal for yet (drops and admin gifts). Marks them seen.
     *
     * @return \Illuminate\Support\Collection<int, Badge>
     */
    public static function takeUnseen(int $userId): \Illuminate\Support\Collection
    {
        try {
            $badges = Badge::query()->join('badge_user', 'badge_user.badge_id', '=', 'badges.id')
                ->where('badge_user.user_id', $userId)->whereNull('badge_user.seen_at')
                ->orderBy('badge_user.awarded_at')
                ->get(['badges.*', 'badge_user.source as pivot_source']);
            if ($badges->isNotEmpty()) {
                DB::table('badge_user')->where('user_id', $userId)->whereNull('seen_at')->update(['seen_at' => now()]);
            }

            return $badges;
        } catch (Throwable) {
            return collect(); // e.g. not migrated yet
        }
    }
}
