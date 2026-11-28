<?php

namespace Database\Seeders;

use App\Models\GameTitle;
use App\Models\Map;
use Illuminate\Database\Seeder;

/**
 * Seeds one game title's maps. Listed maps get their active flag synced
 * (active pool on, reserve off); maps added by admins are left alone.
 */
abstract class TitleMapSeeder extends Seeder
{
    protected string $titleSlug;

    /** @var list<string> */
    protected array $active = [];

    /** @var list<string> */
    protected array $reserve = [];

    public function run(): void
    {
        $title = GameTitle::where('slug', $this->titleSlug)->first();

        if (! $title) {
            $this->command?->warn("Game title [{$this->titleSlug}] not found — run migrations first.");

            return;
        }

        foreach ([true => $this->active, false => $this->reserve] as $isActive => $names) {
            foreach ($names as $name) {
                Map::updateOrCreate(
                    ['game_title_id' => $title->id, 'name' => $name],
                    ['is_active' => (bool) $isActive],
                );
            }
        }

        $this->command?->info(sprintf('%s: %d active, %d reserve maps.', $title->name, count($this->active), count($this->reserve)));
    }
}
