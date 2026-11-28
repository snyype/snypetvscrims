<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Live game state for open pages (polled every 5s); also applies check-in deadlines.
Route::get('/game-state', \App\Http\Controllers\Api\GameStateController::class)
    ->middleware('throttle:60,1')
    ->name('api.game-state');
