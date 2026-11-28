<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\User;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sign-ups, auto-balance data, Discord DMs, "We're ready", undo, copy game, calendar. */
class GameNightTest extends TestCase
{
    use RefreshDatabase;

    private User $mod;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class);
        $this->mod = User::factory()->create(['is_moderator' => true]);
    }

    private function game(string $title = 'Scrim night #3', bool $teams = true, array $extra = []): Game
    {
        $this->actingAs($this->mod)->post('/mod/games', $extra + ['title' => $title, 'game_title_id' => GameTitle::where('slug', 'cs2')->first()->id, 'best_of' => 1]);
        $game = Game::latest('id')->first();
        if ($teams) {
            $this->actingAs($this->mod)->post("/mod/games/{$game->id}/teams", ['team_a_name' => 'Reds', 'team_b_name' => 'Blues']);
        }

        return $game->fresh(['teamA', 'teamB']);
    }

    public function test_players_sign_up_and_mods_see_them_first(): void
    {
        $game = $this->game('Upcoming', teams: false);
        $ace = User::factory()->create(['name' => 'Zed']);   // alphabetically last…
        User::factory()->create(['name' => 'Abe']);

        // shown on the homepage even before teams exist
        auth()->logout();
        $this->get('/')->assertSee('id="signup"', false)->assertSee('Upcoming')->assertSee('Sign in to join');

        $this->actingAs($ace)->post("/games/{$game->id}/signup")->assertSessionHas('status', fn ($m) => str_contains($m, "You're signed up"));
        $this->actingAs($ace)->post("/games/{$game->id}/signup")->assertSessionHas('status', fn ($m) => str_contains($m, 'already'));
        $this->assertSame(1, $game->signups()->count());
        $this->actingAs($ace)->get('/')->assertSee("You're in · Leave", false);

        // …but signed-up players come first on the board, with an "In" tag
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/teams", ['team_a_name' => 'Reds', 'team_b_name' => 'Blues']);
        $html = $this->actingAs($this->mod)->get("/mod/games/{$game->id}")->assertSee('1 signed up')->assertSee('Signed up only (1)')->getContent();
        $this->assertLessThan(strpos($html, '>Abe<'), strpos($html, '>Zed<'));
        $this->assertStringContainsString('data-signed="1"', $html);

        $this->actingAs($ace)->post("/games/{$game->id}/signup", ['leave' => 1])->assertSessionHas('status');
        $this->assertSame(0, $game->signups()->count());

        // finished games can't be signed up for
        $game->update(['status' => 'finished']);
        $this->actingAs($ace)->post("/games/{$game->id}/signup")->assertSessionHas('error');
    }

    public function test_suspended_players_cannot_sign_up_or_be_placed(): void
    {
        $game = $this->game();
        $bad = User::factory()->create(['name' => 'Cheater', 'suspended_until' => now()->addDays(3), 'suspension_reason' => 'smurfing']);

        $this->actingAs($bad)->post("/games/{$game->id}/signup")->assertSessionHas('error', fn ($m) => str_contains($m, 'suspended') && str_contains($m, 'smurfing'));
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => [$bad->id => 'a']])->assertSessionHas('error', fn ($m) => str_contains($m, 'Cheater'));
        $this->assertSame(0, $game->teamA->players()->count());
        $this->actingAs($this->mod)->get("/mod/games/{$game->id}")->assertSee('Suspended');

        // once it has passed, all good
        $bad->update(['suspended_until' => now()->subMinute()]);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => [$bad->id => 'a']])->assertSessionHas('status');
    }

    public function test_board_has_ratings_for_auto_balance(): void
    {
        $game = $this->game();
        $this->actingAs($this->mod)->get("/mod/games/{$game->id}")->assertOk()
            ->assertSee('Auto-balance')->assertSee('data-sr="0"', false);
    }

    public function test_new_players_get_a_discord_dm(): void
    {
        config(['services.discord.token' => 'bot-token']);
        Http::fake([
            'discord.com/api/v10/users/@me/channels' => Http::response(['id' => '999']),
            'discord.com/api/v10/channels/999/messages' => Http::response(['id' => '1']),
        ]);
        $game = $this->game();
        $withDiscord = User::factory()->create(['discord_id' => '123456789012345678']);
        $without = User::factory()->create(['discord_id' => null]);

        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => [$withDiscord->id => 'a', $without->id => 'b']]);

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/users/@me/channels') && $r['recipient_id'] === '123456789012345678');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/channels/999/messages') && str_contains($r['content'], "You're on **Reds**"));
        $this->assertCount(2, Http::recorded(), 'only the player with a Discord ID, only once');

        // saving again without changes doesn't DM again
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => [$withDiscord->id => 'a', $without->id => 'b']]);
        $this->assertCount(2, Http::recorded());
    }

    public function test_captain_checks_the_team_in_from_the_game_page(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $game = $this->game();
        [$capA, $mateA, $capB] = User::factory()->count(3)->create()->all();
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => [$capA->id => 'a', $mateA->id => 'a', $capB->id => 'b']]);
        $this->actingAs($this->mod)->patch("/mod/teams/{$game->team_a_id}", ['name' => 'Reds', 'captain_id' => $capA->id]);
        $this->actingAs($this->mod)->patch("/mod/teams/{$game->team_b_id}", ['name' => 'Blues', 'captain_id' => $capB->id]);

        // not open yet
        $this->actingAs($capA)->post("/game/{$game->id}/ready")->assertSessionHas('error', 'Check-in is closed.');

        $this->actingAs($admin)->post("/admin/games/{$game->id}/checkin");
        $this->actingAs($capA)->get('/game')->assertSee("We're ready", false);
        $this->actingAs($mateA)->get('/game')->assertDontSee("We're ready", false)->assertSee('checks the team in');

        $this->actingAs($mateA)->post("/game/{$game->id}/ready")->assertSessionHas('error', 'Only your captain can check the team in.');
        $this->actingAs($capA)->post("/game/{$game->id}/ready")->assertSessionHas('status', fn ($m) => str_contains($m, 'Waiting for the other team'));
        $this->assertNotNull($game->fresh()->team_a_joined_at);

        $this->actingAs($capB)->post("/game/{$game->id}/ready")->assertSessionHas('status', fn ($m) => str_contains($m, 'check-in complete'));
        $this->assertNotNull($game->fresh()->checkin_resolved_at);
        $this->assertDatabaseHas('activity_log', ['game_id' => $game->id, 'action' => 'checkin']);
    }

    public function test_undo_last_team_save(): void
    {
        $game = $this->game();
        [$p1, $p2] = User::factory()->count(2)->create()->all();

        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => [$p1->id => 'a']]);
        $this->actingAs($this->mod)->patch("/mod/teams/{$game->team_a_id}", ['name' => 'Reds', 'captain_id' => $p1->id]);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => [$p1->id => 'b', $p2->id => 'a']]);
        $this->assertNull($game->teamA->fresh()->captain_id);
        $this->actingAs($this->mod)->get("/mod/games/{$game->id}")->assertSee('Undo last save');

        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster/undo")->assertSessionHas('status');
        $this->assertSame([$p1->id], $game->teamA->players()->pluck('users.id')->all());
        $this->assertSame(0, $game->teamB->players()->count());
        $this->assertSame($p1->id, $game->teamA->fresh()->captain_id, 'captain restored');

        // only one level
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster/undo")->assertSessionHas('error', 'Nothing to undo.');
    }

    public function test_copy_game(): void
    {
        $game = $this->game('Scrim night #3', extra: ['best_of' => 3]);
        $p = User::factory()->create();
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/roster", ['roster' => [$p->id => 'a']]);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => $game->team_a_id]);

        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/copy")->assertRedirect();
        $copy = Game::latest('id')->first();
        $this->assertSame('Scrim night #4', $copy->title);
        $this->assertSame(3, (int) $copy->best_of);
        $this->assertTrue($copy->hasTeams());
        $this->assertSame('Reds', $copy->teamA->name);
        $this->assertSame([$p->id], $copy->teamA->players()->pluck('users.id')->all());
        $this->assertNotSame($game->team_a_id, $copy->team_a_id);
        $this->assertSame('Scrim · copy', str_replace('Scrim (copy)', 'Scrim · copy', \App\Http\Controllers\ModController::nextTitle('Scrim')));
    }

    public function test_calendar_page_ics_and_google_link(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(12, 0));
        $game = $this->game('Cup Final', extra: ['scheduled_at' => '2026-12-05T20:30']);
        $this->game('No date yet', teams: false);
        auth()->logout();

        $this->get('/calendar')->assertOk()
            ->assertSee('Cup Final')->assertSee('Reds')->assertSee('Date to be announced')->assertSee('No date yet')
            ->assertSee('calendar.google.com/calendar/render', false)
            ->assertSee(route('calendar.feed'), false);

        $ics = $this->get("/matches/{$game->id}/calendar.ics")->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics);
        $this->assertStringContainsString('SUMMARY:Cup Final — Reds vs Blues', $ics);
        $this->assertStringContainsString('DTSTART:'.$game->scheduled_at->copy()->utc()->format('Ymd\THis\Z'), $ics);
        $this->assertStringContainsString("\r\n", $ics);

        $feed = $this->get('/calendar.ics')->assertOk()->getContent();
        $this->assertSame(1, substr_count($feed, 'BEGIN:VEVENT'), 'only scheduled games');

        $unscheduled = Game::where('title', 'No date yet')->first();
        $this->get("/matches/{$unscheduled->id}/calendar.ics")->assertNotFound();
    }
}
