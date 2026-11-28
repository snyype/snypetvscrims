<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Map extends Model
{
    protected $fillable = ['game_title_id', 'name', 'image_url', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('name');
    }

    public function scopeForTitle(Builder $query, ?int $titleId): Builder
    {
        return $query->where('game_title_id', $titleId);
    }

    public function gameTitle(): BelongsTo
    {
        return $this->belongsTo(GameTitle::class);
    }
}
