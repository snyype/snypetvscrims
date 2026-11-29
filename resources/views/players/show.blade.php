@extends('layouts.app')

@section('title', $player->name)
@section('description', $player->name.' on '.\App\Support\Site::get('layout.brand_name').' · '.$totals->games.' '.Str::plural('game', $totals->games).', '.$totals->wins.' '.Str::plural('win', $totals->wins).', KDA '.number_format($totals->kda, 2).'.')

@section('content')
<div class="wrap page">
    <div class="page-head player-head">
        <div class="player-id">
            @if ($player->avatar)
                <img src="{{ $player->avatar }}" alt="" width="88" height="88" referrerpolicy="no-referrer">
            @else
                <div class="initial">{{ strtoupper(mb_substr($player->name, 0, 1)) }}</div>
            @endif
            <h1>
                <span class="script">Player</span>
                <span @class(['block', 'long' => mb_strlen($player->name) > 22])>{{ $player->name }}</span>
            </h1>
        </div>
        <p>
            @if ($player->team)
                Plays for <b style="color: {{ $player->team->color }}">{{ $player->team->name }}</b>{{ $player->isCaptain() ? ' · Captain' : '' }}.
            @else
                Not on a team right now.
            @endif
        </p>
    </div>

    <div class="stack">
        <section class="stat-tiles" aria-label="Career totals">
            <div class="stat-tile"><span>Games</span><b>{{ $totals->games }}</b></div>
            <div class="stat-tile"><span>Wins</span><b>{{ $totals->wins }}</b><small>{{ $totals->win_rate }}% win rate</small></div>
            <div class="stat-tile"><span>KDA</span><b>{{ number_format($totals->kda, 2) }}</b><small>{{ $totals->kills }} / {{ $totals->deaths }} / {{ $totals->assists }}</small></div>
            <div class="stat-tile"><span>MVPs</span><b>{{ $totals->mvps }}</b></div>
            <div class="stat-tile"><span>Points</span><b>{{ number_format($totals->points) }}</b></div>
        </section>

        @if ($ranks->isNotEmpty())
            <section class="panel">
                <h2>Leaderboard rank</h2>
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr><th>Game</th><th class="num">Rank</th><th class="num" title="Scrim Rating">SR</th><th class="num">GP</th><th class="num">Win %</th><th class="num">KDA</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($ranks as $r)
                                <tr>
                                    <td><a href="{{ route('titles.show', $r->title) }}">@include('partials.title-badge', ['t' => $r->title, 'full' => true])</a></td>
                                    <td class="num"><span class="rank r{{ min($r->row->rank, 4) }}">{{ $r->row->rank }}</span> <small class="muted">of {{ $r->of }}</small></td>
                                    <td class="num"><b class="sr">{{ number_format($r->row->rating) }}</b></td>
                                    <td class="num">{{ $r->row->games }}</td>
                                    <td class="num">{{ $r->row->win_rate }}%</td>
                                    <td class="num">{{ number_format($r->row->kda, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <section class="panel" id="badges">
            <h2>Badges <small data-badge-count>{{ $player->badges->count() }}</small></h2>
            <div class="pbadges" data-badge-list>
                @foreach ($player->badges as $badge)
                    @include('partials.player-badge', ['badge' => $badge])
                @endforeach
                <p class="hint pbadges-empty" @if ($player->badges->isNotEmpty()) hidden @endif>
                    No badges yet.
                    @if ($isMe)
                        Got a code? <a href="{{ route('settings') }}#redeem" style="color:var(--cyan);font-weight:700">Redeem it in Settings →</a>
                    @endif
                </p>
            </div>
        </section>

        <section class="panel">
            <h2>🏅 Achievements <small>{{ collect($achievements)->where('earned', true)->count() }} of {{ count($achievements) }}</small></h2>
            <div class="badges">
                @foreach ($achievements as $a)
                    <div @class(['badge-card', 'earned' => $a['earned']]) title="{{ $a['how'] }}">
                        <span class="b-icon" aria-hidden="true">{{ $a['icon'] }}</span>
                        <span class="b-name">{{ $a['name'] }}</span>
                        <span class="b-how">{{ $a['earned'] ? 'Unlocked' : $a['how'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        @if ($h2h['against']->isNotEmpty() || $maps->isNotEmpty())
            <div class="grid-2">
                @if ($h2h['against']->isNotEmpty())
                    <section class="panel">
                        <h2>⚔️ Head to head</h2>
                        <h3>Against</h3>
                        <ul class="h2h">
                            @foreach ($h2h['against'] as $r)
                                <li>
                                    <a class="player-link" href="{{ route('players.show', $r->user) }}">{{ $r->user->name }}</a>
                                    <span @class(['h2h-rec', 'up' => $r->wins > $r->losses, 'down' => $r->wins < $r->losses])>{{ $r->wins }}–{{ $r->losses }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($h2h['with']->isNotEmpty())
                            <h3>Teamed with</h3>
                            <ul class="h2h">
                                @foreach ($h2h['with'] as $r)
                                    <li>
                                        <a class="player-link" href="{{ route('players.show', $r->user) }}">{{ $r->user->name }}</a>
                                        <span @class(['h2h-rec', 'up' => $r->wins > $r->losses, 'down' => $r->wins < $r->losses])>{{ $r->wins }}–{{ $r->losses }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endif
                @if ($maps->isNotEmpty())
                    <section class="panel">
                        <h2>🗺️ Maps</h2>
                        <div class="table-wrap">
                            <table class="data">
                                <thead><tr><th>Map</th><th class="num">Played</th><th class="num">Won</th><th class="num">Win %</th><th class="num">Rounds</th></tr></thead>
                                <tbody>
                                    @foreach ($maps as $m)
                                        <tr>
                                            <td><b>{{ $m->map }}</b></td>
                                            <td class="num">{{ $m->played }}</td>
                                            <td class="num">{{ $m->wins }}</td>
                                            <td class="num"><span class="wr-bar" style="--w: {{ $m->win_rate }}%">{{ $m->win_rate }}%</span></td>
                                            <td class="num">{{ $m->for }}–{{ $m->against }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                @endif
            </div>
        @endif

        <section class="panel">
            <h2>Recent games <small>last {{ $recent->count() }}</small></h2>
            @if ($recent->isEmpty())
                <p class="hint">No finished games yet.</p>
            @else
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr><th>Match</th><th>Played for</th><th class="num">Result</th><th class="num">K</th><th class="num">D</th><th class="num">A</th><th class="num">Pts</th><th class="num">Date</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($recent as $s)
                                @php($g = $s->game)
                                @php($won = $s->team_id && $s->team_id === $g->winner_id)
                                <tr>
                                    <td class="clip"><a href="{{ route('matches.show', $g) }}" style="color: var(--cyan); font-weight: 700">{{ $g->title }}</a></td>
                                    <td>{{ $s->team?->name ?? '–' }}</td>
                                    <td class="num"><span @class(['result', 'win' => $won, 'loss' => ! $won])>{{ $won ? 'Win' : 'Loss' }}</span>@if ($s->is_mvp) <span title="MVP">⭐</span>@endif</td>
                                    <td class="num">{{ $s->kills }}</td>
                                    <td class="num">{{ $s->deaths }}</td>
                                    <td class="num">{{ $s->assists }}</td>
                                    <td class="num">{{ $s->points ?? '–' }}</td>
                                    <td class="num">{{ $g->finished_at?->format('M j') ?? '–' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</div>

@endsection
