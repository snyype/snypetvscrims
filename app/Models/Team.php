<?php

namespace App\Models;

use App\Support\CurrentGame;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One of the two sides of a game. Each game gets its own two teams (game_id);
 * the original shared teams (game_id null) are kept for games played before that.
 */
class Team extends Model
{
    protected $fillable = ['game_id', 'name', 'slug', 'side', 'color', 'captain_id'];

    public const SIDES = ['red' => '#ff3b5c', 'blue' => '#3b8bff'];

    protected static function booted(): void
    {
        static::saved(fn () => CurrentGame::flush());
        static::deleted(fn () => CurrentGame::flush());
    }

    /** "Team Red" / "Team Blue" */
    public function sideLabel(): string
    {
        return 'Team '.ucfirst((string) $this->side);
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function players(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps()->orderBy('name');
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captain_id');
    }

    public function hasPlayer(?int $userId): bool
    {
        return $userId !== null && $this->players()->whereKey($userId)->exists();
    }
}
