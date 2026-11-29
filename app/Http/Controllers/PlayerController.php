<?php

namespace App\Http\Controllers;

use App\Models\GameTitle;
use App\Models\PlayerStat;
use App\Models\User;
use App\Support\Leaderboard;
use Illuminate\View\View;

/** Public player profile: career totals, rank per game title and recent games. */
class PlayerController extends Controller
{
    public function show(User $user): View
    {
        $stats = PlayerStat::query()
            ->where('user_id', $user->id)
            ->whereHas('game', fn ($q) => $q->where('status', 'finished'))
            ->with(['game.gameTitle', 'game.teamA', 'game.teamB', 'game.winner', 'game.forfeitTeam', 'game.vetoes.map', 'team'])
            ->get()
            ->sortByDesc(fn ($s) => $s->game->finished_at?->getTimestamp() ?? 0)
            ->values();

        $ranked = $stats->whereNotNull('points');
        $kills = $ranked->sum('kills');
        $deaths = $ranked->sum('deaths');
        $assists = $ranked->sum('assists');
        $wins = $ranked->filter(fn ($s) => $s->team_id && $s->team_id === $s->game->winner_id)->count();

        $totals = (object) [
            'games' => $ranked->count(),
            'wins' => $wins,
            'win_rate' => (int) round($wins / max(1, $ranked->count()) * 100),
            'kills' => $kills,
            'deaths' => $deaths,
            'assists' => $assists,
            'kda' => round(($kills + $assists) / max(1, $deaths), 2),
            'mvps' => $ranked->where('is_mvp', true)->count(),
            'points' => (int) $ranked->sum('points'),
        ];

        // Rank on each title's leaderboard this player appears on.
        $titleIds = $ranked->pluck('game.game_title_id')->filter()->unique();
        $ranks = GameTitle::whereIn('id', $titleIds)->orderBy('name')->get()
            ->map(function (GameTitle $title) use ($user) {
                $board = Leaderboard::forTitle($title);
                $row = $board->first(fn ($r) => $r->user->id === $user->id);

                return $row ? (object) ['title' => $title, 'row' => $row, 'of' => $board->count()] : null;
            })
            ->filter()
            ->values();

        $captainGames = \App\Models\Team::where('captain_id', $user->id)
            ->whereHas('game', fn ($q) => $q->where('status', 'finished'))->count()
            + \App\Models\Team::where('captain_id', $user->id)->whereNull('game_id')->count();

        return view('players.show', [
            'player' => $user->load('badges'),
            'isMe' => auth()->id() === $user->id,
            'totals' => $totals,
            'ranks' => $ranks,
            'recent' => $stats->take(15),
            'h2h' => $this->headToHead($user, $ranked),
            'maps' => $this->mapStats($ranked),
            'achievements' => \App\Support\Achievements::for($ranked, $captainGames),
        ]);
    }

    /**
     * Record against (and with) each other player, from finished games both played.
     *
     * @return array{against: \Illuminate\Support\Collection, with: \Illuminate\Support\Collection}
     */
    private function headToHead(User $user, $ranked): array
    {
        $myTeam = $ranked->mapWithKeys(fn ($s) => [$s->game_id => $s->team_id]);
        $winner = $ranked->mapWithKeys(fn ($s) => [$s->game_id => $s->game->winner_id]);
        if ($myTeam->isEmpty()) {
            return ['against' => collect(), 'with' => collect()];
        }

        $others = PlayerStat::whereIn('game_id', $myTeam->keys())->where('user_id', '!=', $user->id)->whereNotNull('team_id')
            ->with('user:id,name,avatar')->get();

        $tally = fn ($rows) => $rows->groupBy('user_id')->map(function ($g) use ($myTeam, $winner) {
            $wins = $g->filter(fn ($s) => $winner[$s->game_id] === $myTeam[$s->game_id])->count();

            return (object) ['user' => $g->first()->user, 'games' => $g->count(), 'wins' => $wins, 'losses' => $g->count() - $wins];
        })->filter(fn ($r) => $r->user)->sortByDesc(fn ($r) => [$r->games, $r->wins])->values()->take(6);

        return [
            'against' => $tally($others->filter(fn ($s) => $s->team_id !== $myTeam[$s->game_id])),
            'with' => $tally($others->filter(fn ($s) => $s->team_id === $myTeam[$s->game_id])),
        ];
    }

    /** Maps played (with a round score), how often won, rounds for and against. */
    private function mapStats($ranked): \Illuminate\Support\Collection
    {
        $rows = [];
        foreach ($ranked as $s) {
            $isA = $s->team_id === $s->game->team_a_id;
            foreach ($s->game->vetoes->filter->isPlayed() as $gm) {
                if ($gm->team_a_rounds === null || $gm->team_b_rounds === null || ! $gm->map) {
                    continue;
                }
                [$for, $against] = $isA ? [$gm->team_a_rounds, $gm->team_b_rounds] : [$gm->team_b_rounds, $gm->team_a_rounds];
                $r = $rows[$gm->map->name] ??= (object) ['map' => $gm->map->name, 'image' => $gm->map->image_url, 'played' => 0, 'wins' => 0, 'for' => 0, 'against' => 0];
                $r->played++;
                $r->wins += $for > $against ? 1 : 0;
                $r->for += $for;
                $r->against += $against;
            }
        }

        return collect($rows)->each(fn ($r) => $r->win_rate = (int) round($r->wins / max(1, $r->played) * 100))
            ->sortByDesc(fn ($r) => [$r->played, $r->win_rate])->values();
    }
}
