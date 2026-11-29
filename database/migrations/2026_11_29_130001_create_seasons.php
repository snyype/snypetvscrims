<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leaderboard seasons, per game title.
 * - game_titles.season: the season running now (everything so far is Season 1).
 * - games.season: which season a finished game counts for, stamped the first time it finishes.
 * - title_seasons: one row per ended season (kept so old leaderboards stay viewable).
 *
 * Each step checks whether it already ran: MySQL can't roll back schema changes, so a failed
 * earlier run may have left some of them in place.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('game_titles', 'season')) {
            Schema::table('game_titles', function (Blueprint $table) {
                $table->unsignedSmallInteger('season')->default(1)->after('color');
            });
        }
        if (! Schema::hasColumn('game_titles', 'season_started_at')) {
            Schema::table('game_titles', function (Blueprint $table) {
                $table->dateTime('season_started_at')->nullable()->after('season');
            });
        }

        if (! Schema::hasColumn('games', 'season')) {
            Schema::table('games', function (Blueprint $table) {
                $table->unsignedSmallInteger('season')->nullable()->after('game_title_id');
                $table->index('season');
            });
        }
        DB::table('games')->where('status', 'finished')->whereNull('season')->update(['season' => 1]);

        if (! Schema::hasTable('title_seasons')) {
            Schema::create('title_seasons', function (Blueprint $table) {
                $table->id();
                $table->foreignId('game_title_id')->constrained()->cascadeOnDelete();
                $table->unsignedSmallInteger('number');
                // dateTime, not timestamp: MySQL strict mode rejects a NOT NULL timestamp without a default.
                $table->dateTime('started_at')->nullable();
                $table->dateTime('ended_at');
                $table->string('ended_by')->nullable(); // who reset it (name, or "console")
                $table->timestamps();
                $table->unique(['game_title_id', 'number']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('title_seasons');
        if (Schema::hasColumn('games', 'season')) {
            Schema::table('games', function (Blueprint $table) {
                // SQLite can't drop an indexed column. MySQL drops the index with the column (and on a server
                // where an earlier version added a (game_title_id, season) index, that one shrinks instead,
                // since MySQL may be using it for the game_title_id foreign key).
                if (Schema::getConnection()->getDriverName() === 'sqlite' && Schema::hasIndex('games', 'games_season_index')) {
                    $table->dropIndex('games_season_index');
                }
                $table->dropColumn('season');
            });
        }
        if (Schema::hasColumn('game_titles', 'season')) {
            Schema::table('game_titles', function (Blueprint $table) {
                $table->dropColumn(['season', 'season_started_at']);
            });
        }
    }
};
