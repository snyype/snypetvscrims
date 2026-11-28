<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\User;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Overlays (veto / starting / result), timeline, player stats + achievements, activity, suspensions, search, large text. */
class ExtrasTest extends TestCase
{
    use RefreshDatabase;

    private User $mod;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class);
        $this->mod = User::factory()->create(['is_moderator' => true]);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    /** A finished BO1: Ace (Reds) beats Bob (Blues) 13–7, Ace is MVP. */
    private function playedGame(string $title = 'Cup', ?User $ace = null, ?User $bob = null): Game
    {
        $ace ??= User::factory()->create(['name' => 'Ace']);
        $bob ??= User::factory()->create(['name' => 'Bob']);
        $this->actingAs($this->mod)->post('/mod/games', ['title' => $title, 'game_title_id' => GameTitle::where('slug', 'cs2')->first()->id, 'best_of' => 1]);
        $game = Game::latest('id')->first();
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/teams", ['team_a_name' => 'Reds', 'team_b_name' => 'Blues']);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => [$ace->id => 'a', $bob->id => 'b']]);
        $this->actingAs($this->mod)->patch("/mod/teams/{$game->fresh()->team_a_id}", ['name' => 'Reds', 'captain_id' => $ace->id]);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/toss");
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/map", ['random' => 1]);
        $gm = $game->fresh()->playedMaps()->first();
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/scores", [
            'rounds' => [$gm->id => ['a' => 13, 'b' => 7]],
            'stats' => [$ace->id => ['kills' => 26, 'deaths' => 3, 'assists' => 16], $bob->id => ['kills' => 9, 'deaths' => 20, 'assists' => 2]],
        ]);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => $game->fresh()->team_a_id]);

        return $game->fresh();
    }

    public function test_more_overlays(): void
    {
        $game = $this->playedGame();
        auth()->logout();

        $this->get("/overlay/{$game->id}/veto")->assertOk()->assertSee('data-maps', false)->assertSee('family=Anton', false);
        $this->get("/overlay/{$game->id}/starting")->assertOk()->assertSee('Starting soon');
        $this->get("/overlay/{$game->id}/result")->assertOk()->assertSee('data-mvp', false);
        $this->get("/overlay/{$game->id}/nope")->assertNotFound();

        $data = $this->getJson("/overlay/{$game->id}/data")->assertOk()->json();
        $this->assertSame('decider', $data['veto']['done'][0]['action']);
        $this->assertSame('Ace', $data['result']['mvp']['name']);
        $this->assertSame(26, $data['result']['a'][0]['k']);
        $this->assertSame('Bob', $data['result']['b'][0]['name']);

        $this->actingAs($this->mod)->get("/mod/games/{$game->id}")->assertSee('More overlays')
            ->assertSee(route('overlay.show', ['game' => $game, 'kind' => 'veto']), false);
    }

    public function test_match_timeline(): void
    {
        $game = $this->playedGame();
        auth()->logout();

        $this->get("/matches/{$game->id}")->assertOk()
            ->assertSee('Timeline')->assertSee('Game created')->assertSee('won the toss')
            ->assertSee('is the decider')->assertSee('Reds wins');
        $texts = array_column($game->timeline(), 'text');
        $this->assertSame('Game created', $texts[0]);
        $this->assertSame('Reds wins', end($texts));
    }

    public function test_player_head_to_head_maps_and_achievements(): void
    {
        $ace = User::factory()->create(['name' => 'Ace']);
        $bob = User::factory()->create(['name' => 'Bob']);
        $this->playedGame('Cup 1', $ace, $bob);
        $this->playedGame('Cup 2', $ace, $bob);
        auth()->logout();

        $page = $this->get("/players/{$ace->id}")->assertOk()
            ->assertSee('Head to head')->assertSee('Against')->assertSee('Bob')->assertSee('2–0')
            ->assertSee('Maps')->assertSee('100%')
            ->assertSee('Achievements');
        $html = $page->getContent();
        foreach (['First win', 'MVP', 'Fragger', 'Team player', 'Untouchable', 'Captain'] as $badge) {
            $this->assertMatchesRegularExpression('#badge-card earned"[^>]*>\s*<span class="b-icon"[^>]*>[^<]*</span>\s*<span class="b-name">'.preg_quote($badge, '#').'</span>#', $html, $badge);
        }
        $this->assertDoesNotMatchRegularExpression('#badge-card earned"[^>]*>\s*<span class="b-icon"[^>]*>[^<]*</span>\s*<span class="b-name">Veteran</span>#', $html);

        $this->get("/players/{$bob->id}")->assertSee('0–2');
    }

    public function test_activity_log_page(): void
    {
        $game = $this->playedGame();

        $this->actingAs($this->admin)->get('/admin/activity')->assertOk()
            ->assertSee('Created game “Cup”', false)->assertSee('Saved teams')->assertSee('Declared Reds the winner')
            ->assertSee($this->mod->name);
        $this->actingAs($this->admin)->get('/admin/activity?action=winner')->assertSee('Declared Reds the winner')->assertDontSee('Saved teams');
        $this->actingAs($this->admin)->get("/admin/activity?game={$game->id}")->assertSee('Cup');
        $this->actingAs($this->mod)->get('/admin/activity')->assertRedirect('/');
    }

    public function test_admin_suspends_and_lifts(): void
    {
        $this->actingAs($this->mod)->post('/mod/games', ['title' => 'Next', 'game_title_id' => GameTitle::first()->id, 'best_of' => 1]);
        $game = Game::latest('id')->first();
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/teams", ['team_a_name' => 'Reds', 'team_b_name' => 'Blues']);
        $p = User::factory()->create(['name' => 'Toxic']);
        $this->actingAs($p)->post("/games/{$game->id}/signup");
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => [$p->id => 'a']]);

        $this->actingAs($this->admin)->post('/admin/users/suspend', ['user_id' => $p->id, 'days' => 7, 'reason' => 'toxic chat'])->assertSessionHas('status');
        $p->refresh();
        $this->assertTrue($p->isSuspended());
        $this->assertSame(0, $game->fresh()->teamA->players()->count(), 'taken off the team');
        $this->assertSame(0, $game->signups()->count(), 'and the sign-up list');
        $this->actingAs($this->admin)->get('/admin/users')->assertSee('Suspensions')->assertSee('toxic chat')->assertSee('Suspended');

        // admins can't be suspended, mods can't suspend
        $this->actingAs($this->admin)->post('/admin/users/suspend', ['user_id' => $this->admin->id, 'days' => 1])->assertSessionHas('error');
        $this->actingAs($this->mod)->post('/admin/users/suspend', ['user_id' => $p->id, 'days' => 1])->assertRedirect('/');

        $this->actingAs($this->admin)->post("/admin/users/{$p->id}/unsuspend")->assertSessionHas('status');
        $this->assertFalse($p->fresh()->isSuspended());
        $this->assertDatabaseHas('activity_log', ['action' => 'suspend', 'description' => "Lifted Toxic's suspension."]);
    }

    public function test_search_and_header(): void
    {
        $this->playedGame('Friday Cup');
        $this->actingAs($this->mod)->post('/mod/games', ['title' => 'Secret draft', 'game_title_id' => GameTitle::first()->id, 'best_of' => 1]); // no teams = not public
        auth()->logout();

        $this->get('/')->assertSee('class="nav-search"', false)->assertSee(route('calendar'), false)->assertSee('Large text');

        $this->get('/search?q=ace')->assertOk()->assertSee('Players')->assertSee('Ace');
        $this->get('/search?q=friday')->assertSee('Matches')->assertSee('Friday Cup');
        $this->get('/search?q=reds')->assertSee('Friday Cup'); // team name
        $this->get('/search?q=secret')->assertSee('Nothing found');
        $this->get('/search?q=cs')->assertSee('Counter-Strike');
        $this->get('/search?q=%25%25')->assertOk()->assertSee('Nothing found'); // "%" is not a wildcard
        User::factory()->create(['name' => 'snipe_pro']);
        User::factory()->create(['name' => 'snipeXpro']);
        $this->get('/search?q=e_p')->assertSee('snipe_pro')->assertDontSee('snipeXpro'); // "_" is literal too
        $this->get('/search?q=a')->assertSee('at least 2 characters');
    }
}
