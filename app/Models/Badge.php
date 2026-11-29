<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A badge a player can hold. Drawn with the SVG named by `icon` (resources/views/partials/badge-icons). */
class Badge extends Model
{
    protected $fillable = ['slug', 'name', 'description', 'icon', 'color', 'rarity', 'droppable'];

    protected $attributes = ['rarity' => 'common', 'droppable' => false];

    protected function casts(): array
    {
        return ['droppable' => 'boolean'];
    }

    /** Icons that have an SVG partial. */
    public const ICONS = ['devil', 'streamer'];

    /**
     * Rarity tiers, rarest last. `chance` = odds per finished game that a player gets a droppable
     * badge of this rarity they don't have yet (rolled rarest first, at most one drop per game).
     */
    public const RARITIES = [
        'common' => ['label' => 'Common', 'color' => '#b9c2d0', 'chance' => 0.15],
        'rare' => ['label' => 'Rare', 'color' => '#3b9cff', 'chance' => 0.06],
        'epic' => ['label' => 'Epic', 'color' => '#b05cff', 'chance' => 0.02],
        'legendary' => ['label' => 'Legendary', 'color' => '#ffb347', 'chance' => 0.005],
    ];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot(['source', 'awarded_at', 'seen_at'])->withTimestamps();
    }

    public function iconView(): string
    {
        return 'partials.badge-icons.'.(in_array($this->icon, self::ICONS, true) ? $this->icon : 'devil');
    }

    private function tier(): array
    {
        return self::RARITIES[$this->rarity] ?? self::RARITIES['common'];
    }

    public function rarityLabel(): string
    {
        return $this->tier()['label'];
    }

    public function rarityColor(): string
    {
        return $this->tier()['color'];
    }

    /** Chance per finished game, 0–1. */
    public function dropChance(): float
    {
        return $this->tier()['chance'];
    }

    /** 0 = common … 3 = legendary. */
    public function rarityRank(): int
    {
        return (int) array_search($this->rarity, array_keys(self::RARITIES), true);
    }
}
