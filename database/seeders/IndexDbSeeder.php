<?php

namespace Database\Seeders;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the indexes the site's queries need to stay fast as games, players and stats pile up.
 *
 *     php artisan db:seed --class=IndexDbSeeder --force
 *
 * Safe to run any number of times: an index is skipped when the table already has one starting
 * with the same columns (MySQL creates one for every foreign key by itself, for example).
 * Nothing is dropped and no data changes.
 */
class IndexDbSeeder extends Seeder
{
    /** [table, columns, why] — most selective / most-used columns first. */
    public const INDEXES = [
        // games: the busiest table
        ['games', ['checkin_deadline', 'checkin_resolved_at'], 'due check-ins, looked up on every 3s live refresh'],
        ['games', ['status', 'finished_at'], 'happening games, newest results, matches page'],
        ['games', ['game_title_id', 'status', 'finished_at'], "a game's page: happening + results + history"],
        ['games', ['game_title_id', 'season', 'status'], 'leaderboard for one game and season'],
        ['games', ['scheduled_at'], 'calendar and its .ics feed'],

        // who played what
        ['player_stats', ['user_id', 'game_id'], 'player profile: their games and stats'],
        ['team_user', ['user_id', 'team_id'], "which team a player is on (every signed-in page)"],
        ['teams', ['game_id'], "a game's two teams"],
        ['teams', ['captain_id', 'game_id'], 'player profile: games captained'],
        ['game_signups', ['user_id', 'game_id'], '"I\'m in" buttons on the homepage and calendar'],

        // per-game lists
        ['game_streams', ['game_id'], "a game's streams"],
        ['game_backups', ['game_id', 'id'], "a game's backups, newest first"],
        ['game_discord_moves', ['game_id', 'moved_back_at'], 'players to send back after a game'],
        ['team_discord_channels', ['guild_id', 'channel_id'], 'team channel cleanup'],

        // admin + search
        ['activity_log', ['game_id', 'id'], 'Activity filtered by game'],
        ['activity_log', ['action', 'id'], 'Activity filtered by type'],
        ['users', ['name'], 'player list and search sorted by name'],
    ];

    public function run(): void
    {
        $added = 0;

        foreach (self::INDEXES as [$table, $columns, $why]) {
            $label = $table.'('.implode(', ', $columns).')';

            if (! Schema::hasTable($table) || ! Schema::hasColumns($table, $columns)) {
                $this->command?->warn("  skip  {$label}: table or column missing (run php artisan migrate first)");

                continue;
            }

            if ($this->covered($table, $columns)) {
                $this->command?->line("  ok    {$label}");

                continue;
            }

            Schema::table($table, fn (Blueprint $t) => $t->index($columns, $this->name($table, $columns)));
            $added++;
            $this->command?->info("  added {$label}: {$why}");
        }

        $this->command?->info($added ? "Added {$added} ".($added === 1 ? 'index' : 'indexes').'.' : 'All indexes were already in place.');
    }

    /** True when an existing index starts with exactly these columns, in this order. */
    private function covered(string $table, array $columns): bool
    {
        $want = array_map('strtolower', $columns);

        foreach (Schema::getIndexes($table) as $index) {
            $have = array_map('strtolower', $index['columns']);
            if (array_slice($have, 0, count($want)) === $want) {
                return true;
            }
        }

        return false;
    }

    /** Stable, short name (MySQL allows 64 characters). */
    private function name(string $table, array $columns): string
    {
        $name = 'idx_'.$table.'_'.implode('_', $columns);

        return strlen($name) <= 64 ? $name : 'idx_'.$table.'_'.substr(md5(implode(',', $columns)), 0, 12);
    }
}
