<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('player_stats', function (Blueprint $table) {
            // Filled in when the game finishes (winner declared); null while the game is open.
            $table->unsignedSmallInteger('points')->nullable()->after('assists');
            $table->boolean('is_mvp')->default(false)->after('points');
        });
    }

    public function down(): void
    {
        Schema::table('player_stats', function (Blueprint $table) {
            $table->dropColumn(['points', 'is_mvp']);
        });
    }
};
