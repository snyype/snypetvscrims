<?php

namespace App\Support;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\User;
use Illuminate\Routing\Route;

/**
 * Breadcrumb trail for the current page, worked out from the route, so every page gets one
 * without each view having to declare it. The homepage has none.
 *
 * @phpstan-type Crumb array{label:string, url:?string}
 */
class Breadcrumbs
{
    private const ADMIN = [
        'admin.users' => 'Users',
        'admin.teams' => 'Teams',
        'admin.games' => 'Games',
        'admin.maps' => 'Maps',
        'admin.discord' => 'Discord',
        'admin.backups' => 'Backups',
        'admin.activity' => 'Activity',
    ];

    /** @return list<Crumb> */
    public static function forRoute(?Route $route): array
    {
        $name = $route?->getName();
        if (! $name || $name === 'home') {
            return [];
        }

        $home = self::crumb('Home', route('home'));
        $param = fn (string $key) => $route->parameter($key);

        $trail = match (true) {
            $name === 'titles.show' => [self::games(), self::crumb(self::titleName($param('title')))],

            $name === 'titles.history' => [
                self::games(),
                self::crumb(self::titleName($param('title')), route('titles.show', $param('title'))),
                self::crumb('History'),
            ],

            $name === 'matches.show' => self::matchTrail($param('game')),

            $name === 'players.show' => [
                self::crumb('Leaderboard', route('home').'#leaderboard'),
                self::crumb($param('user') instanceof User ? $param('user')->name : 'Player'),
            ],

            $name === 'game' => [self::crumb('Game')],

            $name === 'search' => [self::crumb('Search')],

            $name === 'matches.index' => [self::crumb('All games')],

            $name === 'calendar' => [self::crumb('Calendar')],

            $name === 'mod.index' => [self::crumb('Mod desk')],

            $name === 'mod.games.show' => [
                self::crumb('Mod desk', route('mod.index')),
                self::crumb($param('game') instanceof Game ? $param('game')->title : 'Game'),
            ],

            $name === 'admin.index' => [self::crumb('Admin')],

            isset(self::ADMIN[$name]) => [self::crumb('Admin', route('admin.index')), self::crumb(self::ADMIN[$name])],

            $name === 'admin.site' => [
                self::crumb('Admin', route('admin.index')),
                self::crumb('Site'),
                self::crumb(Site::page((string) $param('page'))['label'] ?? 'Settings'),
            ],

            default => [],
        };

        return $trail ? [$home, ...$trail] : [];
    }

    /**
     * schema.org BreadcrumbList as JSON, so search engines can show the trail.
     * Built here, not in Blade: Blade would read the "@context" key as a directive.
     */
    public static function jsonLd(array $crumbs, string $currentUrl): string
    {
        $last = count($crumbs) - 1;

        return json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn ($c, $i) => array_filter([
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $c['label'],
                'item' => $i === $last ? $currentUrl : $c['url'],
            ]), $crumbs, array_keys($crumbs)),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /** @return list<Crumb> */
    private static function matchTrail(mixed $game): array
    {
        if (! $game instanceof Game) {
            return [self::crumb('Match')];
        }

        $title = $game->gameTitle;

        return array_values(array_filter([
            self::games(),
            $title ? self::crumb($title->name, route('titles.show', $title)) : null,
            self::crumb($game->title),
        ]));
    }

    private static function games(): array
    {
        return self::crumb('Games', route('home').'#games');
    }

    private static function titleName(mixed $title): string
    {
        return $title instanceof GameTitle ? $title->name : 'Game';
    }

    private static function crumb(string $label, ?string $url = null): array
    {
        return ['label' => $label, 'url' => $url];
    }
}
