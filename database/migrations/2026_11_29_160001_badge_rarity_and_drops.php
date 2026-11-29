<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Badge rarity + random drops after games.
 * - badges.rarity: common | rare | epic | legendary (sets the drop odds and how the badge looks)
 * - badges.droppable: can it drop after a game? (codes and badges:give still work either way)
 * - badge_user.seen_at: when the player saw the "Badge drop!" reveal (null = show it on their next page)
 * - badge_drops: one roll per player per finished game, so re-declaring a winner never rolls again
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('badges', 'rarity')) {
            Schema::table('badges', function (Blueprint $table) {
                $table->string('rarity', 12)->default('common')->after('color');
            });
        }
        if (! Schema::hasColumn('badges', 'droppable')) {
            Schema::table('badges', function (Blueprint $table) {
                $table->boolean('droppable')->default(false)->after('rarity');
            });
        }
        if (! Schema::hasColumn('badge_user', 'seen_at')) {
            Schema::table('badge_user', function (Blueprint $table) {
                $table->dateTime('seen_at')->nullable()->after('awarded_at');
            });
            DB::table('badge_user')->update(['seen_at' => DB::raw('awarded_at')]); // nothing old pops up again
        }

        if (! Schema::hasTable('badge_drops')) {
            Schema::create('badge_drops', function (Blueprint $table) {
                $table->id();
                $table->foreignId('game_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('badge_id')->nullable()->constrained()->nullOnDelete(); // null = rolled, nothing dropped
                $table->dateTime('rolled_at');
                $table->unique(['game_id', 'user_id']);
                $table->index(['user_id', 'badge_id']);
            });
        }

        DB::table('badges')->where('slug', 'snype-zeno')->update(['rarity' => 'legendary']);
        DB::table('badges')->where('slug', 'streamer')->update(['rarity' => 'epic']);
    }

    public function down(): void
    {
        Schema::dropIfExists('badge_drops');
        if (Schema::hasColumn('badge_user', 'seen_at')) {
            Schema::table('badge_user', fn (Blueprint $table) => $table->dropColumn('seen_at'));
        }
        if (Schema::hasColumn('badges', 'droppable')) {
            Schema::table('badges', fn (Blueprint $table) => $table->dropColumn(['rarity', 'droppable']));
        }
    }
};
