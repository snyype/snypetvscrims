<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\User;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OverlayTest extends TestCase
{
    use RefreshDatabase;

    private User $mod;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class);
        $this->mod = User::factory()->create(['is_moderator' => true]);
    }

    private function game(int $bestOf = 1): Game
    {
        $this->actingAs($this->mod)->post('/mod/games', ['title' => 'Stream Night', 'game_title_id' => GameTitle::where('slug', 'cs2')->first()->id, 'best_of' => $bestOf]);
        $game = Game::latest('id')->first();
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/teams", ['team_a_name' => 'Sunset Kings', 'team_b_name' => 'Night Owls', 'team_a_color' => '#ff3b5c', 'team_b_color' => '#3b8bff']);

        return $game->fresh();
    }

    public function test_overlay_page_is_a_transparent_scoreboard_in_our_fonts(): void
    {
        $game = $this->game();
        auth()->logout();

        $this->get("/overlay/{$game->id}")->assertOk()
            ->assertSee('Sunset Kings')->assertSee('Night Owls')
            ->assertSee('family=Anton', false)
            ->assertSee('background: transparent', false)
            ->assertSee('--a: #ff3b5c', false);
        $html = $this->get("/overlay/{$game->id}")->getContent();
        $this->assertStringNotContainsString('class="site-nav"', $html, 'no site header in the overlay');
        $this->assertStringNotContainsString('breadcrumbs', $html);

        $this->get("/overlay/{$game->id}?title=1&bg=0&scale=2")->assertOk()
            ->assertSee('data-f="title"', false)->assertDontSee('class="with-bg"', false)->assertSee('--scale: 2', false);
    }

    public function test_bo1_shows_rounds_and_updates_live(): void
    {
        $game = $this->game(1);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/map", ['random' => 1]);
        $gm = $game->fresh()->playedMaps()->first();

        $this->getJson("/overlay/{$game->id}/data")->assertOk()
            ->assertJsonPath('scoring', 'rounds')
            ->assertJsonPath('a.name', 'Sunset Kings')->assertJsonPath('a.score', 0)->assertJsonPath('b.score', 0)
            ->assertJsonPath('detail', $gm->map->name)
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/scores", ['rounds' => [$gm->id => ['a' => 2, 'b' => 5]]]);
        $this->getJson("/overlay/{$game->id}/data")->assertJsonPath('a.score', 2)->assertJsonPath('b.score', 5)->assertJsonPath('status', 'live');

        // a renamed team shows up too
        $this->actingAs($this->mod)->patch("/mod/teams/{$game->team_b_id}", ['name' => 'Owls']);
        $this->getJson("/overlay/{$game->id}/data")->assertJsonPath('b.name', 'Owls');

        // winner
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => $game->team_b_id]);
        $this->getJson("/overlay/{$game->id}/data")->assertJsonPath('status', 'finished')->assertJsonPath('winner', 'b');
    }

    public function test_bo3_shows_maps_won_unless_asked_for_rounds(): void
    {
        $game = $this->game(3);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/map", ['random' => 1]);
        $gm = $game->fresh()->playedMaps()->first();
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/scores", ['rounds' => [$gm->id => ['a' => 13, 'b' => 7]]]);

        $this->getJson("/overlay/{$game->id}/data")
            ->assertJsonPath('scoring', 'maps')->assertJsonPath('a.score', 1)->assertJsonPath('b.score', 0)
            ->assertJsonPath('detail', $gm->map->name.' · 13–7');
        $this->getJson("/overlay/{$game->id}/data?score=rounds")
            ->assertJsonPath('scoring', 'rounds')->assertJsonPath('a.score', 13)->assertJsonPath('b.score', 7);
    }

    public function test_links_on_the_game_pages_and_no_overlay_before_teams_exist(): void
    {
        $this->actingAs($this->mod)->post('/mod/games', ['title' => 'No teams yet', 'game_title_id' => GameTitle::first()->id, 'best_of' => 1]);
        $draft = Game::latest('id')->first();
        $this->get("/overlay/{$draft->id}")->assertNotFound();
        $this->get("/overlay/{$draft->id}/data")->assertNotFound();

        $game = $this->game();
        $this->actingAs($this->mod)->get("/mod/games/{$game->id}")->assertSee('OBS overlay')->assertSee(route('overlay.show', $game), false);

        $player = User::factory()->create();
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => [$player->id => 'a']]);
        $this->actingAs($player)->get('/game')->assertOk()->assertSee('OBS overlay')->assertSee(route('overlay.show', $game), false);
    }
}
