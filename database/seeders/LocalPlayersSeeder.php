<?php

namespace Database\Seeders;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\PlayerStat;
use App\Models\Team;
use App\Models\User;
use App\Support\Leaderboard;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Local testing only: fake players on two teams in a test game, plus one finished game so the
 * leaderboard and lobby have ranks to show.
 *
 *     php artisan db:seed --class=LocalPlayersSeeder
 *
 * .env:
 *   SEED_PLAYERS=10          how many fake players (default 10)
 *   SEED_GAME=cs2            which game (slug, default cs2)
 *   SEED_ME=you@example.com  optional: your own account (email, name or id; sign in through SSO once first).
 *                            You become Red's captain, so you can open the lobby as yourself.
 *   DEV_LOGIN=true           optional: /dev/login lets you sign in as any seeded player (local only).
 *
 * Safe to re-run: the players are reused (by their @scrims.test email) and the test games are rebuilt.
 * Refuses to run unless APP_ENV=local.
 */
class LocalPlayersSeeder extends Seeder
{
    public const EMAIL_DOMAIN = 'scrims.test';
    public const GAME_PREFIX = '[Local] ';

    private const NAMES = [
        'NightOwl', 'Zeph', 'KaiFromNepal', 'Ravi', 'Blitz', 'Mira', 'Tenz0', 'Sabin', 'Echo', 'Prakash',
        'Vortex', 'Luna', 'Dorje', 'Hex', 'Anish', 'Nova', 'Pemba', 'Rook', 'Sita', 'Ghost',
    ];

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('LocalPlayersSeeder only runs with APP_ENV=local.');
        }

        $count = max(2, min(40, (int) env('SEED_PLAYERS', 10)));
        $title = GameTitle::where('slug', env('SEED_GAME', 'cs2'))->first() ?? GameTitle::orderByDesc('is_default')->first();
        $me = $this->findMe();

        // 1) Players
        $players = collect(range(1, $count))->map(function ($i) {
            $name = self::NAMES[($i - 1) % count(self::NAMES)].($i > count(self::NAMES) ? (string) $i : '');

            return User::updateOrCreate(
                ['email' => "player{$i}@".self::EMAIL_DOMAIN],
                ['name' => $name, 'password' => Str::random(32), 'registered_as_player_at' => now()],
            );
        });

        // A local admin, for the mod desk and Admin pages.
        User::updateOrCreate(
            ['email' => 'admin@'.self::EMAIL_DOMAIN],
            ['name' => 'LocalAdmin', 'password' => Str::random(32), 'is_admin' => true],
        );

        // 2) Start clean: drop the test games from the last run (their teams, stats and sign-ups go with them).
        Game::where('title', 'like', self::GAME_PREFIX.'%')->get()->each->delete();

        // 3) A finished warm-up, so people have a rank this season.
        $warmup = $this->game($title, 'Warm-up', $players->take(5), $players->slice(5, 5));
        foreach ([$warmup->teamA, $warmup->teamB] as $team) {
            foreach ($team->players as $p) {
                PlayerStat::create(['game_id' => $warmup->id, 'user_id' => $p->id, 'team_id' => $team->id,
                    'kills' => random_int(6, 28), 'deaths' => random_int(6, 22), 'assists' => random_int(1, 12)]);
            }
        }
        $warmup->update(['status' => 'finished', 'winner_id' => $warmup->team_a_id, 'finished_at' => now()->subDay()]);
        Leaderboard::scoreGame($warmup->fresh());

        // 4) Tonight's game, the one the lobby shows. With SEED_ME you take a seat on Red as captain.
        $red = $players->take($me ? 4 : 5);
        $blue = $players->slice($red->count(), 5);
        $game = $this->game($title, 'Friday Night Scrims', $red, $blue, $me);
        $game->update(['best_of' => 3, 'scheduled_at' => now()->addHour()]);

        // Anyone left over is on the sign-up list, so the mod board has someone to drag in.
        $players->slice($red->count() + $blue->count())->each(fn ($p) => $game->signups()->syncWithoutDetaching([$p->id]));

        $this->command?->info("Seeded {$count} players + LocalAdmin (@".self::EMAIL_DOMAIN.') and two '.$title->short.' games.');
        $this->command?->line("  Red  ({$game->teamA->name}): ".$game->teamA->players->pluck('name')->join(', '));
        $this->command?->line("  Blue ({$game->teamB->name}): ".$game->teamB->players->pluck('name')->join(', '));
        if ($me) {
            $this->command?->line("  You ({$me->name}) are Red's captain.");
        } elseif (filled(env('SEED_ME'))) {
            $this->command?->warn('  SEED_ME="'.env('SEED_ME').'" matches no account. Sign in through SSO once, then run this again.');
        }
        // Badges aren't handed out here: print a fresh code to redeem by hand on a profile instead.
        if ($badge = \App\Models\Badge::where('slug', 'snype-zeno')->first()) {
            $code = \App\Support\Redeem::makeBadgeCodes($badge, 1, 1, null, 'LocalPlayersSeeder')[0];
            $this->command?->line("  {$badge->name} badge code to redeem on a profile: {$code}");
        }

        $this->command?->line(config('app.dev_login')
            ? '  Sign in as any of them at '.url('/dev/login')
            : '  Set DEV_LOGIN=true in .env to sign in as them at /dev/login.');
    }

    private function findMe(): ?User
    {
        $key = env('SEED_ME');
        if (blank($key)) {
            return null;
        }

        return User::where('email', $key)->orWhere('name', $key)->when(ctype_digit((string) $key), fn ($q) => $q->orWhere('id', $key))->first();
    }

    private function game(GameTitle $title, string $name, $red, $blue, ?User $me = null): Game
    {
        $game = Game::create(['title' => self::GAME_PREFIX.$name, 'game_title_id' => $title->id, 'best_of' => 1]);
        $a = Team::create(['game_id' => $game->id, 'name' => 'Team Ashimpo', 'slug' => "g{$game->id}-red-".Str::lower(Str::random(6)), 'side' => 'red', 'color' => Team::SIDES['red']]);
        $b = Team::create(['game_id' => $game->id, 'name' => 'Team Mercyless', 'slug' => "g{$game->id}-blue-".Str::lower(Str::random(6)), 'side' => 'blue', 'color' => Team::SIDES['blue']]);
        $game->update(['team_a_id' => $a->id, 'team_b_id' => $b->id]);

        foreach ([[$a, $red], [$b, $blue]] as [$team, $members]) {
            foreach ($members as $p) {
                $p->joinTeam($team);
            }
        }
        if ($me) {
            try {
                $me->joinTeam($a);
            } catch (RuntimeException $e) {
                $this->command?->warn('  Could not put you on Red: '.$e->getMessage());
                $me = null;
            }
        }

        $a->update(['captain_id' => $me?->id ?? $red->first()?->id]);
        $b->update(['captain_id' => $blue->first()?->id]);

        return $game->fresh(['teamA.players', 'teamB.players']);
    }
}
