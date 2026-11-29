<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\CurrentGame;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'sso_sub',
        'name',
        'email',
        'avatar',
        'discord_id',
        'password',
        'email_verified_at',
        'registered_as_player_at',
        'is_admin',
        'is_moderator',
        'suspended_until',
        'suspension_reason',
        'team_id', // not a column: puts the user on that team once saved (see setTeamIdAttribute)
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** Team id waiting to be applied once the user is saved (0 = leave the current team). */
    private ?int $pendingTeamId = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'registered_as_player_at' => 'datetime',
            'is_admin' => 'boolean',
            'is_moderator' => 'boolean',
            'suspended_until' => 'datetime',
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (User $user) {
            if ($user->pendingTeamId === null) {
                return;
            }
            $teamId = $user->pendingTeamId;
            $user->pendingTeamId = null;
            $teamId ? $user->joinTeam(Team::find($teamId)) : $user->leaveCurrentTeam();
        });
    }

    /** Every team this user has played on, one per game. */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class)->withTimestamps();
    }

    /** `$user->team`: the team they are on in the current game (null if none). */
    public function getTeamAttribute(): ?Team
    {
        return CurrentGame::teamFor($this->id);
    }

    /** `$user->team_id`: id of that team. */
    public function getTeamIdAttribute(): ?int
    {
        return $this->team?->id;
    }

    /** `$user->team_id = $id` (or `User::create([..., 'team_id' => $id])`): join that team when saved. */
    public function setTeamIdAttribute(mixed $teamId): void
    {
        $this->pendingTeamId = (int) ($teamId ?: 0);
    }

    /** Put the user on a team, taking them off the other team of the same game. */
    public function joinTeam(?Team $team): void
    {
        if (! $team) {
            return;
        }

        if ($this->isSuspended()) {
            throw new \RuntimeException("{$this->name} is suspended until {$this->suspended_until->format('M j')}.");
        }

        // One unfinished game at a time.
        $game = $team->game_id ? Game::find($team->game_id) : null;
        if ($game && $game->status !== 'finished' && ($other = Game::busyElsewhere([$this->id], except: $game)[$this->id] ?? null)) {
            throw new \RuntimeException("{$this->name} is already playing in {$other->title}.");
        }

        $this->removeFromTeams($this->siblingTeamIds($team), except: $team->id);
        $this->teams()->syncWithoutDetaching([$team->id]);
        CurrentGame::flush();
    }

    /** Take the user off whichever team they have in the current game. */
    public function leaveCurrentTeam(): void
    {
        $this->removeFromTeams(collect(CurrentGame::teams())->pluck('id')->all());
    }

    /** Both teams of the game this team belongs to (for the original shared teams: all shared teams). */
    private function siblingTeamIds(Team $team): array
    {
        $game = $team->game_id ? Game::find($team->game_id) : null;

        return $game
            ? array_values(array_filter([$game->team_a_id, $game->team_b_id, $team->id]))
            : Team::whereNull('game_id')->pluck('id')->all();
    }

    /** Leave these teams; a captain who leaves stops being captain. */
    private function removeFromTeams(array $teamIds, ?int $except = null): void
    {
        $teamIds = array_values(array_diff($teamIds, [$except]));
        if (! $teamIds) {
            return;
        }

        $this->teams()->detach($teamIds);
        Team::whereIn('id', $teamIds)->where('captain_id', $this->id)->update(['captain_id' => null]);
        CurrentGame::flush();
    }

    /** Suspended players can't sign up for games or be put on a team until the date passes. */
    public function isSuspended(): bool
    {
        return $this->suspended_until !== null && $this->suspended_until->isFuture();
    }

    /** Badges this player holds, oldest first. */
    public function badges(): BelongsToMany
    {
        return $this->belongsToMany(Badge::class)->withPivot(['source', 'awarded_at', 'seen_at'])->withTimestamps()->orderBy('badge_user.awarded_at');
    }

    /** Games this player said "I'm in" for. */
    public function signups(): BelongsToMany
    {
        return $this->belongsToMany(Game::class, 'game_signups')->withTimestamps();
    }

    /** Admins and moderators. */
    public function isStaff(): bool
    {
        return $this->is_admin || $this->is_moderator;
    }

    public function isCaptain(): bool
    {
        $team = $this->team;

        return $team !== null && $team->captain_id === $this->id;
    }
}
