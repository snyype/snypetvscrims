<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A code a player types in to get something. `type` says what:
 *   badge → gives `badge` (codes look like bdg-k-xxxxxxxxxxxx)
 * More types can be added later (see App\Support\Redeem).
 */
class RedeemCode extends Model
{
    protected $fillable = ['code', 'type', 'badge_id', 'payload', 'max_uses', 'uses', 'expires_at', 'note'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'expires_at' => 'datetime', 'max_uses' => 'integer', 'uses' => 'integer'];
    }

    public function badge(): BelongsTo
    {
        return $this->belongsTo(Badge::class);
    }

    public function redeemers(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('redeemed_at');
    }

    public function usedUp(): bool
    {
        return $this->uses >= $this->max_uses;
    }

    public function expired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
