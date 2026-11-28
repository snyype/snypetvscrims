<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where each player was before the bot moved them, so they can be sent back after the game.
        Schema::create('game_discord_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('guild_id', 25);
            $table->string('from_channel_id', 25)->nullable();
            $table->string('to_channel_id', 25);
            $table->dateTime('moved_back_at')->nullable();
            $table->timestamps();
            $table->unique(['game_id', 'user_id']);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dateTime('discord_cleaned_at')->nullable()->after('discord_sync_summary');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('discord_cleaned_at');
        });
        Schema::dropIfExists('game_discord_moves');
    }
};
