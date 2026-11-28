<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * OpenID Connect login against accounts.brassdev.com
 * (authorization code flow + PKCE S256, client_secret_post).
 */
class BrassSsoController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $config = config('services.brass');

        if (blank($config['base_url']) || blank($config['client_id']) || blank($config['client_secret']) || blank($config['redirect'])) {
            return redirect()->route('home')->with('sso_disabled', true);
        }

        $state = Str::random(40);
        $nonce = Str::random(40);
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $request->session()->put('brass_sso', compact('state', 'nonce', 'verifier'));

        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $config['client_id'],
            'redirect_uri' => $config['redirect'],
            'scope' => $config['scopes'],
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);

        return redirect()->away(rtrim($config['base_url'], '/').'/oidc/authorize?'.$query);
    }

    public function callback(Request $request): RedirectResponse
    {
        $config = config('services.brass');
        $pending = $request->session()->pull('brass_sso');

        if ($request->filled('error')) {
            // Never echo provider text from the URL: anyone could craft a link that shows their own message here.
            Log::info('Brass SSO sign-in returned an error', [
                'error' => (string) $request->query('error'),
                'description' => (string) $request->query('error_description'),
            ]);

            return redirect()->route('home')->with('error', 'Sign-in was cancelled. Please try again.');
        }

        if (! $pending || ! hash_equals($pending['state'], (string) $request->query('state')) || ! $request->filled('code')) {
            return redirect()->route('home')->with('error', 'Sign-in session expired. Please try again.');
        }

        $token = $this->http()->asForm()->post(rtrim($config['base_url'], '/').'/oidc/token', [
            'grant_type' => 'authorization_code',
            'code' => $request->query('code'),
            'redirect_uri' => $config['redirect'],
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'code_verifier' => $pending['verifier'],
        ]);

        if ($token->failed() || blank($token->json('access_token'))) {
            Log::warning('Brass SSO token exchange failed', ['status' => $token->status(), 'body' => $token->body()]);

            return redirect()->route('home')->with('error', 'Could not complete sign-in with snYpe Auth.');
        }

        $info = $this->http()->withToken($token->json('access_token'))
            ->get(rtrim($config['base_url'], '/').'/oidc/userinfo');

        if ($info->failed() || blank($info->json('sub'))) {
            Log::warning('Brass SSO userinfo failed', ['status' => $info->status(), 'body' => $info->body()]);

            return redirect()->route('home')->with('error', 'Could not load your profile from snYpe Auth.');
        }

        $claims = $info->json();

        $user = User::firstOrNew(['sso_sub' => $claims['sub']]);
        $user->fill([
            'name' => $claims['name'] ?? $user->name ?? 'Player',
            'email' => $claims['email'] ?? $user->email,
            'avatar' => $claims['picture'] ?? $user->avatar,
            'email_verified_at' => ($claims['email_verified'] ?? false) ? ($user->email_verified_at ?? now()) : $user->email_verified_at,
        ]);
        // Discord user id from a Discord avatar URL; keep a manually entered one if the avatar has none.
        $user->discord_id = \App\Services\Discord::idFromAvatar($user->avatar) ?? $user->discord_id;
        $user->registered_as_player_at ??= now();
        $user->save();

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->route('home')->with('status', "You're in, {$user->name}. Welcome to the lobby.");
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    private function http(): PendingRequest
    {
        // The SSO host sits behind a bot check that challenges clients without a browser-like UA.
        return Http::timeout(15)->acceptJson()->withUserAgent('Mozilla/5.0 (compatible; ScrimsApp/1.0)');
    }
}
