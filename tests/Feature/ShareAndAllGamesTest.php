<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\User;
use App\Support\MatchCard;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ShareAndAllGamesTest extends TestCase
{
    use RefreshDatabase;

    private User $mod;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class);
        $this->mod = User::factory()->create(['is_moderator' => true]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/match-cards'));
        parent::tearDown();
    }

    private function game(string $title, string $a = 'Reds', string $b = 'Blues', string $slug = 'cs2'): Game
    {
        $this->actingAs($this->mod)->post('/mod/games', ['title' => $title, 'game_title_id' => GameTitle::where('slug', $slug)->first()->id, 'best_of' => 1]);
        $game = Game::latest('id')->first();
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/teams", ['team_a_name' => $a, 'team_b_name' => $b]);

        return $game->fresh(['teamA', 'teamB']);
    }

    public function test_all_games_page_with_filters(): void
    {
        $live = $this->game('Tonight Cup');
        $done = $this->game('Last Week', 'Lions', 'Tigers');
        $this->actingAs($this->mod)->post("/mod/games/{$done->id}/winner", ['winner_id' => $done->team_a_id]);
        $val = $this->game('Valorant Night', 'Aces', 'Kings', 'valorant');
        $this->actingAs($this->mod)->post('/mod/games', ['title' => 'Draft without teams', 'game_title_id' => GameTitle::first()->id, 'best_of' => 1]);
        auth()->logout();

        $this->get('/')->assertSee('Show all games')->assertSee(route('matches.index'), false);

        $this->get('/matches')->assertOk()
            ->assertSee('Live &amp; upcoming', false)->assertSee('Results')
            ->assertSee('Tonight Cup')->assertSee('Last Week')->assertSee('Valorant Night')
            ->assertDontSee('Draft without teams');
        $this->get('/matches?status=upcoming')->assertSee('Tonight Cup')->assertDontSee('Last Week');
        $this->get('/matches?status=finished')->assertSee('Last Week')->assertDontSee('Tonight Cup');
        $this->get('/matches?title=valorant')->assertSee('Valorant Night')->assertDontSee('Tonight Cup');
    }

    public function test_every_game_card_has_a_share_menu(): void
    {
        $game = $this->game('Tonight Cup');
        auth()->logout();

        $home = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('data-share data-url="'.e(route('matches.show', ['game' => $game, 's' => MatchCard::version($game)])).'"', $home);
        // the versioned link still opens the match page, and its preview tags point at the clean URL
        $this->get(route('matches.show', ['game' => $game, 's' => MatchCard::version($game)]))->assertOk()
            ->assertSee('<meta property="og:url" content="'.route('matches.show', $game).'">', false);
        $this->assertStringContainsString('data-title="Reds vs Blues — Tonight Cup"', $home);
        $this->assertStringContainsString('twitter.com/intent/tweet', $home);
        $this->assertStringContainsString('wa.me/?text=', $home);
        $this->assertStringContainsString('Copy for Discord', $home);
        $this->assertStringContainsString(route('matches.card', ['game' => $game, 'v' => MatchCard::version($game)]), $home);

        // the menu starts closed, and the CSS can't override that (the bug: .share-menu { display: grid } beat [hidden])
        $this->assertStringContainsString('<div class="share-menu" role="menu" hidden>', $home);
        $this->assertMatchesRegularExpression('/\[hidden\]\s*\{\s*display:\s*none\s*!important;?\s*\}/', file_get_contents(public_path('css/scrims.css')));

        $this->get('/matches')->assertSee('data-share', false);
        $this->get("/matches/{$game->id}")->assertSee('data-share', false);
    }

    public function test_match_link_has_a_rich_preview(): void
    {
        $game = $this->game('Tonight Cup');
        auth()->logout();

        $page = $this->get("/matches/{$game->id}")->assertOk();
        $page->assertSee('<meta property="og:title" content="Reds vs Blues — Tonight Cup">', false)
            ->assertSee('<meta property="og:description" content="Reds vs Blues · Coming up · Counter-Strike 2 · BO1.', false)
            ->assertSee('<meta property="og:image" content="'.route('matches.card', ['game' => $game, 'v' => MatchCard::version($game)]).'">', false)
            ->assertSee('<meta property="og:image:width" content="1200">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->assertSee('<meta name="theme-color" content="'.$game->teamA->color.'">', false);

        // the image itself
        $img = $this->get(route('matches.card', ['game' => $game, 'v' => MatchCard::version($game)]));
        $img->assertOk()->assertHeader('Content-Type', 'image/png');
        [$w, $h] = getimagesize($img->baseResponse->getFile()->getPathname());
        $this->assertSame([1200, 630], [$w, $h]);

        // a new score -> a new image URL, so Discord & co. show the fresh card
        $before = MatchCard::version($game);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/map", ['random' => 1]);
        $gm = $game->fresh()->playedMaps()->first();
        $this->travel(2)->seconds();
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/scores", ['rounds' => [$gm->id => ['a' => 13, 'b' => 9]]]);
        $this->actingAs($this->mod)->post("/mod/games/{$game->id}/winner", ['winner_id' => $game->team_a_id]);
        $game = $game->fresh();
        $this->assertNotSame($before, MatchCard::version($game));
        $this->assertSame('Reds 1 – 0 Blues · Reds won · Counter-Strike 2 · BO1', MatchCard::summary($game));
        MatchCard::path($game); // draws the new version
        $this->assertCount(1, glob(storage_path("app/match-cards/game-{$game->id}-*.png")), 'the old version was removed');

        // games without teams have no card
        $this->actingAs($this->mod)->post('/mod/games', ['title' => 'Draft', 'game_title_id' => GameTitle::first()->id, 'best_of' => 1]);
        $draft = Game::latest('id')->first();
        $this->get(route('matches.card', $draft))->assertNotFound();
    }
}
