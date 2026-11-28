<?php

namespace App\Http\Controllers;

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
            'maps' => Map::orderByDesc('is_active')->orderBy('name')->get(),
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

    public function storeMap(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('maps', 'name')],
            'image_url' => ['nullable', 'url', 'max:500'],
        ]);

        Map::create($data + ['is_active' => true]);

        return back()->with('status', "Added {$data['name']} to the map pool.");
    }

    public function updateMap(Request $request, Map $map): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('maps', 'name')->ignore($map->id)],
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
