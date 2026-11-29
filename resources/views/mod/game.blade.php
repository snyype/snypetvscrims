@extends('layouts.app')

@section('title', $game->title)

@section('content')
@php
    $wins = $game->mapWins();
    $teams = [$game->teamA, $game->teamB];
    $stepTeam = $step ? ($step['team_id'] === $game->team_a_id ? $game->teamA : $game->teamB) : null;
@endphp
<div class="wrap page">
    <div class="page-head">
        <h1><span class="script">Game #{{ $game->id }}</span><span @class(['block', 'long' => mb_strlen($game->title) > 22]) title="{{ $game->title }}">{{ $game->title }}</span></h1>
        <div class="form-row">
            @include('partials.title-badge', ['t' => $game->gameTitle, 'full' => true])
            <span class="tag {{ $game->status }}">{{ $game->statusLabel() }}</span>
            <span class="tag">BO{{ $game->best_of }}</span>
            <a href="{{ route('mod.index') }}" class="btn btn-ghost btn-xs">← All games</a>
            <form method="POST" action="{{ route('mod.games.copy', $game) }}" class="inline"
                  onsubmit="return confirm('Make a new game with the same title, game, format and teams? (players still busy in another game are left out)')">
                @csrf
                <button type="submit" class="btn btn-ghost btn-xs" title="Same title, game, format, Discord server and teams — new date">⧉ Copy game</button>
            </form>
        </div>
    </div>

    <div class="stack">
        @if (! $game->hasTeams())
            @include('mod._create-teams')
        @else
        <div class="game-card">
            <div class="scoreline">
                <span class="t" style="color: {{ $game->teamA->color }}">{{ $game->teamA->name }}</span>
                <span class="s">{{ $wins[$game->team_a_id] }} : {{ $wins[$game->team_b_id] }}</span>
                <span class="t" style="color: {{ $game->teamB->color }}">{{ $game->teamB->name }}</span>
            </div>
            <p class="coin" style="text-align:center">
                Captains:
                <b>{{ $game->teamA->captain?->name ?? 'none' }}</b> /
                <b>{{ $game->teamB->captain?->name ?? 'none' }}</b>
                · <a href="#teams" style="color:var(--cyan)">edit teams &amp; captains</a>
            </p>
            @include('partials.game-meta', ['game' => $game])
            <form method="POST" action="{{ route('mod.games.schedule', $game) }}" class="form-row" style="justify-content:center">
                @csrf
                <label class="check" for="scheduled_at">🕒 Start time ({{ config('app.timezone') }})</label>
                <input type="datetime-local" id="scheduled_at" name="scheduled_at" value="{{ $game->scheduled_at?->format('Y-m-d\TH:i') }}">
                <button type="submit" class="btn btn-primary btn-xs">Save time</button>
                @if ($game->scheduled_at)
                    <button type="submit" name="clear" value="1" class="btn btn-ghost btn-xs">Clear</button>
                @endif
            </form>
        </div>

        @include('mod._teams-board')

        <div class="grid-2">
            {{-- Toss --}}
            <div class="panel">
                <h2>🪙 Toss</h2>
                @if ($game->tossWinner)
                    <p class="coin" data-toss-winner="{{ $game->toss_winner_id === $game->team_a_id ? 'a' : 'b' }}"><b>{{ $game->tossWinner->name }}</b> won the toss.</p>
                @else
                    <p class="hint">Flip a coin to decide who starts the veto.</p>
                @endif

                @if ($game->status === 'setup')
                    <div class="form-row" style="margin-top:12px">
                        <form method="POST" action="{{ route('mod.games.toss', $game) }}" data-coin @include('partials.coin-data')>
                            @csrf
                            <button class="btn btn-primary btn-xs" type="submit">{{ $game->tossWinner ? 'Re-flip' : 'Flip coin' }}</button>
                        </form>
                    </div>

                    <h3>Veto starts with</h3>
                    <form method="POST" action="{{ route('mod.games.starter', $game) }}" class="form-row">
                        @csrf
                        <select name="veto_starter_id" aria-label="Team that bans first">
                            <option value="" disabled @selected(! $game->veto_starter_id)>Choose…</option>
                            @foreach ($teams as $t)
                                <option value="{{ $t->id }}" @selected($game->veto_starter_id === $t->id)>{{ $t->name }}</option>
                            @endforeach
                        </select>
                        <button class="btn btn-ghost btn-xs" type="submit">Set</button>
                    </form>
                    <p class="hint" style="margin-top:8px">The toss winner starts by default; change it if they choose to let the other team go first.</p>
                @else
                    <p class="coin" style="margin-top:8px">Veto started by <b>{{ $game->vetoStarter?->name ?? '—' }}</b>.</p>
                @endif
            </div>

            {{-- Map select --}}
            <div class="panel">
                <h2>🗺️ Map select</h2>
                @if ($game->status !== 'finished')
                    <form method="POST" action="{{ route('mod.games.title', $game) }}" class="form-row" style="margin-bottom:12px">
                        @csrf
                        <select name="game_title_id" aria-label="Game played">
                            @foreach ($titles as $t)
                                <option value="{{ $t->id }}" @selected($game->game_title_id === $t->id)>{{ $t->name }} ({{ $t->maps_count }} maps)</option>
                            @endforeach
                        </select>
                        <button class="btn btn-ghost btn-xs" type="submit" @if ($game->vetoes->isNotEmpty()) onclick="return confirm('Changing the game clears the current pick/ban. Continue?')" @endif>Change game</button>
                    </form>
                @endif
                @if ($game->status === 'setup')
                    <p class="hint">Start the pick/ban phase for captains, or skip it and set the map yourself.</p>
                    <div class="form-row" style="margin-top:12px">
                        <form method="POST" action="{{ route('mod.games.veto.start', $game) }}">
                            @csrf
                            <button class="btn btn-cyan btn-xs" type="submit" @disabled(! $game->veto_starter_id)>Start pick/ban</button>
                        </form>
                    </div>
                @elseif ($game->status === 'veto')
                    <p class="hint">Pick/ban in progress — captains act on <b>/game</b>. You can act for the team on turn below.</p>
                @else
                    <p class="hint">Maps are locked in.</p>
                @endif

                @if ($game->status !== 'finished')
                    <h3>Set map directly</h3>
                    <form method="POST" action="{{ route('mod.games.map', $game) }}" class="form-row">
                        @csrf
                        <select name="map_id" aria-label="Map">
                            @foreach ($allMaps as $m)
                                <option value="{{ $m->id }}">{{ $m->name }}</option>
                            @endforeach
                        </select>
                        <button class="btn btn-ghost btn-xs" type="submit" onclick="return confirm('Skip the veto and play this map?')">Set map</button>
                        <button class="btn btn-ghost btn-xs" type="submit" name="random" value="1" onclick="return confirm('Skip the veto and play a random map?')">🎲 Random</button>
                    </form>

                    @if ($game->status !== 'setup')
                        <form method="POST" action="{{ route('mod.games.veto.reset', $game) }}" style="margin-top:12px" onsubmit="return confirm('Clear all bans/picks and go back to setup?')">
                            @csrf
                            <button class="btn btn-danger btn-xs" type="submit">Reset veto</button>
                        </form>
                    @endif
                @endif
            </div>
        </div>

        {{-- Check-in --}}
        <div class="panel checkin-panel" id="checkin">
            <h2>🚦 Check-in <small>teams have {{ \App\Models\Game::CHECKIN_MINUTES }} min to join, or the no-show team is disqualified</small></h2>

            @if ($game->wonByForfeit())
                <p class="coin"><b style="color: {{ $game->forfeitTeam?->color }}">{{ $game->forfeitTeam?->name }}</b> was disqualified for not joining — <b style="color: {{ $game->winner?->color }}">{{ $game->winner?->name }}</b> wins. Change the winner below to undo.</p>
            @elseif ($game->checkinOpen())
                <div class="ci-board">
                    @foreach ([$game->teamA, $game->teamB] as $t)
                        @php($in = $game->hasJoined($t->id))
                        <div @class(['ci-card', $t->side, 'in' => $in])>
                            <span class="side-chip {{ $t->side }}">{{ $t->sideLabel() }}</span>
                            <b>{{ $t->name }}</b>
                            <span class="ci-state">{{ $in ? '✓ Joined '.($t->id === $game->team_a_id ? $game->team_a_joined_at : $game->team_b_joined_at)->format('g:i:s A') : 'Waiting…' }}</span>
                            @if (auth()->user()->is_admin)
                                <form method="POST" action="{{ route('admin.checkin.joined', $game) }}">
                                    @csrf
                                    <input type="hidden" name="team_id" value="{{ $t->id }}">
                                    <input type="hidden" name="joined" value="{{ $in ? 0 : 1 }}">
                                    <button type="submit" class="btn btn-xs {{ $in ? 'btn-ghost' : ($t->side === 'red' ? 'btn-red' : 'btn-blue') }}">{{ $in ? 'Undo' : $t->sideLabel().' joined' }}</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                    <div class="ci-clock">
                        <span class="ci-timer big" data-deadline="{{ $game->checkin_deadline->toIso8601String() }}">…</span>
                        <span class="hint">deadline {{ $game->checkin_deadline->format('g:i:s A') }}</span>
                        @if (auth()->user()->is_admin)
                            <div class="form-row" style="justify-content:center">
                                <form method="POST" action="{{ route('admin.checkin.buffer', $game) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-primary btn-xs">+{{ \App\Models\Game::BUFFER_MINUTES }} min</button>
                                </form>
                                <form method="POST" action="{{ route('admin.checkin.cancel', $game) }}" onsubmit="return confirm('Cancel check-in?')">
                                    @csrf
                                    <button type="submit" class="btn btn-ghost btn-xs">Cancel</button>
                                </form>
                            </div>
                        @endif
                    </div>
                </div>
            @elseif ($game->checkin_resolved_at && $game->team_a_joined_at && $game->team_b_joined_at)
                <p class="coin">✅ Both teams joined — check-in complete.</p>
            @elseif ($game->checkin_resolved_at)
                <p class="coin">⏱️ Check-in expired and neither team joined — no disqualification. Start it again or set the result manually.</p>
            @else
                <p class="hint">Start check-in when the game is about to begin. Mark each team as they join; if time runs out with only one team in, the other team is disqualified and loses.</p>
            @endif

            @if (auth()->user()->is_admin && $game->status !== 'finished' && ! $game->checkinOpen())
                <form method="POST" action="{{ route('admin.checkin.start', $game) }}" style="margin-top:12px">
                    @csrf
                    <button type="submit" class="btn btn-cyan btn-xs">{{ $game->checkin_started_at ? 'Restart' : 'Start' }} check-in ({{ \App\Models\Game::CHECKIN_MINUTES }} min)</button>
                </form>
            @elseif (! auth()->user()->is_admin)
                <p class="hint" style="margin-top:8px">Only admins can run check-in.</p>
            @endif
        </div>

        {{-- Discord --}}
        <div class="panel" id="discord">
            <h2>🎧 Discord <small>move each team into its own voice channel</small></h2>
            @php($sel = collect(\App\Services\Discord::serverStatus())->firstWhere('key', $game->discord_guild))
            @if ($sel && $sel['joined'] === false)
                <div class="checkin-status dq" style="justify-content:flex-start; text-align:left; margin-bottom:12px">
                    The bot isn't in <b>{{ $sel['label'] }}</b> yet — invite it first:
                </div>
                @include('partials.copy-link', ['url' => $sel['invite'], 'label' => 'Invite to '.$sel['label']])
                <div style="height:12px"></div>
            @endif
            @if (! $discordReady)
                @if ($inv = \App\Services\Discord::inviteUrl())
                    <h3>Invite the bot</h3>
                    @include('partials.copy-link', ['url' => $inv, 'label' => 'Bot invite link'])
                @endif
                <p class="hint">Discord isn't set up yet. Add <code>DISCORD_BOT_TOKEN</code> and <code>DISCORD_GUILD_SNYPETV</code> / <code>DISCORD_GUILD_ZENO</code> to the server's <code>.env</code>.</p>
            @else
                <form method="POST" action="{{ route('mod.games.discord', $game) }}" class="form-row">
                    @csrf
                    <label class="check" for="discord_guild">Server</label>
                    <select id="discord_guild" name="discord_guild">
                        <option value="">— Not on Discord —</option>
                        @foreach ($discordGuilds as $key => $g)
                            <option value="{{ $key }}" @selected($game->discord_guild === $key)>{{ $g['label'] }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-ghost btn-xs">Save</button>
                </form>
                @include('partials.contact-dev')

                <div class="form-row" style="margin-top:14px">
                    <form method="POST" action="{{ route('mod.games.discord.move', $game) }}">
                        @csrf
                        <button type="submit" class="btn btn-cyan btn-xs" @disabled(! $game->discord_guild)>🔊 Move players to team channels</button>
                    </form>
                    <form method="POST" action="{{ route('mod.games.discord.return', $game) }}" onsubmit="return confirm('Move everyone back to where they were and delete the team channels?')">
                        @csrf
                        <button type="submit" class="btn btn-ghost btn-xs" @disabled(! $game->discord_guild)>↩ Move back &amp; clean up</button>
                    </form>
                </div>
                <p class="hint" style="margin-top:8px">
                    The bot creates a <b>{{ config('services.discord.category') }}</b> category with a voice channel per team ({{ $game->teamA->name }}, {{ $game->teamB->name }}) and moves each player who is <b>already in a voice channel</b> on that server.
                    It also runs automatically when check-in completes with both teams joined.
                    When the game finishes (winner declared or disqualification), everyone still in a team channel is moved back to where they were and the team channels are deleted.
                </p>
                @if ($game->discord_synced_at)
                    <p class="coin" style="margin-top:8px">Last move: <b>{{ $game->discord_sync_summary }}</b> · {{ $game->discord_synced_at->format('M j, g:i:s A') }}</p>
                @endif
                @if ($game->discord_cleaned_at)
                    <p class="coin">↩ Moved back &amp; channels cleaned up · {{ $game->discord_cleaned_at->format('M j, g:i:s A') }}</p>
                @endif
            @endif
        </div>

        {{-- Streams --}}
        <div class="panel">
            <h2>📺 Streams <small>shown under “Streamers live” on the homepage while this game is on</small></h2>
            @if ($game->streams->isEmpty())
                <p class="hint">No stream links yet. Add one below; with none, the homepage hides its watch buttons.</p>
            @else
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th>Platform</th><th>Link</th><th>Label</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($game->streams as $s)
                                <tr>
                                    <td>
                                        @include('partials.stream-button', ['s' => $s, 'sm' => true])
                                        @unless ($s->isSupported())<span class="tag live" title="Not shown on the site: only YouTube, Kick, TikTok and Twitch are allowed">Not allowed — remove</span>@endunless
                                    </td>
                                    <td><a href="{{ $s->url }}" target="_blank" rel="noopener" style="color:var(--cyan); word-break:break-all">{{ $s->url }}</a></td>
                                    <td>{{ $s->label ?? '—' }}</td>
                                    <td>
                                        <form method="POST" action="{{ route('mod.streams.destroy', $s) }}" onsubmit="return confirm('Remove this stream link?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-danger btn-xs">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <h3>Add stream link</h3>
                <form method="POST" action="{{ route('mod.streams.store', $game) }}" class="form-row">
                    @csrf
                    <input type="url" name="url" placeholder="https://kick.com/… · https://twitch.tv/… · https://youtube.com/@… · https://www.tiktok.com/@…/live" required maxlength="500" value="{{ old('url') }}" style="flex: 3 1 320px"
                           pattern="https?://((www|m)\.)?((youtube\.com|youtu\.be|kick\.com|twitch\.tv)/.+|tiktok\.com/@[A-Za-z0-9_.]{2,24}/live/?(\?.*)?)"
                           title="A YouTube, Kick or Twitch channel/video link, or a TikTok LIVE link (tiktok.com/@username/live)">
                    <input type="text" name="label" placeholder="Label (optional)" maxlength="60" value="{{ old('label') }}" style="flex: 1 1 140px">
                    <button type="submit" class="btn btn-primary btn-xs">+ Add</button>
                </form>
                <p class="hint" style="margin-top:8px">Only <b>YouTube</b>, <b>Kick</b>, <b>TikTok</b> and <b>Twitch</b> links are allowed. Paste the channel or video link; the platform is detected from it. TikTok must be the LIVE link: <code>https://www.tiktok.com/@username/live</code>.</p>
        </div>

        {{-- Veto board --}}
        @if ($game->status !== 'setup' || $game->vetoes->isNotEmpty())
            <div class="panel">
                <h2>Pick / ban</h2>
                @if ($step)
                    <div class="turn mine">
                        <span><b style="color: {{ $stepTeam->color }}">{{ $stepTeam->name }}</b> to <b>{{ strtoupper($step['action']) }}</b> · step {{ $step['index'] + 1 }} of {{ count($game->vetoSequence()) }}</span>
                        <form method="POST" action="{{ route('mod.games.veto.random', $game) }}">
                            @csrf
                            <button class="btn btn-ghost btn-xs" type="submit">🎲 Random {{ $step['action'] }} for them</button>
                        </form>
                    </div>
                @endif
                @include('partials.veto-board', [
                    'remaining' => $game->status === 'veto' ? $remaining : collect(),
                    'canAct' => (bool) $step,
                    'action' => route('mod.games.veto', $game),
                ])
            </div>
        @endif

        {{-- Scores --}}
        @if (in_array($game->status, ['live', 'finished']))
            <form method="POST" action="{{ route('mod.games.scores', $game) }}" class="panel">
                @csrf
                <h2>Scores</h2>

                <h3>Rounds per map</h3>
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th>Map</th><th class="num" style="color:{{ $game->teamA->color }}">{{ $game->teamA->name }}</th><th class="num" style="color:{{ $game->teamB->color }}">{{ $game->teamB->name }}</th></tr></thead>
                        <tbody>
                            @foreach ($game->playedMaps() as $gm)
                                <tr>
                                    <td><b>{{ $gm->map->name }}</b> <span class="tag {{ $gm->action === 'decider' ? 'cap' : 'mod' }}">{{ $gm->action }}</span></td>
                                    <td class="num"><input type="number" name="rounds[{{ $gm->id }}][a]" value="{{ $gm->team_a_rounds }}" min="0" max="99" aria-label="{{ $game->teamA->name }} rounds on {{ $gm->map->name }}"></td>
                                    <td class="num"><input type="number" name="rounds[{{ $gm->id }}][b]" value="{{ $gm->team_b_rounds }}" min="0" max="99" aria-label="{{ $game->teamB->name }} rounds on {{ $gm->map->name }}"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="grid-2" style="margin-top:8px">
                    @foreach ($teams as $t)
                        <div>
                            <h3 style="color: {{ $t->color }}">{{ $t->name }} — K / D / A</h3>
                            @if ($t->players->isEmpty())
                                <p class="hint">No players on this team.</p>
                            @else
                                <div class="table-wrap">
                                    <table class="data">
                                        <thead><tr><th>Player</th><th class="num">K</th><th class="num">D</th><th class="num">A</th></tr></thead>
                                        <tbody>
                                            @foreach ($t->players as $p)
                                                @php($s = $stats[$p->id] ?? null)
                                                <tr>
                                                    <td>{{ $p->name }} @if ($t->captain_id === $p->id) <span class="tag cap">C</span> @endif</td>
                                                    <td class="num"><input type="number" name="stats[{{ $p->id }}][kills]" value="{{ $s?->kills ?? 0 }}" min="0" max="999" aria-label="{{ $p->name }} kills"></td>
                                                    <td class="num"><input type="number" name="stats[{{ $p->id }}][deaths]" value="{{ $s?->deaths ?? 0 }}" min="0" max="999" aria-label="{{ $p->name }} deaths"></td>
                                                    <td class="num"><input type="number" name="stats[{{ $p->id }}][assists]" value="{{ $s?->assists ?? 0 }}" min="0" max="999" aria-label="{{ $p->name }} assists"></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div style="margin-top:16px"><button type="submit" class="btn btn-primary">Save scores</button></div>
            </form>

            {{-- Winner --}}
            <div class="panel">
                <h2>🏆 Winner</h2>
                @php($suggest = $wins[$game->team_a_id] === $wins[$game->team_b_id] ? null : ($wins[$game->team_a_id] > $wins[$game->team_b_id] ? $game->team_a_id : $game->team_b_id))
                <form method="POST" action="{{ route('mod.games.winner', $game) }}" class="form-row">
                    @csrf
                    <select name="winner_id" aria-label="Winner">
                        <option value="">— Undecided —</option>
                        @foreach ($teams as $t)
                            <option value="{{ $t->id }}" @selected(($game->winner_id ?? $suggest) === $t->id)>{{ $t->name }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-primary btn-xs" type="submit">{{ $game->winner ? 'Update' : 'Declare winner' }}</button>
                </form>
                <p class="hint" style="margin-top:8px">
                    @if ($game->winner)
                        {{ $game->winner->name }} won · finished {{ $game->finished_at?->format('M j, H:i') }}.
                    @elseif ($suggest)
                        Based on round scores, {{ $suggest === $game->team_a_id ? $game->teamA->name : $game->teamB->name }} is ahead.
                    @else
                        Declaring a winner marks the game finished.
                    @endif
                </p>
            </div>
        @endif

        @include('mod._overlay')

        {{-- Restart + backups --}}
        <div class="panel" id="backups">
            <h2>♻️ Restart &amp; backups</h2>
            <p class="hint">Restarting resets toss, pick/ban, round scores, K/D/A, winner and check-in back to the start. Name, game, format, teams, start time and streams stay. A backup is saved first, and every backup can be restored.</p>
            <form method="POST" action="{{ route('mod.games.restart', $game) }}" style="margin:12px 0 6px"
                  onsubmit="return confirm('Restart this game from the start? Current progress will be saved as a backup.')">
                @csrf
                <button type="submit" class="btn btn-danger btn-xs">↺ Restart game from start</button>
            </form>
            <h3>Backups</h3>
            @include('partials.backup-list', ['backups' => $game->backups->each->setRelation('game', $game)])
        </div>

        @endif

        <form method="POST" action="{{ route('mod.games.destroy', $game) }}" onsubmit="return confirm('Delete this game and all its scores?')">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-danger btn-xs">Delete game</button>
        </form>
    </div>
</div>

@include('partials.poll', ['gameId' => $game->id, 'stamp' => $game->stamp(), 'pinned' => true])
@endsection
