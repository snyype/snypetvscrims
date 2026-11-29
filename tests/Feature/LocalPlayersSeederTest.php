<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\User;
use Database\Seeders\LocalPlayersSeeder;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalPlayersSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class);
    }

    private function asLocal(): void
    {
        $this->app['env'] = 'local';
    }

    public function test_seeds_ten_players_on_two_teams_and_can_run_again(): void
    {
        $this->asLocal();
        $this->seed(LocalPlayersSeeder::class);

        $this->assertSame(10, User::where('email', 'like', 'player%@scrims.test')->count());
        $this->assertTrue(User::where('email', 'admin@scrims.test')->value('is_admin'));

        $game = Game::where('title', '[Local] Friday Night Scrims')->firstOrFail();
        $this->assertSame([5, 5], [$game->teamA->players()->count(), $game->teamB->players()->count()]);
        $this->assertNotNull($game->teamA->captain_id);
        $this->assertNotSame('finished', $game->status);

        $warmup = Game::where('title', '[Local] Warm-up')->firstOrFail();
        $this->assertSame('finished', $warmup->status);
        $this->assertSame(10, $warmup->stats()->whereNotNull('points')->count());

        // Their lobby works
        $player = $game->teamA->players()->first();
        $this->actingAs($player)->get('/game/lobby')->assertOk()->assertSee('5/5 players');

        // Again: same players, test games rebuilt rather than piled up
        $this->seed(LocalPlayersSeeder::class);
        $this->assertSame(10, User::where('email', 'like', 'player%@scrims.test')->count());
        $this->assertSame(2, Game::where('title', 'like', '[Local] %')->count());
    }

    public function test_seed_me_makes_you_red_captain(): void
    {
        $this->asLocal();
        $me = User::factory()->create(['email' => 'me@example.com', 'name' => 'Me']);
        // Override whatever the developer's .env says (env() reads $_ENV/$_SERVER before getenv()).
        $set = function (string $key, ?string $value) {
            foreach ([&$_ENV, &$_SERVER] as &$bag) {
                if ($value === null) {
                    unset($bag[$key]);
                } else {
                    $bag[$key] = $value;
                }
            }
            $value === null ? putenv($key) : putenv("{$key}={$value}");
        };
        $before = ['SEED_ME' => $_ENV['SEED_ME'] ?? null, 'SEED_PLAYERS' => $_ENV['SEED_PLAYERS'] ?? null];
        $set('SEED_ME', 'me@example.com');
        $set('SEED_PLAYERS', '11');

        try {
            $this->seed(LocalPlayersSeeder::class);
        } finally {
            foreach ($before as $key => $value) {
                $set($key, $value);
            }
        }

        $game = Game::where('title', '[Local] Friday Night Scrims')->firstOrFail();
        $this->assertSame($me->id, $game->teamA->captain_id);
        $this->assertSame([5, 5], [$game->teamA->players()->count(), $game->teamB->players()->count()]);
        $this->assertSame(2, $game->signups()->count()); // 11 - 4 - 5 left over are on the sign-up list
    }

    public function test_refuses_outside_local(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->seed(LocalPlayersSeeder::class); // tests run with APP_ENV=testing
    }

    public function test_dev_login_does_not_exist_unless_enabled(): void
    {
        $this->assertFalse(config('app.dev_login'));
        $this->get('/dev/login')->assertNotFound();
    }
}
