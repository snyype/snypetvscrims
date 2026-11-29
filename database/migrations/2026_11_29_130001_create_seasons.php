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
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_titles', function (Blueprint $table) {
            $table->unsignedSmallInteger('season')->default(1)->after('color');
            $table->timestamp('season_started_at')->nullable()->after('season');
        });

        Schema::table('games', function (Blueprint $table) {
            $table->unsignedSmallInteger('season')->nullable()->after('game_title_id');
            $table->index(['game_title_id', 'season']);
        });
        DB::table('games')->where('status', 'finished')->update(['season' => 1]);

        Schema::create('title_seasons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_title_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at');
            $table->string('ended_by')->nullable(); // who reset it (name, or "console")
            $table->timestamps();
            $table->unique(['game_title_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('title_seasons');
        Schema::table('games', function (Blueprint $table) {
            $table->dropIndex(['game_title_id', 'season']);
            $table->dropColumn('season');
        });
        Schema::table('game_titles', function (Blueprint $table) {
            $table->dropColumn(['season', 'season_started_at']);
        });
    }
};
