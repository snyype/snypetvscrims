<?php

namespace Database\Seeders;

/**
 * Counter-Strike 2 maps.
 * Active Duty pool as of Nov 2026 (Cache replaced Overpass on 6 Jul 2026).
 * Sources: tradeit.gg/blog/cs2-maps, clutchhub.gg/cs2/guides/cs2-map-pool, prosettings.net/blog/cs2-maps
 */
class Cs2MapSeeder extends TitleMapSeeder
{
    protected string $titleSlug = 'cs2';

    protected array $active = ['Ancient', 'Anubis', 'Cache', 'Dust II', 'Inferno', 'Mirage', 'Nuke'];

    /** Recently rotated out / reserve maps — seeded but switched off. */
    protected array $reserve = ['Overpass', 'Train', 'Vertigo', 'Cobblestone'];
}
