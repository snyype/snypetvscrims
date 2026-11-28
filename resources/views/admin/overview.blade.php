@extends('layouts.admin')

@section('title', 'Admin')
@section('admin-title', 'Overview')
@section('admin-lede', 'Everything at a glance. Pick a section from the menu to manage it.')

@section('admin')
        <section class="stat-tiles" aria-label="Numbers">
            <a class="stat-tile" href="{{ route('admin.users') }}"><span>Users</span><b>{{ $counts['users'] }}</b><small>{{ $counts['users'] - $counts['drafted'] }} not in next game</small></a>
            <a class="stat-tile" href="{{ route('admin.teams') }}"><span>In next game</span><b>{{ $counts['drafted'] }}</b></a>
            <a class="stat-tile" href="{{ route('admin.users') }}"><span>Staff</span><b>{{ $counts['staff'] }}</b><small>mods &amp; admins</small></a>
            <a class="stat-tile" href="{{ route('mod.index') }}"><span>Upcoming</span><b>{{ $counts['upcoming'] }}</b><small>games</small></a>
            <a class="stat-tile" href="{{ route('mod.index') }}"><span>Played</span><b>{{ $counts['played'] }}</b><small>games</small></a>
        </section>

        <div class="panel">
            <h2>Not in the next game <small>newest sign-ups</small></h2>
            @if ($undrafted->isEmpty())
                <p class="hint">Everyone who signed up is on a team in the next game.</p>
            @else
                <ul class="mini-roster">
                    @foreach ($undrafted as $u)
                        <li>{{ $u->name }} <span class="hint">· joined {{ $u->created_at?->diffForHumans() }}</span></li>
                    @endforeach
                </ul>
                @if ($game)<a href="{{ route('mod.games.show', $game) }}#teams" class="btn btn-primary btn-xs" style="margin-top:12px">Drag them into teams</a>@endif
            @endif
        </div>

        @if ($needsTeams->isNotEmpty())
            <div class="panel needs-teams">
                <h2>⚠️ Games waiting for teams <small>{{ $needsTeams->count() }}</small></h2>
                @foreach ($needsTeams as $g)
                    <div class="form-row" style="justify-content:space-between">
                        <span><b>{{ $g->title }}</b> <span class="hint">· created {{ $g->created_at?->diffForHumans() }}</span></span>
                        <a href="{{ route('mod.games.show', $g) }}#teams" class="btn btn-primary btn-xs">Create teams</a>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($game)
            <h2 class="overview-sub">Teams in <b>{{ $game->title }}</b> <a href="{{ route('mod.games.show', $game) }}#teams">Edit teams →</a></h2>
        @endif
        <div class="grid-2">
            @foreach ($teams as $team)
                <a class="panel team-glance" href="{{ route('mod.games.show', $game) }}#teams" style="border-color: {{ $team->color }}55">
                    <span class="side-chip {{ $team->side }}">{{ $team->sideLabel() }}</span>
                    <h2 style="color: {{ $team->color }}; margin-top:10px">{{ $team->name }} <small>{{ $team->players_count }} {{ Str::plural('player', $team->players_count) }}</small></h2>
                    <p class="hint">Captain: <b style="color:var(--ink)">{{ $team->captain?->name ?? 'none yet' }}</b></p>
                </a>
            @endforeach
        </div>

        <div class="panel">
            <h2>Recent games</h2>
            @if ($recentGames->isEmpty())
                <p class="hint">No games yet. <a href="{{ route('mod.index') }}" style="color:var(--cyan)">Create one on the Mod desk →</a></p>
            @else
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th>Title</th><th>Game</th><th>Status</th><th>Winner</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($recentGames as $g)
                                <tr>
                                    <td class="clip"><b title="{{ $g->title }}">{{ $g->title }}</b></td>
                                    <td>@include('partials.title-badge', ['t' => $g->gameTitle])</td>
                                    <td><span class="tag {{ $g->status }}">{{ $g->statusLabel() }}</span></td>
                                    <td>{{ $g->winner?->name ?? '—' }}</td>
                                    <td style="white-space:nowrap"><a href="{{ route('mod.games.show', $g) }}" class="btn btn-primary btn-xs">Manage</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
@endsection
