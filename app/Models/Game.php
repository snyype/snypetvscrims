<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class Game extends Model
{
    public const STATUSES = ['setup', 'veto', 'live', 'finished'];

    protected $fillable = ['title', 'game_title_id', 'best_of', 'status', 'team_a_id', 'team_b_id', 'toss_winner_id', 'veto_starter_id', 'map_pool_size', 'scheduled_at', 'winner_id', 'finished_at'];

    protected function casts(): array
    {
        return ['finished_at' => 'datetime', 'scheduled_at' => 'datetime'];
    }

    /* ---------- Relations ---------- */

    public function gameTitle(): BelongsTo { return $this->belongsTo(GameTitle::class); }
    public function teamA(): BelongsTo { return $this->belongsTo(Team::class, 'team_a_id'); }
    public function teamB(): BelongsTo { return $this->belongsTo(Team::class, 'team_b_id'); }
    public function tossWinner(): BelongsTo { return $this->belongsTo(Team::class, 'toss_winner_id'); }
    public function vetoStarter(): BelongsTo { return $this->belongsTo(Team::class, 'veto_starter_id'); }
    public function winner(): BelongsTo { return $this->belongsTo(Team::class, 'winner_id'); }

    public function vetoes(): HasMany
    {
        return $this->hasMany(GameMap::class)->orderBy('position');
    }

    public function streams(): HasMany
    {
        return $this->hasMany(GameStream::class)->orderBy('id');
    }

    public function stats(): HasMany
    {
        return $this->hasMany(PlayerStat::class);
    }

    /** The game shown on /game and the homepage: the newest unfinished one, else the newest overall. */
    public static function current(): ?self
    {
        return static::whereNot('status', 'finished')->latest('id')->first()
            ?? static::latest('id')->first();
    }

    /* ---------- Helpers ---------- */

    public function involves(?int $teamId): bool
    {
        return $teamId !== null && in_array($teamId, [$this->team_a_id, $this->team_b_id], true);
    }

    public function opponentOf(int $teamId): int
    {
        return $teamId === $this->team_a_id ? $this->team_b_id : $this->team_a_id;
    }

    /** Picked + decider maps, i.e. the maps actually played. */
    public function playedMaps(): Collection
    {
        return $this->vetoes->filter->isPlayed()->values();
    }

    /** Active maps of this game's title (the map pool). */
    public function mapPool()
    {
        return Map::active()->forTitle($this->game_title_id);
    }

    /** Active maps of this game's title not yet banned / picked. */
    public function remainingMaps(): Collection
    {
        return $this->mapPool()->whereNotIn('id', $this->vetoes()->pluck('map_id'))->get();
    }

    /**
     * Ordered list of veto actions (excluding the auto decider) for a pool of $poolSize maps.
     *  BO1: ban until one map is left.
     *  BO3: ban, ban, pick, pick, then ban until one map is left (needs 5+ maps; with 3–4 maps: pick, pick, ban…).
     */
    public function vetoSequence(?int $poolSize = null): array
    {
        $n = $poolSize ?? $this->map_pool_size ?? 0;
        if ($n < 2) {
            return [];
        }

        if ((int) $this->best_of === 3) {
            $head = $n >= 5 ? ['ban', 'ban', 'pick', 'pick'] : ['pick', 'pick'];

            return array_merge($head, array_fill(0, max(0, $n - 1 - count($head)), 'ban'));
        }

        return array_fill(0, $n - 1, 'ban');
    }

    /** The next veto step: ['index' => int, 'action' => ban|pick, 'team_id' => int] or null when done. */
    public function nextStep(): ?array
    {
        if ($this->status !== 'veto' || ! $this->veto_starter_id) {
            return null;
        }

        $sequence = $this->vetoSequence();
        $done = $this->vetoes->where('action', '!=', 'decider')->count();

        if ($done >= count($sequence)) {
            return null;
        }

        return [
            'index' => $done,
            'action' => $sequence[$done],
            'team_id' => $done % 2 === 0 ? $this->veto_starter_id : $this->opponentOf($this->veto_starter_id),
        ];
    }

    /** Captain (or staff acting for the team on turn) bans or picks a map. */
    public function applyVeto(Map $map, int $teamId, ?User $actor): void
    {
        DB::transaction(function () use ($map, $teamId, $actor) {
            $game = static::lockForUpdate()->findOrFail($this->id);
            $game->load('vetoes');
            $step = $game->nextStep();

            if (! $step) {
                throw new RuntimeException('The veto is not open.');
            }
            if ($step['team_id'] !== $teamId) {
                throw new RuntimeException("It's not your team's turn.");
            }
            if (! $game->remainingMaps()->contains('id', $map->id)) {
                throw new RuntimeException('That map is no longer available.');
            }

            $game->vetoes()->create([
                'map_id' => $map->id,
                'team_id' => $teamId,
                'action' => $step['action'],
                'position' => $step['index'] + 1,
                'acted_by' => $actor?->id,
            ]);

            if ($step['index'] + 1 === count($game->vetoSequence())) {
                $game->finishVetoWithDecider();
            }
        });

        $this->refresh();
    }

    /** Last remaining map becomes the decider and the game goes live. */
    public function finishVetoWithDecider(): void
    {
        $last = $this->remainingMaps()->first();

        if ($last) {
            $this->vetoes()->create([
                'map_id' => $last->id,
                'action' => 'decider',
                'position' => $this->vetoes()->max('position') + 1,
            ]);
        }

        $this->update(['status' => 'live']);
    }

    /** Maps won per team from entered round scores: [team_id => wins]. */
    public function mapWins(): array
    {
        $wins = [$this->team_a_id => 0, $this->team_b_id => 0];

        foreach ($this->playedMaps() as $gm) {
            if ($gm->team_a_rounds === null || $gm->team_b_rounds === null || $gm->team_a_rounds === $gm->team_b_rounds) {
                continue;
            }
            $wins[$gm->team_a_rounds > $gm->team_b_rounds ? $this->team_a_id : $this->team_b_id]++;
        }

        return $wins;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'setup' => 'Setting up',
            'veto' => 'Map veto',
            'live' => 'Live',
            'finished' => 'Finished',
            default => ucfirst($this->status),
        };
    }

    public function stamp(): string
    {
        return (string) optional($this->updated_at)->getTimestamp();
    }
}
