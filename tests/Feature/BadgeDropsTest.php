<?php

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\Game;
use App\Models\GameTitle;
use App\Models\Team;
use App\Models\User;
use App\Support\BadgeDrops;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BadgeDropsTest extends TestCase
{
    use RefreshDatabase;

    private Team $red;
    private Team $blue;
    private User $mod;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class);
        $this->red = Team::where('slug', 'ashimpo')->first();
        $this->blue = Team::where('slug', 'mercyless')->first();
        $this->mod = User::factory()->create(['is_moderator' => true]);
    }

    protected function tearDown(): void
    {
        BadgeDrops::$roller = null;
        parent::tearDown();
    }

    /** Always roll this number (0 = always hit, 0.999 = never). */
    private function dice(float ...$rolls): void
    {
        $i = 0;
        BadgeDrops::$roller = function () use (&$i, $rolls) {
            return $rolls[min($i++, count($rolls) - 1)];
        };
    }

    /** A finished game where these players played. */
    private function play(array $players, string $title = 'Drop night'): Game
    {
        $game = Game::create(['title' => $title, 'game_title_id' => GameTitle::first()->id, 'team_a_id' => $this->red->id, 'team_b_id' => $this->blue->id]);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/map", ['random' => 1]);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/scores", ['stats' => collect($players)->mapWithKeys(fn ($p) => [$p->id => ['kills' => 10, 'deaths' => 5, 'assists' => 3]])->all()]);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => $this->red->id]);

        return $game->fresh();
    }

    private function droppable(string $slug, string $rarity): Badge
    {
        return Badge::create(['slug' => $slug, 'name' => ucfirst($slug), 'icon' => 'devil', 'color' => '#ff0000', 'rarity' => $rarity, 'droppable' => true]);
    }

    public function test_existing_badges_got_their_rarity_and_dont_drop(): void
    {
        $this->assertSame('legendary', Badge::where('slug', 'snype-zeno')->value('rarity'));
        $this->assertSame('epic', Badge::where('slug', 'streamer')->value('rarity'));
        $this->assertSame(0, Badge::where('droppable', true)->count());

        // nothing droppable: games finish, rolls are recorded, nobody gets anything
        $this->dice(0.0);
        $p = User::factory()->create(['team_id' => $this->red->id]);
        $game = $this->play([$p]);
        $this->assertSame(0, DB::table('badge_user')->count());
        $this->assertSame(1, DB::table('badge_drops')->where('game_id', $game->id)->whereNull('badge_id')->count());
    }

    public function test_a_lucky_roll_drops_the_rarest_badge_once_per_game(): void
    {
        $common = $this->droppable('pebble', 'common');
        $epic = $this->droppable('flame', 'epic');
        $a = User::factory()->create(['name' => 'Lucky', 'team_id' => $this->red->id]);
        $b = User::factory()->create(['name' => 'Unlucky', 'team_id' => $this->blue->id]);

        // Lucky: first roll (epic, 2%) hits. Unlucky: misses epic, misses common.
        $this->dice(0.01, 0.99, 0.99);
        $game = $this->play([$a, $b]);

        $this->assertSame([$epic->id], $a->badges()->pluck('badges.id')->all());
        $this->assertSame('drop', $a->badges()->first()->pivot->source);
        $this->assertSame(0, $b->badges()->count());
        $this->assertSame(2, DB::table('badge_drops')->where('game_id', $game->id)->count());

        // clearing and re-declaring the winner (or editing scores) never rolls again
        $this->dice(0.0);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => '']);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => $this->red->id]);
        $this->assertSame(0, $b->badges()->count());
        $this->assertSame(1, $a->badges()->count());

        // next game: Lucky already owns the epic, so only the common is left to roll for
        $this->dice(0.0);
        $this->play([$a], 'Second night');
        $this->assertEqualsCanonicalizing([$epic->id, $common->id], $a->badges()->pluck('badges.id')->all());
    }

    public function test_odds_follow_rarity(): void
    {
        $legendary = $this->droppable('crown', 'legendary');
        $p = User::factory()->create(['team_id' => $this->red->id]);

        // 0.006 is above legendary's 0.5%: no drop
        $this->dice(0.006);
        $this->play([$p]);
        $this->assertSame(0, $p->badges()->count());

        // 0.004 is under it: drop
        $this->dice(0.004);
        $this->play([$p], 'Again');
        $this->assertSame([$legendary->id], $p->badges()->pluck('badges.id')->all());
    }

    public function test_drops_are_revealed_once_on_the_next_page(): void
    {
        $this->droppable('flame', 'epic');
        $p = User::factory()->create(['team_id' => $this->red->id]);
        $this->dice(0.0);
        $this->play([$p]);

        $this->actingAs($p)->get('/')->assertOk()
            ->assertSee('data-badge-reveal', false)->assertSee('data-kicker="Badge drop!"', false)->assertSee('data-rarity="Epic"', false);
        $this->assertNotNull(DB::table('badge_user')->where('user_id', $p->id)->value('seen_at'));

        // seen: not again
        $this->actingAs($p)->get('/')->assertOk()->assertDontSee('<template data-badge-reveal', false);

        // profile shows it as dropped, with its rarity
        $this->actingAs($p)->get("/players/{$p->id}")->assertSee('Dropped')->assertSee('Epic');
    }

    public function test_admin_gifts_are_revealed_but_redeemed_codes_are_not_shown_twice(): void
    {
        $p = User::factory()->create(['name' => 'Gifted']);
        $this->artisan('badges:give', ['badge' => 'streamer', 'users' => ['Gifted']])->assertSuccessful();
        $this->actingAs($p)->get('/')->assertSee('data-kicker="You got a badge"', false);

        $code = \App\Support\Redeem::makeBadgeCodes(Badge::where('slug', 'snype-zeno')->first())[0];
        $this->actingAs($p)->postJson('/me/redeem', ['code' => $code])->assertOk()->assertJsonPath('badge.rarity', 'Legendary');
        $this->actingAs($p)->get('/')->assertDontSee('<template data-badge-reveal', false); // already revealed on the settings page
    }

    public function test_admin_badges_page(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $streamer = Badge::where('slug', 'streamer')->first();

        $this->actingAs($admin)->get('/admin/badges')->assertOk()
            ->assertSee('Streamer')->assertSee('SnYpe / Zeno')->assertSee('Legendary · 0.5% a game')->assertSee('Common · 15% a game');
        $this->actingAs($this->mod)->get('/admin/badges')->assertRedirect('/');

        $this->actingAs($admin)->post("/admin/badges/{$streamer->id}", ['rarity' => 'rare', 'droppable' => 1])
            ->assertSessionHas('status', 'Streamer: Rare, can drop after games (6% a game).');
        $this->assertTrue($streamer->fresh()->droppable);
        $this->assertSame('rare', $streamer->fresh()->rarity);

        $this->actingAs($admin)->post("/admin/badges/{$streamer->id}", ['rarity' => 'mythic'])->assertSessionHasErrors('rarity');
        $this->actingAs($admin)->post("/admin/badges/{$streamer->id}", ['rarity' => 'epic'])->assertSessionHas('status', "Streamer: Epic, doesn't drop.");

        $this->actingAs($admin)->post("/admin/badges/{$streamer->id}/codes", ['count' => 3, 'uses' => 1])->assertSessionHas('codes');
        $this->assertSame(3, \App\Models\RedeemCode::where('badge_id', $streamer->id)->count());
    }
}
