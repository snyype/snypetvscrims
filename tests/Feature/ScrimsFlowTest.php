<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\Map;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScrimsFlowTest extends TestCase
{
    use RefreshDatabase;

    private Team $ashimpo;
    private Team $mercyless;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class); // 7 maps
        $this->ashimpo = Team::where('slug', 'ashimpo')->first();
        $this->mercyless = Team::where('slug', 'mercyless')->first();
    }

    public function test_access_rules(): void
    {
        $guest = $this->get('/game');
        $guest->assertRedirect('/');

        $plain = User::factory()->create();
        $this->actingAs($plain)->get('/game')->assertRedirect('/');
        $this->actingAs($plain)->get('/mod')->assertRedirect('/');
        $this->actingAs($plain)->get('/admin')->assertRedirect('/');

        $mod = User::factory()->create(['is_moderator' => true]);
        $this->actingAs($mod)->get('/mod')->assertOk();
        $this->actingAs($mod)->get('/admin')->assertRedirect('/');

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->actingAs($admin)->get('/mod')->assertOk();
    }

    public function test_admin_assigns_team_mod_and_maps(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $player = User::factory()->create();

        $this->actingAs($admin)->patch("/admin/users/{$player->id}", ['team_id' => $this->ashimpo->id, 'is_moderator' => 1, 'is_admin' => 0])
            ->assertRedirect();
        $player->refresh();
        $this->assertSame($this->ashimpo->id, $player->team_id);
        $this->assertTrue($player->is_moderator);

        // admin can't remove own admin, can join a team
        $this->actingAs($admin)->patch("/admin/users/{$admin->id}", ['team_id' => $this->mercyless->id, 'is_admin' => 0]);
        $this->assertTrue($admin->fresh()->is_admin);
        $this->assertSame($this->mercyless->id, $admin->fresh()->team_id);

        $this->actingAs($admin)->post('/admin/maps', ['name' => 'Overpass'])->assertRedirect();
        $this->assertDatabaseHas('maps', ['name' => 'Overpass', 'is_active' => true]);

        $this->get('/')->assertOk()->assertSee($player->name)->assertSee('Team Ashimpo')->assertSee('Team Mercyless');
    }

    public function test_full_bo1_flow_with_captain_veto(): void
    {
        $mod = User::factory()->create(['is_moderator' => true]);
        $capA = User::factory()->create(['team_id' => $this->ashimpo->id]);
        $capB = User::factory()->create(['team_id' => $this->mercyless->id]);
        $pleb = User::factory()->create(['team_id' => $this->mercyless->id]);

        $this->actingAs($mod)->post("/mod/teams/{$this->ashimpo->id}/captain", ['captain_id' => $capA->id]);
        $this->actingAs($mod)->post("/mod/teams/{$this->mercyless->id}/captain", ['captain_id' => $capB->id]);
        // can't make a player from another team captain
        $this->actingAs($mod)->post("/mod/teams/{$this->ashimpo->id}/captain", ['captain_id' => $pleb->id])->assertSessionHasErrors();

        $this->actingAs($mod)->post('/mod/games', ['title' => 'Scrim #1', 'best_of' => 1]);
        $game = Game::first();

        $this->actingAs($mod)->post("/mod/games/{$game->id}/toss")->assertSessionHas('status');
        $game->refresh();
        $this->assertNotNull($game->toss_winner_id);
        $this->assertSame($game->toss_winner_id, $game->veto_starter_id);

        // force A to start for determinism
        $this->actingAs($mod)->post("/mod/games/{$game->id}/starter", ['veto_starter_id' => $this->ashimpo->id]);
        $this->actingAs($mod)->post("/mod/games/{$game->id}/veto/start");
        $game->refresh();
        $this->assertSame('veto', $game->status);
        $this->assertSame(['ban', 'ban', 'ban', 'ban', 'ban', 'ban'], $game->vetoSequence());

        $maps = Map::active()->get();

        // wrong team / non-captain blocked
        $this->actingAs($capB)->post("/game/{$game->id}/veto", ['map_id' => $maps[0]->id])->assertSessionHas('error');
        $this->actingAs($pleb)->post("/game/{$game->id}/veto", ['map_id' => $maps[0]->id])->assertSessionHas('error');

        $this->actingAs($capA)->get('/game')->assertOk()->assertSee('Your turn');

        $order = [$capA, $capB, $capA, $capB, $capA, $capB];
        foreach ($order as $i => $cap) {
            $this->actingAs($cap)->post("/game/{$game->id}/veto", ['map_id' => $maps[$i]->id])->assertSessionMissing('error');
        }

        $game->refresh()->load('vetoes');
        $this->assertSame('live', $game->status);
        $decider = $game->vetoes->firstWhere('action', 'decider');
        $this->assertSame($maps[6]->id, $decider->map_id);

        // scores + winner
        $this->actingAs($mod)->post("/mod/games/{$game->id}/scores", [
            'rounds' => [$decider->id => ['a' => 13, 'b' => 9]],
            'stats' => [$capA->id => ['kills' => 25, 'deaths' => 10, 'assists' => 4], $capB->id => ['kills' => 12, 'deaths' => 20, 'assists' => 3]],
        ])->assertSessionHas('status');
        $this->assertSame([$this->ashimpo->id => 1, $this->mercyless->id => 0], $game->fresh()->load('vetoes')->mapWins());
        $this->assertDatabaseHas('player_stats', ['user_id' => $capA->id, 'kills' => 25]);

        $this->actingAs($mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => $this->ashimpo->id]);
        $this->assertSame('finished', $game->fresh()->status);

        $this->get('/')->assertSee('Team Ashimpo wins');
        $this->actingAs($mod)->get("/mod/games/{$game->id}")->assertOk();
        $this->actingAs($pleb)->get('/game')->assertOk()->assertSee('25');
    }

    public function test_bo3_sequence_and_mod_actions(): void
    {
        $mod = User::factory()->create(['is_admin' => true]);
        $game = Game::create(['title' => 'BO3', 'best_of' => 3, 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id, 'veto_starter_id' => $this->mercyless->id]);
        $this->actingAs($mod)->post("/mod/games/{$game->id}/veto/start");
        $game->refresh();
        $this->assertSame(['ban', 'ban', 'pick', 'pick', 'ban', 'ban'], $game->vetoSequence());

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($mod)->post("/mod/games/{$game->id}/veto/random")->assertSessionMissing('error');
        }
        $game->refresh()->load('vetoes');
        $this->assertSame('live', $game->status);
        $this->assertCount(3, $game->playedMaps());
        $this->assertSame($this->mercyless->id, $game->vetoes[0]->team_id);
        $this->assertSame($this->ashimpo->id, $game->vetoes[1]->team_id);

        $this->actingAs($mod)->post("/mod/games/{$game->id}/veto/reset");
        $this->assertSame('setup', $game->fresh()->status);

        $this->actingAs($mod)->post("/mod/games/{$game->id}/map", ['random' => 1]);
        $this->assertSame('live', $game->fresh()->status);
        $this->assertCount(1, $game->fresh()->vetoes);
    }
}
