<?php

namespace App\Http\Controllers;

use App\Models\Game;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * OBS browser source: a transparent scoreboard for one game ("TEAM [2] vs [5] TEAM") that updates itself.
 * Public and read-only, like the match page.
 *
 * Options (query string):
 *   score=auto|rounds|maps   what the big numbers show (auto: BO1 → rounds, BO3 → maps won)
 *   bg=1|0                   glass bar behind the scoreboard (default 1)
 *   title=1                  show the game title above
 *   scale=0.5–3              size multiplier (default 1)
 */
class OverlayController extends Controller
{
    /** Overlay kinds: score (default), veto, starting (countdown), result (end card). */
    public const KINDS = ['score', 'veto', 'starting', 'result'];

    public function show(Request $request, Game $game, string $kind = 'score'): View
    {
        abort_unless($game->hasTeams() && in_array($kind, self::KINDS, true), 404);

        return view("overlay.{$kind}", [
            'game' => $game,
            'state' => $this->state($game, $this->mode($request)),
            'opts' => [
                'mode' => $this->mode($request),
                'bg' => $request->query('bg', '1') !== '0',
                'title' => $request->boolean('title'),
                'scale' => min(3, max(.5, (float) $request->query('scale', 1) ?: 1)),
            ],
        ]);
    }

    /** What the overlay polls every couple of seconds. */
    public function data(Request $request, Game $game): JsonResponse
    {
        abort_unless($game->hasTeams(), 404);

        return response()->json($this->state($game, $this->mode($request)))
            ->header('Cache-Control', 'no-store')
            ->header('Access-Control-Allow-Origin', '*');
    }

    private function mode(Request $request): string
    {
        return in_array($request->query('score'), ['rounds', 'maps'], true) ? $request->query('score') : 'auto';
    }

    /** Everything the scoreboard shows. */
    public static function state(Game $game, string $mode = 'auto'): array
    {
        $game->loadMissing(['teamA', 'teamB', 'winner', 'gameTitle', 'vetoes.map']);
        $maps = $game->playedMaps();
        $wins = $game->mapWins();

        // The map being played: the first one without a decided score, else the last one.
        $current = $maps->first(fn ($m) => $m->team_a_rounds === null || $m->team_b_rounds === null || $m->team_a_rounds === $m->team_b_rounds)
            ?? $maps->last();

        $useRounds = $mode === 'rounds' || ($mode === 'auto' && (int) $game->best_of === 1);
        [$a, $b] = $useRounds
            ? [(int) ($current?->team_a_rounds ?? 0), (int) ($current?->team_b_rounds ?? 0)]
            : [(int) $wins[$game->team_a_id], (int) $wins[$game->team_b_id]];

        // Small line under the score: map + rounds (series view) or map name (rounds view).
        $detail = $current?->map
            ? ($useRounds
                ? $current->map->name
                : $current->map->name.' · '.($current->team_a_rounds ?? 0).'–'.($current->team_b_rounds ?? 0))
            : null;

        return [
            'id' => $game->id,
            'title' => $game->title,
            'game' => $game->gameTitle?->short,
            'format' => 'BO'.$game->best_of,
            'status' => $game->status,
            'status_label' => $game->statusLabel(),
            'scoring' => $useRounds ? 'rounds' : 'maps',
            'detail' => $detail,
            'winner' => $game->winner_id === $game->team_a_id ? 'a' : ($game->winner_id === $game->team_b_id ? 'b' : null),
            'a' => ['name' => $game->teamA->name, 'color' => $game->teamA->color, 'score' => $a],
            'b' => ['name' => $game->teamB->name, 'color' => $game->teamB->color, 'score' => $b],
            'stamp' => (string) optional($game->updated_at)->getTimestamp(),
            'scheduled_at' => $game->scheduled_at?->toIso8601String(),
            'veto' => self::vetoState($game),
            'result' => $game->status === 'finished' ? self::resultState($game) : null,
        ];
    }

    /** Bans and picks so far, the maps still left, and whose turn it is. */
    private static function vetoState(Game $game): array
    {
        $sideOf = fn (?int $teamId) => $teamId === $game->team_a_id ? 'a' : ($teamId === $game->team_b_id ? 'b' : null);
        $step = $game->status === 'veto' ? $game->nextStep() : null;

        return [
            'open' => $game->status === 'veto',
            'turn' => $step ? ['side' => $sideOf($step['team_id']), 'action' => $step['action'], 'step' => $step['index'] + 1, 'of' => count($game->vetoSequence())] : null,
            'done' => $game->vetoes->map(fn ($v) => [
                'map' => $v->map?->name,
                'image' => $v->map?->image_url,
                'action' => $v->action,
                'side' => $sideOf($v->team_id),
            ])->values()->all(),
            'left' => $game->status === 'veto' ? $game->remainingMaps()->map(fn ($m) => ['map' => $m->name, 'image' => $m->image_url])->values()->all() : [],
        ];
    }

    /** End card: winner, MVP and the best players per team. */
    private static function resultState(Game $game): array
    {
        $stats = $game->stats()->with('user:id,name')->get();
        $mvp = $stats->firstWhere('is_mvp', true);
        $line = fn ($s) => ['name' => $s->user?->name ?? 'Player', 'k' => $s->kills, 'd' => $s->deaths, 'a' => $s->assists, 'points' => $s->points];

        return [
            'forfeit' => $game->forfeit_team_id !== null,
            'mvp' => $mvp ? $line($mvp) : null,
            'a' => $stats->where('team_id', $game->team_a_id)->sortByDesc('kills')->take(5)->map($line)->values()->all(),
            'b' => $stats->where('team_id', $game->team_b_id)->sortByDesc('kills')->take(5)->map($line)->values()->all(),
        ];
    }
}
