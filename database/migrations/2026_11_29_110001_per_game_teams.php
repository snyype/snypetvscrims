<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Teams belong to a game. After creating a game, a mod creates its two teams and drags players in.
 *
 * - teams.game_id: the game a team was made for (null = the original shared teams, kept for old games)
 * - team_user: who plays on which team (replaces users.team_id)
 * - games.team_a_id / team_b_id become nullable: a new game has no teams until they are created
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->foreignId('game_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });

        Schema::create('team_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['team_id', 'user_id']);
        });

        // Existing members move over as they are.
        $now = now();
        DB::table('users')->whereNotNull('team_id')->orderBy('id')->get(['id', 'team_id'])
            ->each(fn ($u) => DB::table('team_user')->insert(['team_id' => $u->team_id, 'user_id' => $u->id, 'created_at' => $now, 'updated_at' => $now]));

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('team_id');
        });

        Schema::table('games', function (Blueprint $table) {
            $table->foreignId('team_a_id')->nullable()->change();
            $table->foreignId('team_b_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable()->after('is_moderator')->constrained('teams')->nullOnDelete();
        });

        // A user can only keep one team again: the most recent membership wins.
        DB::table('team_user')->orderBy('id')->get()
            ->each(fn ($m) => DB::table('users')->where('id', $m->user_id)->update(['team_id' => $m->team_id]));

        Schema::dropIfExists('team_user');

        Schema::table('teams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('game_id');
        });
    }
};
