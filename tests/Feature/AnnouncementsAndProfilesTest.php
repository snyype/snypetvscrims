<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AnnouncementsAndProfilesTest extends TestCase
{
    use RefreshDatabase;

    private const HOOK = 'https://discord.com/api/webhooks/1/abc';
    private const ZENO_HOOK = 'https://discord.com/api/webhooks/2/zeno';

    private Team $red;
    private Team $blue;
    private GameTitle $cs2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class);
        $this->red = Team::where('slug', 'ashimpo')->first();
        $this->blue = Team::where('slug', 'mercyless')->first();
        $this->cs2 = GameTitle::where('slug', 'cs2')->first();
        Http::fake(['discord.com/api/webhooks/*' => Http::response(null, 204)]);
    }

    private function game(array $extra = []): Game
    {
        return Game::create($extra + ['title' => 'Scrim #1', 'game_title_id' => $this->cs2->id, 'team_a_id' => $this->red->id, 'team_b_id' => $this->blue->id]);
    }

    private function posts(string $url = self::HOOK): array
    {
        return Http::recorded(fn (Request $r) => $r->url() === $url)->map(fn ($pair) => $pair[0]['embeds'][0])->all();
    }

    public function test_nothing_is_sent_without_a_webhook(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $game = $this->game();

        $this->actingAs($admin)->post("/mod/games/{$game->id}/schedule", ['scheduled_at' => now()->addDay()->format('Y-m-d H:i')]);
        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin");

        Http::assertNothingSent();
    }

    public function test_schedule_checkin_and_result_are_announced(): void
    {
        config(['services.discord.webhooks.default' => self::HOOK]);
        $admin = User::factory()->create(['is_admin' => true]);
        $game = $this->game();

        $this->actingAs($admin)->post("/mod/games/{$game->id}/schedule", ['scheduled_at' => now()->addDay()->format('Y-m-d H:i')])->assertSessionHas('status');
        // saving the same time again doesn't repost
        $this->actingAs($admin)->post("/mod/games/{$game->id}/schedule", ['scheduled_at' => $game->fresh()->scheduled_at->format('Y-m-d H:i')]);
        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin")->assertSessionHas('status');
        $this->actingAs($admin)->post("/mod/games/{$game->id}/winner", ['winner_id' => $this->red->id])->assertSessionHas('status');
        // re-saving the same winner doesn't repost
        $this->actingAs($admin)->post("/mod/games/{$game->id}/winner", ['winner_id' => $this->red->id]);

        $posts = $this->posts();
        $this->assertCount(3, $posts);
        $this->assertStringContainsString('is scheduled', $posts[0]['title']);
        $this->assertStringContainsString('<t:'.$game->fresh()->scheduled_at->getTimestamp().':F>', $posts[0]['description']);
        $this->assertStringContainsString('Check-in is open', $posts[1]['title']);
        $this->assertStringContainsString("**{$this->red->name}** wins", $posts[2]['description']);
        $this->assertSame(route('matches.show', $game), $posts[2]['url']);

        Http::assertSent(fn (Request $r) => $r['allowed_mentions'] === ['parse' => []]);
    }

    public function test_per_server_webhook_and_disqualification_result(): void
    {
        config(['services.discord.webhooks.default' => self::HOOK, 'services.discord.webhooks.zeno' => self::ZENO_HOOK]);
        $admin = User::factory()->create(['is_admin' => true]);
        $game = $this->game(['discord_guild' => 'zeno']);

        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin");
        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin/joined", ['team_id' => $this->red->id, 'joined' => 1]);
        $this->travel(6)->minutes();
        Game::resolveDueCheckins();

        $this->assertSame([], $this->posts(self::HOOK));
        $posts = $this->posts(self::ZENO_HOOK);
        $this->assertCount(2, $posts);
        $this->assertStringContainsString("didn't check in", $posts[1]['description']);
    }

    public function test_discord_outage_does_not_break_the_game(): void
    {
        config(['services.discord.webhooks.default' => self::HOOK]);
        Http::fake(['discord.com/api/webhooks/*' => Http::response('down', 500)]);
        $admin = User::factory()->create(['is_admin' => true]);
        $game = $this->game();

        $this->actingAs($admin)->post("/mod/games/{$game->id}/winner", ['winner_id' => $this->blue->id])
            ->assertSessionHas('status');
        $this->assertSame('finished', $game->fresh()->status);
    }

    public function test_player_profile_shows_totals_rank_and_recent_games(): void
    {
        $mod = User::factory()->create(['is_moderator' => true]);
        $star = User::factory()->create(['name' => 'StarPlayer', 'team_id' => $this->red->id]);
        $rival = User::factory()->create(['name' => 'Rival', 'team_id' => $this->blue->id]);
        $game = $this->game(['title' => 'Profile Scrim']);

        $this->actingAs($mod)->post("/mod/games/{$game->id}/map", ['random' => 1]);
        $this->actingAs($mod)->post("/mod/games/{$game->id}/scores", ['stats' => [
            $star->id => ['kills' => 25, 'deaths' => 8, 'assists' => 6],
            $rival->id => ['kills' => 10, 'deaths' => 20, 'assists' => 2],
        ]]);
        $this->actingAs($mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => $this->red->id]);
        auth()->logout();

        $this->get(route('players.show', $star))->assertOk()
            ->assertSee('StarPlayer')
            ->assertSee('Profile Scrim')
            ->assertSee(number_format((25 + 6) / 8, 2))
            ->assertSee('of 2')
            ->assertSee('Win')
            ->assertDontSee($star->email);

        $this->get(route('players.show', $rival))->assertOk()->assertSee('Loss');
        $this->get('/players/999999')->assertNotFound();

        // names link to profiles
        $this->get('/games/cs2')->assertSee(route('players.show', $star), false);
        $this->get(route('matches.show', $game))->assertSee(route('players.show', $star), false);
    }

    public function test_player_without_games(): void
    {
        $new = User::factory()->create(['name' => 'Newbie']);

        $this->get(route('players.show', $new))->assertOk()->assertSee('Not on a team right now')->assertSee('No finished games yet');
    }
}
