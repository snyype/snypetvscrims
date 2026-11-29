<?php

namespace App\Support;

use App\Models\GameTitle;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Leaderboard seasons, one counter per game title.
 *
 * Resetting a title's leaderboard ends its current season and starts the next one (S1 → S2, S10 → S11).
 * Nothing is deleted: finished games keep the season they were played in, so old boards stay viewable.
 */
class Seasons
{
    public static function label(int $number): string
    {
        return 'S'.$number;
    }

    /** "s3", "S3", "3", "season 3" → 3. Null when it isn't a season. */
    public static function parse(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }

        return preg_match('/^\s*(?:s|season\s*)?(\d{1,4})\s*$/i', $value, $m) && (int) $m[1] > 0 ? (int) $m[1] : null;
    }

    /**
     * End the title's current season and start the next. Pass $season to make sure the one being
     * ended is the one you meant (resetting S1 when the title is already on S3 is refused).
     *
     * @return int the new season number
     */
    public static function reset(GameTitle $title, ?int $season = null, ?string $by = null): int
    {
        return DB::transaction(function () use ($title, $season, $by) {
            $title = GameTitle::lockForUpdate()->findOrFail($title->id);

            if ($season !== null && $season !== $title->season) {
                throw new RuntimeException($season < $title->season
                    ? "{$title->name} ".self::label($season).' has already ended (now on '.self::label($title->season).').'
                    : "{$title->name} hasn't reached ".self::label($season).' yet (now on '.self::label($title->season).').');
            }

            DB::table('title_seasons')->insert([
                'game_title_id' => $title->id,
                'number' => $title->season,
                'started_at' => $title->season_started_at,
                'ended_at' => now(),
                'ended_by' => $by,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $title->forceFill(['season' => $title->season + 1, 'season_started_at' => now()])->save();

            return $title->season;
        });
    }

    /** Ended seasons for a title, newest first. */
    public static function history(GameTitle $title): \Illuminate\Support\Collection
    {
        return DB::table('title_seasons')->where('game_title_id', $title->id)->orderByDesc('number')->get();
    }
}
