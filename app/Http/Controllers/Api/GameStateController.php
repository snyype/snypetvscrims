<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Game;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Polled every 5 seconds by open pages (no server scheduler needed):
 * applies any check-in deadline that has passed, then reports the game's current state.
 */
class GameStateController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        Game::resolveDueCheckins();

        $game = $request->filled('game') ? Game::find($request->integer('game')) : Game::current();

        // For pages showing every happening game (the homepage).
        $all = ['all' => Game::happeningStamp(), 'happening' => Game::happening()->count()];

        if (! $game) {
            return response()->json(['id' => null, 'stamp' => null] + $all);
        }

        return response()->json($all + [
            'id' => $game->id,
            'stamp' => $game->stamp(),
            'status' => $game->status,
            'winner_id' => $game->winner_id,
            'forfeit_team_id' => $game->forfeit_team_id,
            'checkin' => [
                'open' => $game->checkinOpen(),
                'deadline' => $game->checkin_deadline?->toIso8601String(),
                'seconds_left' => $game->checkinOpen() ? max(0, now()->diffInSeconds($game->checkin_deadline, false)) : null,
                'team_a_joined' => $game->team_a_joined_at !== null,
                'team_b_joined' => $game->team_b_joined_at !== null,
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
