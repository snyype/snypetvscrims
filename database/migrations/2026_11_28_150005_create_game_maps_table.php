<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per veto step (ban / pick) plus the decider; picked + decider maps also hold round scores.
        Schema::create('game_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('map_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 10); // ban | pick | decider
            $table->unsignedTinyInteger('position');
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('team_a_rounds')->nullable();
            $table->unsignedSmallInteger('team_b_rounds')->nullable();
            $table->timestamps();
            $table->unique(['game_id', 'map_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_maps');
    }
};
