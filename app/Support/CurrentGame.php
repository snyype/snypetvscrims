<?php

namespace App\Support;

use App\Models\Game;
use App\Models\Team;
use Illuminate\Support\Facades\DB;

/**
 * Which game each player is playing right now, and on which team.
 *
 * Several games can run at once. A player can be on a team in only one unfinished game at a time
 * (see Game::busyElsewhere), so "their" game is that one. If they aren't in any unfinished game,
 * it is the featured game (Game::current(), usually the newest) if they played in it.
 *
 * Worked out once per request; cleared whenever a game, team or roster changes.
 */
class CurrentGame
{
    private const KEY = 'scrims.current-game';

    /** The featured game: newest unfinished one, else the newest overall (homepage hero, admin overview). */
    public static function game(): ?Game
    {
        return self::state()['featured'];
    }

    /** @return list<Team> the featured game's two teams (empty if it has none) */
    public static function teams(): array
    {
        return self::state()['featuredTeams'];
    }

    /** The team this user is on in their game, or null. */
    public static function teamFor(?int $userId): ?Team
    {
        return $userId ? (self::state()['byUser'][$userId] ?? null) : null;
    }

    /** The game this user is playing (or last played, if it's the featured one), or null. */
    public static function gameFor(?int $userId): ?Game
    {
        $team = self::teamFor($userId);

        return $team ? self::state()['games'][self::state()['gameOfTeam'][$team->id]] ?? null : null;
    }

    public static function flush(): void
    {
        app()->forgetInstance(self::KEY);
    }

    private static function state(): array
    {
        if (app()->bound(self::KEY)) {
            return app(self::KEY);
        }

        $featured = Game::current();
        // Unfinished games first (newest first), then the featured game if it's already finished.
        $games = Game::happening()->latest('id')->get()->keyBy('id');
        if ($featured && ! $games->has($featured->id) && $featured->hasTeams()) {
            $games->put($featured->id, $featured);
        }

        $gameOfTeam = [];
        foreach ($games as $g) {
            $gameOfTeam[$g->team_a_id] = $g->id;
            $gameOfTeam[$g->team_b_id] = $g->id;
        }
        $teams = $gameOfTeam ? Team::whereIn('id', array_keys($gameOfTeam))->get()->keyBy('id') : collect();

        // The first game in $games order wins, so an unfinished game beats the finished featured one.
        $order = $games->keys()->flip();
        $byUser = [];
        $memberships = $teams->isEmpty() ? collect() : DB::table('team_user')->whereIn('team_id', $teams->keys())->get(['team_id', 'user_id']);
        foreach ($memberships->sortBy(fn ($m) => $order[$gameOfTeam[$m->team_id]]) as $m) {
            $byUser[$m->user_id] ??= $teams[$m->team_id];
        }

        $state = [
            'featured' => $featured,
            'featuredTeams' => $featured && $featured->hasTeams() && $teams->has($featured->team_a_id)
                ? [$teams[$featured->team_a_id], $teams[$featured->team_b_id]] : [],
            'games' => $games,
            'gameOfTeam' => $gameOfTeam,
            'byUser' => $byUser,
        ];
        app()->instance(self::KEY, $state);

        return $state;
    }
}
