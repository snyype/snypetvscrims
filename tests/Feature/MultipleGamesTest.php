<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\User;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultipleGamesTest extends TestCase
{
    use RefreshDatabase;

    private User $mod;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class);
        $this->mod = User::factory()->create(['is_moderator' => true]);
    }

    private function gameWithTeams(string $title, string $a, string $b): Game
    {
        $this->actingAs($this->mod)->post('/mod/games', ['title' => $title, 'game_title_id' => GameTitle::first()->id, 'best_of' => 1]);
        $game = Game::latest('id')->first();
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/teams", ['team_a_name' => $a, 'team_b_name' => $b]);

        return $game->fresh(['teamA', 'teamB']);
    }

    private function roster(Game $game, array $roster)
    {
        return $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => $roster]);
    }

    public function test_a_player_can_only_be_in_one_unfinished_game(): void
    {
        $one = $this->gameWithTeams('Game One', 'Reds', 'Blues');
        $two = $this->gameWithTeams('Game Two', 'Lions', 'Tigers');
        $ace = User::factory()->create(['name' => 'Ace']);
        $bob = User::factory()->create(['name' => 'Bob']);

        $this->roster($one, [$ace->id => 'a'])->assertSessionHas('status');

        // adding Ace to game two is refused, and nothing in that save is applied
        $this->roster($two, [$ace->id => 'a', $bob->id => 'b'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Ace (Game One)'));
        $this->assertSame(0, $two->teamA->players()->count());
        $this->assertSame(0, $two->teamB->players()->count());

        // the board shows Ace as busy, not draggable, with a link to the other game
        $this->actingAs($this->mod)->get("/mod/games/{$two->id}")->assertOk()
            ->assertSee('pcard busy', false)->assertSee('In Game One')
            ->assertSee('1 busy in other games');

        // the direct path refuses too
        try {
            $ace->joinTeam($two->teamB);
            $this->fail('joinTeam should refuse a player who is in another unfinished game');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('already playing in Game One', $e->getMessage());
        }

        // copying teams from a running game leaves its players out
        $this->actingAs($this->mod)->post('/mod/games', ['title' => 'Game Three', 'game_title_id' => GameTitle::first()->id, 'best_of' => 1]);
        $three = Game::latest('id')->first();
        $this->actingAs($this->mod)->post("/mod/games/{$three->id}/teams", ['copy_from' => $one->id])
            ->assertSessionHas('status', fn ($m) => str_contains($m, '1 player left out'));
        $this->assertSame(0, $three->fresh()->teamA->players()->count());

        // once game one is finished, Ace is free again
        $this->actingAs($this->mod)->post("/mod/games/{$one->id}/winner", ['winner_id' => $one->team_a_id]);
        $this->roster($two, [$ace->id => 'a', $bob->id => 'b'])->assertSessionHas('status');
        $this->assertSame([$ace->id], $two->teamA->players()->pluck('users.id')->all());
        $this->actingAs($this->mod)->get("/mod/games/{$two->id}")->assertDontSee('pcard busy', false);
    }

    public function test_homepage_shows_every_game_that_is_happening(): void
    {
        $one = $this->gameWithTeams('Game One', 'Reds', 'Blues');
        $two = $this->gameWithTeams('Game Two', 'Lions', 'Tigers');
        $ace = User::factory()->create(['name' => 'Ace']);
        $bob = User::factory()->create(['name' => 'Bob']);
        $this->roster($one, [$ace->id => 'a']);
        $this->roster($two, [$bob->id => 'b']);
        auth()->logout();

        $page = $this->get('/')->assertOk()
            ->assertSee('Happening')->assertSee('2 games')
            ->assertSee('Game One')->assertSee('Game Two')
            ->assertSee('Reds')->assertSee('Lions')->assertSee('Tigers')
            ->assertSee('Ace')->assertSee('Bob');
        $this->assertSame(2, substr_count($page->getContent(), 'class="game-card"'));

        // a finished game drops off; the other one stays
        $this->actingAs($this->mod)->post("/mod/games/{$one->id}/winner", ['winner_id' => $one->team_a_id]);
        auth()->logout();
        $this->get('/')->assertSee('Game Two')->assertDontSee('Happening');

        // nothing happening -> the last game is shown
        $this->actingAs($this->mod)->post("/mod/games/{$two->id}/winner", ['winner_id' => $two->team_b_id]);
        auth()->logout();
        $this->get('/')->assertSee('Last')->assertSee('Game Two');
    }

    public function test_homepage_auto_refresh_watches_all_games(): void
    {
        $one = $this->gameWithTeams('Game One', 'Reds', 'Blues');
        $two = $this->gameWithTeams('Game Two', 'Lions', 'Tigers');
        auth()->logout();

        $before = $this->getJson('/api/game-state')->assertOk()->json();
        $this->assertSame(2, $before['happening']);
        $this->assertStringContainsString((string) $one->id.'@', $before['all']);
        $this->assertStringContainsString((string) $two->id.'@', $before['all']);
        $this->get('/')->assertSee('const watchAll = true', false);

        // a change in the older (not featured) game still changes the marker
        $this->travel(2)->seconds();
        $one->touch();
        $this->assertNotSame($before['all'], $this->getJson('/api/game-state')->json('all'));
    }

    public function test_game_page_shows_the_players_own_game(): void
    {
        $one = $this->gameWithTeams('Game One', 'Reds', 'Blues');
        $two = $this->gameWithTeams('Game Two', 'Lions', 'Tigers'); // newer -> featured
        $ace = User::factory()->create(['name' => 'Ace']);
        $bob = User::factory()->create(['name' => 'Bob']);
        $this->roster($one, [$ace->id => 'a']);
        $this->roster($two, [$bob->id => 'b']);

        $this->assertSame($one->id, \App\Support\CurrentGame::gameFor($ace->id)->id);
        $this->flushSession(); // drop the mod's "Teams saved" message
        $this->actingAs($ace)->get('/game')->assertOk()->assertSee('Reds')->assertDontSee('Tigers');
        $this->actingAs($bob)->get('/game')->assertOk()->assertSee('Tigers')->assertDontSee('Reds');
        $this->actingAs($ace)->get('/')->assertSee('in Game One');
    }
}
