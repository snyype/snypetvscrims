<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameStream;
use App\Models\GameTitle;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StreamsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MapSeeder::class);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    private function game(string $title): Game
    {
        $game = Game::create(['title' => $title, 'game_title_id' => GameTitle::first()->id]);
        $a = Team::create(['game_id' => $game->id, 'name' => "$title Red", 'slug' => "t{$game->id}a", 'side' => 'red', 'color' => '#ff3b5c']);
        $b = Team::create(['game_id' => $game->id, 'name' => "$title Blue", 'slug' => "t{$game->id}b", 'side' => 'blue', 'color' => '#3b8bff']);
        $game->update(['team_a_id' => $a->id, 'team_b_id' => $b->id]);

        return $game->fresh();
    }

    public function test_only_youtube_kick_tiktok_and_twitch_links_are_accepted(): void
    {
        $allowed = [
            'https://www.youtube.com/watch?v=k1i0mEw8xAU' => 'youtube',
            'https://youtu.be/k1i0mEw8xAU' => 'youtube',
            'https://www.youtube.com/@snypetv/live' => 'youtube',
            'https://m.youtube.com/live/abc123' => 'youtube',
            'https://kick.com/mercylesscs' => 'kick',
            'https://www.twitch.tv/snypetv' => 'twitch',
            'https://m.twitch.tv/snypetv' => 'twitch',
            'https://www.tiktok.com/@snypetv/live' => 'tiktok',
            'https://tiktok.com/@zeno.cs_2/live/' => 'tiktok',
            'https://m.tiktok.com/@snypetv/live?lang=en' => 'tiktok',
        ];
        foreach ($allowed as $url => $platform) {
            $this->assertSame($platform, GameStream::detectPlatform($url), $url);
        }

        $refused = [
            'https://example.com/live',
            'https://kick.com.evil.site/mercyless',   // look-alike host
            'https://kick.com@evil.site/mercyless',   // credentials trick: the real host is evil.site
            'https://evil.site/?u=https://kick.com/x',
            'https://notyoutube.com/watch?v=1',
            'https://facebook.com/gaming/x',
            'ftp://twitch.tv/snypetv',
            'javascript:alert(1)',
            'https://kick.com',                       // no channel
            'https://www.twitch.tv/',
            'https://www.youtube.com/',
            // TikTok: only LIVE pages
            'https://www.tiktok.com/@snypetv',
            'https://www.tiktok.com/@snypetv/video/7312345678901234567',
            'https://www.tiktok.com/live',
            'https://www.tiktok.com/@/live',
            'https://www.tiktok.com/@bad name/live',
            'https://vm.tiktok.com/ZMabc123/',
            'https://vt.tiktok.com/ZSabc123/',
            'https://www.tiktok.com/@snypetv/live/extra',
            'https://tiktok.com.evil.site/@snypetv/live',
        ];
        foreach ($refused as $url) {
            $this->assertNull(GameStream::detectPlatform($url), $url);
        }

        $game = $this->game('Cup');
        foreach ($refused as $url) {
            $this->actingAs($this->admin)->post("/mod/games/{$game->id}/streams", ['url' => $url])->assertSessionHasErrors('url');
        }
        $this->assertSame(0, $game->streams()->count());

        $this->actingAs($this->admin)->post("/mod/games/{$game->id}/streams", ['url' => 'https://example.com/x'])
            ->assertSessionHasErrors(['url' => 'Only YouTube, Kick, TikTok and Twitch links are allowed — paste the channel or video link.']);

        // a non-live TikTok link gets its own message
        $this->actingAs($this->admin)->post("/mod/games/{$game->id}/streams", ['url' => 'https://www.tiktok.com/@example_streamer'])
            ->assertSessionHasErrors(['url' => 'TikTok links must be a LIVE link like https://www.tiktok.com/@username/live.']);

        // a TikTok live link is saved in one standard form (no tracking query, www.)
        $this->actingAs($this->admin)->post("/mod/games/{$game->id}/streams", ['url' => 'https://m.tiktok.com/@example_streamer/live?is_from_webapp=1&sender_device=pc'])->assertSessionHas('status');
        $this->assertSame('https://www.tiktok.com/@example_streamer/live', $game->streams()->latest('id')->value('url'));
        $this->actingAs($this->admin)->post("/mod/games/{$game->id}/streams", ['url' => 'https://www.tiktok.com/@example_streamer/live'])->assertSessionHas('error'); // same stream
        $game->streams()->delete();

        // duplicates are refused
        $this->actingAs($this->admin)->post("/mod/games/{$game->id}/streams", ['url' => 'https://kick.com/mercylesscs'])->assertSessionHas('status');
        $this->actingAs($this->admin)->post("/mod/games/{$game->id}/streams", ['url' => 'https://kick.com/mercylesscs'])->assertSessionHas('error');
        $this->assertSame(1, $game->streams()->count());

        $this->actingAs($this->admin)->get("/mod/games/{$game->id}")->assertSee('Only <b>YouTube</b>, <b>Kick</b>, <b>TikTok</b> and <b>Twitch</b>', false);
    }

    public function test_homepage_streamers_live_lists_every_game_with_streams(): void
    {
        $one = $this->game('Cup One');
        $two = $this->game('Cup Two');
        $three = $this->game('No Streams');
        $one->streams()->create(['url' => 'https://kick.com/mercylesscs', 'platform' => 'kick']);
        $one->streams()->create(['url' => 'https://www.tiktok.com/@zeno/live', 'platform' => 'tiktok', 'label' => 'Zeno cam']);
        $two->streams()->create(['url' => 'https://www.twitch.tv/snypetv', 'platform' => 'twitch']);
        // an old link to another site, added before the rule: never shown publicly
        $two->streams()->create(['url' => 'https://example.com/old', 'platform' => 'other']);

        $page = $this->get('/')->assertOk()
            ->assertSee('id="streams"', false)->assertSee('Streamers')
            ->assertSee('Cup One')->assertSee('Cup Two')
            ->assertSee('mercylesscs')->assertSee('Zeno cam')->assertSee('snypetv')
            ->assertSee('class="sc-stream tiktok"', false)
            ->assertDontSee('example.com/old');
        $this->assertSame(2, substr_count($page->getContent(), 'class="streamer-card"'), 'the game without streams has no card');

        // the old link is flagged on the mod page so it can be removed
        $this->actingAs($this->admin)->get("/mod/games/{$two->id}")->assertSee('Not allowed — remove');

        // finished games drop out of "Streamers live"
        $one->update(['status' => 'finished', 'winner_id' => $one->team_a_id, 'finished_at' => now()]);
        $two->update(['status' => 'finished', 'winner_id' => $two->team_a_id, 'finished_at' => now()]);
        auth()->logout();
        $this->get('/')->assertDontSee('id="streams"', false);
    }
}
