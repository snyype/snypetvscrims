<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameMap extends Model
{
    protected $fillable = ['game_id', 'map_id', 'team_id', 'action', 'position', 'acted_by', 'team_a_rounds', 'team_b_rounds'];

    protected $touches = ['game'];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function map(): BelongsTo
    {
        return $this->belongsTo(Map::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function isPlayed(): bool
    {
        return in_array($this->action, ['pick', 'decider'], true);
    }
}
