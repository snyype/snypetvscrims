<?php

namespace Database\Seeders;

/**
 * Valorant maps.
 * Competitive pool for V26 Act 6 (patch 13.08, Oct 2026 — Bind & Corrode in, Split & Ascent out).
 * Sources: strafe.com/articles/read/valorant-active-map-pool, dotesports.com/valorant/news/valorants-competitive-map-pool-rotation-explained
 */
class ValorantMapSeeder extends TitleMapSeeder
{
    protected string $titleSlug = 'valorant';

    protected array $active = ['Abyss', 'Bind', 'Corrode', 'Haven', 'Lotus', 'Summit', 'Sunset'];

    /** Out of the current rotation — seeded but switched off. */
    protected array $reserve = ['Ascent', 'Breeze', 'Fracture', 'Icebox', 'Pearl', 'Split'];
}
