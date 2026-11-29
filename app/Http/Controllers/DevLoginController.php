<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Local testing only: sign in as any user without going through SSO.
 * The routes exist only when config('app.dev_login') is true (APP_ENV=local and DEV_LOGIN=true).
 */
class DevLoginController extends Controller
{
    public function index(): View
    {
        abort_unless(config('app.dev_login'), 404);

        return view('dev.login', [
            'users' => User::orderByDesc('is_admin')->orderByDesc('is_moderator')->orderBy('name')->get(),
        ]);
    }

    public function login(Request $request, User $user): RedirectResponse
    {
        abort_unless(config('app.dev_login'), 404);

        Auth::login($user);
        $request->session()->regenerate();

        $to = $user->team_id ? route('game.lobby') : ($user->isStaff() ? route('mod.index') : route('home'));

        return redirect($to)->with('status', "Signed in as {$user->name} (local testing).");
    }
}
