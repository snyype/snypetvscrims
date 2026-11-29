<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/** Account menu → Settings: the signed-in player's own page (redeem codes, their badges). */
class SettingsController extends Controller
{
    public function show(Request $request): View
    {
        return view('settings.show', ['me' => $request->user()->load('badges')]);
    }
}
