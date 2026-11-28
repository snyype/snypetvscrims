<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->unsignedTinyInteger('best_of')->default(1);
            // setup -> veto -> live -> finished
            $table->string('status', 20)->default('setup');
            $table->foreignId('team_a_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('team_b_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('toss_winner_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('veto_starter_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->unsignedTinyInteger('map_pool_size')->nullable();
            $table->foreignId('winner_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('games');
    }
};
