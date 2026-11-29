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
            @php
                $canCheckIn = ! $team->captain_id || $team->captain_id === $user->id;
            @endphp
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

        {{-- Tall portrait banners side by side: captain in the middle, teammates either side, open seats as empty slots. --}}
        @php
            $open = $slots->filter(fn ($s) => $s === null)->count();
        @endphp
        <div class="lobby-cards">
            @foreach ($slots as $p)
                @php
                    $centre = $loop->index === intdiv($slots->count() - 1, 2);
                @endphp
                @if ($p === null)
                    <div @class(['lobby-seat', 'centre' => $centre])>
                        <article class="lobby-card empty" aria-label="Open slot">
                            <div class="lc-empty-icon" aria-hidden="true">+</div>
                            <div class="lc-plate">
                                <span class="lc-name">Open slot</span>
                                <span class="lc-role">Waiting for a player</span>
                            </div>
                        </article>
                    </div>
                    @continue
                @endif
                @php
                    $r = $ranks[$p->id] ?? null;
                    $isCap = $p->id === $team->captain_id;
                    $isMe = $p->id === $user->id;
                @endphp
                {{-- The seat isn't clipped like the banner, so the badge tooltip can spill outside it. --}}
                <div @class(['lobby-seat', 'centre' => $centre, 'me' => $isMe])>
                    <article @class(['lobby-card', 'me' => $isMe, 'cap' => $isCap, 'ready' => $checkedIn])
                             tabindex="0" @if ($p->badges->isNotEmpty()) aria-describedby="lc-tip-{{ $p->id }}" @endif>
                        <div class="lc-art" aria-hidden="true">
                            @if ($p->avatar)
                                <img class="lc-art-bg" src="{{ $p->avatar }}" alt="" referrerpolicy="no-referrer" loading="lazy">
                                <img class="lc-art-img" src="{{ $p->avatar }}" alt="" referrerpolicy="no-referrer" loading="lazy">
                            @else
                                <span class="lc-art-initial">{{ strtoupper(mb_substr($p->name, 0, 1)) }}</span>
                            @endif
                        </div>

                        <div class="lc-flags">
                            @if ($isCap)<span class="lc-crown" title="Captain">👑</span>@endif
                            @if ($checkedIn)<span class="lc-ready">Ready</span>@endif
                        </div>

                        <div class="lc-plate">
                            @if ($isMe)<span class="lc-you">You</span>@endif
                            <a class="lc-name" href="{{ route('players.show', $p) }}" title="{{ $p->name }}">{{ $p->name }}</a>
                            <span class="lc-role">{{ $isCap ? 'Captain' : 'Player' }}</span>
                            <span class="lc-badges" aria-hidden="true">
                                @foreach ($p->badges->take(4) as $b)
                                    <span class="lc-badge" style="--bc: {{ $b->color }}">@include($b->iconView(), ['size' => 24])</span>
                                @endforeach
                                @if ($p->badges->count() > 4)<span class="lc-badge-more">+{{ $p->badges->count() - 4 }}</span>@endif
                            </span>
                            <dl class="lc-stats">
                                @if ($r)
                                    <div><dt>Rank</dt><dd>#{{ $r->rank }}</dd></div>
                                    <div><dt>SR</dt><dd>{{ $r->rating }}</dd></div>
                                    <div><dt>KDA</dt><dd>{{ $r->kda }}</dd></div>
                                @else
                                    <div class="lc-unranked"><dd>Unranked {{ $game?->gameTitle?->seasonLabel() }}</dd></div>
                                @endif
                            </dl>
                        </div>
                    </article>

                    {{-- Just the emblems; names and descriptions live on the player's profile. --}}
                    @if ($p->badges->isNotEmpty())
                        <div class="lc-tip" role="tooltip" id="lc-tip-{{ $p->id }}">
                            @foreach ($p->badges as $b)
                                <span class="lc-tip-badge rarity-{{ $b->rarity }}" style="--bc: {{ $b->color }}; --rc: {{ $b->rarityColor() }}">
                                    @include($b->iconView(), ['size' => 52])
                                    <span class="sr-only">{{ $b->name }} ({{ $b->rarityLabel() }})</span>
                                </span>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
        <p class="hint" style="margin-top:14px">
            {{ $players->count() }}/{{ $slots->count() }} {{ Str::plural('player', $slots->count()) }}{{ $open ? ' · '.$open.' open '.Str::plural('slot', $open).' (a mod fills them from the sign-up list)' : '' }} · this page updates by itself.
        </p>
    </div>
@endif
