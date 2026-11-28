@extends('layouts.app')

@section('title', $game->title)
@section('og_title', $game->teamA->name.' vs '.$game->teamB->name.' — '.$game->title)
@section('description', \App\Support\MatchCard::summary($game).'. '.\App\Support\Site::get('layout.brand_name').'.')
@section('og_image', route('matches.card', ['game' => $game, 'v' => \App\Support\MatchCard::version($game)]))
@section('og_image_alt', \App\Support\MatchCard::summary($game))
@section('theme_color', $game->teamA->color)

@section('content')
<div class="wrap page">
    <div class="page-head">
        <h1><span class="script">Match #{{ $game->id }}</span><span @class(['block', 'long' => mb_strlen($game->title) > 22]) title="{{ $game->title }}">{{ $game->title }}</span></h1>
        <div class="form-row">
            @include('partials.title-badge', ['t' => $game->gameTitle, 'full' => true])
            @include('partials.share-button', ['game' => $game])
            <span class="tag">BO{{ $game->best_of }}</span>
            <span class="tag {{ $game->status }}">{{ $game->statusLabel() }}</span>
            @if ($game->gameTitle)
                <a href="{{ route('titles.history', $game->gameTitle) }}" class="btn btn-ghost btn-xs">← {{ $game->gameTitle->short }} history</a>
            @endif
            @if (auth()->user()?->isStaff())
                <a href="{{ route('mod.games.show', $game) }}" class="btn btn-primary btn-xs">Manage</a>
            @endif
        </div>
    </div>

    <div class="stack">
        {{-- Result --}}
        <div class="game-card">
            <div class="scoreline">
                <span class="t" style="color: {{ $game->teamA->color }}">{{ $game->teamA->name }}</span>
                <span class="s">{{ $wins[$game->team_a_id] }} : {{ $wins[$game->team_b_id] }}</span>
                <span class="t" style="color: {{ $game->teamB->color }}">{{ $game->teamB->name }}</span>
            </div>
            @if ($game->winner && ! $game->wonByForfeit())
                <p style="text-align:center; font-weight:800; font-size:18px">🏆 {{ $game->winner->name }} won{{ $game->finished_at ? ' · '.$game->finished_at->format('D, M j Y') : '' }}</p>
            @endif
            @if ($game->tossWinner)
                <p class="coin" style="text-align:center">🪙 <b>{{ $game->tossWinner->name }}</b> won the toss{{ $game->vetoStarter ? ' · '.$game->vetoStarter->name.' banned first' : '' }}</p>
            @endif
            @include('partials.game-meta', ['game' => $game])
        </div>

        <div class="grid-2">
            {{-- Pick / ban --}}
            <section class="panel">
                <h2>Pick / ban</h2>
                @if ($game->vetoes->isEmpty())
                    <p class="hint">No maps picked yet.</p>
                @else
                    <ol class="vlog">
                        @foreach ($game->vetoes as $v)
                            <li>
                                <span class="tag {{ $v->action === 'ban' ? 'live' : ($v->action === 'pick' ? 'mod' : 'cap') }}">{{ $v->action }}</span>
                                <b>{{ $v->map->name }}</b>
                                <span class="hint">{{ $v->action === 'decider' ? 'last map left' : 'by '.($v->team?->name ?? '—') }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            {{-- Maps & rounds --}}
            <section class="panel">
                <h2>Maps &amp; rounds</h2>
                @if ($game->playedMaps()->isEmpty())
                    <p class="hint">No maps played yet.</p>
                @else
                    <div class="table-wrap">
                        <table class="data">
                            <thead><tr><th>Map</th><th class="num" style="color:{{ $game->teamA->color }}">{{ $game->teamA->name }}</th><th class="num" style="color:{{ $game->teamB->color }}">{{ $game->teamB->name }}</th></tr></thead>
                            <tbody>
                                @foreach ($game->playedMaps() as $gm)
                                    @php($aWon = $gm->team_a_rounds !== null && $gm->team_a_rounds > $gm->team_b_rounds)
                                    @php($bWon = $gm->team_b_rounds !== null && $gm->team_b_rounds > $gm->team_a_rounds)
                                    <tr>
                                        <td><b>{{ $gm->map->name }}</b> <span class="tag {{ $gm->action === 'decider' ? 'cap' : 'mod' }}">{{ $gm->action }}</span></td>
                                        <td class="num">@if ($aWon)<b>{{ $gm->team_a_rounds }}</b>@else{{ $gm->team_a_rounds ?? '–' }}@endif</td>
                                        <td class="num">@if ($bWon)<b>{{ $gm->team_b_rounds }}</b>@else{{ $gm->team_b_rounds ?? '–' }}@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        {{-- Player stats --}}
        <div class="grid-2">
            @foreach ([$game->teamA, $game->teamB] as $t)
                @php($rows = $statsByTeam->get($t->id, collect()))
                <section class="panel" style="border-color: {{ $t->color }}55">
                    <h2 style="color: {{ $t->color }}">{{ $t->name }} @if ($game->winner_id === $t->id)<small>🏆 winner</small>@endif</h2>
                    @if ($rows->isEmpty())
                        <p class="hint">No K/D/A recorded for this team.</p>
                    @else
                        <div class="table-wrap">
                            <table class="data">
                                <thead><tr><th>Player</th><th class="num">K</th><th class="num">D</th><th class="num">A</th><th class="num">KDA</th><th class="num" title="Match points toward the Scrim Rating">Pts</th></tr></thead>
                                <tbody>
                                    @foreach ($rows as $s)
                                        <tr @class(['me' => auth()->id() === $s->user_id])>
                                            <td>
                                                @if ($s->user)
                                                    <a class="clip-name player-link" href="{{ route('players.show', $s->user) }}" title="{{ $s->user->name }}">{{ $s->user->name }}</a>
                                                @else
                                                    <span class="clip-name">Deleted player</span>
                                                @endif
                                                @if ($s->is_mvp) <span class="tag cap">MVP</span> @endif
                                            </td>
                                            <td class="num">{{ $s->kills }}</td>
                                            <td class="num">{{ $s->deaths }}</td>
                                            <td class="num">{{ $s->assists }}</td>
                                            <td class="num">{{ number_format(($s->kills + $s->assists) / max(1, $s->deaths), 2) }}</td>
                                            <td class="num">{{ $s->points ?? '–' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            @endforeach
        </div>
        @if ($game->status !== 'finished')
            <p class="hint">Points are added once the game finishes.</p>
        @endif

        @php($timeline = $game->timeline())
        @if (count($timeline) > 1)
            <section class="panel" id="timeline">
                <h2>🕑 Timeline</h2>
                <ol class="timeline">
                    @foreach ($timeline as $ev)
                        <li class="tl-{{ $ev['kind'] }}">
                            <span class="tl-dot" aria-hidden="true">{{ $ev['icon'] }}</span>
                            <span class="tl-text">{{ $ev['text'] }}</span>
                            <time datetime="{{ $ev['at']->toIso8601String() }}" title="{{ $ev['at']->format('D, M j Y · g:i:s A') }}">{{ $ev['at']->format('M j · g:i A') }}</time>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        @if ($game->status !== 'finished')
            <div class="panel">
                <h2>Coming?</h2>
                @include('partials.signup-button', ['g' => $game, 'mine' => auth()->check() ? \Illuminate\Support\Facades\DB::table('game_signups')->where('user_id', auth()->id())->pluck('game_id')->map(fn ($id) => (int) $id)->all() : []])
                @if ($game->scheduled_at)
                    <p style="margin-top:10px">
                        <a href="{{ \App\Http\Controllers\CalendarController::googleUrl($game) }}" target="_blank" rel="noopener" class="btn btn-ghost btn-xs">+ Google Calendar</a>
                        <a href="{{ route('calendar.game', $game) }}" class="btn btn-ghost btn-xs" download>.ics</a>
                    </p>
                @endif
            </div>
        @endif
    </div>
</div>

@include('partials.poll', ['gameId' => $game->id, 'stamp' => $game->stamp(), 'pinned' => true])
@endsection
