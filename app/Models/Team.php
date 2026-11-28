<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    protected $fillable = ['name', 'slug', 'side', 'color', 'captain_id'];

    /** "Team Red" / "Team Blue" */
    public function sideLabel(): string
    {
        return 'Team '.ucfirst($this->side);
    }

    public function players(): HasMany
    {
        return $this->hasMany(User::class)->orderBy('name');
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captain_id');
    }
}
