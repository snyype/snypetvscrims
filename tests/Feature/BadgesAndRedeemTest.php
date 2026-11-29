<?php

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\Game;
use App\Models\GameTitle;
use App\Models\RedeemCode;
use App\Models\Team;
use App\Models\User;
use App\Support\Redeem;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BadgesAndRedeemTest extends TestCase
{
    use RefreshDatabase;

    private Badge $devil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class);
        $this->devil = Badge::where('slug', 'snype-zeno')->firstOrFail();
    }

    public function test_the_snype_zeno_badge_exists_with_the_devil_icon(): void
    {
        $this->assertSame('SnYpe / Zeno', $this->devil->name);
        $this->assertSame('devil', $this->devil->icon);
        $svg = view($this->devil->iconView(), ['size' => 40])->render();
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('badge-devil', $svg);
    }

    public function test_the_streamer_badge_exists_and_can_be_redeemed(): void
    {
        $streamer = Badge::where('slug', 'streamer')->firstOrFail();
        $this->assertSame('Streamer', $streamer->name);
        $this->assertStringContainsString('badge-streamer', view($streamer->iconView(), ['size' => 40])->render());
        $this->assertSame(0, $streamer->users()->count()); // nobody gets it automatically

        $this->artisan('badges:code', ['badge' => 'streamer'])->expectsOutputToContain('1 code for the Streamer badge')->assertSuccessful();
        $code = RedeemCode::where('badge_id', $streamer->id)->value('code');
        $me = User::factory()->create();
        $this->actingAs($me)->postJson('/me/redeem', ['code' => $code])->assertOk()->assertJsonPath('badge.slug', 'streamer');

        // both badges show up side by side
        $me->badges()->attach($this->devil->id, ['source' => 'admin', 'awarded_at' => now()]);
        $this->actingAs($me)->get('/me/settings')->assertSee('Streamer')->assertSee('SnYpe / Zeno')->assertSee('badge-streamer', false)->assertSee('badge-devil', false);
    }

    public function test_codes_look_right_and_are_unique(): void
    {
        $codes = Redeem::makeBadgeCodes($this->devil, 50);

        $this->assertCount(50, array_unique($codes));
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^bdg-k-[a-z0-9]{12}$/', $code);
        }
        $this->assertSame(50, RedeemCode::where('type', 'badge')->count());
    }

    public function test_command_makes_codes(): void
    {
        $this->artisan('badges:code', ['--count' => 3, '--uses' => 5, '--expires' => '2099-01-01'])
            ->expectsOutputToContain('3 codes for the SnYpe / Zeno badge, each usable 5 times')
            ->assertSuccessful();
        $this->assertSame(3, RedeemCode::where('max_uses', 5)->count());

        $this->artisan('badges:code', ['badge' => 'nope'])->assertFailed();
        $this->artisan('badges:code', ['--expires' => 'tomorrow'])->assertFailed();
    }

    public function test_redeeming_gives_the_badge_once(): void
    {
        $me = User::factory()->create();
        $code = Redeem::makeBadgeCodes($this->devil)[0];

        // the in-page form gets JSON with the new badge's HTML
        $res = $this->actingAs($me)->postJson('/me/redeem', ['code' => '  '.strtoupper($code).' '])
            ->assertOk()
            ->assertJson(['ok' => true, 'type' => 'badge', 'badge' => ['slug' => 'snype-zeno']]);
        $this->assertStringContainsString('pbadge-new', $res->json('html'));
        $this->assertStringContainsString('<svg', $res->json('icon'));
        $this->assertTrue($me->badges()->whereKey($this->devil->id)->exists());
        $this->assertSame(1, RedeemCode::where('code', $code)->value('uses'));

        // used up: nobody else can redeem it
        $this->actingAs(User::factory()->create())->postJson('/me/redeem', ['code' => $code])
            ->assertStatus(422)->assertJson(['ok' => false, 'message' => 'That code has already been used.']);
    }

    public function test_redeem_errors(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->postJson('/me/redeem', ['code' => 'hello'])
            ->assertStatus(422)->assertJsonPath('message', "That doesn't look like a code. Badge codes look like bdg-k- followed by 12 letters and numbers.");
        $this->actingAs($me)->postJson('/me/redeem', ['code' => 'bdg-k-aaaaaaaaaaaa'])
            ->assertStatus(422)->assertJsonPath('message', "That code doesn't exist. Check for typos.");

        $expired = Redeem::makeBadgeCodes($this->devil, 1, 1, now()->subDay())[0];
        $this->actingAs($me)->postJson('/me/redeem', ['code' => $expired])->assertStatus(422)->assertJsonPath('message', 'That code has expired.');

        // already holding the badge: the code isn't used up
        $me->badges()->attach($this->devil->id, ['source' => 'admin', 'awarded_at' => now()]);
        $code = Redeem::makeBadgeCodes($this->devil)[0];
        $this->actingAs($me)->postJson('/me/redeem', ['code' => $code])
            ->assertStatus(422)->assertJsonPath('message', 'You already have the SnYpe / Zeno badge.');
        $this->assertSame(0, RedeemCode::where('code', $code)->value('uses'));

        // a multi-use code can't be redeemed twice by the same player
        $multi = Redeem::makeBadgeCodes($this->devil, 1, 10)[0];
        $other = User::factory()->create();
        $this->actingAs($other)->postJson('/me/redeem', ['code' => $multi])->assertOk();
        $other->badges()->detach($this->devil->id);
        $this->actingAs($other)->postJson('/me/redeem', ['code' => $multi])
            ->assertStatus(422)->assertJsonPath('message', "You've already redeemed that code.");

        // without JS: a normal form post redirects back with the message
        $this->actingAs($me)->from('/players/'.$me->id)->post('/me/redeem', ['code' => 'nope'])
            ->assertRedirect('/players/'.$me->id)->assertSessionHas('error');

        // guests can't
        auth()->logout();
        $this->postJson('/me/redeem', ['code' => $code])->assertUnauthorized();
    }

    public function test_profile_shows_badges_and_redeeming_lives_on_the_settings_page(): void
    {
        $me = User::factory()->create(['name' => 'Snype']);
        $me->badges()->attach($this->devil->id, ['source' => 'admin', 'awarded_at' => now()]);
        $other = User::factory()->create();

        // profile: badges with details, but no redeem form any more
        $this->actingAs($me)->get("/players/{$me->id}")->assertOk()
            ->assertSee('SnYpe / Zeno')->assertSee('Part of the SnYpe TV / Zeno family.')->assertSee('badge-devil', false)
            ->assertDontSee('data-redeem', false);
        $this->actingAs($other)->get("/players/{$me->id}")->assertOk()->assertSee('SnYpe / Zeno');

        // your own empty profile points you to Settings; someone else's doesn't
        $this->actingAs($other)->get("/players/{$other->id}")->assertOk()->assertSee('No badges yet.')->assertSee(route('settings').'#redeem', false);
        $this->actingAs($me)->get("/players/{$other->id}")->assertOk()->assertSee('No badges yet.')->assertDontSee(route('settings').'#redeem', false);

        // settings page: the redeem form and your badges
        $this->actingAs($me)->get('/me/settings')->assertOk()
            ->assertSee('Redeem a code')->assertSee(route('redeem'), false)->assertSee('data-redeem', false)
            ->assertSee('Your badges')->assertSee('SnYpe / Zeno');
        $this->actingAs($other)->get('/me/settings')->assertOk()->assertSee('No badges yet. Redeem a code above to get one.');

        auth()->logout();
        $this->get('/me/settings')->assertRedirect();
    }

    public function test_account_menu_has_profile_settings_and_log_out(): void
    {
        $me = User::factory()->create(['name' => 'Snype']);

        $html = $this->actingAs($me)->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<details class="user-menu"[^>]*>\s*<summary class="user-chip"/', $html);
        $menu = substr($html, strpos($html, 'class="user-menu-list"'), 1500);
        $this->assertStringContainsString(route('players.show', $me), $menu);
        $this->assertStringContainsString(route('settings'), $menu);
        $this->assertStringContainsString(route('logout'), $menu);
        $this->assertStringContainsString('Log out', $menu);
    }

    public function test_give_command(): void
    {
        $a = User::factory()->create(['name' => 'Alpha']);
        $b = User::factory()->create(['name' => 'Bravo']);

        $this->artisan('badges:give', ['badge' => 'snype-zeno', 'users' => ['Alpha', (string) $b->id, 'Nobody']])
            ->expectsOutputToContain('Gave the SnYpe / Zeno badge to 2 players.')
            ->assertSuccessful();
        $this->assertSame('admin', $a->badges()->first()->pivot->source);

        $this->artisan('badges:give', ['badge' => 'snype-zeno', 'users' => ['Alpha'], '--revoke' => true])->assertSuccessful();
        $this->assertFalse($a->badges()->exists());
    }

    public function test_lobby_cards_show_badges_in_a_tooltip(): void
    {
        $red = Team::where('slug', 'ashimpo')->first();
        $blue = Team::where('slug', 'mercyless')->first();
        $holder = User::factory()->create(['name' => 'Holder', 'team_id' => $red->id]);
        $plain = User::factory()->create(['name' => 'Plain', 'team_id' => $red->id]);
        $holder->badges()->attach($this->devil->id, ['source' => 'admin', 'awarded_at' => now()]);
        Game::create(['title' => 'Badge night', 'game_title_id' => GameTitle::first()->id, 'team_a_id' => $red->id, 'team_b_id' => $blue->id]);

        $html = $this->actingAs($plain)->get('/game/lobby')->assertOk()->getContent();

        // A holder's tooltip is just the emblem (its name only for screen readers); details live on the profile.
        $this->assertMatchesRegularExpression(
            '/id="lc-tip-'.$holder->id.'">\s*<span class="lc-tip-badge rarity-legendary"[^>]*>\s*<svg[^>]*badge-devil.*?<\/svg>\s*<span class="sr-only">SnYpe \/ Zeno \(Legendary\)<\/span>\s*<\/span>\s*<\/div>/s',
            $html
        );
        $this->assertStringContainsString("aria-describedby=\"lc-tip-{$holder->id}\"", $html);
        $this->assertStringNotContainsString("Holder's badges", $html);
        $this->assertStringNotContainsString('Part of the SnYpe TV / Zeno family.', $html);

        // No badges: no tooltip at all
        $this->assertStringNotContainsString("lc-tip-{$plain->id}", $html);
    }
}
