<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_titles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->string('short', 12);
            $table->string('icon')->nullable(); // path under public/, e.g. images/titles/cs2.svg
            $table->string('color', 20)->default('#ff2e88');
            $table->boolean('is_default')->default(false); // built-in, can't be deleted
            $table->timestamps();
        });

        $now = now();
        DB::table('game_titles')->insert([
            ['name' => 'Counter-Strike 2', 'slug' => 'cs2', 'short' => 'CS2', 'icon' => 'images/titles/cs2.svg', 'color' => '#f5a623', 'is_default' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Valorant', 'slug' => 'valorant', 'short' => 'VAL', 'icon' => 'images/titles/valorant.svg', 'color' => '#ff4655', 'is_default' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Dota 2', 'slug' => 'dota2', 'short' => 'DOTA', 'icon' => 'images/titles/dota2.svg', 'color' => '#e8442b', 'is_default' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $cs2 = DB::table('game_titles')->where('slug', 'cs2')->value('id');

        // Maps belong to a title; existing maps were all CS2.
        Schema::table('maps', function (Blueprint $table) {
            $table->foreignId('game_title_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });
        DB::table('maps')->update(['game_title_id' => $cs2]);
        Schema::table('maps', function (Blueprint $table) {
            $table->dropUnique(['name']);
            $table->unique(['game_title_id', 'name']);
        });

        // Hosted games (matches) are played in a title.
        Schema::table('games', function (Blueprint $table) {
            $table->foreignId('game_title_id')->nullable()->after('title')->constrained()->nullOnDelete();
        });
        DB::table('games')->update(['game_title_id' => $cs2]);
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropConstrainedForeignId('game_title_id');
        });
        Schema::table('maps', function (Blueprint $table) {
            $table->dropUnique(['game_title_id', 'name']);
            $table->dropConstrainedForeignId('game_title_id');
            $table->unique('name');
        });
        Schema::dropIfExists('game_titles');
    }
};
