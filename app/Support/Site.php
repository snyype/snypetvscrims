<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Editable site content, grouped by the page it belongs to (admin → Site).
 *
 * Every field has a default, so the site looks the same until an admin changes something.
 * Only values that differ from the default are stored (table site_settings), cached as one array.
 *
 *   Site::get('home.hero_script')    // stored value or default
 *   Site::image('home.banner')       // public URL for an image field
 */
class Site
{
    private const CACHE_KEY = 'site-settings:v1';

    /**
     * page => [label, description, fields => [name => [type, label, default, help?, group?]]]
     * Types: text, textarea, url, bool, image.
     */
    public static function pages(): array
    {
        return [
            'home' => [
                'label' => 'Home page',
                'icon' => '🏠',
                'description' => 'The hero, banner image and which sections show on the homepage.',
                'fields' => [
                    'hero_script' => ['text', 'Hero headline (script)', 'Welcome to', null, 'Hero'],
                    'hero_block' => ['text', 'Hero headline (block)', 'the Scrims', null, 'Hero'],
                    'lede' => ['textarea', 'Intro text', '{red} vs {blue}. Sign up as a player, get drafted onto a team, and play the next match.', 'Use {red} and {blue} for the team names (shown in team colours).', 'Hero'],
                    'cta_label' => ['text', 'Sign-up button text', 'Register as a player with Discord', null, 'Hero'],
                    'banner' => ['image', 'Banner image', 'images/discord-scrims-games.webp', 'Wide image, about 1672×941. PNG, JPG or WebP up to 4 MB.', 'Hero'],
                    'banner_alt' => ['text', 'Banner description (for screen readers)', 'Discord Scrims / Games: a neon synthwave sunset over snow-capped mountains above a glowing grid', null, 'Hero'],
                    'show_ticker' => ['bool', 'Scrolling ticker under the hero', '1', null, 'Sections'],
                    'show_games' => ['bool', '“Games we play”', '1', null, 'Sections'],
                    'show_teams' => ['bool', '“The Teams” rosters', '1', null, 'Sections'],
                    'show_game' => ['bool', 'Game cards (every game happening, or the last one)', '1', null, 'Sections'],
                    'show_leaderboard' => ['bool', 'Leaderboard', '1', null, 'Sections'],
                    'show_how' => ['bool', '“How to get in” steps', '1', null, 'Sections'],
                    'step1_title' => ['text', 'Step 1 title', 'Register with Discord', null, 'How to get in'],
                    'step1_text' => ['textarea', 'Step 1 text', 'Sign in through snYpe Auth with your Discord account. That makes you a registered player.', null, 'How to get in'],
                    'step2_title' => ['text', 'Step 2 title', 'Get drafted', null, 'How to get in'],
                    'step2_text' => ['textarea', 'Step 2 text', 'An admin puts you on Team Red or Team Blue, and a captain is picked for each side.', null, 'How to get in'],
                    'step3_title' => ['text', 'Step 3 title', 'Veto & play', null, 'How to get in'],
                    'step3_text' => ['textarea', 'Step 3 text', 'Captains ban and pick maps on the game page, then everyone joins the server.', null, 'How to get in'],
                ],
            ],
            'layout' => [
                'label' => 'Header & footer',
                'icon' => '🧭',
                'description' => 'Shown on every page: the brand in the header, a notice bar, the footer and the contact button.',
                'fields' => [
                    'brand_name' => ['text', 'Brand name', 'Discord Scrims / Games', 'Header, footer and browser tab title.', 'Header'],
                    'brand_tagline' => ['text', 'Brand tooltip', 'Nepal', 'Shown only when hovering the brand.', 'Header'],
                    'notice_on' => ['bool', 'Show a notice bar under the header', '0', null, 'Notice bar'],
                    'notice_text' => ['text', 'Notice text', 'Scrim night this Friday — check in 15 minutes early!', null, 'Notice bar'],
                    'notice_url' => ['url', 'Notice link (optional)', '', null, 'Notice bar'],
                    'footer_text' => ['text', 'Footer line', 'Discord Scrims / Games · Fan-run games and scrims. Not affiliated with Valve.', null, 'Footer'],
                    'show_contact' => ['bool', 'Show the contact button in the footer', '1', null, 'Footer'],
                    'contact_url' => ['url', 'Contact link', 'https://www.instagram.com/p1aashish', 'Used by the footer button, the Discord server pickers and the “SSO login is disabled” message.', 'Contact'],
                    'contact_label' => ['text', 'Contact button text', 'Contact dev to add support for your Discord server', null, 'Contact'],
                ],
            ],
            'seo' => [
                'label' => 'Link previews',
                'icon' => '🔗',
                'description' => 'What Discord, WhatsApp, X and search engines show when someone shares a link to the site.',
                'fields' => [
                    'description' => ['textarea', 'Description', 'Discord Scrims / Games · Fan-run scrims for the Discord gaming community. Sign in, join a team, veto maps and follow live results.', 'One or two sentences. Pages like player profiles use their own.', 'Preview'],
                    'image' => ['image', 'Preview image', 'images/og-discord-scrims-games.jpg', 'Best at 1200×630. PNG, JPG or WebP up to 4 MB.', 'Preview'],
                    'theme_color' => ['text', 'Embed colour', '#d62bff', 'Colour of the side bar on Discord embeds, as a hex code.', 'Preview'],
                ],
            ],
        ];
    }

    public static function page(string $page): ?array
    {
        return self::pages()[$page] ?? null;
    }

    /** @return array{0:string,1:string,2:string,3:?string,4:?string}|null */
    public static function field(string $key): ?array
    {
        [$page, $name] = array_pad(explode('.', $key, 2), 2, null);

        return self::pages()[$page]['fields'][$name] ?? null;
    }

    public static function defaultFor(string $key): ?string
    {
        return self::field($key)[2] ?? null;
    }

    public static function get(string $key): ?string
    {
        $values = self::values();

        return array_key_exists($key, $values) ? $values[$key] : self::defaultFor($key);
    }

    public static function bool(string $key): bool
    {
        return (bool) (int) self::get($key);
    }

    public static function isCustom(string $key): bool
    {
        return array_key_exists($key, self::values());
    }

    /** Public URL of an image field (uploaded file or the built-in default). */
    public static function image(string $key): string
    {
        return asset(self::get($key) ?: (string) self::defaultFor($key));
    }

    /** Save values for one page. A value equal to the default removes the stored override. */
    public static function save(array $values): void
    {
        foreach ($values as $key => $value) {
            if (! self::field($key)) {
                continue;
            }
            $value = $value === null ? '' : (string) $value;

            if ($value === (string) self::defaultFor($key)) {
                DB::table('site_settings')->where('key', $key)->delete();
            } else {
                DB::table('site_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
            }
        }

        self::flush();
    }

    public static function flush(): void
    {
        app()->forgetInstance("site.values");
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, string|null> */
    private static function values(): array
    {
        if (app()->bound("site.values")) {
            return app("site.values");
        }

        try {
            $values = Cache::rememberForever(self::CACHE_KEY, fn () => Schema::hasTable("site_settings")
                ? DB::table("site_settings")->pluck("value", "key")->all()
                : []);
        } catch (Throwable) {
            $values = []; // e.g. database not reachable yet: fall back to defaults
        }

        app()->instance("site.values", $values);

        return $values;
    }
}
