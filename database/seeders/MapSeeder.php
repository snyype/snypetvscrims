<?php

namespace Database\Seeders;

use App\Models\GameTitle;
use App\Models\Map;
use Illuminate\Database\Seeder;

/** Starter map pools — admins can edit them in /admin. */
class MapSeeder extends Seeder
{
    public const POOLS = [
        'cs2' => ['Ancient', 'Anubis', 'Dust II', 'Inferno', 'Mirage', 'Nuke', 'Train'],
        'valorant' => ['Abyss', 'Ascent', 'Bind', 'Corrode', 'Haven', 'Lotus', 'Sunset'],
        'dota2' => ['Dota 2 Map'],
    ];

    public function run(): void
    {
        foreach (self::POOLS as $slug => $maps) {
            $title = GameTitle::where('slug', $slug)->first();
            foreach ($title ? $maps : [] as $name) {
                Map::firstOrCreate(['game_title_id' => $title->id, 'name' => $name]);
            }
        }
    }
}
