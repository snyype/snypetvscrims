{{-- Live part of /game/lobby, re-rendered every 5s by GET /game/lobby/live. --}}
@if (! $team)
    <div class="panel">
        <h2>No lobby yet</h2>
        <p class="hint">You're not on a team in a game right now. A moderator puts you on one after you sign up.</p>
    </div>
@else
    <div class="lobby" style="--tc: {{ $team->color }}">
        <div class="lobby-head">
            <div class="page-head" style="margin:0">
                <h1><span class="script">Lobby</span><span @class(['block', 'long' => mb_strlen($team->name) > 22])>{{ $team->name }}</span></h1>
                <p class="lobby-sub">
                    <span class="side-chip {{ $team->side }}">{{ $team->sideLabel() }}</span>
                    @if ($game)
                        @include('partials.title-badge', ['t' => $game->gameTitle, 'full' => true])
                        @include('partials.season-badge', ['t' => $game->gameTitle])
                        <span class="tag">BO{{ $game->best_of }}</span>
                        <span class="tag {{ $game->status }}">{{ $game->statusLabel() }}</span>
                    @endif
                </p>
            </div>
            @if ($game && $opponent)
                <div class="lobby-vs">
                    <span class="hint">{{ $game->title }}</span>
                    <span>vs <b style="color: {{ $opponent->color }}">{{ $opponent->name }}</b></span>
                </div>
            @endif
        </div>

        @if ($game && $game->checkinOpen())
            @php($canCheckIn = ! $team->captain_id || $team->captain_id === $user->id)
            <div @class(['panel', 'ready-panel', 'in' => $checkedIn])>
                <div>
                    <h2>🚦 Check-in is open</h2>
                    <p class="hint">{{ $checkedIn ? 'Your team is checked in.' : 'Check your team in before the time runs out. A team that doesn\'t show up is disqualified.' }}</p>
                </div>
                <div class="ready-side">
                    <span class="ci-timer big" data-deadline="{{ $game->checkin_deadline->toIso8601String() }}">{{ max(0, now()->diffInSeconds($game->checkin_deadline, false)) }}s</span>
                    @if ($checkedIn)
                        <span class="tag finished">✓ Ready</span>
                    @elseif ($canCheckIn)
                        <form method="POST" action="{{ route('game.ready', $game) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary">✅ We're ready</button>
                        </form>
                    @else
                        <span class="hint">Your captain <b>{{ $team->captain?->name }}</b> checks the team in.</span>
                    @endif
                </div>
            </div>
        @endif

        <div class="lobby-cards">
            @forelse ($players as $p)
                @php($r = $ranks[$p->id] ?? null)
                <article @class(['lobby-card', 'me' => $p->id === $user->id, 'cap' => $p->id === $team->captain_id, 'ready' => $checkedIn])>
                    <div class="lc-top">
                        @if ($p->id === $team->captain_id)<span class="lc-crown" title="Captain">👑</span>@endif
                        @if ($checkedIn)<span class="lc-ready">Ready</span>@endif
                    </div>
                    <div class="lc-avatar">
                        @if ($p->avatar)
                            <img src="{{ $p->avatar }}" alt="" referrerpolicy="no-referrer" loading="lazy">
                        @else
                            <span>{{ strtoupper(mb_substr($p->name, 0, 1)) }}</span>
                        @endif
                    </div>
                    <a class="lc-name" href="{{ route('players.show', $p) }}" title="{{ $p->name }}">{{ $p->name }}</a>
                    <div class="lc-tags">
                        @if ($p->id === $team->captain_id)<span class="tag cap">Captain</span>@endif
                        @if ($p->id === $user->id)<span class="tag">You</span>@endif
                    </div>
                    <div class="lc-stats">
                        @if ($r)
                            <div><b>#{{ $r->rank }}</b><span>Rank</span></div>
                            <div><b>{{ $r->rating }}</b><span>SR</span></div>
                            <div><b>{{ $r->kda }}</b><span>KDA</span></div>
                        @else
                            <div class="lc-unranked"><span>Unranked {{ $game?->gameTitle?->seasonLabel() }}</span></div>
                        @endif
                    </div>
                </article>
            @empty
                <p class="hint">No players on your team yet.</p>
            @endforelse
        </div>
        <p class="hint" style="margin-top:14px">{{ $players->count() }} {{ Str::plural('player', $players->count()) }} · this page updates by itself.</p>
    </div>
@endif
