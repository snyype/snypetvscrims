<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Badges on player profiles, worked out from finished games (nothing is stored).
 * $stats: the player's PlayerStat rows for finished games, newest first, with game loaded.
 */
class Achievements
{
    /** @return list<array{icon:string, name:string, how:string, earned:bool}> */
    public static function for(Collection $stats, int $captainGames = 0): array
    {
        $ranked = $stats->whereNotNull('points');
        $won = fn ($s) => $s->team_id && $s->team_id === $s->game->winner_id;
        $wins = $ranked->filter($won)->count();

        // Longest run of wins, oldest to newest.
        $best = $run = 0;
        foreach ($ranked->sortBy(fn ($s) => $s->game->finished_at?->getTimestamp() ?? 0) as $s) {
            $run = $won($s) ? $run + 1 : 0;
            $best = max($best, $run);
        }

        $list = [
            ['🎮', 'First game', 'Play a game', $ranked->count() >= 1],
            ['🏆', 'First win', 'Win a game', $wins >= 1],
            ['🔟', 'Regular', 'Play 10 games', $ranked->count() >= 10],
            ['💯', 'Veteran', 'Play 25 games', $ranked->count() >= 25],
            ['🔥', 'Hot streak', 'Win 3 games in a row', $best >= 3],
            ['⭐', 'MVP', 'Be MVP of a game', $ranked->where('is_mvp', true)->count() >= 1],
            ['🌟', 'MVP ×5', 'Be MVP five times', $ranked->where('is_mvp', true)->count() >= 5],
            ['💀', 'Fragger', '25+ kills in one game', $ranked->contains(fn ($s) => $s->kills >= 25)],
            ['🤝', 'Team player', '15+ assists in one game', $ranked->contains(fn ($s) => $s->assists >= 15)],
            ['🛡️', 'Untouchable', '10+ kills with 3 or fewer deaths', $ranked->contains(fn ($s) => $s->kills >= 10 && $s->deaths <= 3)],
            ['👑', 'Captain', 'Captain a team', $captainGames >= 1],
        ];

        return array_map(fn ($a) => ['icon' => $a[0], 'name' => $a[1], 'how' => $a[2], 'earned' => $a[3]], $list);
    }
}
