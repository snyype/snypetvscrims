@extends('layouts.app')

@section('title', 'Home')

@use(App\Support\Site)

@section('content')
    @php
        $me = auth()->user();
        // Games to show: everything happening now, or else the last game.
        $shown = $games->isNotEmpty() ? $games : collect($game?->hasTeams() ? [$game] : []);
        $shown->each(fn ($g) => $g->loadMissing(['teamA.players', 'teamB.players', 'teamA.captain', 'teamB.captain']));
        $streams = $shown->flatMap->streams->filter->isSupported()->unique('url')->values();
        // "Streamers live": every game being played right now that has stream links.
        $liveGames = $games->filter(fn ($g) => $g->streams->contains->isSupported());
        $red = $teams->firstWhere('side', 'red');
        $blue = $teams->firstWhere('side', 'blue');
        // Intro text from Admin → Site → Home page; {red} / {blue} become the coloured team names.
        $lede = str_replace(
            ['{red}', '{blue}'],
            ['<strong style="color: var(--red)">'.e($red?->name).'</strong>', '<strong style="color: var(--blue)">'.e($blue?->name).'</strong>'],
            e(Site::get('home.lede'))
        );
    @endphp

    <main class="wrap">
        <div class="hero">
            <div class="hero-copy">
                <span class="eyebrow"><span class="dot"></span> {{ $game?->gameTitle?->name ?? 'Counter-Strike 2' }} · Scrim night</span>
                <h1>
                    <span class="script">{{ Site::get('home.hero_script') }}</span>
                    <span class="block">{{ Site::get('home.hero_block') }}</span>
                </h1>
                <p class="lede">{!! $lede !!}</p>

                @auth
                    <div class="registered">
                        <span class="badge">PLAYER</span>
                        <p>
                            <b>{{ $me->name }}</b>,
                            @if ($me->team)
                                @php($myGame = \App\Support\CurrentGame::gameFor($me->id))
                                you're on <b>{{ $me->team->name }}</b>{{ $me->isCaptain() ? ' as captain' : '' }}{{ $myGame && $games->count() > 1 ? ' in '.$myGame->title : '' }}.
                                <a href="{{ route('game.lobby') }}" style="color: var(--cyan); font-weight: 700;">Go to your lobby →</a>
                            @else
                                you're registered. An admin will put you on a team soon.
                            @endif
                        </p>
                    </div>
                @else
                    <div class="cta-row">
                        <a href="{{ route('sso.redirect') }}" class="btn btn-discord">{!! $icons['discord'] !!} {{ Site::get('home.cta_label') }}</a>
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
                    <img src="{{ Site::image('home.banner') }}" width="1672" height="941" fetchpriority="high"
                         alt="{{ Site::get('home.banner_alt') }}">
                </div>
            </div>
        </div>
    </main>

    @if (Site::bool('home.show_ticker'))
    <div class="ticker" aria-hidden="true">
        <div>
            @for ($i = 0; $i < 2; $i++)
                @forelse ($shown as $g)<span>{{ $g->teamA->name }} <i>vs</i> {{ $g->teamB->name }}</span><span>★</span><span>{{ $g->gameTitle?->name ?? 'Scrim night' }}</span><span>★</span>@empty<span>{{ $game?->gameTitle?->name ?? 'Scrim night' }}</span><span>★</span>@endforelse<span>Scrim night</span><span>★</span>@foreach ($streams->map->platformName()->unique() as $p)<span>Live on {{ $p }}</span><span>★</span>@endforeach<span>Register now</span><span>★</span>
            @endfor
        </div>
    </div>
    @endif

    <div class="wrap">
        @if ($liveGames->isNotEmpty())
        <section id="streams" class="streamers">
            <div class="section-head">
                <h2><em>Streamers</em> live <span class="live-pill"><span class="dot"></span> {{ $liveGames->sum(fn ($g) => $g->streams->filter->isSupported()->count()) }}</span></h2>
                <p>Can't play? Watch {{ $liveGames->count() > 1 ? 'the games' : 'it' }} live.</p>
            </div>
            <div class="streamer-grid">
                @foreach ($liveGames as $g)
                    <article class="streamer-card" style="--ta: {{ $g->teamA->color }}; --tb: {{ $g->teamB->color }}">
                        <div class="sc-head">
                            <a class="sc-title" href="{{ route('matches.show', $g) }}">{{ $g->title }}</a>
                            <span class="form-row">
                                @include('partials.title-badge', ['t' => $g->gameTitle])
                                <span class="tag {{ $g->status }}">{{ $g->statusLabel() }}</span>
                            </span>
                        </div>
                        <div class="sc-match">
                            <b style="color: {{ $g->teamA->color }}">{{ $g->teamA->name }}</b>
                            <span>vs</span>
                            <b style="color: {{ $g->teamB->color }}">{{ $g->teamB->name }}</b>
                        </div>
                        <ul class="sc-streams">
                            @foreach ($g->streams->filter->isSupported() as $s)
                                <li>
                                    <a href="{{ $s->url }}" target="_blank" rel="noopener" class="sc-stream {{ $s->platform }}">
                                        <span class="sc-ico" aria-hidden="true">{!! $icons[$s->platform] !!}</span>
                                        <span class="sc-name">{{ $s->label ?: $s->handle() }}</span>
                                        <span class="sc-platform">{{ $s->platformName() }}</span>
                                        <span class="sc-go" aria-hidden="true">↗</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </article>
                @endforeach
            </div>
        </section>
        @endif

        @if ($upcoming->isNotEmpty())
        <section id="signup" class="signups">
            <div class="section-head">
                <h2><em>Sign</em> up</h2>
                <p>Say you're in for an upcoming game — mods build the teams from this list. <a href="{{ route('calendar') }}" style="color:var(--cyan);font-weight:700">Full calendar →</a></p>
            </div>
            <div class="signup-grid">
                @foreach ($upcoming as $g)
                    <div class="signup-card">
                        <div class="su-top">
                            <b class="su-title">{{ $g->title }}</b>
                            @include('partials.title-badge', ['t' => $g->gameTitle])
                        </div>
                        <div class="su-when">
                            @if ($g->scheduled_at)
                                🕒 <time datetime="{{ $g->scheduled_at->toIso8601String() }}" data-local-time>{{ $g->scheduled_at->format('D, M j · g:i A') }}</time>
                            @else
                                <span class="hint">Start time to be announced</span>
                            @endif
                        </div>
                        <div class="su-match">
                            @if ($g->hasTeams())
                                <b style="color: {{ $g->teamA->color }}">{{ $g->teamA->name }}</b> <span>vs</span> <b style="color: {{ $g->teamB->color }}">{{ $g->teamB->name }}</b>
                            @else
                                <span class="hint">Teams not picked yet · BO{{ $g->best_of }}</span>
                            @endif
                        </div>
                        @include('partials.signup-button', ['g' => $g, 'mine' => $mySignups])
                    </div>
                @endforeach
            </div>
        </section>
        @endif

        @if (Site::bool('home.show_games'))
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
                        @include('partials.season-badge', ['t' => $t])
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

        @endif

        @if (Site::bool('home.show_teams') && $shown->isNotEmpty())
        <section id="teams">
            <div class="section-head">
                <h2><em>The</em> Teams</h2>
                <p>{{ $shown->count() > 1 ? 'Every game has its own two teams.' : 'Rosters update as admins draft registered players.' }}</p>
            </div>

            @foreach ($shown as $g)
            @if ($shown->count() > 1)
                <h3 class="rosters-game"><a href="{{ route('matches.show', $g) }}">{{ $g->title }}</a> @include('partials.title-badge', ['t' => $g->gameTitle]) <span class="tag {{ $g->status }}">{{ $g->statusLabel() }}</span></h3>
            @endif
            <div class="rosters">
                @foreach ([$g->teamA, $g->teamB] as $i => $team)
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
                                            <a class="player-link" href="{{ route('players.show', $player) }}">{{ $player->name }}</a>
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
            @endforeach
        </section>

        @endif

        @if ($shown->isNotEmpty() && Site::bool('home.show_game'))
            <section id="game">
                <div class="section-head">
                    @if ($games->isNotEmpty())
                        <h2><em>{{ $games->count() > 1 ? 'Happening' : 'Next' }}</em> {{ $games->count() > 1 ? 'now' : 'Game' }}</h2>
                        <p>{{ $games->count() }} {{ Str::plural('game', $games->count()) }} {{ $games->contains(fn ($g) => $g->status !== 'setup') ? 'in progress or coming up' : 'coming up' }}.</p>
                    @else
                        <h2><em>Last</em> Game</h2>
                        <p>BO{{ $game->best_of }} · {{ $game->statusLabel() }}</p>
                    @endif
                </div>
                <div @class(['home-games', 'multi' => $shown->count() > 1])>
                    @foreach ($shown as $g)
                        @include('partials.home-game-card', ['game' => $g])
                    @endforeach
                </div>
                <div class="show-all">
                    <a href="{{ route('matches.index') }}" class="btn btn-ghost">Show all games →</a>
                </div>
            </section>
        @endif

        @if (Site::bool('home.show_leaderboard'))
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
                            {{ $t->short }} <small class="tab-season">{{ $t->seasonLabel() }}</small>
                        </button>
                    @endforeach
                </div>
                @foreach ($titles as $t)
                    <div class="tab-panel" role="tabpanel" id="lb-{{ $t->id }}" @unless ($t->is($firstWithRanks)) hidden @endunless>
                        <p class="lb-season">@include('partials.season-badge', ['t' => $t]) <span class="hint">{{ $t->name }} · {{ $t->season_started_at ? 'since '.$t->season_started_at->format('M j') : 'first season' }}</span></p>
                        @include('partials.leaderboard-table', ['rows' => $leaderboards[$t->id], 'compact' => true])
                        <p style="margin-top:12px"><a href="{{ route('titles.show', $t) }}#leaderboard" style="color:var(--cyan);font-weight:700">Full {{ $t->name }} leaderboard →</a></p>
                    </div>
                @endforeach
            </div>
        </section>

        @endif

        @if (Site::bool('home.show_how'))
        <section id="how">
            <div class="section-head">
                <h2><em>How</em> to get in</h2>
                <p>Three steps from here to the server.</p>
            </div>
            <div class="steps">
                <div class="step">
                    <h3>{{ Site::get('home.step1_title') }}</h3>
                    <p>{{ Site::get('home.step1_text') }}</p>
                </div>
                <div class="step">
                    <h3>{{ Site::get('home.step2_title') }}</h3>
                    <p>{{ Site::get('home.step2_text') }}</p>
                </div>
                <div class="step">
                    <h3>{{ Site::get('home.step3_title') }}</h3>
                    <p>{{ Site::get('home.step3_text') }}</p>
                </div>
            </div>
        </section>

        @endif


    </div>

@include('partials.local-time-script')
@include('partials.poll', ['all' => $stamp])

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
