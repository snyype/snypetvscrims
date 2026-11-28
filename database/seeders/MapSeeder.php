<?php

namespace Database\Seeders;

use App\Models\GameTitle;
use App\Models\Map;
use Illuminate\Database\Seeder;

class MapSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([Cs2MapSeeder::class, ValorantMapSeeder::class]);

        // Dota 2 is played on a single map.
        if ($dota = GameTitle::where('slug', 'dota2')->first()) {
            Map::firstOrCreate(['game_title_id' => $dota->id, 'name' => 'Dota 2 Map']);
        }
    }
}
