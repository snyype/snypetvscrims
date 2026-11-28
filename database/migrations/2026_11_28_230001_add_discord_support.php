<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('discord_id', 25)->nullable()->after('avatar')->index();
        });

        Schema::table('games', function (Blueprint $table) {
            $table->string('discord_guild', 30)->nullable()->after('game_title_id'); // key from config('services.discord.guilds')
            $table->dateTime('discord_synced_at')->nullable()->after('discord_guild');
            $table->string('discord_sync_summary')->nullable()->after('discord_synced_at');
        });

        // Voice channel the bot created for each team in each Discord server.
        Schema::create('team_discord_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('guild_id', 25);
            $table->string('channel_id', 25);
            $table->timestamps();
            $table->unique(['team_id', 'guild_id']);
        });

        // Backfill Discord IDs from Discord avatar URLs (cdn.discordapp.com/avatars/{id}/...).
        foreach (DB::table('users')->whereNotNull('avatar')->get(['id', 'avatar']) as $u) {
            if (preg_match('#cdn\.discordapp\.com/avatars/(\d{15,22})/#', $u->avatar, $m)) {
                DB::table('users')->where('id', $u->id)->update(['discord_id' => $m[1]]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('team_discord_channels');
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['discord_guild', 'discord_synced_at', 'discord_sync_summary']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['discord_id']);
            $table->dropColumn('discord_id');
        });
    }
};
