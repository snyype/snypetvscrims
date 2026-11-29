{{-- Live part of /game, re-rendered every 3s by GET /game/live. --}}
<div class="page-head">
    <h1><span class="script">Game day</span><span @class(['block', 'long' => mb_strlen($user->team->name) > 22])>{{ $user->team->name }}</span></h1>
    <p>
        <span class="side-chip {{ $user->team->side }}">{{ $user->team->sideLabel() }}</span>
        You're on <b style="color: {{ $user->team->color }}">{{ $user->team->name }}</b>{{ $user->isCaptain() ? ' — you are the captain, so you make the bans and picks.' : '.' }}
        This page updates by itself.
    </p>
</div>

@if ($user->isCaptain())
    <form method="POST" action="{{ route('game.team.rename') }}" class="panel team-edit {{ $user->team->side }}" style="margin-bottom:20px">
        @csrf @method('PATCH')
        <h2>Captain: team name <small>everyone sees this on the homepage</small></h2>
        <div class="form-row">
            <input type="text" name="name" value="{{ old('name', $user->team->name) }}" required maxlength="40" aria-label="Team name">
            <button type="submit" class="btn btn-xs {{ $user->team->side === 'red' ? 'btn-red' : 'btn-blue' }}">Rename team</button>
        </div>
    </form>
@endif

@if ($game && $game->checkinOpen() && $user->team)
    @php
        $myTeam = $user->team;
        $canCheckIn = ! $myTeam->captain_id || $myTeam->captain_id === $user->id;
        $otherTeam = $myTeam->id === $game->team_a_id ? $game->teamB : $game->teamA;
    @endphp
    <div @class(['panel', 'ready-panel', 'in' => $game->hasJoined($myTeam->id)])>
        <div>
            <h2>🚦 Check-in is open</h2>
            <p class="hint">
                @if ($game->hasJoined($myTeam->id))
                    <b style="color: {{ $myTeam->color }}">{{ $myTeam->name }}</b> is checked in.
                    {{ $game->hasJoined($otherTeam->id) ? '' : 'Waiting for '.$otherTeam->name.'…' }}
                @else
                    Join the server, then check your team in before the time runs out — a team that doesn't show up is disqualified.
                @endif
            </p>
        </div>
        <div class="ready-side">
            <span class="ci-timer big" data-deadline="{{ $game->checkin_deadline->toIso8601String() }}">{{ max(0, now()->diffInSeconds($game->checkin_deadline, false)) }}s</span>
            @if (! $game->hasJoined($myTeam->id))
                @if ($canCheckIn)
                    <form method="POST" action="{{ route('game.ready', $game) }}">
                        @csrf
                        <button type="submit" class="btn btn-primary">✅ We're ready</button>
                    </form>
                @else
                    <span class="hint">Your captain <b>{{ $myTeam->captain?->name }}</b> checks the team in.</span>
                @endif
            @else
                <span class="tag finished">✓ Ready</span>
            @endif
        </div>
    </div>
@endif

@if (! $game)
    <div class="panel">
        <h2>No game yet</h2>
        <p class="hint">A moderator hasn't set up a game. Stay tuned on Discord.</p>
    </div>
@else
    @php
        $wins = $game->mapWins();
        $stepTeam = $step ? ($step['team_id'] === $game->team_a_id ? $game->teamA : $game->teamB) : null;
    @endphp
    <div class="stack">
        <div class="game-card">
            <div class="top">
                <span class="title">{{ $game->title }}</span>
                <span class="form-row">@include('partials.title-badge', ['t' => $game->gameTitle, 'full' => true])<span class="tag">BO{{ $game->best_of }}</span><span class="tag {{ $game->status }}">{{ $game->statusLabel() }}</span></span>
            </div>
            <div class="scoreline">
                <span class="t" style="color: {{ $game->teamA->color }}">{{ $game->teamA->name }}</span>
                <span class="s">{{ $wins[$game->team_a_id] }} : {{ $wins[$game->team_b_id] }}</span>
                <span class="t" style="color: {{ $game->teamB->color }}">{{ $game->teamB->name }}</span>
            </div>
            @if ($game->tossWinner)
                <p class="coin" style="text-align:center" data-toss-winner="{{ $game->toss_winner_id === $game->team_a_id ? 'a' : 'b' }}" @include('partials.coin-data')>🪙 <b>{{ $game->tossWinner->name }}</b> won the toss · <b>{{ $game->vetoStarter?->name }}</b> bans first</p>
            @endif
            @if ($game->winner && ! $game->wonByForfeit())
                <p style="text-align:center; font-weight:800; font-size:18px">🏆 {{ $game->winner->name }} wins</p>
            @endif
            @include('partials.game-meta', ['game' => $game])
        </div>

        @if ($game->status === 'setup')
            <div class="panel">
                <h2>Waiting for the moderator</h2>
                <p class="hint">The toss and pick/ban phase haven't started yet.</p>
            </div>
        @else
            <div class="panel">
                <h2>Pick / ban</h2>
                @if ($step)
                    <div @class(['turn', 'mine' => $myTurn])>
                        @if ($myTurn)
                            <span>Your turn, captain — <b>{{ strtoupper($step['action']) }}</b> a map.</span>
                        @else
                            <span>Waiting for <b style="color: {{ $stepTeam->color }}">{{ $stepTeam->name }}</b> to <b>{{ $step['action'] }}</b>…</span>
                        @endif
                        <span class="hint">Step {{ $step['index'] + 1 }} of {{ count($game->vetoSequence()) }}</span>
                    </div>
                @elseif ($game->playedMaps()->isNotEmpty())
                    <div class="turn">
                        <span>Map{{ $game->playedMaps()->count() > 1 ? 's' : '' }}: <b>{{ $game->playedMaps()->pluck('map.name')->join(' → ') }}</b></span>
                    </div>
                @endif

                @include('partials.veto-board', [
                    'canAct' => $myTurn,
                    'action' => route('game.veto', $game),
                ])
            </div>
        @endif

        {{-- Rosters + K/D/A --}}
        <div class="grid-2">
            @foreach ([$game->teamA, $game->teamB] as $t)
                <div class="panel" style="border-color: {{ $t->color }}55">
                    <h2 style="color: {{ $t->color }}">{{ $t->name }}</h2>
                    <div class="table-wrap">
                        <table class="data">
                            <thead><tr><th>Player</th><th class="num">K</th><th class="num">D</th><th class="num">A</th></tr></thead>
                            <tbody>
                                @forelse ($t->players as $p)
                                    @php($s = $game->stats->firstWhere('user_id', $p->id))
                                    <tr>
                                        <td>
                                            {{ $p->name }}
                                            @if ($t->captain_id === $p->id) <span class="tag cap">Captain</span> @endif
                                            @if ($p->id === $user->id) <span class="tag">You</span> @endif
                                        </td>
                                        <td class="num">{{ $s?->kills ?? '–' }}</td>
                                        <td class="num">{{ $s?->deaths ?? '–' }}</td>
                                        <td class="num">{{ $s?->assists ?? '–' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="hint">No players yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
