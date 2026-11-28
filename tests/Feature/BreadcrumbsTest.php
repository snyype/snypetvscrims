<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BreadcrumbsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class);
    }

    /** The visible trail as plain labels, e.g. "Home › Games › Counter-Strike 2". */
    private function trail(string $html): string
    {
        if (! preg_match('#<nav class="breadcrumbs".*?</nav>#s', $html, $m)) {
            return '';
        }
        // Each step: Home is an icon (use its aria-label); skip the mobile-only "…" item.
        preg_match_all('#<li class="crumb(?! crumb-fold)[^"]*">(.*?)</li>#s', $m[0], $items);

        return implode(' › ', array_map(function ($li) {
            if (preg_match('#aria-label="([^"]+)"#', $li, $a)) {
                return $a[1];
            }

            return html_entity_decode(trim(strip_tags($li)));
        }, $items[1]));
    }

    public function test_public_pages(): void
    {
        $cs2 = GameTitle::where('slug', 'cs2')->first();
        [$red, $blue] = Team::orderBy('id')->get()->all();
        $game = Game::create(['title' => 'Friday Scrim', 'game_title_id' => $cs2->id, 'team_a_id' => $red->id, 'team_b_id' => $blue->id]);
        $player = User::factory()->create(['name' => 'Ace']);

        $this->assertSame('', $this->trail($this->get('/')->getContent()), 'homepage has no breadcrumbs');
        $this->assertSame("Home › Games › {$cs2->name}", $this->trail($this->get("/games/{$cs2->slug}")->getContent()));
        $this->assertSame("Home › Games › {$cs2->name} › History", $this->trail($this->get("/games/{$cs2->slug}/history")->getContent()));
        $this->assertSame("Home › Games › {$cs2->name} › Friday Scrim", $this->trail($this->get("/matches/{$game->id}")->getContent()));
        $this->assertSame('Home › Leaderboard › Ace', $this->trail($this->get("/players/{$player->id}")->getContent()));

        $page = $this->get("/games/{$cs2->slug}/history");
        $page->assertSee('href="'.route('titles.show', $cs2).'"', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertSee('<script type="application/ld+json">{"@context":"https://schema.org"', false) // not eaten by Blade's @context
            ->assertDontSee('$__contextArgs', false)
            ->assertSee('crumb crumb-fold', false)     // 4 steps: middle folds into "…" on phones
            ->assertSee('crumb crumb-mid', false);
        $this->get("/games/{$cs2->slug}")->assertDontSee('crumb-fold', false); // 3 steps: nothing to fold
    }

    public function test_staff_pages(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'team_id' => Team::first()->id]);
        [$red, $blue] = Team::orderBy('id')->get()->all();
        $game = Game::create(['title' => 'Mod Night', 'game_title_id' => GameTitle::first()->id, 'team_a_id' => $red->id, 'team_b_id' => $blue->id]);
        $this->actingAs($admin);

        $this->assertSame('Home › Game', $this->trail($this->get('/game')->getContent()));
        $this->assertSame('Home › Mod desk', $this->trail($this->get('/mod')->getContent()));
        $this->assertSame('Home › Mod desk › Mod Night', $this->trail($this->get("/mod/games/{$game->id}")->getContent()));
        $this->assertSame('Home › Admin', $this->trail($this->get('/admin')->getContent()));
        $this->assertSame('Home › Admin › Users', $this->trail($this->get('/admin/users')->getContent()));
        $this->assertSame('Home › Admin › Games', $this->trail($this->get('/admin/games')->getContent()));
        $this->assertSame('Home › Admin › Maps', $this->trail($this->get('/admin/maps')->getContent()));
        $this->assertSame('Home › Admin › Site › Home page', $this->trail($this->get('/admin/site/home')->getContent()));
        $this->assertSame('Home › Admin › Site › Link previews', $this->trail($this->get('/admin/site/seo')->getContent()));
    }

    public function test_header_styles_do_not_leak_onto_other_navs(): void
    {
        // The header bar's background/border/sticky must not apply to the breadcrumb (or pager / filter) <nav>s.
        $css = file_get_contents(public_path('css/scrims.css'));
        $this->assertDoesNotMatchRegularExpression('/(^|[\s,}])nav\s*[{.,]/m', $css, 'Style the header with .site-nav, not a bare nav selector.');

        $cs2 = GameTitle::where('slug', 'cs2')->first();
        $this->get("/games/{$cs2->slug}")->assertSee('<nav class="site-nav"', false)->assertSee('<nav class="breadcrumbs"', false);
    }

    public function test_names_are_escaped(): void
    {
        $player = User::factory()->create(['name' => '<b>x</b>']);

        $this->get("/players/{$player->id}")->assertOk()
            ->assertDontSee('<span aria-current="page" title="<b>x</b>"><b>x</b></span>', false)
            ->assertSee('&lt;b&gt;x&lt;/b&gt;', false);
    }
}
