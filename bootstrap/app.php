<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/');
        $middleware->redirectUsersTo('/');
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
            'game.teams' => \App\Http\Middleware\EnsureGameHasTeams::class, // toss, veto, scores… need the two teams
        ]);
        $middleware->web(append: [\App\Http\Middleware\ResolveCheckins::class, \App\Http\Middleware\KeepFlashForSoftRefresh::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
