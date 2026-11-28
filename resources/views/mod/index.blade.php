@extends('layouts.app')

@section('title', 'Mod')

@section('content')
<div class="wrap page">
    <div class="page-head">
        <h1><span class="script">Mod</span><span class="block">Match desk</span></h1>
        <p>Add game titles, host matches, run the toss and map veto, record scores and pick winners.</p>
    </div>

    <div class="stack">
        <div class="grid-2">
            <div class="panel">
                <h2>New game</h2>
                <form method="POST" action="{{ route('mod.games.store') }}" class="form-row">
                    @csrf
                    <input type="text" name="title" placeholder="e.g. Scrim night #1" required maxlength="100" value="{{ old('title', 'Scrim night #'.($games->count() + 1)) }}">
                    <select name="game_title_id" aria-label="Game" required>
                        @foreach ($titles as $t)
                            <option value="{{ $t->id }}" @selected(old('game_title_id') == $t->id)>{{ $t->name }} ({{ $t->maps_count }} maps)</option>
                        @endforeach
                    </select>
                    <select name="best_of" aria-label="Format">
                        <option value="1">BO1</option>
                        <option value="3">BO3</option>
                    </select>
                    @if ($discordGuilds)
                        <select name="discord_guild" aria-label="Discord server">
                            <option value="">Discord server…</option>
                            @foreach ($discordGuilds as $key => $g)
                                <option value="{{ $key }}" @selected(old('discord_guild') === $key)>{{ $g['label'] }}</option>
                            @endforeach
                        </select>
                    @endif
                    <input type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}" aria-label="Start time ({{ config('app.timezone') }})" title="Start time ({{ config('app.timezone') }}, optional)">
                    <button type="submit" class="btn btn-primary btn-xs">Create</button>
                </form>
                <p class="hint" style="margin-top:12px">{{ $teams->pluck('name')->join(' vs ') }}. BO1: teams ban until one map is left. BO3: ban, ban, pick, pick, then ban down to a decider.</p>
            </div>

            <div class="panel" id="captains">
                <h2>Teams &amp; captains</h2>
                @foreach ($teams as $team)
                    <form method="POST" action="{{ route('mod.teams.update', $team) }}" class="team-edit {{ $team->side }}">
                        @csrf @method('PATCH')
                        <span class="side-chip {{ $team->side }}">{{ $team->sideLabel() }}</span>
                        <div class="form-row">
                            <input type="text" name="name" value="{{ old('name', $team->name) }}" required maxlength="40" aria-label="{{ $team->sideLabel() }} name" placeholder="Team name">
                            <select name="captain_id" aria-label="Captain for {{ $team->sideLabel() }}">
                                <option value="">— No captain —</option>
                                @foreach ($team->players as $p)
                                    <option value="{{ $p->id }}" @selected($team->captain_id === $p->id)>{{ $p->name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-xs {{ $team->side === 'red' ? 'btn-red' : 'btn-blue' }}">Save</button>
                        </div>
                        @if ($team->players->isEmpty())
                            <p class="hint" style="margin-top:6px">No players yet — draft some in /admin to pick a captain.</p>
                        @endif
                    </form>
                @endforeach
                <p class="hint">Captains must be on the team. They can rename their team and ban/pick maps on <b>/game</b>.</p>
            </div>
        </div>

        <div class="panel" id="titles">
            <h2>Game titles <small>the games matches can be hosted in</small></h2>
            <div class="titles">
                @foreach ($titles as $t)
                    <div class="title-card" style="--tc: {{ $t->color }}">
                        <div class="head">
                            @if ($t->iconUrl())
                                <img src="{{ $t->iconUrl() }}" alt="">
                            @else
                                <span class="title-fallback" style="--tc: {{ $t->color }}">{{ mb_substr($t->short, 0, 1) }}</span>
                            @endif
                            <div>
                                <b>{{ $t->name }}</b>
                                <small>{{ $t->short }} · {{ $t->maps_count }} {{ Str::plural('map', $t->maps_count) }} · {{ $t->games_count }} hosted{{ $t->is_default ? ' · built-in' : '' }}</small>
                            </div>
                        </div>
                        <details>
                            <summary>Edit</summary>
                            <form method="POST" action="{{ route('mod.titles.update', $t) }}" enctype="multipart/form-data" class="stack" style="gap:10px">
                                @csrf
                                <div class="form-row">
                                    <input type="text" name="name" value="{{ $t->name }}" required maxlength="60" aria-label="Name">
                                    <input type="text" name="short" value="{{ $t->short }}" required maxlength="12" aria-label="Short name" style="flex:0 0 80px">
                                    <input type="color" name="color" value="{{ $t->color }}" aria-label="Color">
                                </div>
                                <label class="check">Icon <input type="file" name="icon" accept="image/png,image/jpeg,image/webp,image/gif"></label>
                                <div class="form-row">
                                    <button type="submit" class="btn btn-primary btn-xs">Save</button>
                                </div>
                            </form>
                            @unless ($t->is_default)
                                <form method="POST" action="{{ route('mod.titles.destroy', $t) }}" onsubmit="return confirm('Delete {{ $t->name }} and all its maps?')" style="margin-top:8px">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-xs">Delete</button>
                                </form>
                            @endunless
                        </details>
                    </div>
                @endforeach
            </div>

            <h3>Add a game</h3>
            <form method="POST" action="{{ route('mod.titles.store') }}" enctype="multipart/form-data" class="form-row">
                @csrf
                <input type="text" name="name" placeholder="Name (e.g. Rainbow Six Siege)" required maxlength="60" value="{{ old('name') }}">
                <input type="text" name="short" placeholder="Short (R6)" required maxlength="12" value="{{ old('short') }}" style="flex:0 0 110px">
                <input type="color" name="color" value="{{ old('color', '#ff2e88') }}" aria-label="Color">
                <input type="file" name="icon" accept="image/png,image/jpeg,image/webp,image/gif" aria-label="Icon">
                <button type="submit" class="btn btn-cyan btn-xs">+ Add game</button>
            </form>
            <p class="hint" style="margin-top:8px">Icon: PNG, JPG, WebP or GIF up to 1 MB. Maps for each game are managed in /admin.</p>
        </div>

        <div class="panel">
            <h2>Games</h2>
            @if ($games->isEmpty())
                <p class="hint">No games yet — create one above.</p>
            @else
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th>#</th><th>Title</th><th>Game</th><th>Format</th><th>Status</th><th>Winner</th><th>Starts</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($games as $g)
                                <tr>
                                    <td>{{ $g->id }}</td>
                                    <td class="clip"><b title="{{ $g->title }}">{{ $g->title }}</b></td>
                                    <td>@include('partials.title-badge', ['t' => $g->gameTitle])</td>
                                    <td>BO{{ $g->best_of }}</td>
                                    <td><span class="tag {{ $g->status }}">{{ $g->statusLabel() }}</span></td>
                                    <td>{{ $g->winner?->name ?? '—' }}</td>
                                    <td style="white-space:nowrap">{{ $g->scheduled_at?->format('M j, g:i A') ?? '—' }}</td>
                                    <td style="white-space:nowrap"><a href="{{ route('mod.games.show', $g) }}" class="btn btn-primary btn-xs">Manage</a> <a href="{{ route('matches.show', $g) }}" class="btn btn-ghost btn-xs">View</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
