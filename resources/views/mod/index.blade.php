@extends('layouts.app')

@section('title', 'Mod')

@section('content')
<div class="wrap page">
    <div class="page-head">
        <h1><span class="script">Mod</span><span class="block">Match desk</span></h1>
        <p>Create games, run the toss and map veto, record scores and pick winners. {{ $mapCount }} maps in the active pool.</p>
    </div>

    <div class="stack">
        <div class="grid-2">
            <div class="panel">
                <h2>New game</h2>
                <form method="POST" action="{{ route('mod.games.store') }}" class="form-row">
                    @csrf
                    <input type="text" name="title" placeholder="e.g. Scrim night #1" required maxlength="100" value="{{ old('title', 'Scrim night #'.($games->count() + 1)) }}">
                    <select name="best_of" aria-label="Format">
                        <option value="1">BO1</option>
                        <option value="3">BO3</option>
                    </select>
                    <button type="submit" class="btn btn-primary btn-xs">Create</button>
                </form>
                <p class="hint" style="margin-top:12px">Team Ashimpo vs Team Mercyless. BO1: teams ban until one map is left. BO3: ban, ban, pick, pick, then ban down to a decider.</p>
            </div>

            <div class="panel" id="captains">
                <h2>Captains</h2>
                @foreach ($teams as $team)
                    <form method="POST" action="{{ route('mod.teams.captain', $team) }}" class="form-row" style="margin-bottom:10px">
                        @csrf
                        <b style="min-width:140px;color:{{ $team->color }}">{{ $team->name }}</b>
                        <select name="captain_id" aria-label="Captain for {{ $team->name }}" @disabled($team->players->isEmpty())>
                            <option value="">— No captain —</option>
                            @foreach ($team->players as $p)
                                <option value="{{ $p->id }}" @selected($team->captain_id === $p->id)>{{ $p->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-cyan btn-xs" @disabled($team->players->isEmpty())>Set</button>
                    </form>
                @endforeach
                <p class="hint">Captains must be on the team. They ban/pick maps on <b>/game</b>.</p>
            </div>
        </div>

        <div class="panel">
            <h2>Games</h2>
            @if ($games->isEmpty())
                <p class="hint">No games yet — create one above.</p>
            @else
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th>#</th><th>Title</th><th>Format</th><th>Status</th><th>Winner</th><th>Created</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($games as $g)
                                <tr>
                                    <td>{{ $g->id }}</td>
                                    <td><b>{{ $g->title }}</b></td>
                                    <td>BO{{ $g->best_of }}</td>
                                    <td><span class="tag {{ $g->status }}">{{ $g->statusLabel() }}</span></td>
                                    <td>{{ $g->winner?->name ?? '—' }}</td>
                                    <td>{{ $g->created_at->format('M j, H:i') }}</td>
                                    <td><a href="{{ route('mod.games.show', $g) }}" class="btn btn-primary btn-xs">Manage</a></td>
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
