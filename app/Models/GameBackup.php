<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A snapshot of a game's progress (toss, veto, scores, K/D/A, result, check-in) that can be restored. */
class GameBackup extends Model
{
    protected $fillable = ['game_id', 'created_by', 'reason', 'summary', 'data', 'restored_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'restored_at' => 'datetime'];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reasonLabel(): string
    {
        return match ($this->reason) {
            'restart' => 'Before restart',
            'before-restore' => 'Before restore',
            default => ucfirst($this->reason),
        };
    }
}
