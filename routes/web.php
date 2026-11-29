<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Auth\BrassSsoController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\ModController;
use App\Models\Game;
use App\Models\GameTitle;
use App\Support\Leaderboard;
use App\Http\Controllers\TitleController;
use App\Models\Team;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $titles = GameTitle::withCount([
        'games as upcoming_count' => fn ($q) => $q->whereNot('status', 'finished'),
        'games as finished_count' => fn ($q) => $q->where('status', 'finished'),
    ])->orderByDesc('is_default')->orderBy('name')->get();

    return view('home', [
        'titles' => $titles,
        'leaderboards' => $titles->mapWithKeys(fn ($t) => [$t->id => Leaderboard::forTitle($t, 5)]),
        // The featured game's two teams (hero intro text).
        'teams' => collect(\App\Support\CurrentGame::teams())->each->load(['players', 'captain']),
        'game' => Game::current()?->load(['gameTitle', 'streams', 'teamA', 'teamB', 'winner', 'vetoes.map']),
        // Every game being played or about to be (several can run at once), soonest first.
        'games' => Game::happening()
            ->with(['gameTitle', 'streams', 'teamA.players', 'teamB.players', 'teamA.captain', 'teamB.captain', 'winner', 'vetoes.map'])
            ->orderByRaw('scheduled_at is null')->orderBy('scheduled_at')->orderBy('id')
            ->get(),
        'stamp' => Game::happeningStamp(),
        // Sign-ups: every game that hasn't finished, including ones whose teams aren't made yet.
        'upcoming' => Game::with(['gameTitle', 'teamA', 'teamB'])->withCount('signups')->where('status', '!=', 'finished')
            ->orderByRaw('scheduled_at is null')->orderBy('scheduled_at')->orderBy('id')->take(6)->get(),
        'mySignups' => auth()->check() ? \Illuminate\Support\Facades\DB::table('game_signups')->where('user_id', auth()->id())->pluck('game_id')->map(fn ($id) => (int) $id)->all() : [],
    ]);
})->name('home');

Route::get('/games/{title:slug}', [TitleController::class, 'show'])->name('titles.show');
Route::get('/games/{title:slug}/history', [TitleController::class, 'history'])->name('titles.history');
Route::get('/matches', [\App\Http\Controllers\MatchController::class, 'index'])->name('matches.index');
Route::get('/matches/{game}', [\App\Http\Controllers\MatchController::class, 'show'])->name('matches.show');
Route::get('/matches/{game}/card.png', [\App\Http\Controllers\MatchController::class, 'card'])->name('matches.card')->middleware('throttle:60,1');
Route::get('/players/{user}', [\App\Http\Controllers\PlayerController::class, 'show'])->name('players.show');

Route::get('/search', \App\Http\Controllers\SearchController::class)->name('search')->middleware('throttle:60,1');

// Calendar: upcoming games, one .ics per game, and a subscribable feed.
Route::get('/calendar', [\App\Http\Controllers\CalendarController::class, 'index'])->name('calendar');
Route::get('/calendar.ics', [\App\Http\Controllers\CalendarController::class, 'feed'])->name('calendar.feed');
Route::get('/matches/{game}/calendar.ics', [\App\Http\Controllers\CalendarController::class, 'game'])->name('calendar.game');

// OBS browser source: live scoreboard for one game (public, read-only like the match page).
// No session: it polls every few seconds (also inside the mod page's preview), and each session request
// would use up a mod's one-time "Saved…" message before their own page could show it.
$noSession = [\Illuminate\Session\Middleware\StartSession::class, \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class];
Route::get('/overlay/{game}/data', [\App\Http\Controllers\OverlayController::class, 'data'])->name('overlay.data')->middleware('throttle:120,1')
    ->withoutMiddleware($noSession);
Route::get('/overlay/{game}/{kind?}', [\App\Http\Controllers\OverlayController::class, 'show'])->name('overlay.show')
    ->whereIn('kind', \App\Http\Controllers\OverlayController::KINDS)->withoutMiddleware($noSession);

Route::middleware('guest')->group(function () {
    Route::get('/auth/brass', [BrassSsoController::class, 'redirect'])->name('sso.redirect');
    Route::get('/callback', [BrassSsoController::class, 'callback'])->name('sso.callback');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [BrassSsoController::class, 'logout'])->name('logout');

    // Anyone signed in: "I'm in" for an upcoming game
    Route::post('/games/{game}/signup', [GameController::class, 'signup'])->name('games.signup')->middleware('throttle:20,1');

    // Your settings page (account menu → Settings) and its Redeem a code form (rate-limited: codes aren't guessable, but no reason to let anyone try)
    Route::get('/me/settings', [\App\Http\Controllers\SettingsController::class, 'show'])->name('settings');
    Route::post('/me/redeem', [\App\Http\Controllers\RedeemController::class, 'store'])->name('redeem')->middleware('throttle:10,1');

    // Players: logged in + on a team
    Route::middleware('role:player')->group(function () {
        Route::post('/game/{game}/ready', [GameController::class, 'ready'])->name('game.ready')->middleware('game.teams');
        Route::get('/game', [GameController::class, 'show'])->name('game');
        Route::get('/game/live', [GameController::class, 'live'])->name('game.live');
        Route::get('/game/lobby', [GameController::class, 'lobby'])->name('game.lobby');
        Route::get('/game/lobby/live', [GameController::class, 'lobbyLive'])->name('game.lobby.live');
        Route::post('/game/{game}/veto', [GameController::class, 'veto'])->name('game.veto');
        Route::patch('/game/team', [GameController::class, 'renameTeam'])->name('game.team.rename');
    });

    // Moderators + admins
    Route::middleware('role:staff')->prefix('mod')->name('mod.')->group(function () {
        Route::get('/', [ModController::class, 'index'])->name('index');
        Route::post('/games', [ModController::class, 'storeGame'])->name('games.store');
        Route::get('/games/{game}', [ModController::class, 'show'])->name('games.show');
        Route::delete('/games/{game}', [ModController::class, 'destroyGame'])->name('games.destroy');
        Route::post('/games/{game}/toss', [ModController::class, 'toss'])->name('games.toss')->middleware('game.teams');
        Route::post('/games/{game}/starter', [ModController::class, 'setStarter'])->name('games.starter')->middleware('game.teams');
        Route::post('/games/{game}/veto/start', [ModController::class, 'startVeto'])->name('games.veto.start')->middleware('game.teams');
        Route::post('/games/{game}/veto', [ModController::class, 'veto'])->name('games.veto')->middleware('game.teams');
        Route::post('/games/{game}/veto/random', [ModController::class, 'randomVeto'])->name('games.veto.random')->middleware('game.teams');
        Route::post('/games/{game}/veto/reset', [ModController::class, 'resetVeto'])->name('games.veto.reset')->middleware('game.teams');
        Route::post('/games/{game}/map', [ModController::class, 'setMap'])->name('games.map')->middleware('game.teams');
        Route::post('/games/{game}/scores', [ModController::class, 'updateScores'])->name('games.scores')->middleware('game.teams');
        Route::post('/games/{game}/winner', [ModController::class, 'setWinner'])->name('games.winner')->middleware('game.teams');
        Route::patch('/teams/{team}', [ModController::class, 'updateTeam'])->name('teams.update');
        Route::post('/games/{game}/title', [ModController::class, 'assignTitle'])->name('games.title');
        Route::post('/games/{game}/schedule', [ModController::class, 'schedule'])->name('games.schedule');
        Route::post('/games/{game}/restart', [ModController::class, 'restart'])->name('games.restart')->middleware('game.teams');
        Route::post('/games/{game}/teams', [ModController::class, 'createTeams'])->name('games.teams.store');
        Route::post('/games/{game}/roster', [ModController::class, 'saveRoster'])->name('games.roster');
        Route::post('/games/{game}/roster/undo', [ModController::class, 'undoRoster'])->name('games.roster.undo');
        Route::post('/games/{game}/copy', [ModController::class, 'copyGame'])->name('games.copy');
        Route::post('/games/{game}/streams', [ModController::class, 'storeStream'])->name('streams.store');
        Route::delete('/streams/{stream}', [ModController::class, 'destroyStream'])->name('streams.destroy');
        Route::post('/games/{game}/discord', [ModController::class, 'setDiscordGuild'])->name('games.discord');
        Route::post('/games/{game}/discord/move', [ModController::class, 'moveToChannels'])->name('games.discord.move')->middleware('game.teams');
        Route::post('/games/{game}/discord/return', [ModController::class, 'returnFromChannels'])->name('games.discord.return')->middleware('game.teams');
        Route::post('/games/{game}/backups/{backup}/restore', [ModController::class, 'restoreBackup'])->name('games.backups.restore')->scopeBindings();
        Route::post('/titles', [ModController::class, 'storeTitle'])->name('titles.store');
        Route::post('/titles/{title}', [ModController::class, 'updateTitle'])->name('titles.update');
        Route::delete('/titles/{title}', [ModController::class, 'destroyTitle'])->name('titles.destroy');
    });

    // Admins
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [AdminController::class, 'index'])->name('index');
        Route::get('/users', [AdminController::class, 'users'])->name('users');
        Route::get('/teams', [AdminController::class, 'teams'])->name('teams');
        Route::get('/games', [AdminController::class, 'games'])->name('games');
        Route::get('/maps', [AdminController::class, 'maps'])->name('maps');
        Route::get('/discord', [AdminController::class, 'discord'])->name('discord');
        Route::get('/backups', [AdminController::class, 'backups'])->name('backups');
        Route::get('/badges', [AdminController::class, 'badges'])->name('badges');
        Route::post('/badges/{badge}', [AdminController::class, 'updateBadge'])->name('badges.update');
        Route::post('/badges/{badge}/codes', [AdminController::class, 'badgeCodes'])->name('badges.codes');
        Route::get('/seasons', [AdminController::class, 'seasons'])->name('seasons');
        Route::post('/seasons/{title}/reset', [AdminController::class, 'resetSeason'])->name('seasons.reset');
        Route::get('/site/{page}', [\App\Http\Controllers\SiteSettingsController::class, 'show'])->name('site')->whereIn('page', array_keys(\App\Support\Site::pages()));
        Route::post('/site/{page}', [\App\Http\Controllers\SiteSettingsController::class, 'update'])->name('site.update')->whereIn('page', array_keys(\App\Support\Site::pages()));
        Route::post('/site/{page}/reset', [\App\Http\Controllers\SiteSettingsController::class, 'reset'])->name('site.reset')->whereIn('page', array_keys(\App\Support\Site::pages()));
        Route::patch('/users', [AdminController::class, 'updateUsers'])->name('users.bulk');
        Route::get('/users/rows', [AdminController::class, 'userRows'])->name('users.rows');
        Route::post('/users/suspend', [AdminController::class, 'suspend'])->name('users.suspend');
        Route::post('/users/{user}/unsuspend', [AdminController::class, 'unsuspend'])->name('users.unsuspend');
        Route::get('/activity', [AdminController::class, 'activity'])->name('activity');
        Route::post('/maps', [AdminController::class, 'storeMap'])->name('maps.store');
        Route::post('/games/{game}/checkin', [AdminController::class, 'startCheckin'])->name('checkin.start')->middleware('game.teams');
        Route::post('/games/{game}/checkin/joined', [AdminController::class, 'markJoined'])->name('checkin.joined')->middleware('game.teams');
        Route::post('/games/{game}/checkin/buffer', [AdminController::class, 'addBuffer'])->name('checkin.buffer')->middleware('game.teams');
        Route::post('/games/{game}/checkin/cancel', [AdminController::class, 'cancelCheckin'])->name('checkin.cancel');
        Route::patch('/maps/{map}', [AdminController::class, 'updateMap'])->name('maps.update');
        Route::delete('/maps/{map}', [AdminController::class, 'destroyMap'])->name('maps.destroy');
    });
});

// Local testing only (APP_ENV=local and DEV_LOGIN=true): sign in as any player without SSO.
if (config('app.dev_login')) {
    Route::get('/dev/login', [\App\Http\Controllers\DevLoginController::class, 'index'])->name('dev.login');
    Route::post('/dev/login/{user}', [\App\Http\Controllers\DevLoginController::class, 'login'])->name('dev.login.as');
}
