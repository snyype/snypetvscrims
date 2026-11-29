<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameTitle;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\MapSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Mod/admin actions update in place (public/js/soft-forms.js); the server side of that. */
class SoftFormsTest extends TestCase
{
    use RefreshDatabase;

    public function test_mod_and_admin_pages_load_the_soft_forms_script_and_mark_the_content(): void
    {
        $this->seed(MapSeeder::class);
        $admin = User::factory()->create(['is_admin' => true]);
        $game = Game::create(['title' => 'Soft', 'game_title_id' => GameTitle::first()->id,
            'team_a_id' => Team::where('slug', 'ashimpo')->value('id'), 'team_b_id' => Team::where('slug', 'mercyless')->value('id')]);

        foreach (["/mod/games/{$game->id}", '/mod', '/admin', '/admin/badges'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()
                ->assertSee('data-soft-root', false)
                ->assertSee('js/soft-forms.js', false)
                ->assertSee('js/vendor/idiomorph-0.8.0.min.js', false);
        }

        // the coin toss form carries both teams for the animation, and the poller is keyed so it never runs twice
        $this->actingAs($admin)->get("/mod/games/{$game->id}")
            ->assertSee('data-coin data-coin-a="Team Ashimpo"', false)
            ->assertSee('<script data-key="poll">', false);
    }

    public function test_other_pages_dont(): void
    {
        $player = User::factory()->create();
        $this->actingAs($player)->get('/')->assertOk()->assertDontSee('<div data-soft-root>', false)->assertDontSee('js/soft-forms.js?v=', false);
        auth()->logout();
        $this->get('/')->assertOk()->assertDontSee('js/soft-forms.js?v=', false);
    }

    public function test_a_background_refresh_doesnt_use_up_the_actions_flash_message(): void
    {
        $session = app('session.store');
        $session->start();
        $run = function (bool $softRefresh) use ($session) {
            $request = \Illuminate\Http\Request::create('/admin', 'GET');
            if ($softRefresh) {
                $request->headers->set('X-Soft-Refresh', '1');
            }
            $request->setLaravelSession($session);
            (new \App\Http\Middleware\KeepFlashForSoftRefresh)->handle($request, fn () => response('ok'));
            $session->ageFlashData(); // what the end of every request does
        };

        // an action flashes a message (its redirect is the next request)
        $session->flash('status', 'Teams saved.');
        $session->ageFlashData();

        // a background refresh lands first: the message must survive it...
        $run(true);
        $this->assertSame('Teams saved.', $session->get('status'));

        // ...so the action's own page still gets it; after that it's gone as usual
        $run(false);
        $this->assertNull($session->get('status'));

        // a live page's JSON poll in between keeps it too
        $session->flash('status', 'Score saved.');
        $session->ageFlashData();
        $poll = \Illuminate\Http\Request::create('/game/live', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
        $poll->setLaravelSession($session);
        (new \App\Http\Middleware\KeepFlashForSoftRefresh)->handle($poll, fn () => response('{}'));
        $session->ageFlashData();
        $this->assertSame('Score saved.', $session->get('status'));
    }

    public function test_the_obs_overlay_uses_no_session(): void
    {
        $this->seed(MapSeeder::class);
        $game = Game::create(['title' => 'Overlay', 'game_title_id' => GameTitle::first()->id,
            'team_a_id' => Team::where('slug', 'ashimpo')->value('id'), 'team_b_id' => Team::where('slug', 'mercyless')->value('id')]);

        // It polls every few seconds (also in the mod page's preview): no session means it can't
        // use up a mod's "Saved…" message, and no session write on every poll.
        foreach (["/overlay/{$game->id}", "/overlay/{$game->id}/data"] as $url) {
            $res = $this->get($url)->assertOk();
            $this->assertNull(collect($res->headers->getCookies())->first(fn ($c) => str_contains($c->getName(), 'session')), $url);
        }
    }
}
