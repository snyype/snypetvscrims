@extends('layouts.app')

@section('title', 'Admin')

@section('content')
<div class="wrap page">
    <div class="page-head">
        <h1><span class="script">Admin</span><span class="block">Control room</span></h1>
        <p>Draft registered players onto teams, hand out moderator and admin rights, and manage the map pool. Captains, games and scores live in <a href="{{ route('mod.index') }}" style="color:var(--cyan);font-weight:700">/mod</a>.</p>
    </div>

    <div class="stack">
        {{-- Teams summary --}}
        <div class="grid-2">
            @foreach ($teams as $team)
                <div class="panel" style="border-color: {{ $team->color }}55">
                    <h2 style="color: {{ $team->color }}">{{ $team->name }} <small>{{ $team->players_count }} {{ Str::plural('player', $team->players_count) }}</small></h2>
                    <p class="hint">Captain: <b style="color:var(--ink)">{{ $team->captain?->name ?? 'none yet' }}</b> — set it in <a href="{{ route('mod.index') }}#captains" style="color:var(--cyan)">/mod</a>.</p>
                </div>
            @endforeach
        </div>

        {{-- Users --}}
        <div class="panel">
            <h2>Registered users <small>{{ $users->count() }} total</small></h2>
            @if ($users->isEmpty())
                <p class="hint">Nobody has registered yet. Users appear here after their first sign-in.</p>
            @else
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr>
                                <th>Player</th>
                                <th>Team</th>
                                <th>Moderator</th>
                                <th>Admin</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($users as $u)
                                <tr>
                                    <td>
                                        <form id="u{{ $u->id }}" method="POST" action="{{ route('admin.users.update', $u) }}">@csrf @method('PATCH')</form>
                                        <div class="who">
                                            @if ($u->avatar)
                                                <img src="{{ $u->avatar }}" alt="" referrerpolicy="no-referrer">
                                            @else
                                                <div class="initial">{{ strtoupper(mb_substr($u->name, 0, 1)) }}</div>
                                            @endif
                                            <div>
                                                {{ $u->name }}
                                                @if ($u->is_admin) <span class="tag admin">Admin</span> @endif
                                                @if ($u->is_moderator) <span class="tag mod">Mod</span> @endif
                                                @if ($u->team?->captain_id === $u->id) <span class="tag cap">Captain</span> @endif
                                                <small>{{ $u->email ?? 'no email' }} · joined {{ $u->created_at->format('M j') }}</small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <select name="team_id" form="u{{ $u->id }}" aria-label="Team for {{ $u->name }}">
                                            <option value="">— No team —</option>
                                            @foreach ($teams as $team)
                                                <option value="{{ $team->id }}" @selected($u->team_id === $team->id)>{{ $team->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <input type="hidden" name="is_moderator" value="0" form="u{{ $u->id }}">
                                        <label class="check"><input type="checkbox" name="is_moderator" value="1" form="u{{ $u->id }}" @checked($u->is_moderator)> Mod</label>
                                    </td>
                                    <td>
                                        <input type="hidden" name="is_admin" value="0" form="u{{ $u->id }}">
                                        <label class="check">
                                            <input type="checkbox" name="is_admin" value="1" form="u{{ $u->id }}" @checked($u->is_admin) @disabled(auth()->id() === $u->id)>
                                            Admin
                                        </label>
                                    </td>
                                    <td><button type="submit" form="u{{ $u->id }}" class="btn btn-primary btn-xs">Save</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Maps --}}
        <div class="panel">
            <h2>Map pool <small>{{ $maps->where('is_active', true)->count() }} active · used for veto</small></h2>

            <form method="POST" action="{{ route('admin.maps.store') }}" class="form-row" style="margin-bottom: 18px">
                @csrf
                <input type="text" name="name" placeholder="Map name (e.g. Overpass)" required maxlength="60" value="{{ old('name') }}">
                <input type="url" name="image_url" placeholder="Image URL (optional)" maxlength="500" value="{{ old('image_url') }}">
                <button class="btn btn-cyan btn-xs" type="submit">+ Add map</button>
            </form>

            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr><th>Map</th><th>Image URL</th><th>Active</th><th></th></tr>
                    </thead>
                    <tbody>
                        @forelse ($maps as $map)
                            <tr>
                                <td>
                                    <form id="m{{ $map->id }}" method="POST" action="{{ route('admin.maps.update', $map) }}">@csrf @method('PATCH')</form>
                                    <input type="text" name="name" value="{{ $map->name }}" form="m{{ $map->id }}" required maxlength="60" aria-label="Map name">
                                </td>
                                <td><input type="url" name="image_url" value="{{ $map->image_url }}" form="m{{ $map->id }}" placeholder="https://…" maxlength="500" aria-label="Image URL" style="width:100%;min-width:180px"></td>
                                <td>
                                    <input type="hidden" name="is_active" value="0" form="m{{ $map->id }}">
                                    <label class="check"><input type="checkbox" name="is_active" value="1" form="m{{ $map->id }}" @checked($map->is_active)> In pool</label>
                                </td>
                                <td style="white-space:nowrap">
                                    <button type="submit" form="m{{ $map->id }}" class="btn btn-primary btn-xs">Save</button>
                                    <form method="POST" action="{{ route('admin.maps.destroy', $map) }}" class="inline" onsubmit="return confirm('Delete {{ $map->name }}? It will also disappear from past vetoes.')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-xs">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="hint">No maps yet — add one above.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
