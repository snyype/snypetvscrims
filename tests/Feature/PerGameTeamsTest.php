<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PerGameTeamsTest extends TestCase
{
    use RefreshDatabase;

    private User $mod;
    private GameTitle $cs2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class);
        $this->mod = User::factory()->create(['is_moderator' => true]);
        $this->cs2 = GameTitle::where('slug', 'cs2')->first();
    }

    private function newGame(string $title = 'Friday Scrim'): Game
    {
        $this->actingAs($this->mod)->post('/mod/games', ['title' => $title, 'game_title_id' => $this->cs2->id, 'best_of' => 1])
            ->assertRedirect()->assertSessionHas('status');

        return Game::latest('id')->first();
    }

    private function createTeams(Game $game, string $a = 'Sunset Kings', string $b = 'Night Owls'): Game
    {
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/teams", ['team_a_name' => $a, 'team_b_name' => $b, 'team_a_color' => '#ff0000', 'team_b_color' => '#0000ff'])
            ->assertSessionHas('status');

        return $game->fresh(['teamA', 'teamB']);
    }

    public function test_new_game_has_no_teams_until_created(): void
    {
        $game = $this->newGame();
        $this->assertFalse($game->hasTeams());

        // the game page asks for teams; nothing else can happen yet
        $this->actingAs($this->mod)->get("/mod/games/{$game->id}")->assertOk()
            ->assertSee('Create the two teams')->assertDontSee('Flip coin');
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/toss")
            ->assertRedirect(route('mod.games.show', $game).'#teams')->assertSessionHas('error', 'Create the two teams for this game first.');
        $this->assertNull($game->fresh()->toss_winner_id);

        // not public yet, and not "the current game"
        auth()->logout();
        $this->get("/matches/{$game->id}")->assertNotFound();
        $this->assertNull(Game::current());

        $this->actingAs($this->mod)->get('/mod')->assertSee('Needs teams')->assertSee('Create teams');
    }

    public function test_create_teams_then_drag_players_in(): void
    {
        $game = $this->createTeams($this->newGame());
        [$a, $b] = [$game->teamA, $game->teamB];

        $this->assertSame([$game->id, $game->id], [$a->game_id, $b->game_id]);
        $this->assertSame(['Sunset Kings', '#ff0000', 'red'], [$a->name, $a->color, $a->side]);
        $this->assertSame(['Night Owls', '#0000ff', 'blue'], [$b->name, $b->color, $b->side]);

        // names must differ, and teams can only be created once
        $other = $this->newGame('Other');
        $this->actingAs($this->mod)->post("/mod/games/{$other->id}/teams", ['team_a_name' => 'Same', 'team_b_name' => 'Same'])->assertSessionHasErrors('team_b_name');
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/teams", ['team_a_name' => 'X', 'team_b_name' => 'Y'])->assertSessionHas('error');

        // the board lists everyone
        [$p1, $p2, $p3, $p4] = User::factory()->count(4)->create()->all();
        $this->actingAs($this->mod)->get("/mod/games/{$game->id}")->assertOk()
            ->assertSee('Teams &amp; players', false)->assertSee('Available players')
            ->assertSee('draggable="true"', false)->assertSee('name="roster['.$p1->id.']"', false);

        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => [
            $p1->id => 'a', $p2->id => 'a', $p3->id => 'b', $p4->id => '', 999999 => 'a', // unknown user is ignored
        ]])->assertRedirect(route('mod.games.show', $game).'#teams')->assertSessionHas('status', 'Teams saved: Sunset Kings 2 · Night Owls 1.');

        $this->assertEqualsCanonicalizing([$p1->id, $p2->id], $a->players()->pluck('users.id')->all());
        $this->assertSame([$p3->id], $b->players()->pluck('users.id')->all());

        // captain must be on that team
        $this->actingAs($this->mod)->patch("/mod/teams/{$a->id}", ['name' => 'Sunset Kings', 'captain_id' => $p3->id])->assertSessionHasErrors('captain_id');
        $this->actingAs($this->mod)->patch("/mod/teams/{$a->id}", ['name' => 'Sunset Kings', 'captain_id' => $p1->id, 'color' => '#ff7700'])->assertSessionHas('status');
        $this->assertSame([$p1->id, '#ff7700'], [$a->fresh()->captain_id, $a->fresh()->color]);

        // players see their team for this game
        $this->assertSame($a->id, $p1->fresh()->team_id);
        $this->assertTrue($p1->fresh()->isCaptain());
        $this->actingAs($p1)->get('/game')->assertOk()->assertSee('Sunset Kings');
        $this->actingAs($p4)->get('/game')->assertRedirect('/');

        // moving the captain to the other side removes the captaincy
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => [$p1->id => 'b', $p2->id => 'a', $p3->id => 'b']]);
        $this->assertNull($a->fresh()->captain_id);
        $this->assertSame($b->id, $p1->fresh()->team_id);

        // now the game can go ahead
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/toss")->assertSessionHas('status');
        $this->assertNotNull($game->fresh()->toss_winner_id);
    }

    public function test_each_game_keeps_its_own_rosters_and_teams_can_be_copied(): void
    {
        [$p1, $p2, $p3] = User::factory()->count(3)->create()->all();
        $first = $this->createTeams($this->newGame('Week 1'));
        $this->actingAs($this->mod)->post("/mod/games/{$first->id}/roster", ['roster' => [$p1->id => 'a', $p2->id => 'b']]);
        $this->actingAs($this->mod)->patch("/mod/teams/{$first->team_a_id}", ['name' => 'Sunset Kings', 'captain_id' => $p1->id]);
        $this->actingAs($this->mod)->post("/mod/games/{$first->id}/winner", ['winner_id' => $first->team_a_id]);

        // a finished game's teams are locked
        $this->actingAs($this->mod)->post("/mod/games/{$first->id}/roster", ['roster' => [$p3->id => 'a']])->assertSessionHas('error');

        $second = $this->newGame('Week 2');
        $this->actingAs($this->mod)->get("/mod/games/{$second->id}")->assertSee('Same squads as last time?')->assertSee('from Week 1');
        $this->actingAs($this->mod)->post("/mod/games/{$second->id}/teams", ['copy_from' => $first->id])->assertSessionHas('status');
        $second = $second->fresh(['teamA.players', 'teamB.players']);

        $this->assertNotSame($first->team_a_id, $second->team_a_id, 'new teams, not shared ones');
        $this->assertSame('Sunset Kings', $second->teamA->name, 'same names are fine in different games');
        $this->assertSame([$p1->id], $second->teamA->players->pluck('id')->all());
        $this->assertSame($p1->id, $second->teamA->captain_id);

        // changing week 2 doesn't touch week 1
        $this->actingAs($this->mod)->post("/mod/games/{$second->id}/roster", ['roster' => [$p3->id => 'a', $p1->id => 'b']]);
        $this->assertSame([$p1->id], Team::find($first->team_a_id)->players()->pluck('users.id')->all());
        $this->assertSame([$p3->id], $second->teamA->players()->pluck('users.id')->all());

        // a player is in at most one team per game, but can be in teams of several games
        $this->assertSame(2, $p1->teams()->count());
        $this->assertSame($second->team_b_id, $p1->fresh()->team_id, 'team in the current game');

        // the finished game's page still shows its own teams
        auth()->logout();
        $this->get("/matches/{$first->id}")->assertOk()->assertSee('Sunset Kings');
    }

    public function test_two_teams_of_one_game_cannot_share_a_name(): void
    {
        $game = $this->createTeams($this->newGame());
        $this->actingAs($this->mod)->patch("/mod/teams/{$game->team_b_id}", ['name' => 'sunset kings'])->assertSessionHasErrors('name');
    }

    public function test_deleting_a_game_removes_its_teams(): void
    {
        $game = $this->createTeams($this->newGame());
        $p = User::factory()->create();
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => [$p->id => 'a']]);

        $this->actingAs($this->mod)->delete("/mod/games/{$game->id}")->assertRedirect('/mod');
        $this->assertSame(0, Team::where('game_id', $game->id)->count());
        $this->assertSame(0, \DB::table('team_user')->where('user_id', $p->id)->count());
        $this->assertNotNull(User::find($p->id), 'players are kept');
    }

    public function test_admin_teams_and_maps_pages(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $waiting = $this->newGame('Waiting game');
        $ready = $this->createTeams($this->newGame('Ready game'));

        $this->actingAs($admin)->get('/admin/teams')->assertOk()
            ->assertSee('Waiting game')->assertSee('Ready game')->assertSee('Sunset Kings')->assertSee('Create teams');
        $this->actingAs($admin)->get('/admin')->assertSee('Games waiting for teams')->assertSee('Waiting game');

        $this->actingAs($admin)->get('/admin/maps')->assertOk()->assertSee('All games');
        $this->actingAs($admin)->get('/admin/maps?title=cs2')->assertOk()->assertSee($this->cs2->name.' maps')->assertSee('aria-current="page"', false);
    }
}
