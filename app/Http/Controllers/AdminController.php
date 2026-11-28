<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameStream;
use App\Models\GameTitle;
use App\Models\Map;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(): View
    {
        return view('admin.index', [
            'users' => User::with('team')->orderByDesc('is_admin')->orderByDesc('is_moderator')->orderBy('name')->get(),
            'teams' => Team::withCount('players')->with('captain')->get(),
            'titles' => GameTitle::with(['maps' => fn ($q) => $q->orderByDesc('is_active')->orderBy('name')])->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')],
            'is_moderator' => ['sometimes', 'boolean'],
            'is_admin' => ['sometimes', 'boolean'],
        ]);

        $isSelf = $request->user()->is($user);

        $user->team_id = $data['team_id'] ?? null;
        $user->is_moderator = $request->boolean('is_moderator');
        // An admin can't strip their own admin rights (avoids locking everyone out).
        $user->is_admin = $isSelf ? true : $request->boolean('is_admin');
        $user->save();

        // A captain who leaves their team stops being its captain.
        Team::where('captain_id', $user->id)->where('id', '!=', $user->team_id ?? 0)->update(['captain_id' => null]);

        return back()->with('status', "Saved {$user->name}.");
    }

    /* ---------- Where a hosted game is streamed ---------- */

    public function storeStream(Request $request, Game $game): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'url:http,https', 'max:500'],
            'label' => ['nullable', 'string', 'max:60'],
        ]);

        if ($game->streams()->count() >= 8) {
            return back()->with('error', 'A game can have at most 8 stream links.');
        }

        $stream = $game->streams()->create([
            'url' => $data['url'],
            'label' => $data['label'] ?? null,
            'platform' => GameStream::detectPlatform($data['url']),
        ]);

        return back()->with('status', "Added {$stream->platformName()} stream.");
    }

    public function destroyStream(GameStream $stream): RedirectResponse
    {
        $stream->delete();

        return back()->with('status', 'Stream link removed.');
    }

    public function storeMap(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'game_title_id' => ['required', Rule::exists('game_titles', 'id')],
            'name' => ['required', 'string', 'max:60', Rule::unique('maps', 'name')->where('game_title_id', $request->input('game_title_id'))],
            'image_url' => ['nullable', 'url', 'max:500'],
        ]);

        $map = Map::create($data + ['is_active' => true]);

        return back()->with('status', "Added {$map->name} to the {$map->gameTitle->name} map pool.");
    }

    public function updateMap(Request $request, Map $map): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('maps', 'name')->where('game_title_id', $map->game_title_id)->ignore($map->id)],
            'image_url' => ['nullable', 'url', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $map->update([
            'name' => $data['name'],
            'image_url' => $data['image_url'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('status', "Updated {$map->name}.");
    }

    public function destroyMap(Map $map): RedirectResponse
    {
        $name = $map->name;
        $map->delete();

        return back()->with('status', "Deleted {$name}.");
    }
}
