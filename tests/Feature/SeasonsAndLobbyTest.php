<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\Team;
use App\Models\User;
use App\Support\Leaderboard;
use App\Support\Seasons;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeasonsAndLobbyTest extends TestCase
{
    use RefreshDatabase;

    private Team $ashimpo;
    private Team $mercyless;
    private GameTitle $cs2;
    private GameTitle $valorant;
    private User $mod;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class);
        $this->ashimpo = Team::where('slug', 'ashimpo')->first();
        $this->mercyless = Team::where('slug', 'mercyless')->first();
        $this->cs2 = GameTitle::where('slug', 'cs2')->first();
        $this->valorant = GameTitle::where('slug', 'valorant')->first();
        $this->mod = User::factory()->create(['is_moderator' => true]);
    }

    /** Play a finished game where $player scores; returns the game. */
    private function playGame(GameTitle $title, User $player, string $name = 'Game'): Game
    {
        $game = Game::create(['title' => $name, 'game_title_id' => $title->id, 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id]);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/map", ['random' => 1]);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/scores", ['stats' => [$player->id => ['kills' => 20, 'deaths' => 5, 'assists' => 4]]]);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => $this->ashimpo->id]);

        return $game->fresh();
    }

    public function test_everything_starts_in_season_one(): void
    {
        $this->assertSame(1, $this->cs2->season);
        $this->assertSame('S1', $this->cs2->seasonLabel());

        $star = User::factory()->create(['name' => 'Star', 'team_id' => $this->ashimpo->id]);
        $game = $this->playGame($this->cs2, $star);

        $this->assertSame(1, $game->season);
        $this->assertSame(['Star'], Leaderboard::forTitle($this->cs2)->pluck('user.name')->all());
    }

    public function test_command_without_season_resets_every_game(): void
    {
        $this->artisan('reset:leaderboard', ['--force' => true])->assertSuccessful();

        foreach (GameTitle::all() as $t) {
            $this->assertSame(2, $t->season, $t->name);
            $this->assertNotNull($t->season_started_at);
        }
        $this->assertSame(GameTitle::count(), \DB::table('title_seasons')->where('number', 1)->count());
    }

    public function test_command_resets_one_season_and_keeps_old_board(): void
    {
        $star = User::factory()->create(['name' => 'Star', 'team_id' => $this->ashimpo->id]);
        $old = $this->playGame($this->cs2, $star, 'S1 game');

        $this->artisan('reset:leaderboard', ['season' => 's1', '--game' => ['cs2'], '--force' => true])
            ->expectsOutputToContain('Counter-Strike 2: S1 ended, S2 started.')
            ->assertSuccessful();

        $this->assertSame(2, $this->cs2->fresh()->season);
        $this->assertSame(1, $this->valorant->fresh()->season); // other games untouched
        $this->assertTrue(Leaderboard::forTitle($this->cs2->fresh())->isEmpty()); // fresh board
        $this->assertSame(['Star'], Leaderboard::forTitle($this->cs2->fresh(), null, 1)->pluck('user.name')->all()); // S1 kept

        // a game finished now counts for S2
        $new = $this->playGame($this->cs2->fresh(), $star, 'S2 game');
        $this->assertSame(2, $new->season);
        $this->assertSame(1, Leaderboard::forTitle($this->cs2->fresh())->first()->games);

        // re-declaring the S1 game's winner doesn't move it into S2
        $this->actingAs($this->mod)->post("/mod/games/{$old->id}/winner", ['winner_id' => '']);
        $this->actingAs($this->mod)->post("/mod/games/{$old->id}/winner", ['winner_id' => $this->ashimpo->id]);
        $this->assertSame(1, $old->fresh()->season);
        $this->assertSame(1, Leaderboard::forTitle($this->cs2->fresh())->first()->games);
    }

    public function test_command_s10_starts_s11_and_refuses_wrong_season(): void
    {
        $this->cs2->forceFill(['season' => 10])->save();

        $this->artisan('reset:leaderboard', ['season' => 's3', '--game' => ['cs2'], '--force' => true])
            ->expectsOutputToContain('is on S10, not S3')
            ->assertFailed();
        $this->artisan('reset:leaderboard', ['season' => 'banana', '--force' => true])->assertFailed();
        $this->artisan('reset:leaderboard', ['--game' => ['nope'], '--force' => true])->assertFailed();

        // "s10" with no --game: only the games on S10
        $this->artisan('reset:leaderboard', ['season' => 'S10', '--force' => true])->assertSuccessful();
        $this->assertSame(11, $this->cs2->fresh()->season);
        $this->assertSame(1, $this->valorant->fresh()->season);

        // nothing is on S10 any more
        $this->artisan('reset:leaderboard', ['season' => 's10', '--force' => true])->assertFailed();
    }

    public function test_command_asks_before_resetting(): void
    {
        $this->artisan('reset:leaderboard', ['season' => 's1', '--game' => ['cs2']])
            ->expectsConfirmation('Reset these leaderboards?', 'no')
            ->assertSuccessful();
        $this->assertSame(1, $this->cs2->fresh()->season);
    }

    public function test_admin_seasons_page_and_reset(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get('/admin/seasons')->assertOk()
            ->assertSee('Reset S1 → start S2')->assertSee('Season 1');
        $this->actingAs($this->mod)->get('/admin/seasons')->assertRedirect('/');

        $this->actingAs($admin)->post("/admin/seasons/{$this->cs2->id}/reset", ['season' => 1])
            ->assertSessionHas('status', 'Counter-Strike 2: S1 ended — S2 has started with a fresh leaderboard.');
        $this->assertSame(2, $this->cs2->fresh()->season);
        $this->assertSame($admin->name, \DB::table('title_seasons')->value('ended_by'));

        // a second click on the old button (still says S1) doesn't skip a season
        $this->actingAs($admin)->post("/admin/seasons/{$this->cs2->id}/reset", ['season' => 1])
            ->assertSessionHas('error', 'Counter-Strike 2 S1 has already ended (now on S2).');
        $this->assertSame(2, $this->cs2->fresh()->season);

        $this->actingAs($admin)->get('/admin/seasons')->assertOk()->assertSee('Reset S2 → start S3')->assertSee('Past seasons (1)');
    }

    public function test_homepage_and_title_page_show_the_season(): void
    {
        Seasons::reset($this->valorant);
        $this->cs2->refresh();

        $this->get('/')->assertOk()->assertSee('Season 1')->assertSee('Season 2')->assertSee('season-badge', false);

        $this->get('/games/valorant')->assertOk()->assertSee('Season 2')->assertSee('S1')->assertSee('S2 · now');
        $this->get('/games/valorant?season=1')->assertOk()->assertSee('Season 1');
        $this->get('/games/valorant?season=99')->assertOk()->assertSee('Season 2'); // out of range → current
    }

    public function test_title_page_lists_a_game_whose_teams_arent_made_yet(): void
    {
        $game = Game::create(['title' => 'Teamless night', 'game_title_id' => $this->valorant->id]);

        $this->get('/games/valorant')->assertOk()->assertSee('Teamless night')->assertSee('Teams not picked yet');
        // the match page only exists once teams are made, so the card doesn't link to it yet
        $this->get('/games/valorant')->assertDontSee(route('matches.show', $game), false);
        $this->get("/matches/{$game->id}")->assertNotFound();
    }

    public function test_lobby_shows_your_team_only(): void
    {
        $captain = User::factory()->create(['name' => 'CaptainCool', 'team_id' => $this->ashimpo->id]);
        $mate = User::factory()->create(['name' => 'MateOne', 'team_id' => $this->ashimpo->id]);
        User::factory()->create(['name' => 'ZedThird', 'team_id' => $this->ashimpo->id]);
        $rival = User::factory()->create(['name' => 'RivalGuy', 'team_id' => $this->mercyless->id]);
        $this->ashimpo->update(['captain_id' => $captain->id]);
        Game::create(['title' => 'Lobby night', 'game_title_id' => $this->cs2->id, 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id]);

        $this->actingAs($mate)->get('/game')->assertOk()->assertSee(route('game.lobby'), false);
        // the homepage "you're on Team X" line sends players straight to their lobby
        $this->actingAs($mate)->get('/')->assertOk()->assertSee('Go to your lobby')->assertSee(route('game.lobby'), false);

        $page = $this->actingAs($mate)->get('/game/lobby')->assertOk()
            ->assertSee('CaptainCool')->assertSee('MateOne')->assertDontSee('RivalGuy')
            ->assertSee('Lobby night')->assertSee('Season 1')->assertSee('Unranked S1');
        // like Valorant: captain in the middle, you next to them, then the rest; 2 open seats as empty slots
        $html = $page->getContent();
        $this->assertTrue(strpos($html, 'MateOne</a>') < strpos($html, 'CaptainCool</a>') && strpos($html, 'CaptainCool</a>') < strpos($html, 'ZedThird</a>'));
        $this->assertSame(2, substr_count($html, 'aria-label="Open slot"'));
        $this->assertMatchesRegularExpression('/class="lobby-seat centre[^"]*">\s*<article class="lobby-card[^"]*cap/', $html);
        $page->assertSee('3/5 players');

        $live = $this->actingAs($mate)->getJson('/game/lobby/live')->assertOk()->json();
        $this->assertStringContainsString('MateOne', $live['html']);
        $this->actingAs($mate)->getJson('/game/lobby/live?hash='.$live['hash'])->assertJson(['unchanged' => true]);

        // rival sees their own team
        $this->actingAs($rival)->get('/game/lobby')->assertOk()->assertSee('RivalGuy')->assertDontSee('MateOne');

        // not on a team: no lobby
        $this->actingAs(User::factory()->create())->get('/game/lobby')->assertRedirect('/');
    }
}
