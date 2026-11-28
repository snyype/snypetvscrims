<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A video game that matches can be hosted in (CS2, Valorant, Dota 2, …). */
class GameTitle extends Model
{
    protected $fillable = ['name', 'slug', 'short', 'icon', 'color', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function maps(): HasMany
    {
        return $this->hasMany(Map::class)->orderBy('name');
    }

    public function games(): HasMany
    {
        return $this->hasMany(Game::class);
    }

    public function iconUrl(): ?string
    {
        if (! $this->icon) {
            return null;
        }

        return str_starts_with($this->icon, 'http') ? $this->icon : asset($this->icon);
    }
}
