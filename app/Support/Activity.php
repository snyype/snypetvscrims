<?php

namespace App\Support;

use App\Models\Game;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Admin → Activity: a plain log of who changed what. Never throws (logging must not break an action). */
class Activity
{
    public const LABELS = [
        'game' => 'Games',
        'teams' => 'Teams',
        'roster' => 'Rosters',
        'checkin' => 'Check-in',
        'veto' => 'Veto',
        'score' => 'Scores',
        'winner' => 'Results',
        'stream' => 'Streams',
        'user' => 'Users',
        'suspend' => 'Suspensions',
        'settings' => 'Site settings',
        'backup' => 'Backups',
        'signup' => 'Sign-ups',
        'season' => 'Seasons',
        'badge' => 'Badges',
    ];

    public static function log(string $action, string $description, ?Game $game = null): void
    {
        try {
            DB::table('activity_log')->insert([
                'user_id' => auth()->id(),
                'action' => $action,
                'game_id' => $game?->id,
                'description' => mb_substr($description, 0, 500),
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            // e.g. table not migrated yet
        }
    }
}
