{{-- Compact game card for lists. $g = Game (teamA, teamB, winner, streams, vetoes.map loaded). Teams may not be made yet. --}}
<div class="game-card compact">
    <div class="top">
        @if ($g->hasTeams())
            <a class="title title-link" href="{{ route('matches.show', $g) }}">{{ $g->title }}</a>
        @else
            <span class="title">{{ $g->title }}</span>
        @endif
        <span class="form-row"><span class="tag">BO{{ $g->best_of }}</span><span class="tag {{ $g->status }}">{{ $g->statusLabel() }}</span></span>
    </div>
    @if ($g->hasTeams())
        @php($wins = $g->mapWins())
        <div class="scoreline">
            <span class="t" style="color: {{ $g->teamA->color }}">{{ $g->teamA->name }}</span>
            <span class="s">{{ $wins[$g->team_a_id] }} : {{ $wins[$g->team_b_id] }}</span>
            <span class="t" style="color: {{ $g->teamB->color }}">{{ $g->teamB->name }}</span>
        </div>
    @else
        <p class="hint" style="text-align:center">Teams not picked yet. Sign up and a mod will put you on one.</p>
    @endif
    @if ($g->playedMaps()->isNotEmpty())
        <div class="maps">
            @foreach ($g->playedMaps() as $gm)
                <span class="tag {{ $gm->action === 'decider' ? 'cap' : 'mod' }}">{{ $gm->map->name }}@if ($gm->team_a_rounds !== null) · {{ $gm->team_a_rounds }}–{{ $gm->team_b_rounds }}@endif</span>
            @endforeach
        </div>
    @endif
    @if ($g->winner && ! $g->wonByForfeit())
        <p style="text-align:center; font-weight:700;">🏆 {{ $g->winner->name }} won{{ $g->finished_at ? ' · '.$g->finished_at->format('M j') : '' }}</p>
    @endif
    @include('partials.game-meta', ['game' => $g])
    @if ($g->hasTeams())
        <a class="details-link" href="{{ route('matches.show', $g) }}">Match details →</a>
    @endif
</div>
