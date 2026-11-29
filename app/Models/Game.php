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

    protected $fillable = ['title', 'game_title_id', 'discord_guild', 'discord_synced_at', 'discord_sync_summary', 'discord_cleaned_at', 'best_of', 'status', 'team_a_id', 'team_b_id', 'toss_winner_id', 'veto_starter_id', 'map_pool_size', 'scheduled_at', 'winner_id', 'finished_at',
        'checkin_started_at', 'checkin_deadline', 'checkin_resolved_at', 'team_a_joined_at', 'team_b_joined_at', 'forfeit_team_id', 'roster_undo'];

    /** Check-in window length and the buffer an admin can add. */
    public const CHECKIN_MINUTES = 5;
    public const BUFFER_MINUTES = 2;

    protected function casts(): array
    {
        return [
            'finished_at' => 'datetime', 'scheduled_at' => 'datetime', 'season' => 'integer',
            'checkin_started_at' => 'datetime', 'checkin_deadline' => 'datetime', 'checkin_resolved_at' => 'datetime',
            'team_a_joined_at' => 'datetime', 'team_b_joined_at' => 'datetime',
            'discord_synced_at' => 'datetime',
            'roster_undo' => 'array',
            'discord_cleaned_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // The first time a game finishes it joins its title's current leaderboard season, and stays there
        // (clearing and re-declaring the winner after a reset doesn't move it to the new season).
        static::saving(function (Game $game) {
            if ($game->status === 'finished' && $game->season === null) {
                $game->season = ($game->game_title_id ? GameTitle::whereKey($game->game_title_id)->value('season') : null) ?? 1;
            }
        });
        static::saved(fn () => \App\Support\CurrentGame::flush());
        static::deleted(fn () => \App\Support\CurrentGame::flush());
    }

    /* ---------- Relations ---------- */

    /** Players who signed up ("I'm in"). */
    public function signups(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'game_signups')->withTimestamps()->orderBy('name');
    }

    /** Teams made for this game (both sides). */
    public function teams(): HasMany { return $this->hasMany(Team::class); }

    public function gameTitle(): BelongsTo { return $this->belongsTo(GameTitle::class); }
    public function teamA(): BelongsTo { return $this->belongsTo(Team::class, 'team_a_id'); }
    public function teamB(): BelongsTo { return $this->belongsTo(Team::class, 'team_b_id'); }
    public function tossWinner(): BelongsTo { return $this->belongsTo(Team::class, 'toss_winner_id'); }
    public function vetoStarter(): BelongsTo { return $this->belongsTo(Team::class, 'veto_starter_id'); }
    public function winner(): BelongsTo { return $this->belongsTo(Team::class, 'winner_id'); }
    public function forfeitTeam(): BelongsTo { return $this->belongsTo(Team::class, 'forfeit_team_id'); }

    public function vetoes(): HasMany
    {
        return $this->hasMany(GameMap::class)->orderBy('position');
    }

    public function streams(): HasMany
    {
        return $this->hasMany(GameStream::class)->orderBy('id');
    }

    public function backups(): HasMany
    {
        return $this->hasMany(GameBackup::class)->latest('id');
    }

    public function stats(): HasMany
    {
        return $this->hasMany(PlayerStat::class);
    }

    /**
     * The game shown on /game and the homepage: the newest unfinished one, else the newest overall.
     * Games whose two teams haven't been created yet are still being set up and are skipped.
     */
    public static function current(): ?self
    {
        return static::withTeams()->whereNot('status', 'finished')->latest('id')->first()
            ?? static::withTeams()->latest('id')->first();
    }

    public function scopeWithTeams($query)
    {
        return $query->whereNotNull('team_a_id')->whereNotNull('team_b_id');
    }

    /** False right after the game is created, until a mod creates its two teams. */
    public function hasTeams(): bool
    {
        return $this->team_a_id !== null && $this->team_b_id !== null;
    }

    /**
     * What happened, in order, for the public match page.
     *
     * @return list<array{at: \Illuminate\Support\Carbon, icon: string, text: string, kind: string}>
     */
    public function timeline(): array
    {
        $this->loadMissing(['teamA', 'teamB', 'winner', 'forfeitTeam', 'vetoes.map', 'vetoes.team']);
        $e = [];
        $add = function ($at, string $icon, string $text, string $kind = 'info') use (&$e) {
            if ($at) {
                $e[] = ['at' => \Illuminate\Support\Carbon::parse($at), 'icon' => $icon, 'text' => $text, 'kind' => $kind];
            }
        };

        $add($this->created_at, '🆕', 'Game created');
        $toss = DB::table('activity_log')->where('game_id', $this->id)->where('action', 'veto')
            ->where('description', 'like', '%won the toss%')->latest('id')->first();
        if ($toss) {
            $add($toss->created_at, '🪙', rtrim($toss->description, '.'));
        }
        $add($this->checkin_started_at, '🚦', 'Check-in opened');
        foreach ([[$this->team_a_joined_at, $this->teamA], [$this->team_b_joined_at, $this->teamB]] as [$at, $team]) {
            $add($at, '✅', ($team?->name ?? 'A team').' checked in', 'good');
        }
        if ($this->checkin_resolved_at && $this->team_a_joined_at && $this->team_b_joined_at) {
            $add($this->checkin_resolved_at, '🎧', 'Both teams in — check-in complete', 'good');
        }
        foreach ($this->vetoes as $v) {
            $verb = ['ban' => 'banned', 'pick' => 'picked', 'decider' => 'is the decider'][$v->action] ?? $v->action;
            $add($v->created_at, ['ban' => '✕', 'pick' => '✓', 'decider' => '🎯'][$v->action] ?? '•',
                $v->action === 'decider' ? "{$v->map?->name} {$verb}" : ($v->team?->name ?? 'A team')." {$verb} {$v->map?->name}",
                $v->action === 'ban' ? 'bad' : 'info');
        }
        if ($this->status === 'finished' && $this->winner) {
            $add($this->finished_at, '🏆', $this->forfeitTeam
                ? "{$this->winner->name} wins — {$this->forfeitTeam->name} didn't check in"
                : "{$this->winner->name} wins", 'win');
        }

        usort($e, fn ($x, $y) => $x['at'] <=> $y['at']);

        return $e;
    }

    /** Games being played or about to be: not finished, and their teams exist. */
    public function scopeHappening($query)
    {
        return $query->withTeams()->where('status', '!=', 'finished');
    }

    /**
     * One marker for "something changed in any game on the homepage": the happening games plus the
     * featured one. Open pages poll it and reload when it differs.
     */
    public static function happeningStamp(): string
    {
        $games = static::happening()->get(['id', 'updated_at']);
        if ($featured = static::current()) {
            $games->push($featured);
        }

        return $games->unique('id')->sortBy('id')->map(fn ($g) => $g->id.'@'.optional($g->updated_at)->getTimestamp())->join(',');
    }

    /**
     * Players who are already on a team in another unfinished game (a player plays one game at a time).
     *
     * @param  iterable<int>  $userIds
     * @return array<int, Game> user id => the other game
     */
    public static function busyElsewhere(iterable $userIds, ?self $except = null): array
    {
        $ids = collect($userIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $games = static::happening()->when($except, fn ($q) => $q->whereKeyNot($except->id))->get()->keyBy('id');
        if ($games->isEmpty()) {
            return [];
        }

        $gameOfTeam = [];
        foreach ($games as $g) {
            $gameOfTeam[$g->team_a_id] = $g->id;
            $gameOfTeam[$g->team_b_id] = $g->id;
        }

        $busy = [];
        foreach (DB::table('team_user')->whereIn('team_id', array_keys($gameOfTeam))->whereIn('user_id', $ids)->get() as $m) {
            $busy[$m->user_id] ??= $games[$gameOfTeam[$m->team_id]];
        }

        return $busy;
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

    /* ---------- Restart from the start, with backups ---------- */

    /** Game fields that a restart clears and a restore brings back. */
    public const PROGRESS_FIELDS = [
        'status', 'toss_winner_id', 'veto_starter_id', 'map_pool_size', 'winner_id', 'forfeit_team_id', 'finished_at',
        'checkin_started_at', 'checkin_deadline', 'checkin_resolved_at', 'team_a_joined_at', 'team_b_joined_at',
    ];

    /** Snapshot everything a restart would wipe. */
    public function backup(string $reason, ?User $by = null): GameBackup
    {
        $this->load(['vetoes', 'stats', 'winner']);
        $fields = [];
        foreach (self::PROGRESS_FIELDS as $f) {
            $v = $this->getAttribute($f);
            $fields[$f] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d H:i:s') : $v;
        }

        $summary = collect([
            $this->statusLabel(),
            $this->tossWinner ? 'toss done' : null,
            $this->vetoes->isNotEmpty() ? $this->vetoes->count().' veto '.\Illuminate\Support\Str::plural('step', $this->vetoes->count()) : null,
            $this->stats->isNotEmpty() ? $this->stats->count().' player '.\Illuminate\Support\Str::plural('stat', $this->stats->count()) : null,
            $this->winner ? 'winner '.$this->winner->name.($this->wonByForfeit() ? ' (DQ)' : '') : null,
        ])->filter()->join(' · ');

        return $this->backups()->create([
            'created_by' => $by?->id,
            'reason' => $reason,
            'summary' => $summary,
            'data' => [
                'game' => $fields,
                'vetoes' => $this->vetoes->map->only(['map_id', 'team_id', 'action', 'position', 'acted_by', 'team_a_rounds', 'team_b_rounds'])->values()->all(),
                'stats' => $this->stats->map->only(['user_id', 'team_id', 'kills', 'deaths', 'assists', 'points', 'is_mvp'])->values()->all(),
            ],
        ]);
    }

    /** Back up, then reset the game to how it was when created (keeps name, title, format, teams, time, streams). */
    public function restartFromStart(?User $by = null): GameBackup
    {
        return DB::transaction(function () use ($by) {
            $backup = $this->backup('restart', $by);
            $this->vetoes()->delete();
            $this->stats()->delete();
            $this->update(array_merge(array_fill_keys(self::PROGRESS_FIELDS, null), ['status' => 'setup']));

            return $backup;
        });
    }

    /** Restore a backup of this game. The current state is backed up first, so a restore can be undone. */
    public function restoreBackup(GameBackup $backup, ?User $by = null): void
    {
        abort_unless($backup->game_id === $this->id, 404);

        DB::transaction(function () use ($backup, $by) {
            $this->backup('before-restore', $by);
            $data = $backup->data;

            $this->vetoes()->delete();
            $this->stats()->delete();
            $this->update(collect($data['game'] ?? [])->only(self::PROGRESS_FIELDS)->all());

            // Skip rows whose map / player no longer exists.
            $maps = Map::whereIn('id', collect($data['vetoes'] ?? [])->pluck('map_id'))->pluck('id')->flip();
            foreach ($data['vetoes'] ?? [] as $v) {
                if (isset($maps[$v['map_id']])) {
                    $this->vetoes()->create($v);
                }
            }
            $users = User::whereIn('id', collect($data['stats'] ?? [])->pluck('user_id'))->pluck('id')->flip();
            foreach ($data['stats'] ?? [] as $s) {
                if (isset($users[$s['user_id']])) {
                    $this->stats()->create(\Illuminate\Support\Arr::except($s, ['points', 'is_mvp']));
                }
            }

            $backup->update(['restored_at' => now()]);
        });

        $this->refresh();
        \App\Support\Leaderboard::scoreGame($this);
    }

    /* ---------- Check-in / disqualification ---------- */

    public function checkinOpen(): bool
    {
        return $this->checkin_deadline !== null && $this->checkin_resolved_at === null && $this->status !== 'finished';
    }

    public function hasJoined(int $teamId): bool
    {
        return $teamId === $this->team_a_id ? $this->team_a_joined_at !== null : $this->team_b_joined_at !== null;
    }

    public function wonByForfeit(): bool
    {
        return $this->forfeit_team_id !== null;
    }

    public function startCheckin(): void
    {
        $this->update([
            'checkin_started_at' => now(),
            'checkin_deadline' => now()->addMinutes(self::CHECKIN_MINUTES),
            'checkin_resolved_at' => null,
            'team_a_joined_at' => null,
            'team_b_joined_at' => null,
            'forfeit_team_id' => null,
        ]);
    }

    public function markJoined(int $teamId, bool $joined = true): void
    {
        $column = $teamId === $this->team_a_id ? 'team_a_joined_at' : 'team_b_joined_at';
        $this->update([$column => $joined ? now() : null]);

        // Both teams in -> check-in complete, nobody gets disqualified.
        if ($this->team_a_joined_at && $this->team_b_joined_at) {
            $this->update(['checkin_resolved_at' => now()]);
        }
    }

    public function addBuffer(int $minutes = self::BUFFER_MINUTES): void
    {
        // If time already ran out on the clock (but nobody resolved it yet), extend from now.
        $base = $this->checkin_deadline->isPast() ? now() : $this->checkin_deadline;
        $this->update(['checkin_deadline' => $base->copy()->addMinutes($minutes)]);
    }

    public function cancelCheckin(): void
    {
        $this->update(['checkin_started_at' => null, 'checkin_deadline' => null, 'checkin_resolved_at' => null, 'team_a_joined_at' => null, 'team_b_joined_at' => null]);
    }

    /**
     * Apply the deadline: if exactly one team joined, the other is disqualified and loses.
     * If neither joined, the window just closes and the admin decides. Safe to call often.
     */
    public function resolveCheckin(): bool
    {
        if (! $this->checkinOpen() || $this->checkin_deadline->isFuture()) {
            return false;
        }

        $finishedByDq = false;
        $resolved = DB::transaction(function () use (&$finishedByDq) {
            $game = static::lockForUpdate()->find($this->id);
            if (! $game || ! $game->checkinOpen() || $game->checkin_deadline->isFuture()) {
                return false;
            }

            $a = $game->team_a_joined_at !== null;
            $b = $game->team_b_joined_at !== null;

            if ($a xor $b) {
                $winner = $a ? $game->team_a_id : $game->team_b_id;
                $game->update([
                    'winner_id' => $winner,
                    'forfeit_team_id' => $game->opponentOf($winner),
                    'status' => 'finished',
                    'finished_at' => $game->checkin_deadline,
                    'checkin_resolved_at' => now(),
                ]);
                \App\Support\Leaderboard::scoreGame($game);
                $finishedByDq = true;
            } else {
                $game->update(['checkin_resolved_at' => now()]);
            }

            return true;
        });

        $this->refresh();

        // A disqualification ends the game: send players back from the Discord team channels.
        if ($finishedByDq) {
            \App\Services\Discord::afterGameFinished($this);
            \App\Services\Announcer::finished($this);
        }

        return $resolved;
    }

    /** Resolve every game whose check-in time is up. Cheap; called per request and by the scheduler. */
    public static function resolveDueCheckins(): int
    {
        return static::whereNotNull('checkin_deadline')->whereNull('checkin_resolved_at')
            ->where('checkin_deadline', '<=', now())->where('status', '!=', 'finished')
            ->get()->filter->resolveCheckin()->count();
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
