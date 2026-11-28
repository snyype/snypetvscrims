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
        'teams' => Team::with(['players', 'captain'])->orderBy('id')->get(),
        'game' => Game::current()?->load(['gameTitle', 'streams', 'teamA', 'teamB', 'winner', 'vetoes.map']),
    ]);
})->name('home');

Route::get('/games/{title:slug}', [TitleController::class, 'show'])->name('titles.show');
Route::get('/games/{title:slug}/history', [TitleController::class, 'history'])->name('titles.history');
Route::get('/matches/{game}', [\App\Http\Controllers\MatchController::class, 'show'])->name('matches.show');

Route::middleware('guest')->group(function () {
    Route::get('/auth/brass', [BrassSsoController::class, 'redirect'])->name('sso.redirect');
    Route::get('/callback', [BrassSsoController::class, 'callback'])->name('sso.callback');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [BrassSsoController::class, 'logout'])->name('logout');

    // Players: logged in + on a team
    Route::middleware('role:player')->group(function () {
        Route::get('/game', [GameController::class, 'show'])->name('game');
        Route::get('/game/live', [GameController::class, 'live'])->name('game.live');
        Route::post('/game/{game}/veto', [GameController::class, 'veto'])->name('game.veto');
        Route::patch('/game/team', [GameController::class, 'renameTeam'])->name('game.team.rename');
    });

    // Moderators + admins
    Route::middleware('role:staff')->prefix('mod')->name('mod.')->group(function () {
        Route::get('/', [ModController::class, 'index'])->name('index');
        Route::post('/games', [ModController::class, 'storeGame'])->name('games.store');
        Route::get('/games/{game}', [ModController::class, 'show'])->name('games.show');
        Route::delete('/games/{game}', [ModController::class, 'destroyGame'])->name('games.destroy');
        Route::post('/games/{game}/toss', [ModController::class, 'toss'])->name('games.toss');
        Route::post('/games/{game}/starter', [ModController::class, 'setStarter'])->name('games.starter');
        Route::post('/games/{game}/veto/start', [ModController::class, 'startVeto'])->name('games.veto.start');
        Route::post('/games/{game}/veto', [ModController::class, 'veto'])->name('games.veto');
        Route::post('/games/{game}/veto/random', [ModController::class, 'randomVeto'])->name('games.veto.random');
        Route::post('/games/{game}/veto/reset', [ModController::class, 'resetVeto'])->name('games.veto.reset');
        Route::post('/games/{game}/map', [ModController::class, 'setMap'])->name('games.map');
        Route::post('/games/{game}/scores', [ModController::class, 'updateScores'])->name('games.scores');
        Route::post('/games/{game}/winner', [ModController::class, 'setWinner'])->name('games.winner');
        Route::patch('/teams/{team}', [ModController::class, 'updateTeam'])->name('teams.update');
        Route::post('/games/{game}/title', [ModController::class, 'assignTitle'])->name('games.title');
        Route::post('/games/{game}/schedule', [ModController::class, 'schedule'])->name('games.schedule');
        Route::post('/games/{game}/restart', [ModController::class, 'restart'])->name('games.restart');
        Route::post('/games/{game}/discord', [ModController::class, 'setDiscordGuild'])->name('games.discord');
        Route::post('/games/{game}/discord/move', [ModController::class, 'moveToChannels'])->name('games.discord.move');
        Route::post('/games/{game}/discord/return', [ModController::class, 'returnFromChannels'])->name('games.discord.return');
        Route::post('/games/{game}/backups/{backup}/restore', [ModController::class, 'restoreBackup'])->name('games.backups.restore')->scopeBindings();
        Route::post('/titles', [ModController::class, 'storeTitle'])->name('titles.store');
        Route::post('/titles/{title}', [ModController::class, 'updateTitle'])->name('titles.update');
        Route::delete('/titles/{title}', [ModController::class, 'destroyTitle'])->name('titles.destroy');
    });

    // Admins
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [AdminController::class, 'index'])->name('index');
        Route::patch('/users', [AdminController::class, 'updateUsers'])->name('users.bulk');
        Route::get('/users/rows', [AdminController::class, 'userRows'])->name('users.rows');
        Route::post('/maps', [AdminController::class, 'storeMap'])->name('maps.store');
        Route::post('/games/{game}/streams', [AdminController::class, 'storeStream'])->name('streams.store');
        Route::post('/games/{game}/checkin', [AdminController::class, 'startCheckin'])->name('checkin.start');
        Route::post('/games/{game}/checkin/joined', [AdminController::class, 'markJoined'])->name('checkin.joined');
        Route::post('/games/{game}/checkin/buffer', [AdminController::class, 'addBuffer'])->name('checkin.buffer');
        Route::post('/games/{game}/checkin/cancel', [AdminController::class, 'cancelCheckin'])->name('checkin.cancel');
        Route::delete('/streams/{stream}', [AdminController::class, 'destroyStream'])->name('streams.destroy');
        Route::patch('/maps/{map}', [AdminController::class, 'updateMap'])->name('maps.update');
        Route::delete('/maps/{map}', [AdminController::class, 'destroyMap'])->name('maps.destroy');
    });
});
