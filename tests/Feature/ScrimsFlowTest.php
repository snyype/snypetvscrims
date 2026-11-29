<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\Map;
use App\Models\Team;
use App\Models\User;
use App\Support\Leaderboard;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use App\Services\Discord;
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
        $this->checkinGame(); // teams belong to a game: this one uses the two shared teams
        $admin = User::factory()->create(['is_admin' => true]);
        $player = User::factory()->create();

        $this->actingAs($admin)->patch('/admin/users', ['users' => [$player->id => ['team_id' => $this->ashimpo->id, 'is_moderator' => 1, 'is_admin' => 0]]])
            ->assertRedirect()->assertSessionHas('status', "Saved 1 user: {$player->name}.");
        $player->refresh();
        $this->assertSame($this->ashimpo->id, $player->team_id);
        $this->assertTrue($player->is_moderator);

        // admin can't remove own admin, can join a team
        $this->actingAs($admin)->patch('/admin/users', ['users' => [$admin->id => ['team_id' => $this->mercyless->id, 'is_admin' => 0]]]);
        $this->assertTrue($admin->fresh()->is_admin);

        // admin can't make someone else admin, or remove another admin
        $other = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->patch('/admin/users', ['users' => [
            $player->id => ['team_id' => $this->ashimpo->id, 'is_moderator' => 1, 'is_admin' => 1],
            $other->id => ['team_id' => '', 'is_moderator' => 0, 'is_admin' => 0],
        ]]);
        $this->assertFalse($player->fresh()->is_admin);
        $this->assertTrue($other->fresh()->is_admin);
        $this->actingAs($admin)->get('/admin/users')->assertDontSee('name="users['.$player->id.'][is_admin]"', false);

        // only the server command can change admin rights
        $this->artisan('scrims:admin', ['user' => $player->id])->assertSuccessful();
        $this->assertTrue($player->fresh()->is_admin);
        $this->artisan('scrims:admin', ['user' => $player->id, '--revoke' => true])->assertSuccessful();
        $this->assertFalse($player->fresh()->is_admin);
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
        $this->useSharedTeams($game);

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
        $this->checkinGame(); // teams belong to a game: this one uses the two shared teams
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
        $game = Game::latest('id')->first();
        $this->actingAs($mod)->get("/mod/games/{$game->id}")->assertOk()->assertSee('Teams &amp; players', false)->assertSee('Mercy Squad');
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
        $this->useSharedTeams($game);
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

        // players (not staff) can't add streams; mods can
        $player = User::factory()->create();
        $this->actingAs($player)->post("/mod/games/{$game->id}/streams", ['url' => 'https://kick.com/mercylesscs'])->assertRedirect('/');
        $this->assertSame(0, $game->streams()->count());
        $this->actingAs($mod)->post("/mod/games/{$game->id}/streams", ['url' => 'https://kick.com/modchannel'])->assertSessionHas('status');
        $modStream = $game->streams()->first();
        $this->actingAs($mod)->delete("/mod/streams/{$modStream->id}")->assertSessionHas('status');
        $this->assertSame(0, $game->streams()->count());

        // admin adds several; platform detected from URL
        foreach (['https://www.youtube.com/watch?v=k1i0mEw8xAU', 'https://kick.com/mercylesscs', 'https://www.twitch.tv/snypetv', 'https://www.tiktok.com/@snypetv/live'] as $url) {
            $this->actingAs($admin)->post("/mod/games/{$game->id}/streams", ['url' => $url])->assertSessionHas('status');
        }
        $this->assertSame(['youtube', 'kick', 'twitch', 'tiktok'], $game->streams()->pluck('platform')->all());

        // other websites are refused
        $this->actingAs($admin)->post("/mod/games/{$game->id}/streams", ['url' => 'https://example.com/live'])->assertSessionHasErrors('url');

        // only http(s)
        $this->actingAs($admin)->post("/mod/games/{$game->id}/streams", ['url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');

        $home = $this->get('/');
        $home->assertSee('Watch:')->assertSee('kick.com/mercylesscs')->assertSee('twitch.tv/snypetv')
            ->assertSee('Live on YouTube, Kick, Twitch &amp; TikTok', false);
        // not in the header nav
        $start = strpos($home->getContent(), '<nav class="site-nav"');
        $nav = substr($home->getContent(), $start, strpos($home->getContent(), '</nav>', $start) - $start);
        $this->assertStringNotContainsString('kick.com', $nav);

        // shown on the player game page too
        $player = User::factory()->create(['team_id' => $this->ashimpo->id]);
        $this->actingAs($player)->get('/game')->assertSee('kick.com/mercylesscs');
        auth()->logout();

        $this->actingAs($mod)->get("/mod/games/{$game->id}")->assertOk()->assertSee('twitch.tv/snypetv')->assertSee('Add stream link');
        $this->actingAs($admin)->get("/mod/games/{$game->id}")->assertOk()->assertSee('Add stream link');

        // removing all hides them again
        foreach ($game->streams as $stream) {
            $this->actingAs($admin)->delete("/mod/streams/{$stream->id}")->assertSessionHas('status');
        }
        auth()->logout();
        $this->get('/')->assertDontSee('Watch:')->assertDontSee('id="streams"', false);
    }

    public function test_mod_sets_and_clears_start_time(): void
    {
        $mod = User::factory()->create(['is_moderator' => true]);

        $this->actingAs($mod)->post('/mod/games', ['title' => 'Timed', 'game_title_id' => $this->cs2->id, 'best_of' => 1, 'scheduled_at' => '2026-12-05T20:30']);
        $game = Game::latest('id')->first();
        $this->useSharedTeams($game);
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

    public function test_points_formula_and_rating(): void
    {
        // 3*20 + 1.5*4 - 2*10 + 5 + 20 (win) + 10 (mvp) = 81
        $this->assertSame(81, Leaderboard::points(20, 10, 4, true, true));
        // never negative
        $this->assertSame(0, Leaderboard::points(0, 20, 0, false, false));
        // one game avg 81 -> 81 * 1/3 * 10 = 270 ; five games avg 81 -> 81 * 5/7 * 10 = 579
        $this->assertSame(270, Leaderboard::rating(81, 1));
        $this->assertSame(579, Leaderboard::rating(81, 5));
    }

    public function test_leaderboard_updates_when_game_finishes(): void
    {
        $mod = User::factory()->create(['is_moderator' => true]);
        $valorant = GameTitle::where('slug', 'valorant')->first();
        $star = User::factory()->create(['name' => 'StarPlayer', 'team_id' => $this->ashimpo->id]);
        $mate = User::factory()->create(['name' => 'Teammate', 'team_id' => $this->ashimpo->id]);
        $rival = User::factory()->create(['name' => 'Rival', 'team_id' => $this->mercyless->id]);

        $game = Game::create(['title' => 'Val #1', 'game_title_id' => $valorant->id, 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id]);
        $this->actingAs($mod)->post("/mod/games/{$game->id}/map", ['random' => 1]);
        $this->actingAs($mod)->post("/mod/games/{$game->id}/scores", ['stats' => [
            $star->id => ['kills' => 25, 'deaths' => 8, 'assists' => 6],
            $mate->id => ['kills' => 12, 'deaths' => 12, 'assists' => 9],
            $rival->id => ['kills' => 15, 'deaths' => 16, 'assists' => 3],
        ]]);

        // not finished -> not on the board yet
        $this->assertTrue(Leaderboard::forTitle($valorant)->isEmpty());
        $this->assertNull($game->stats()->first()->points);

        $this->actingAs($mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => $this->ashimpo->id])->assertSessionHas('status');

        $board = Leaderboard::forTitle($valorant);
        $this->assertSame(['StarPlayer', 'Teammate', 'Rival'], $board->pluck('user.name')->all());
        $top = $board->first();
        $this->assertSame(1, $top->rank);
        $this->assertSame(1, $top->mvps);
        $this->assertSame(100, $top->win_rate);
        $this->assertSame(round((25 + 6) / 8, 2), $top->kda);
        // 75 + 9 - 16 + 5 + 20 + 10 = 103 -> SR 343
        $this->assertSame(103, $game->stats()->where('user_id', $star->id)->value('points'));
        $this->assertSame(343, $top->rating);

        // CS2 board unaffected
        $this->assertTrue(Leaderboard::forTitle($this->cs2)->isEmpty());

        // editing K/D/A after finish re-scores
        $this->actingAs($mod)->post("/mod/games/{$game->id}/scores", ['stats' => [$rival->id => ['kills' => 40, 'deaths' => 2, 'assists' => 5]]]);
        $this->assertSame('Rival', Leaderboard::forTitle($valorant)->first()->user->name);

        // pages
        auth()->logout();
        $this->get('/')->assertOk()->assertSee('Games')->assertSee('Leaderboard')->assertSee('Rival')->assertSee(route('titles.show', $valorant), false);
        $this->get('/games/valorant')->assertOk()->assertSee('How the Scrim Rating works')->assertSee('StarPlayer')->assertSee('Val #1');
        $this->get('/games/dota2')->assertOk()->assertSee('No ranked players yet');
        $this->get('/games/nope')->assertNotFound();

        // clearing the winner removes the game from the board
        $this->actingAs($mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => '']);
        $this->assertTrue(Leaderboard::forTitle($valorant)->isEmpty());
    }

    /** Give a freshly created game the two shared teams (what every game used before teams were per game). */
    private function useSharedTeams(Game $game): void
    {
        $game->update(['team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id]);
        $game->refresh();
    }

    private function checkinGame(): Game
    {
        return Game::create(['title' => 'Check-in night', 'game_title_id' => $this->cs2->id, 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id]);
    }

    public function test_no_show_team_is_disqualified_after_five_minutes(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $mod = User::factory()->create(['is_moderator' => true]);
        $game = $this->checkinGame();

        // mods can't run check-in
        $this->actingAs($mod)->post("/admin/games/{$game->id}/checkin")->assertRedirect('/');

        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin")->assertSessionHas('status');
        $game->refresh();
        $this->assertTrue($game->checkinOpen());
        $this->assertEqualsWithDelta(now()->addMinutes(5)->timestamp, $game->checkin_deadline->timestamp, 2);

        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin/joined", ['team_id' => $this->ashimpo->id, 'joined' => 1])->assertSessionHas('status');
        $this->get("/mod/games/{$game->id}")->assertSee('Team Blue joined');

        // 4 minutes in: nothing happens yet
        $this->travel(4)->minutes();
        $this->assertSame(0, Game::resolveDueCheckins());
        $this->assertSame('setup', $game->fresh()->status);

        // after the deadline: any page view resolves it -> Team Blue disqualified, Team Red wins
        $this->travel(2)->minutes();
        auth()->logout();
        $this->get('/')->assertOk();
        $game->refresh();
        $this->assertSame('finished', $game->status);
        $this->assertSame($this->ashimpo->id, $game->winner_id);
        $this->assertSame($this->mercyless->id, $game->forfeit_team_id);
        $this->get('/')->assertSee('wins by disqualification');
    }

    public function test_buffer_extends_deadline_and_both_joining_completes_checkin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $game = $this->checkinGame();
        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin");
        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin/joined", ['team_id' => $this->mercyless->id, 'joined' => 1]);

        // almost up -> add 2 min twice
        $this->travel(270)->seconds();
        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin/buffer")->assertSessionHas('status');
        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin/buffer");
        $this->assertEqualsWithDelta(now()->addSeconds(30 + 240)->timestamp, $game->fresh()->checkin_deadline->timestamp, 3);

        // past the original 5 minutes but inside the buffer: still open
        $this->travel(2)->minutes();
        Game::resolveDueCheckins();
        $this->assertTrue($game->fresh()->checkinOpen());

        // other team joins -> complete, no DQ even after the deadline
        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin/joined", ['team_id' => $this->ashimpo->id, 'joined' => 1])
            ->assertSessionHas('status', 'Both teams joined — check-in complete.');
        $this->travel(10)->minutes();
        Game::resolveDueCheckins();
        $game->refresh();
        $this->assertNull($game->winner_id);
        $this->assertNull($game->forfeit_team_id);
        $this->assertNotSame('finished', $game->status);
    }

    public function test_neither_team_joining_just_expires(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $game = $this->checkinGame();
        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin");

        $this->travel(6)->minutes();
        $this->getJson('/api/game-state?game='.$game->id)->assertOk()->assertJsonPath('checkin.open', false);
        $game->refresh();
        $this->assertNull($game->winner_id);
        $this->assertNotNull($game->checkin_resolved_at);
        $this->assertFalse($game->checkinOpen());

        // marking after close is refused
        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin/joined", ['team_id' => $this->ashimpo->id, 'joined' => 1])->assertSessionHas('error');
        $this->actingAs($admin)->get("/mod/games/{$game->id}")->assertSee('neither team joined');
    }

    public function test_admin_saves_many_user_changes_at_once(): void
    {
        $this->checkinGame(); // teams belong to a game: this one uses the two shared teams
        $admin = User::factory()->create(['is_admin' => true, 'name' => 'Boss']);
        $a = User::factory()->create(['name' => 'Alpha']);
        $b = User::factory()->create(['name' => 'Bravo', 'team_id' => $this->ashimpo->id]);
        $c = User::factory()->create(['name' => 'Charlie', 'is_moderator' => true]);
        $this->ashimpo->update(['captain_id' => $b->id]);

        $page = $this->actingAs($admin)->get('/admin/users')->assertOk();
        $page->assertSee('Save all changes')->assertSee('Pending changes')->assertDontSee('admin/users/'.$a->id, false);

        $this->actingAs($admin)->patch('/admin/users', ['users' => [
            $a->id => ['team_id' => $this->mercyless->id, 'is_moderator' => 0, 'is_admin' => 0],
            $b->id => ['team_id' => $this->mercyless->id, 'is_moderator' => 1, 'is_admin' => 0],
            $c->id => ['team_id' => '', 'is_moderator' => 1, 'is_admin' => 0], // unchanged
        ]])->assertSessionHas('status', 'Saved 2 users: Alpha, Bravo.');

        $this->assertSame($this->mercyless->id, $a->fresh()->team_id);
        $this->assertTrue($b->fresh()->is_moderator);
        $this->assertNull($this->ashimpo->fresh()->captain_id, 'captain who left the team is unset');

        $this->actingAs($admin)->patch('/admin/users', ['users' => [$c->id => ['team_id' => '', 'is_moderator' => 1]]])
            ->assertSessionHas('status', 'No changes to save.');

        // non-admins can't bulk edit
        $this->actingAs($c)->patch('/admin/users', ['users' => [$a->id => ['is_admin' => 1]]])->assertRedirect('/');
        $this->assertFalse($a->fresh()->is_admin);
    }

    public function test_game_state_api_applies_disqualification_for_guests(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $game = $this->checkinGame();
        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin");
        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin/joined", ['team_id' => $this->mercyless->id, 'joined' => 1]);
        auth()->logout();

        $this->getJson('/api/game-state')->assertOk()
            ->assertJsonPath('id', $game->id)
            ->assertJsonPath('checkin.open', true)
            ->assertJsonPath('checkin.team_b_joined', true);

        $this->travel(301)->seconds();
        $this->getJson('/api/game-state?game='.$game->id)->assertOk()
            ->assertJsonPath('status', 'finished')
            ->assertJsonPath('winner_id', $this->mercyless->id)
            ->assertJsonPath('forfeit_team_id', $this->ashimpo->id);
    }

    public function test_admin_users_rows_endpoint_for_auto_refresh(): void
    {
        $this->checkinGame(); // teams belong to a game: this one uses the two shared teams
        $admin = User::factory()->create(['is_admin' => true, 'name' => 'Boss']);
        $mod = User::factory()->create(['is_moderator' => true]);

        $this->actingAs($admin)->get('/admin/users')->assertSee('Auto-refresh (10s)');

        $first = $this->actingAs($admin)->getJson('/admin/users/rows')->assertOk()->assertJsonPath('count', 2);
        $this->assertStringContainsString('data-user-row="'.$admin->id.'"', $first->json('rows.0.html'));

        // a new sign-up shows up on the next refresh
        $new = User::factory()->create(['name' => 'Newbie', 'team_id' => $this->mercyless->id]);
        $rows = $this->actingAs($admin)->getJson('/admin/users/rows')->assertJsonPath('count', 3)->json('rows');
        $html = collect($rows)->firstWhere('id', $new->id)['html'];
        $this->assertStringContainsString('Newbie', $html);
        $this->assertStringNotContainsString('team-select', $html); // teams are set on each game page now

        // admins only
        $this->actingAs($mod)->getJson('/admin/users/rows')->assertRedirect('/');
        auth()->logout();
        $this->getJson('/admin/users/rows')->assertUnauthorized();
    }

    public function test_restart_from_start_backs_up_and_restore_brings_everything_back(): void
    {
        $mod = User::factory()->create(['is_moderator' => true, 'name' => 'ModMan']);
        $admin = User::factory()->create(['is_admin' => true]);
        $p1 = User::factory()->create(['team_id' => $this->ashimpo->id]);
        $p2 = User::factory()->create(['team_id' => $this->mercyless->id]);

        $game = Game::create(['title' => 'Backup night', 'game_title_id' => $this->cs2->id, 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id, 'scheduled_at' => '2026-12-10 20:00:00']);
        $game->streams()->create(['url' => 'https://kick.com/x', 'platform' => 'kick']);
        $this->actingAs($mod)->post("/mod/games/{$game->id}/toss");
        $this->actingAs($mod)->post("/mod/games/{$game->id}/map", ['random' => 1]);
        $decider = $game->vetoes()->first();
        $this->actingAs($mod)->post("/mod/games/{$game->id}/scores", [
            'rounds' => [$decider->id => ['a' => 13, 'b' => 7]],
            'stats' => [$p1->id => ['kills' => 20, 'deaths' => 5, 'assists' => 3], $p2->id => ['kills' => 9, 'deaths' => 18, 'assists' => 2]],
        ]);
        $this->actingAs($mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => $this->ashimpo->id]);
        $this->assertSame(2, Leaderboard::forTitle($this->cs2)->count());

        // restart (mods can)
        $this->actingAs($mod)->post("/mod/games/{$game->id}/restart")->assertSessionHas('status');
        $game->refresh();
        $this->assertSame('setup', $game->status);
        $this->assertNull($game->winner_id);
        $this->assertNull($game->toss_winner_id);
        $this->assertSame(0, $game->vetoes()->count());
        $this->assertSame(0, $game->stats()->count());
        $this->assertSame('Backup night', $game->title);
        $this->assertSame('2026-12-10 20:00', $game->scheduled_at->format('Y-m-d H:i'));
        $this->assertSame(1, $game->streams()->count());
        $this->assertTrue(Leaderboard::forTitle($this->cs2)->isEmpty());

        $backup = $game->backups()->first();
        $this->assertSame('restart', $backup->reason);
        $this->assertSame($mod->id, $backup->created_by);
        $this->assertStringContainsString('winner Team Ashimpo', $backup->summary);

        // visible on the match page and the admin page
        $this->actingAs($mod)->get("/mod/games/{$game->id}")->assertSee('Restart game from start')->assertSee('Before restart');
        $this->actingAs($admin)->get('/admin/backups')->assertSee('Game backups')->assertSee('Backup night');

        // restore (admins can too) -> everything back, leaderboard re-scored
        $this->actingAs($admin)->post("/mod/games/{$game->id}/backups/{$backup->id}/restore")->assertSessionHas('status');
        $game->refresh();
        $this->assertSame('finished', $game->status);
        $this->assertSame($this->ashimpo->id, $game->winner_id);
        $this->assertNotNull($game->toss_winner_id);
        $this->assertSame(13, $game->vetoes()->first()->team_a_rounds);
        $this->assertSame(20, $game->stats()->where('user_id', $p1->id)->value('kills'));
        $this->assertSame(2, Leaderboard::forTitle($this->cs2)->count());
        $this->assertNotNull($backup->fresh()->restored_at);

        // the pre-restore state was backed up as well
        $this->assertSame('before-restore', $game->backups()->first()->reason);
        $this->assertSame(2, $game->backups()->count());

        // a backup of another game can't be restored onto this one
        $other = Game::create(['title' => 'Other', 'game_title_id' => $this->cs2->id, 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id]);
        $this->actingAs($mod)->post("/mod/games/{$other->id}/backups/{$backup->id}/restore")->assertNotFound();

        // players can't restart or restore
        $this->actingAs($p1)->post("/mod/games/{$game->id}/restart")->assertRedirect('/');
        $this->assertSame('finished', $game->fresh()->status);
    }

    private function finishedGame(string $title, int $winnerId, string $finishedAt, ?GameTitle $gt = null): Game
    {
        return Game::create([
            'title' => $title, 'game_title_id' => ($gt ?? $this->cs2)->id,
            'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id,
            'status' => 'finished', 'winner_id' => $winnerId, 'finished_at' => $finishedAt,
        ]);
    }

    public function test_history_page_lists_filters_and_paginates_finished_games(): void
    {
        for ($i = 1; $i <= 22; $i++) {
            $this->finishedGame("Oct scrim {$i}", $this->ashimpo->id, sprintf('2026-10-%02d 20:00:00', $i));
        }
        $this->finishedGame('Nov blue win', $this->mercyless->id, '2026-11-05 20:00:00');
        $this->finishedGame('Valorant only', $this->ashimpo->id, '2026-11-06 20:00:00', GameTitle::where('slug', 'valorant')->first());
        Game::create(['title' => 'Still open', 'game_title_id' => $this->cs2->id, 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id]);

        // newest first, 20 per page, only this title's finished games
        $page1 = $this->get('/games/cs2/history')->assertOk();
        $page1->assertSee('23 games')->assertSee('Nov blue win')->assertSee('Page 1 of 2')
            ->assertDontSee('Valorant only')->assertDontSee('Still open')->assertDontSee('Oct scrim 2<', false);
        $this->get('/games/cs2/history?page=2')->assertOk()->assertSee('Oct scrim 1')->assertSee('Page 2 of 2');

        // filters
        $this->get('/games/cs2/history?team='.$this->mercyless->id)->assertSee('1 game')->assertSee('Nov blue win')->assertDontSee('Oct scrim 5');
        $this->get('/games/cs2/history?month=2026-10')->assertSee('22 games')->assertDontSee('Nov blue win');
        $this->get('/games/cs2/history?month=2026-10')->assertSee('October 2026')->assertSee('November 2026');
        $this->get('/games/cs2/history?month=nope')->assertSessionHasErrors('month');

        // title page links to it
        $this->get('/games/cs2')->assertSee(route('titles.history', $this->cs2), false);
    }

    public function test_public_match_page_shows_result_veto_rounds_and_kda(): void
    {
        $mod = User::factory()->create(['is_moderator' => true]);
        $star = User::factory()->create(['name' => 'StarPlayer', 'team_id' => $this->ashimpo->id]);
        $rival = User::factory()->create(['name' => 'Rival', 'team_id' => $this->mercyless->id]);

        $game = Game::create(['title' => 'Detail night', 'game_title_id' => $this->cs2->id, 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id, 'veto_starter_id' => $this->ashimpo->id, 'toss_winner_id' => $this->ashimpo->id]);
        $this->actingAs($mod)->post("/mod/games/{$game->id}/veto/start");
        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($mod)->post("/mod/games/{$game->id}/veto/random");
        }
        $decider = $game->vetoes()->where('action', 'decider')->first();
        $this->actingAs($mod)->post("/mod/games/{$game->id}/scores", [
            'rounds' => [$decider->id => ['a' => 13, 'b' => 11]],
            'stats' => [$star->id => ['kills' => 24, 'deaths' => 10, 'assists' => 5], $rival->id => ['kills' => 14, 'deaths' => 19, 'assists' => 2]],
        ]);
        $this->actingAs($mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => $this->ashimpo->id]);
        auth()->logout();

        $page = $this->get("/matches/{$game->id}")->assertOk();
        $page->assertSee('Detail night')->assertSee('Team Ashimpo won')->assertSee('won the toss')
            ->assertSee($decider->map->name)->assertSee('last map left')
            ->assertSee('StarPlayer')->assertSee('MVP')->assertSee('2.90') // (24+5)/10
            ->assertSee((string) Leaderboard::points(24, 10, 5, true, true))
            ->assertDontSee('Manage');

        // history card links to the match page
        $this->get('/games/cs2/history')->assertSee(route('matches.show', $game), false);
        $this->get('/matches/999999')->assertNotFound();
    }

    /** Current voice channel per Discord user id in the fake API (null = not in voice). */
    private array $voice = [];

    private function fakeDiscord(?array $existingChannels = null): void
    {
        config()->set('services.discord.token', 'test-token');
        config()->set('services.discord.guilds', ['snypetv' => ['label' => 'SnYpeTV', 'id' => '111'], 'zeno' => ['label' => 'Zeno', 'id' => '222']]);
        config()->set('services.discord.category', 'Scrims');

        $channels = $existingChannels ?? [['id' => '700', 'name' => 'General', 'type' => 2, 'position' => 1]];
        $private = ['800']; // e.g. a locked match channel the bot has no access to (not listed, can't move into)
        $this->voice = ['100000000000000001' => '700', '100000000000000002' => null];
        $next = 900;
        $roles = [];
        $nextRole = 5000;

        Http::fake(function ($request) use (&$channels, &$next, &$roles, &$nextRole, $private) {
            $url = $request->url();
            $m = $request->method();
            if (str_ends_with($url, '/users/@me')) {
                return Http::response(['id' => '999']);
            }
            if ($m === 'GET' && str_ends_with($url, '/guilds/111/roles')) {
                return Http::response(array_values($roles));
            }
            if ($m === 'POST' && str_ends_with($url, '/guilds/111/roles')) {
                $r = ['id' => (string) ++$nextRole, 'name' => $request['name']];
                $roles[] = $r;

                return Http::response($r);
            }
            if ($m === 'DELETE' && preg_match('#/guilds/111/roles/(\d+)$#', $url, $mm)) {
                $roles = array_filter($roles, fn ($r) => $r['id'] !== $mm[1]);

                return Http::response([], 204);
            }
            if ($m === 'PUT' && preg_match('#/guilds/111/members/(\d+)/roles/\d+$#', $url, $mm)) {
                return array_key_exists($mm[1], $this->voice)
                    ? Http::response([], 204)
                    : Http::response(['code' => 10007, 'message' => 'Unknown Member'], 404);
            }
            if ($m === 'GET' && str_ends_with($url, '/guilds/111/channels')) {
                return Http::response(array_values($channels));
            }
            if ($m === 'POST' && str_ends_with($url, '/guilds/111/channels')) {
                $c = ['id' => (string) ++$next, 'name' => $request['name'], 'type' => $request['type'], 'parent_id' => $request['parent_id'] ?? null];
                $channels[] = $c;

                return Http::response($c);
            }
            if ($m === 'DELETE' && preg_match('#/channels/(\d+)$#', $url, $mm)) {
                $channels = array_filter($channels, fn ($c) => $c['id'] !== $mm[1]);

                return Http::response([]);
            }
            if ($m === 'PATCH' && preg_match('#/channels/\d+$#', $url)) {
                return Http::response(['id' => 'x']);
            }
            if (preg_match('#/guilds/111/(voice-states|members)/(\d+)$#', $url, $mm)) {
                [$all, $kind, $uid] = $mm;
                if (! array_key_exists($uid, $this->voice)) {
                    return Http::response(['code' => 10007, 'message' => 'Unknown Member'], 404);
                }
                if ($kind === 'voice-states') {
                    return $this->voice[$uid] === null
                        ? Http::response(['code' => 10065, 'message' => 'Unknown Voice State'], 404)
                        : Http::response(['channel_id' => $this->voice[$uid], 'user_id' => $uid]);
                }
                if ($this->voice[$uid] === null) {
                    return Http::response(['code' => 40032, 'message' => 'Target user is not connected to voice.'], 400);
                }
                if (in_array($request['channel_id'], $private, true)) {
                    return Http::response(['code' => 50013, 'message' => 'Missing Permissions'], 403);
                }
                $this->voice[$uid] = $request['channel_id'];

                return Http::response([], 200);
            }

            return Http::response([], 500);
        });
    }

    public function test_discord_moves_team_players_into_created_team_channels(): void
    {
        $this->fakeDiscord();
        $mod = User::factory()->create(['is_moderator' => true]);
        $inVoice = User::factory()->create(['name' => 'InVoice', 'team_id' => $this->ashimpo->id, 'discord_id' => '100000000000000001']);
        $notVoice = User::factory()->create(['name' => 'NotVoice', 'team_id' => $this->mercyless->id, 'discord_id' => '100000000000000002']);
        $stranger = User::factory()->create(['name' => 'Stranger', 'team_id' => $this->mercyless->id, 'discord_id' => '100000000000000003']);
        $noId = User::factory()->create(['name' => 'NoId', 'team_id' => $this->ashimpo->id]);

        // pick the server when creating the game
        $this->actingAs($mod)->post('/mod/games', ['title' => 'Discord night', 'game_title_id' => $this->cs2->id, 'best_of' => 1, 'discord_guild' => 'snypetv']);
        $game = Game::latest('id')->first();
        $this->useSharedTeams($game);
        $this->assertSame('snypetv', $game->discord_guild);
        $this->actingAs($mod)->get("/mod/games/{$game->id}")->assertSee('Move players to team channels')->assertSee('SnYpeTV');

        $this->actingAs($mod)->post("/mod/games/{$game->id}/discord/move")
            ->assertSessionHas('status', 'Discord: 1 moved, 1 not in voice, 1 not in server, 1 without Discord ID. Not in voice: NotVoice. Not in server: Stranger. No Discord ID: NoId.');

        // created the category, then one voice channel per team inside it
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/channels') && $r['type'] === 4 && $r['name'] === 'Scrims');
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/channels') && $r['type'] === 2 && $r['name'] === 'Team Ashimpo' && $r['parent_id'] === '901');
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/channels') && $r['type'] === 2 && $r['name'] === 'Team Mercyless');
        Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_ends_with($r->url(), '/guilds/111/members/100000000000000001') && $r['channel_id'] === '902');

        // one role per team (a = 5001, b = 5002), each given to that team's players
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/guilds/111/roles') && $r['name'] === "game-scrim-{$game->id}-a");
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/guilds/111/roles') && $r['name'] === "game-scrim-{$game->id}-b");
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/guilds/111/members/100000000000000001/roles/5001'));
        Http::assertNotSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/guilds/111/members/100000000000000001/roles/5002'));
        foreach (['100000000000000002', '100000000000000003'] as $uid) {
            Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), "/guilds/111/members/{$uid}/roles/5002"));
        }

        // each channel: everyone can see it, only its own team can join
        $locked = fn ($r, string $team, string $own, string $other) => $r->method() === 'POST' && str_ends_with($r->url(), '/channels') && $r['name'] === $team
            && collect($r['permission_overwrites'])->contains(fn ($o) => $o['id'] === '111' && $o['deny'] === '1048576' && $o['allow'] === '0')
            && collect($r['permission_overwrites'])->contains(fn ($o) => $o['id'] === $own && $o['allow'] === (string) (1024 | 1048576) && $o['deny'] === '0')
            && collect($r['permission_overwrites'])->contains(fn ($o) => $o['id'] === $other && $o['allow'] === '1024' && $o['deny'] === '1048576')
            && collect($r['permission_overwrites'])->contains(fn ($o) => $o['id'] === '999' && $o['type'] === 1);
        Http::assertSent(fn ($r) => $locked($r, 'Team Ashimpo', '5001', '5002'));
        Http::assertSent(fn ($r) => $locked($r, 'Team Mercyless', '5002', '5001'));
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bot test-token'));
        $this->assertSame(2, \DB::table('team_discord_channels')->count());
        $this->assertSame('1 moved, 1 not in voice, 1 not in server, 1 without Discord ID', $game->fresh()->discord_sync_summary);

        // switch server; players can't trigger it
        $this->actingAs($mod)->post("/mod/games/{$game->id}/discord", ['discord_guild' => 'zeno'])->assertSessionHas('status');
        $this->assertSame('zeno', $game->fresh()->discord_guild);
        $this->actingAs($mod)->post("/mod/games/{$game->id}/discord", ['discord_guild' => 'nope'])->assertSessionHasErrors('discord_guild');
        $this->actingAs($inVoice)->post("/mod/games/{$game->id}/discord/move")->assertRedirect('/');
    }

    public function test_discord_reuses_and_renames_existing_team_channel(): void
    {
        $this->fakeDiscord([
            ['id' => '500', 'name' => 'Scrims', 'type' => 4],
            ['id' => '501', 'name' => 'Old Red Name', 'type' => 2],
            ['id' => '502', 'name' => 'Team Mercyless', 'type' => 2],
        ]);
        \DB::table('team_discord_channels')->insert(['team_id' => $this->ashimpo->id, 'guild_id' => '111', 'channel_id' => '501']);
        $game = Game::create(['title' => 'Reuse', 'game_title_id' => $this->cs2->id, 'discord_guild' => 'snypetv', 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id]);

        app(Discord::class)->moveGamePlayers($game);

        Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_ends_with($r->url(), '/channels/501') && $r['name'] === 'Team Ashimpo');
        Http::assertNotSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/channels'));
        // the reused channel (not renamed) still gets locked to this game's role
        Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_ends_with($r->url(), '/channels/502') && ! empty($r['permission_overwrites']));
        $this->assertSame('502', \DB::table('team_discord_channels')->where('team_id', $this->mercyless->id)->value('channel_id'));
    }

    public function test_discord_auto_moves_when_checkin_completes(): void
    {
        $this->fakeDiscord();
        $admin = User::factory()->create(['is_admin' => true]);
        User::factory()->create(['team_id' => $this->ashimpo->id, 'discord_id' => '100000000000000001']);
        $game = $this->checkinGame();
        $game->update(['discord_guild' => 'snypetv']);

        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin");
        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin/joined", ['team_id' => $this->ashimpo->id, 'joined' => 1]);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/members/'));

        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin/joined", ['team_id' => $this->mercyless->id, 'joined' => 1])
            ->assertSessionHas('status', 'Both teams joined — check-in complete. Discord: 1 moved.');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/members/100000000000000001'));
    }

    public function test_discord_ids_from_avatar_and_admin_edit(): void
    {
        $this->assertSame('457550620132638720', Discord::idFromAvatar('https://cdn.discordapp.com/avatars/457550620132638720/a_67.png?size=256'));
        $this->assertNull(Discord::idFromAvatar('https://cdn.discordapp.com/embed/avatars/2.png'));

        $admin = User::factory()->create(['is_admin' => true]);
        $u = User::factory()->create();
        $this->actingAs($admin)->get('/admin/users')->assertDontSee('Discord ID')->assertDontSee('data-field="team"', false);
        $this->actingAs($admin)->patch('/admin/users', ['users' => [$u->id => ['team_id' => '', 'is_moderator' => 0, 'discord_id' => '123456789012345678']]])
            ->assertSessionHas('status');
        $this->assertSame('123456789012345678', $u->fresh()->discord_id);
        $this->actingAs($admin)->patch('/admin/users', ['users' => [$u->id => ['team_id' => '', 'discord_id' => 'abc']]])->assertSessionHasErrors();

        // without config, the match page explains how to set it up
        config()->set('services.discord.token', null);
        $game = $this->checkinGame();
        $this->actingAs($admin)->get("/mod/games/{$game->id}")->assertSee('DISCORD_BOT_TOKEN');
        $this->actingAs($admin)->post("/mod/games/{$game->id}/discord/move")->assertSessionHas('error');
    }

    public function test_bot_invite_link_and_server_status(): void
    {
        // client id is decoded from the first part of the bot token
        config()->set('services.discord.token', base64_encode('1576277218185838783').'.abc.def');
        config()->set('services.discord.client_id', null);
        config()->set('services.discord.guilds', ['snypetv' => ['label' => 'SnYpeTV', 'id' => '111'], 'zeno' => ['label' => 'Zeno', 'id' => '222']]);
        $this->assertSame('1576277218185838783', Discord::clientId());
        $this->assertSame(
            'https://discord.com/oauth2/authorize?client_id=1576277218185838783&permissions=286262288&scope=bot&guild_id=111&disable_guild_select=true',
            Discord::inviteUrl('111')
        );

        Http::fake(['discord.com/api/v10/users/@me/guilds' => Http::response([['id' => '111', 'name' => 'SnYpeTV']])]);
        $status = collect(Discord::serverStatus())->keyBy('key');
        $this->assertTrue($status['snypetv']['joined']);
        $this->assertFalse($status['zeno']['joined']);

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get('/admin/discord')->assertOk()
            ->assertSee('Discord bot')->assertSee('Copy link')
            ->assertSee('client_id=1576277218185838783', false)
            ->assertSee('Bot joined')->assertSee('Bot not in server');

        // match on a server the bot hasn't joined -> invite prompt on the match page
        $game = $this->checkinGame();
        $game->update(['discord_guild' => 'zeno']);
        $this->actingAs($admin)->get("/mod/games/{$game->id}")->assertSee("isn't in <b>Zeno</b> yet", false)->assertSee('guild_id=222', false);
    }

    public function test_players_are_moved_back_and_channels_cleaned_when_game_finishes(): void
    {
        $this->fakeDiscord();
        $mod = User::factory()->create(['is_moderator' => true]);
        $p1 = User::factory()->create(['name' => 'Returner', 'team_id' => $this->ashimpo->id, 'discord_id' => '100000000000000001']);
        $game = Game::create(['title' => 'Return night', 'game_title_id' => $this->cs2->id, 'discord_guild' => 'snypetv', 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id]);

        $this->actingAs($mod)->post("/mod/games/{$game->id}/discord/move")->assertSessionHas('status');
        $this->assertSame('902', $this->voice['100000000000000001']); // team channel
        $this->assertSame('700', \DB::table('game_discord_moves')->where('user_id', $p1->id)->value('from_channel_id'));

        // declare winner -> moved back to General, team channels + empty category deleted
        $this->actingAs($mod)->post("/mod/games/{$game->id}/map", ['random' => 1]);
        $this->actingAs($mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => $this->ashimpo->id])
            ->assertSessionHas('status', 'Team Ashimpo wins! Leaderboard updated. Discord: 1 moved back, 2 team channels deleted.');

        $this->assertSame('700', $this->voice['100000000000000001']);
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/channels/902'));
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/channels/903'));
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/channels/901')); // Scrims category
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/guilds/111/roles/5001')); // team roles
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/guilds/111/roles/5002'));
        $this->assertSame(0, \DB::table('team_discord_channels')->count());
        $this->assertNotNull($game->fresh()->discord_cleaned_at);
        $this->actingAs($mod)->get("/mod/games/{$game->id}")->assertSee('Moved back');

        // runs once: clearing and re-declaring the winner doesn't call Discord again
        $before = count(Http::recorded());
        $this->actingAs($mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => '']);
        $this->actingAs($mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => $this->ashimpo->id]);
        $this->assertSame($before, count(Http::recorded()));
    }

    public function test_disqualification_also_moves_players_back(): void
    {
        $this->fakeDiscord();
        $admin = User::factory()->create(['is_admin' => true]);
        User::factory()->create(['team_id' => $this->ashimpo->id, 'discord_id' => '100000000000000001']);
        $game = $this->checkinGame();
        $game->update(['discord_guild' => 'snypetv']);

        $this->actingAs($admin)->post("/mod/games/{$game->id}/discord/move");
        $this->assertSame('902', $this->voice['100000000000000001']);

        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin");
        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin/joined", ['team_id' => $this->ashimpo->id, 'joined' => 1]);
        $this->travel(301)->seconds();
        auth()->logout();
        $this->getJson('/api/game-state')->assertJsonPath('status', 'finished');

        $this->assertSame('700', $this->voice['100000000000000001']);
        $this->assertNotNull($game->fresh()->discord_cleaned_at);
    }

    public function test_manual_move_back_button_and_people_who_already_left(): void
    {
        $this->fakeDiscord();
        $mod = User::factory()->create(['is_moderator' => true]);
        User::factory()->create(['name' => 'Leaver', 'team_id' => $this->ashimpo->id, 'discord_id' => '100000000000000001']);
        $game = Game::create(['title' => 'Manual', 'game_title_id' => $this->cs2->id, 'discord_guild' => 'snypetv', 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id]);

        $this->actingAs($mod)->post("/mod/games/{$game->id}/discord/move");
        $this->voice['100000000000000001'] = null; // they disconnected

        $this->actingAs($mod)->post("/mod/games/{$game->id}/discord/return")
            ->assertSessionHas('status', 'Discord: 1 had already left, 2 team channels deleted.');
        Http::assertNotSent(fn ($r) => $r->method() === 'PATCH' && str_contains($r->url(), '/members/') && ($r['channel_id'] ?? null) === '700');
    }

    public function test_game_page_live_updates_every_three_seconds_for_captains(): void
    {
        $capA = User::factory()->create(['team_id' => $this->ashimpo->id]);
        $capB = User::factory()->create(['team_id' => $this->mercyless->id]);
        $this->ashimpo->update(['captain_id' => $capA->id]);
        $this->mercyless->update(['captain_id' => $capB->id]);
        $game = Game::create(['title' => 'Live veto', 'game_title_id' => $this->cs2->id, 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id, 'veto_starter_id' => $this->ashimpo->id, 'status' => 'veto', 'map_pool_size' => 7]);

        // page wires up the 3s live poll
        $this->actingAs($capB)->get('/game')->assertOk()->assertSee('\/game\/live', false)->assertSee('\/api\/game-state', false)->assertSee('setInterval(refresh, 3000)', false)->assertSee('Check game status');

        // B waits; nothing changed -> unchanged
        $first = $this->actingAs($capB)->getJson('/game/live')->assertOk()->assertJsonStructure(['hash', 'html']);
        $this->assertStringContainsString('Waiting for', $first->json('html'));
        $this->actingAs($capB)->getJson('/game/live?hash='.$first->json('hash'))->assertExactJson(['unchanged' => true, 'hash' => $first->json('hash'), 'status' => 'veto']);

        // A bans -> B's next poll gets new HTML saying it's their turn
        $map = $game->remainingMaps()->first();
        $this->actingAs($capA)->post("/game/{$game->id}/veto", ['map_id' => $map->id]);
        $next = $this->actingAs($capB)->getJson('/game/live?hash='.$first->json('hash'))->assertOk();
        $this->assertNotSame($first->json('hash'), $next->json('hash'));
        $this->assertStringContainsString('Your turn, captain', $next->json('html'));
        $this->assertStringContainsString('Banned by Team Ashimpo', $next->json('html'));
        $this->assertSame('veto', $next->json('status'));

        // the one-off status check the page makes before polling
        $this->getJson('/api/game-state?game='.$game->id)->assertJsonPath('status', 'veto');

        // finished -> live endpoint reports it so the page stops polling
        $game->update(['status' => 'finished', 'winner_id' => $this->ashimpo->id, 'finished_at' => now()]);
        $this->actingAs($capB)->getJson('/game/live')->assertJsonPath('status', 'finished');
        $this->getJson('/api/game-state?game='.$game->id)->assertJsonPath('status', 'finished');

        // only logged-in team members
        $this->actingAs(User::factory()->create())->getJson('/game/live')->assertRedirect('/');
        auth()->logout();
        $this->getJson('/game/live')->assertUnauthorized();
    }

    public function test_player_from_a_private_channel_goes_to_the_lobby_instead_of_being_disconnected(): void
    {
        $this->fakeDiscord();
        $mod = User::factory()->create(['is_moderator' => true]);
        User::factory()->create(['name' => 'PrivateGuy', 'team_id' => $this->ashimpo->id, 'discord_id' => '100000000000000001']);
        $this->voice['100000000000000001'] = '800'; // sitting in a channel the bot can't access
        $game = Game::create(['title' => 'Private', 'game_title_id' => $this->cs2->id, 'discord_guild' => 'snypetv', 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id]);

        $this->actingAs($mod)->post("/mod/games/{$game->id}/discord/move");
        $this->assertSame('902', $this->voice['100000000000000001']);

        $this->actingAs($mod)->post("/mod/games/{$game->id}/discord/return")
            ->assertSessionHas('status', 'Discord: 1 moved to the lobby (no access to their old channel), 2 team channels deleted.');
        $this->assertSame('700', $this->voice['100000000000000001']); // General, not disconnected
    }

    public function test_team_channel_is_kept_when_a_player_cannot_be_moved_anywhere(): void
    {
        // no lobby: the only other voice channel is private
        $this->fakeDiscord([]);
        $mod = User::factory()->create(['is_moderator' => true]);
        User::factory()->create(['name' => 'Stuck', 'team_id' => $this->ashimpo->id, 'discord_id' => '100000000000000001']);
        $this->voice['100000000000000001'] = '800';
        $game = Game::create(['title' => 'Stuck', 'game_title_id' => $this->cs2->id, 'discord_guild' => 'snypetv', 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id]);

        $this->actingAs($mod)->post("/mod/games/{$game->id}/discord/move");
        $teamChannel = $this->voice['100000000000000001'];

        $this->actingAs($mod)->post("/mod/games/{$game->id}/discord/return")
            ->assertSessionHas('status', 'Discord: 1 could not be moved (Stuck), 1 team channel deleted, 1 team channel kept so nobody gets disconnected.');
        Http::assertNotSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/channels/'.$teamChannel));
        $this->assertSame($teamChannel, $this->voice['100000000000000001']); // still connected
        Http::assertNotSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/roles/')); // role kept while someone's inside
    }

    public function test_configured_lobby_is_used(): void
    {
        $this->fakeDiscord([['id' => '700', 'name' => 'General', 'type' => 2, 'position' => 1], ['id' => '750', 'name' => 'After Game', 'type' => 2, 'position' => 5]]);
        config()->set('services.discord.guilds.snypetv.lobby', '750');
        $mod = User::factory()->create(['is_moderator' => true]);
        User::factory()->create(['team_id' => $this->ashimpo->id, 'discord_id' => '100000000000000001']);
        $this->voice['100000000000000001'] = '800';
        $game = Game::create(['title' => 'Lobby', 'game_title_id' => $this->cs2->id, 'discord_guild' => 'snypetv', 'team_a_id' => $this->ashimpo->id, 'team_b_id' => $this->mercyless->id]);

        $this->actingAs($mod)->post("/mod/games/{$game->id}/discord/move");
        $this->actingAs($mod)->post("/mod/games/{$game->id}/discord/return");
        $this->assertSame('750', $this->voice['100000000000000001']);
    }
}
