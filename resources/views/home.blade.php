@extends('layouts.app')

@section('title', 'Home')

@section('content')
    @php
        $me = auth()->user();
        $streams = $game?->streams ?? collect();
        $red = $teams->firstWhere('side', 'red');
        $blue = $teams->firstWhere('side', 'blue');
    @endphp

    <main class="wrap">
        <div class="hero">
            <div class="hero-copy">
                <span class="eyebrow"><span class="dot"></span> {{ $game?->gameTitle?->name ?? 'Counter-Strike 2' }} · Scrim night</span>
                <h1>
                    <span class="script">Welcome to</span>
                    <span class="block">the Scrims</span>
                </h1>
                <p class="lede">
                    <strong style="color: var(--red)">{{ $red?->name }}</strong> vs <strong style="color: var(--blue)">{{ $blue?->name }}</strong>.
                    Sign up as a player, get drafted onto a team, and play the next match.
                </p>

                @auth
                    <div class="registered">
                        <span class="badge">PLAYER</span>
                        <p>
                            <b>{{ $me->name }}</b>,
                            @if ($me->team)
                                you're on <b>{{ $me->team->name }}</b>{{ $me->isCaptain() ? ' as captain' : '' }}.
                                <a href="{{ route('game') }}" style="color: var(--cyan); font-weight: 700;">Open game page →</a>
                            @else
                                you're registered. An admin will put you on a team soon.
                            @endif
                        </p>
                    </div>
                @else
                    <div class="cta-row">
                        <a href="{{ route('sso.redirect') }}" class="btn btn-discord">{!! $icons['discord'] !!} Register as a player with Discord</a>
                    </div>
                    <p class="sso-note">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                        Secure sign-in through snYpe Auth
                    </p>
                @endauth
            </div>

            <div class="poster">
                <div class="poster-frame">
                    @if ($streams->isNotEmpty())
                        <span class="poster-tag"><span class="dot"></span> Live on {{ $streams->map->platformName()->unique()->join(', ', ' & ') }}</span>
                    @endif
                    <img src="{{ asset('images/ashim-vs-mercy.webp') }}" width="1672" height="941"
                         alt="Ashim (Terrorist) versus Mercy (Counter Terrorist) — Counter-Strike 2 live stream poster">
                </div>
            </div>
        </div>
    </main>

    <div class="ticker" aria-hidden="true">
        <div>
            @for ($i = 0; $i < 2; $i++)
                <span>{{ $red?->name }} <i>vs</i> {{ $blue?->name }}</span><span>★</span><span>{{ $game?->gameTitle?->name ?? 'Scrim night' }}</span><span>★</span><span>Scrim night</span><span>★</span>@foreach ($streams->map->platformName()->unique() as $p)<span>Live on {{ $p }}</span><span>★</span>@endforeach<span>Register now</span><span>★</span>
            @endfor
        </div>
    </div>

    <div class="wrap">
        <section id="games">
            <div class="section-head">
                <h2><em>Games</em> we play</h2>
                <p>Pick a game to see what's happening and who's on top.</p>
            </div>
            <div class="game-tiles">
                @foreach ($titles as $t)
                    <a href="{{ route('titles.show', $t) }}" class="game-tile" style="--tc: {{ $t->color }}">
                        @if ($t->iconUrl())
                            <img src="{{ $t->iconUrl() }}" alt="" width="56" height="56">
                        @else
                            <span class="title-fallback" style="width:56px;height:56px;font-size:24px">{{ mb_substr($t->short, 0, 1) }}</span>
                        @endif
                        <span class="gt-name" title="{{ $t->name }}">{{ $t->name }}</span>
                        <span class="gt-meta">
                            @if ($t->upcoming_count)
                                <span class="live-dot"></span> {{ $t->upcoming_count }} happening
                            @else
                                {{ $t->finished_count }} played
                            @endif
                            · {{ $leaderboards[$t->id]->count() ? 'leaderboard' : 'no ranks yet' }}
                        </span>
                        <span class="gt-go">View →</span>
                    </a>
                @endforeach
            </div>
        </section>

        <section id="teams">
            <div class="section-head">
                <h2><em>The</em> Teams</h2>
                <p>Rosters update as admins draft registered players.</p>
            </div>

            <div class="rosters">
                @foreach ([$red, $blue] as $i => $team)
                    @if ($i === 1)
                        <div class="vs">vs</div>
                    @endif
                    @if ($team)
                        <div class="roster {{ $team->side }}">
                            <div class="role">{{ $team->sideLabel() }}</div>
                            <div class="name">{{ $team->name }}</div>
                            @if ($team->players->isEmpty())
                                <p class="empty">No players drafted yet.</p>
                            @else
                                <ul>
                                    @foreach ($team->players as $player)
                                        <li>
                                            {{ $player->name }}
                                            @if ($team->captain_id === $player->id)
                                                <span class="tag cap">Captain</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            <div class="count">{{ $team->players->count() }} {{ Str::plural('player', $team->players->count()) }}</div>
                        </div>
                    @endif
                @endforeach
            </div>
        </section>

        @if ($game)
            <section id="game">
                <div class="section-head">
                    <h2><em>{{ $game->status === 'finished' ? 'Last' : 'Next' }}</em> Game</h2>
                    <p>BO{{ $game->best_of }} · {{ $game->statusLabel() }}</p>
                </div>
                @php($wins = $game->mapWins())
                <div class="game-card">
                    <div class="top">
                        <a class="title title-link" href="{{ route('matches.show', $game) }}">{{ $game->title }}</a>
                        <span class="form-row">@include('partials.title-badge', ['t' => $game->gameTitle, 'full' => true])<span class="tag {{ $game->status }}">{{ $game->statusLabel() }}</span></span>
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
                </div>
            </section>
        @endif

        <section id="leaderboard">
            <div class="section-head">
                <h2><em>The</em> Leaderboard</h2>
                <p>Ranked by Scrim Rating after every finished game.</p>
            </div>
            @php($firstWithRanks = $titles->first(fn ($t) => $leaderboards[$t->id]->isNotEmpty()) ?? $titles->first())
            <div class="panel lb-panel" data-tabs>
                <div class="tabs" role="tablist">
                    @foreach ($titles as $t)
                        <button type="button" role="tab" class="tab" style="--tc: {{ $t->color }}" data-tab="lb-{{ $t->id }}"
                                aria-selected="{{ $t->is($firstWithRanks) ? 'true' : 'false' }}">
                            @if ($t->iconUrl())<img src="{{ $t->iconUrl() }}" alt="" width="18" height="18">@endif
                            {{ $t->short }}
                        </button>
                    @endforeach
                </div>
                @foreach ($titles as $t)
                    <div class="tab-panel" role="tabpanel" id="lb-{{ $t->id }}" @unless ($t->is($firstWithRanks)) hidden @endunless>
                        @include('partials.leaderboard-table', ['rows' => $leaderboards[$t->id], 'compact' => true])
                        <p style="margin-top:12px"><a href="{{ route('titles.show', $t) }}#leaderboard" style="color:var(--cyan);font-weight:700">Full {{ $t->name }} leaderboard →</a></p>
                    </div>
                @endforeach
            </div>
        </section>

        <section id="how">
            <div class="section-head">
                <h2><em>How</em> to get in</h2>
                <p>Three steps from here to the server.</p>
            </div>
            <div class="steps">
                <div class="step">
                    <h3>Register with Discord</h3>
                    <p>Sign in through snYpe Auth with your Discord account. That makes you a registered player.</p>
                </div>
                <div class="step">
                    <h3>Get drafted</h3>
                    <p>An admin puts you on Team Red or Team Blue, and a captain is picked for each side.</p>
                </div>
                <div class="step">
                    <h3>Veto &amp; play</h3>
                    <p>Captains ban and pick maps on the game page, then everyone joins the server.</p>
                </div>
            </div>
        </section>

        @if ($streams->isNotEmpty())
            <section>
                <div class="live">
                    <div>
                        <h3>Can't play? Watch it live.</h3>
                        <p>Streaming on
                            @foreach ($streams as $s)
                                <a href="{{ $s->url }}" target="_blank" rel="noopener" class="stream-link {{ $s->platform }}">{{ $s->label ?: $s->shortUrl() }}</a>{{ $loop->remaining > 1 ? ',' : ($loop->remaining === 1 ? ' and' : '') }}
                            @endforeach
                        </p>
                    </div>
                    <div class="live-actions">
                        @foreach ($streams as $s)
                            @include('partials.stream-button', ['s' => $s])
                        @endforeach
                    </div>
                </div>
            </section>
        @endif
    </div>

@include('partials.poll', ['gameId' => $game?->id, 'stamp' => $game?->stamp()])

@push('scripts')
<script>
document.querySelectorAll('[data-tabs]').forEach(box => {
    const tabs = box.querySelectorAll('[data-tab]');
    tabs.forEach(tab => tab.addEventListener('click', () => {
        tabs.forEach(t => {
            const on = t === tab;
            t.setAttribute('aria-selected', on);
            box.querySelector('#' + t.dataset.tab).hidden = !on;
        });
    }));
});
</script>
@endpush
@endsection
