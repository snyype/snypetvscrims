<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\Map;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ScrimsFlowTest extends TestCase
{
    use RefreshDatabase;

    private Team $ashimpo;
    private Team $mercyless;
    private GameTitle $cs2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class); // 7 maps
        $this->ashimpo = Team::where('slug', 'ashimpo')->first();
        $this->mercyless = Team::where('slug', 'mercyless')->first();
        $this->cs2 = GameTitle::where('slug', 'cs2')->first();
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

        $this->actingAs($admin)->post('/admin/maps', ['game_title_id' => $this->cs2->id, 'name' => 'Aim Botz'])->assertRedirect();
        $this->assertDatabaseHas('maps', ['name' => 'Aim Botz', 'is_active' => true, 'game_title_id' => $this->cs2->id]);

        $this->get('/')->assertOk()->assertSee($player->name)->assertSee('Team Ashimpo')->assertSee('Team Mercyless');
    }

    public function test_full_bo1_flow_with_captain_veto(): void
    {
        $mod = User::factory()->create(['is_moderator' => true]);
        $capA = User::factory()->create(['team_id' => $this->ashimpo->id]);
        $capB = User::factory()->create(['team_id' => $this->mercyless->id]);
        $pleb = User::factory()->create(['team_id' => $this->mercyless->id]);

        $this->actingAs($mod)->patch("/mod/teams/{$this->ashimpo->id}", ['name' => 'Team Ashimpo', 'captain_id' => $capA->id]);
        $this->actingAs($mod)->patch("/mod/teams/{$this->mercyless->id}", ['name' => 'Team Mercyless', 'captain_id' => $capB->id]);
        // can't make a player from another team captain
        $this->actingAs($mod)->patch("/mod/teams/{$this->ashimpo->id}", ['name' => 'Team Ashimpo', 'captain_id' => $pleb->id])->assertSessionHasErrors();

        $this->actingAs($mod)->post('/mod/games', ['title' => 'Scrim #1', 'game_title_id' => $this->cs2->id, 'best_of' => 1]);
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

        $maps = Map::active()->forTitle($this->cs2->id)->get();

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
        $game = Game::create(['title' => 'BO3', 'game_title_id' => $this->cs2->id, 'best_of' => 3, 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id, 'veto_starter_id' => $this->mercyless->id]);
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

    public function test_team_names_by_mod_and_captain(): void
    {
        $this->assertSame('red', $this->ashimpo->side);
        $this->assertSame('blue', $this->mercyless->side);

        $mod = User::factory()->create(['is_moderator' => true]);
        $cap = User::factory()->create(['team_id' => $this->mercyless->id]);
        $player = User::factory()->create(['team_id' => $this->mercyless->id]);

        $this->actingAs($mod)->patch("/mod/teams/{$this->mercyless->id}", ['name' => 'Blue Bandits', 'captain_id' => $cap->id])
            ->assertSessionHas('status');
        $this->assertSame('Blue Bandits', $this->mercyless->fresh()->name);

        // names must be unique
        $this->actingAs($mod)->patch("/mod/teams/{$this->ashimpo->id}", ['name' => 'Blue Bandits'])->assertSessionHasErrors('name');

        // non-captain cannot rename
        $this->actingAs($player)->patch('/game/team', ['name' => 'Hijacked'])->assertSessionHas('error');
        $this->assertSame('Blue Bandits', $this->mercyless->fresh()->name);

        // captain renames own team
        $this->actingAs($cap)->get('/game')->assertOk()->assertSee('Rename team');
        $this->actingAs($cap)->patch('/game/team', ['name' => 'Mercy Squad'])->assertSessionHas('status');
        $this->assertSame('Mercy Squad', $this->mercyless->fresh()->name);

        $this->get('/')->assertSee('Mercy Squad')->assertSee('Team Blue')->assertSee('Team Red');
        $this->actingAs($mod)->get('/mod')->assertOk()->assertSee('Teams &amp; captains', false);
    }

    public function test_game_titles_and_title_specific_map_pools(): void
    {
        $this->assertSame(['cs2', 'dota2', 'valorant'], GameTitle::orderBy('slug')->pluck('slug')->all());
        $this->assertFileExists(public_path('images/titles/valorant.svg'));

        $mod = User::factory()->create(['is_moderator' => true]);
        $valorant = GameTitle::where('slug', 'valorant')->first();

        // mod adds a custom title with an icon
        $this->actingAs($mod)->post('/mod/titles', [
            'name' => 'Rainbow Six Siege', 'short' => 'r6', 'color' => '#22aaff',
            'icon' => UploadedFile::fake()->image('r6.png', 64, 64),
        ])->assertSessionHas('status');
        $r6 = GameTitle::where('name', 'Rainbow Six Siege')->first();
        $this->assertSame('R6', $r6->short);
        $this->assertStringStartsWith('uploads/titles/', $r6->icon);
        $this->assertFileExists(public_path($r6->icon));

        // svg uploads rejected
        $this->actingAs($mod)->post('/mod/titles', ['name' => 'Bad', 'short' => 'B', 'icon' => UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')])
            ->assertSessionHasErrors('icon');

        // built-in can't be deleted, custom can
        $this->actingAs($mod)->delete("/mod/titles/{$valorant->id}")->assertSessionHas('error');
        $this->actingAs($mod)->delete("/mod/titles/{$r6->id}")->assertSessionHas('status');
        $this->assertFileDoesNotExist(public_path($r6->icon));

        // host a CS2 game, then switch it to Valorant: veto uses Valorant maps only
        $this->actingAs($mod)->post('/mod/games', ['title' => 'Val night', 'game_title_id' => $this->cs2->id, 'best_of' => 1]);
        $game = Game::latest('id')->first();
        $this->actingAs($mod)->post("/mod/games/{$game->id}/title", ['game_title_id' => $valorant->id])->assertSessionHas('status');
        $game->refresh();
        $this->assertSame($valorant->id, $game->game_title_id);

        $game->update(['veto_starter_id' => $this->ashimpo->id]);
        $this->actingAs($mod)->post("/mod/games/{$game->id}/veto/start");
        $game->refresh();
        $this->assertSame(Map::forTitle($valorant->id)->where('is_active', true)->count(), $game->map_pool_size);
        $this->assertTrue($game->remainingMaps()->every(fn ($m) => $m->game_title_id === $valorant->id));

        // a CS2 map can't be banned in a Valorant game
        $cs2Map = Map::forTitle($this->cs2->id)->first();
        $this->actingAs($mod)->post("/mod/games/{$game->id}/veto", ['map_id' => $cs2Map->id])->assertSessionHas('error');

        // pages render with the title
        $this->actingAs($mod)->get("/mod/games/{$game->id}")->assertOk()->assertSee('Valorant');
        $this->actingAs($mod)->get('/mod')->assertOk()->assertSee('Dota 2');
        $this->get('/')->assertSee('Valorant');
    }

    public function test_admin_manages_stream_links_and_homepage_only_shows_them_when_set(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $mod = User::factory()->create(['is_moderator' => true]);
        $game = Game::create(['title' => 'Stream night', 'game_title_id' => $this->cs2->id, 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id]);

        // no streams -> no watch buttons
        $this->get('/')->assertOk()->assertDontSee('Watch:')->assertDontSee('watch it live');

        // mods can't add streams
        $this->actingAs($mod)->post("/admin/games/{$game->id}/streams", ['url' => 'https://kick.com/mercylesscs'])->assertRedirect('/');
        $this->assertSame(0, $game->streams()->count());

        // admin adds several; platform detected from URL
        foreach (['https://www.youtube.com/watch?v=k1i0mEw8xAU', 'https://kick.com/mercylesscs', 'https://www.twitch.tv/snypetv', 'https://example.com/live'] as $url) {
            $this->actingAs($admin)->post("/admin/games/{$game->id}/streams", ['url' => $url])->assertSessionHas('status');
        }
        $this->assertSame(['youtube', 'kick', 'twitch', 'other'], $game->streams()->pluck('platform')->all());

        // only http(s)
        $this->actingAs($admin)->post("/admin/games/{$game->id}/streams", ['url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');

        $home = $this->get('/');
        $home->assertSee('Watch:')->assertSee('kick.com/mercylesscs')->assertSee('twitch.tv/snypetv')
            ->assertSee('Live on YouTube, Kick, Twitch &amp; Stream', false);
        // not in the header nav
        $nav = substr($home->getContent(), strpos($home->getContent(), '<nav>'), strpos($home->getContent(), '</nav>') - strpos($home->getContent(), '<nav>'));
        $this->assertStringNotContainsString('kick.com', $nav);

        // shown on the player game page too
        $player = User::factory()->create(['team_id' => $this->ashimpo->id]);
        $this->actingAs($player)->get('/game')->assertSee('kick.com/mercylesscs');
        auth()->logout();

        $this->actingAs($mod)->get("/mod/games/{$game->id}")->assertOk()->assertSee('twitch.tv/snypetv')->assertDontSee('Add stream link');
        $this->actingAs($admin)->get("/mod/games/{$game->id}")->assertOk()->assertSee('Add stream link');

        // removing all hides them again
        foreach ($game->streams as $stream) {
            $this->actingAs($admin)->delete("/admin/streams/{$stream->id}")->assertSessionHas('status');
        }
        auth()->logout();
        $this->get('/')->assertDontSee('Watch:');
    }

    public function test_mod_sets_and_clears_start_time(): void
    {
        $mod = User::factory()->create(['is_moderator' => true]);

        $this->actingAs($mod)->post('/mod/games', ['title' => 'Timed', 'game_title_id' => $this->cs2->id, 'best_of' => 1, 'scheduled_at' => '2026-12-05T20:30']);
        $game = Game::latest('id')->first();
        $this->assertSame('2026-12-05 20:30', $game->scheduled_at->format('Y-m-d H:i'));

        $this->actingAs($mod)->post("/mod/games/{$game->id}/schedule", ['scheduled_at' => '2026-12-06T18:00'])->assertSessionHas('status');
        $this->assertSame('2026-12-06 18:00', $game->fresh()->scheduled_at->format('Y-m-d H:i'));

        auth()->logout();
        $this->get('/')->assertSee('Sun, Dec 6 · 6:00 PM', false)->assertSee('data-countdown', false);

        $plain = User::factory()->create();
        $this->actingAs($plain)->post("/mod/games/{$game->id}/schedule", ['scheduled_at' => '2026-12-07T18:00'])->assertRedirect('/');

        $this->actingAs($mod)->post("/mod/games/{$game->id}/schedule", ['clear' => 1]);
        $this->assertNull($game->fresh()->scheduled_at);
    }
}
