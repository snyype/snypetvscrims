{{-- A game on the homepage. $game (gameTitle, streams, teamA, teamB, winner, vetoes.map loaded) --}}
@php($wins = $game->mapWins())
<div class="game-card">
    <div class="top">
        <a class="title title-link" href="{{ route('matches.show', $game) }}">{{ $game->title }}</a>
        <span class="form-row">
            @include('partials.title-badge', ['t' => $game->gameTitle, 'full' => true])
            <span class="tag">BO{{ $game->best_of }}</span>
            <span class="tag {{ $game->status }}">{{ $game->statusLabel() }}</span>
        </span>
    </div>
    <div class="scoreline">
        <span class="t" style="color: {{ $game->teamA->color }}">{{ $game->teamA->name }}</span>
        <span class="s">{{ $wins[$game->team_a_id] }} : {{ $wins[$game->team_b_id] }}</span>
        <span class="t" style="color: {{ $game->teamB->color }}">{{ $game->teamB->name }}</span>
    </div>
    @if ($game->playedMaps()->isNotEmpty())
        <div class="maps">
            @foreach ($game->playedMaps() as $gm)
                <span class="tag {{ $gm->action === 'decider' ? 'cap' : 'mod' }}">
                    {{ $gm->map->name }}
                    @if ($gm->team_a_rounds !== null)
                        · {{ $gm->team_a_rounds }}–{{ $gm->team_b_rounds }}
                    @endif
                </span>
            @endforeach
        </div>
    @endif
    @if ($game->winner && ! $game->wonByForfeit())
        <p style="text-align:center; font-weight:700;">🏆 {{ $game->winner->name }} wins</p>
    @endif
    @include('partials.game-meta', ['game' => $game])
    <div class="card-actions">
        <a class="details-link" href="{{ route('matches.show', $game) }}">Match details →</a>
        @include('partials.share-button', ['game' => $game])
    </div>
</div>
