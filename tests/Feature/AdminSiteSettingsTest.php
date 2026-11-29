<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use App\Support\Site;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AdminSiteSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path('uploads/site'));
        parent::tearDown();
    }

    public function test_every_admin_page_loads_and_is_admin_only(): void
    {
        $mod = User::factory()->create(['is_moderator' => true]);
        $pages = ['/admin', '/admin/users', '/admin/teams', '/admin/games', '/admin/maps', '/admin/discord', '/admin/backups', '/admin/activity', '/admin/site/home', '/admin/site/layout', '/admin/site/seo'];

        foreach ($pages as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('admin-nav', false);
            $this->actingAs($mod)->get($url)->assertRedirect('/');
        }

        $this->actingAs($this->admin)->get('/admin/site/nope')->assertNotFound();
        $this->actingAs($this->admin)->get('/admin')->assertDontSee('setup-list', false)->assertSee('Not in the next game');
        $this->actingAs($this->admin)->get('/admin/site/home')->assertSee('aria-current="page"', false)->assertSee('Banner image');
    }

    public function test_users_page_has_no_team_or_discord_columns_and_long_emails_fit(): void
    {
        $long = User::factory()->create(['email' => str_repeat('verylongname', 8).'@example-really-long-domain.com']);

        $page = $this->actingAs($this->admin)->get('/admin/users')->assertOk()
            ->assertDontSee('Discord ID')
            ->assertDontSee('name="users['.$long->id.'][team_id]"', false)
            ->assertDontSee('name="users['.$long->id.'][discord_id]"', false)
            ->assertSee('<small class="who-email" title="'.$long->email.'">', false);

        // moderator toggle still saves
        $this->actingAs($this->admin)->patch('/admin/users', ['users' => [$long->id => ['is_moderator' => 1]]])->assertSessionHas('status');
        $this->assertTrue($long->fresh()->is_moderator);
    }

    public function test_mod_desk_still_manages_teams_and_titles(): void
    {
        $mod = User::factory()->create(['is_moderator' => true]);
        $this->actingAs($mod)->get('/mod')->assertOk()->assertSee('Create its two teams')->assertSee('Add a game');
        $this->actingAs($this->admin)->get('/admin/teams')->assertOk()->assertSee('Upcoming games');
        $this->actingAs($this->admin)->get('/admin/games')->assertSee('Add a game')->assertDontSee('+ Add map');
        $this->actingAs($this->admin)->get('/admin/maps')->assertSee('Map pools')->assertSee('+ Add map');
    }

    public function test_defaults_until_changed(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Welcome to')->assertSee('the Scrims')
            ->assertSee('<title>Home — Discord Scrims / Games</title>', false)
            ->assertSee('images/discord-scrims-games.webp', false)
            ->assertSee('images/og-discord-scrims-games.jpg', false)
            ->assertSee('https://www.instagram.com/p1aashish', false)
            ->assertDontSee('notice-bar', false);
        $this->assertSame(0, \DB::table('site_settings')->count());
    }

    public function test_home_page_settings_change_the_homepage(): void
    {
        $red = Team::where('side', 'red')->first();
        $blue = Team::where('side', 'blue')->first();
        // {red} / {blue} are the current game's teams
        \App\Models\Game::create(['title' => 'Tonight', 'game_title_id' => \App\Models\GameTitle::first()->id, 'team_a_id' => $red->id, 'team_b_id' => $blue->id]);

        $this->actingAs($this->admin)->post('/admin/site/home', [
            'hero_script' => 'Hello',
            'hero_block' => 'Zeno City',
            'lede' => '{red} faces {blue} <script>alert(1)</script>',
            'show_leaderboard' => '0',
            'show_ticker' => '0',
            'show_games' => '1', 'show_teams' => '1', 'show_game' => '1', 'show_how' => '1',
            'step1_title' => '',  // empty -> default
        ])->assertRedirect('/admin/site/home')->assertSessionHas('status', 'Home page settings saved.');

        auth()->logout();
        $page = $this->get('/')->assertOk()
            ->assertSee('Hello')->assertSee('Zeno City')
            ->assertSee('<strong style="color: var(--red)">'.e($red->name).'</strong> faces', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('id="leaderboard"', false)
            ->assertDontSee('class="ticker"', false)
            ->assertSee('id="teams"', false)
            ->assertSee('Register with Discord');

        // only real changes are stored
        $this->assertFalse(Site::isCustom('home.step1_title'));
        $this->assertTrue(Site::isCustom('home.hero_script'));
    }

    public function test_layout_settings_notice_footer_and_contact(): void
    {
        $this->actingAs($this->admin)->post('/admin/site/layout', [
            'brand_name' => 'ZENO CITY',
            'brand_tagline' => 'Scrims',
            'notice_on' => '1',
            'notice_text' => 'Finals on Friday',
            'notice_url' => 'https://example.com/finals',
            'footer_text' => 'Run by fans.',
            'show_contact' => '0',
            'contact_url' => 'https://example.com/dm',
            'contact_label' => 'DM us',
        ])->assertSessionHas('status');

        auth()->logout();
        $this->get('/')->assertOk()
            ->assertSee('<title>Home — ZENO CITY</title>', false)
            ->assertSee('Finals on Friday')->assertSee('https://example.com/finals', false)
            ->assertSee('Run by fans.')
            ->assertDontSee('footer-contact', false);

        // the "SSO disabled" message uses the contact link
        config(['services.brass.client_id' => null]);
        $this->get('/auth/brass')->assertRedirect('/');
        $this->get('/')->assertSee('SSO login is disabled')->assertSee('https://example.com/dm', false);

        // bad links are rejected
        $this->actingAs($this->admin)->post('/admin/site/layout', ['contact_url' => 'javascript:alert(1)'])->assertSessionHasErrors('contact_url');
    }

    public function test_image_upload_reset_and_page_reset(): void
    {
        $this->actingAs($this->admin)->post('/admin/site/seo', [
            'image' => UploadedFile::fake()->image('preview.png', 1200, 630),
            'description' => 'Custom description',
            'theme_color' => '#112233',
        ])->assertSessionHas('status');

        $path = Site::get('seo.image');
        $this->assertStringStartsWith('uploads/site/seo-image-', $path);
        $this->assertFileExists(public_path($path));

        auth()->logout();
        $this->get('/')->assertSee(asset($path), false)->assertSee('Custom description')->assertSee('content="#112233"', false);

        // reset just the image -> file removed, default back
        $this->actingAs($this->admin)->post('/admin/site/seo', ['image_reset' => '1', 'description' => 'Custom description', 'theme_color' => '#112233']);
        $this->assertFileDoesNotExist(public_path($path));
        $this->assertSame('images/og-discord-scrims-games.jpg', Site::get('seo.image'));

        // bad colour
        $this->actingAs($this->admin)->post('/admin/site/seo', ['theme_color' => 'purple'])->assertSessionHasErrors('theme_color');

        // reset whole page
        $this->actingAs($this->admin)->post('/admin/site/seo/reset')->assertRedirect('/admin/site/seo');
        $this->assertFalse(Site::isCustom('seo.description'));
        $this->assertSame(0, \DB::table('site_settings')->count());
    }

    public function test_non_admins_cannot_change_settings(): void
    {
        $mod = User::factory()->create(['is_moderator' => true]);
        $this->actingAs($mod)->post('/admin/site/home', ['hero_script' => 'Hacked'])->assertRedirect('/');
        $this->post('/admin/site/home/reset')->assertRedirect('/');
        $this->assertFalse(Site::isCustom('home.hero_script'));
    }
}
