<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Players who said "I'm in" for a game; mods draft from this list first.
        Schema::create('game_signups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['game_id', 'user_id']);
        });

        // Who changed what, for Admin → Activity.
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40)->index();
            $table->foreignId('game_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description', 500);
            $table->timestamp('created_at')->useCurrent()->index();
        });

        // Suspended players can't sign up or be put on a team until the date passes.
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_until')->nullable()->after('is_moderator');
            $table->string('suspension_reason', 200)->nullable()->after('suspended_until');
        });

        // One level of undo for the team board: the rosters before the last save.
        Schema::table('games', function (Blueprint $table) {
            $table->json('roster_undo')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('games', fn (Blueprint $table) => $table->dropColumn('roster_undo'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['suspended_until', 'suspension_reason']));
        Schema::dropIfExists('activity_log');
        Schema::dropIfExists('game_signups');
    }
};
