<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dateTime('checkin_started_at')->nullable()->after('scheduled_at');
            $table->dateTime('checkin_deadline')->nullable()->after('checkin_started_at');
            $table->dateTime('checkin_resolved_at')->nullable()->after('checkin_deadline');
            $table->dateTime('team_a_joined_at')->nullable()->after('checkin_resolved_at');
            $table->dateTime('team_b_joined_at')->nullable()->after('team_a_joined_at');
            // Team disqualified for not joining in time (the other team got the win).
            $table->foreignId('forfeit_team_id')->nullable()->after('winner_id')->constrained('teams')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropConstrainedForeignId('forfeit_team_id');
            $table->dropColumn(['checkin_started_at', 'checkin_deadline', 'checkin_resolved_at', 'team_a_joined_at', 'team_b_joined_at']);
        });
    }
};
