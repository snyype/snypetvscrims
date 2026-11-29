@extends('layouts.app')

@section('title', $title->name)

@section('content')
<div class="wrap page">
    <div class="page-head">
        <h1 class="title-hero" style="--tc: {{ $title->color }}">
            @if ($title->iconUrl())
                <img src="{{ $title->iconUrl() }}" alt="" width="64" height="64">
            @endif
            <span>
                <span class="script">Scrims in</span>
                <span @class(['block', 'long' => mb_strlen($title->name) > 22])>{{ $title->name }}</span>
            </span>
        </h1>
        <p>@include('partials.season-badge', ['t' => $title]) {{ $happening->count() }} upcoming/live {{ Str::plural('game', $happening->count()) }} · {{ $leaderboard->count() }} ranked {{ Str::plural('player', $leaderboard->count()) }}. <a href="{{ route('home') }}#games" style="color:var(--cyan);font-weight:700">← All games</a></p>
    </div>

    <div class="stack">
        <section class="panel">
            <h2>Happening <small>live and upcoming {{ $title->short }} games</small></h2>
            @forelse ($happening as $g)
                @include('partials.game-summary', ['g' => $g])
            @empty
                <p class="hint">Nothing scheduled for {{ $title->name }} right now.</p>
            @endforelse
        </section>

        <section class="panel" id="leaderboard">
            <h2>🏆 Leaderboard @include('partials.season-badge', ['t' => $title, 'season' => $season]) <small>{{ $title->name }} · finished games only</small></h2>
            @if (count($seasons) > 1)
                <nav class="season-tabs" aria-label="Seasons">
                    @foreach ($seasons as $n)
                        <a href="{{ route('titles.show', $n === $title->season ? [$title] : [$title, 'season' => $n]) }}#leaderboard"
                           @class(['active' => $n === $season]) @if ($n === $season) aria-current="page" @endif>
                            S{{ $n }}{{ $n === $title->season ? ' · now' : '' }}
                        </a>
                    @endforeach
                </nav>
            @endif
            @include('partials.leaderboard-table', ['rows' => $leaderboard])
            <details class="how-sr">
                <summary>How the Scrim Rating works</summary>
                <ul>
                    <li>Each finished game gives match points: <b>3 × kills + 1.5 × assists − 2 × deaths</b>, plus <b>5</b> for playing, <b>20</b> if your team won and <b>10</b> for the game's MVP (never below 0).</li>
                    <li>MVP is the player with the best <b>kills + ½ assists − ½ deaths</b> in that game.</li>
                    <li><b>SR = average match points × games ÷ (games + 2) × 10</b> — playing more games makes your rating count fully, so one lucky game can't top the board.</li>
                    <li>Ties are broken by KDA, then total kills.</li>
                </ul>
            </details>
        </section>

        @if ($results->isNotEmpty())
            <section class="panel">
                <div class="panel-head">
                    <h2>Recent results</h2>
                    <a href="{{ route('titles.history', $title) }}" class="btn btn-ghost btn-xs">Full history →</a>
                </div>
                @foreach ($results as $g)
                    @include('partials.game-summary', ['g' => $g])
                @endforeach
            </section>
        @endif
    </div>
</div>

@if ($happening->isNotEmpty())
    @include('partials.poll', ['gameId' => $happening->first()->id, 'stamp' => $happening->first()->stamp(), 'pinned' => true])
@endif
@endsection
