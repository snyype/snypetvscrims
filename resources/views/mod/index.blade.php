@extends('layouts.app')

@section('title', 'Mod')

@section('content')
<div class="wrap page">
    <div class="page-head">
        <h1><span class="script">Mod</span><span class="block">Match desk</span></h1>
        <p>Add game titles, host matches, run the toss and map veto, record scores and pick winners.</p>
    </div>

    <div class="stack">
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
                <ol class="flow-steps">
                    <li><b>Create the game</b> here.</li>
                    <li><b>Create its two teams</b> on the game page (or copy the last game's).</li>
                    <li><b>Drag players</b> into each team and pick captains.</li>
                    <li>Run the toss, the map veto, then record scores.</li>
                </ol>
                <p class="hint" style="margin-top:8px">BO1: teams ban until one map is left. BO3: ban, ban, pick, pick, then ban down to a decider.</p>
        </div>

        <div class="panel" id="titles">
            <h2>Game titles <small>the games matches can be hosted in</small></h2>
            @include('partials.manage.titles')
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
                                    <td>
                                        @if ($g->hasTeams())
                                            <span class="tag {{ $g->status }}">{{ $g->statusLabel() }}</span>
                                        @else
                                            <span class="tag live">Needs teams</span>
                                        @endif
                                    </td>
                                    <td>{{ $g->winner?->name ?? '—' }}</td>
                                    <td style="white-space:nowrap">{{ $g->scheduled_at?->format('M j, g:i A') ?? '—' }}</td>
                                    <td style="white-space:nowrap"><a href="{{ route('mod.games.show', $g) }}{{ $g->hasTeams() ? '' : '#teams' }}" class="btn btn-primary btn-xs">{{ $g->hasTeams() ? 'Manage' : 'Create teams' }}</a>@if ($g->hasTeams()) <a href="{{ route('matches.show', $g) }}" class="btn btn-ghost btn-xs">View</a>@endif</td>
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
