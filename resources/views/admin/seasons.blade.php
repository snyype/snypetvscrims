@extends('layouts.admin')

@section('title', 'Admin · Seasons')
@section('admin-title', 'Seasons')
@section('admin-lede', 'Each game has its own leaderboard season. Resetting ends the current season and starts the next one with an empty board. Old seasons are kept, not deleted.')

@section('admin')
    @foreach ($titles as $t)
        @php
            $board = $boards[$t->id];
            $next = \App\Support\Seasons::label($t->season + 1);
            $games = $played[$t->id.'-'.$t->season] ?? 0;
        @endphp
        <div class="panel season-panel" id="season-{{ $t->slug }}" style="--tc: {{ $t->color }}">
            <div class="season-head">
                <h2>
                    @include('partials.title-badge', ['t' => $t, 'full' => true])
                    @include('partials.season-badge', ['t' => $t])
                </h2>
                <form method="POST" action="{{ route('admin.seasons.reset', $t) }}"
                      onsubmit="return confirm('End {{ $t->name }} {{ $t->seasonLabel() }} and start {{ $next }}? The leaderboard starts empty. {{ $t->seasonLabel() }} stays viewable.')">
                    @csrf
                    <input type="hidden" name="season" value="{{ $t->season }}">
                    <button type="submit" class="btn btn-danger btn-xs">Reset {{ $t->seasonLabel() }} → start {{ $next }}</button>
                </form>
            </div>
            <p class="hint">
                {{ $t->season_started_at ? 'Started '.$t->season_started_at->format('M j, Y') : 'Running since the first game' }}
                · {{ $games }} finished {{ Str::plural('game', $games) }} · {{ $board->count() }} ranked {{ Str::plural('player', $board->count()) }}
                · <a href="{{ route('titles.show', $t) }}#leaderboard" style="color:var(--cyan);font-weight:700">Public leaderboard →</a>
            </p>

            <div style="margin-top:12px">
                @include('partials.leaderboard-table', ['rows' => $board->take(5), 'compact' => true])
            </div>

            @if ($history[$t->id]->isNotEmpty())
                <details style="margin-top:12px">
                    <summary class="hint">Past seasons ({{ $history[$t->id]->count() }})</summary>
                    <div class="table-wrap">
                        <table class="data">
                            <thead><tr><th>Season</th><th>Started</th><th>Ended</th><th>Reset by</th><th class="num">Games</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($history[$t->id] as $s)
                                    <tr>
                                        <td><b>{{ \App\Support\Seasons::label($s->number) }}</b></td>
                                        <td>{{ $s->started_at ? \Illuminate\Support\Carbon::parse($s->started_at)->format('M j, Y') : '—' }}</td>
                                        <td>{{ \Illuminate\Support\Carbon::parse($s->ended_at)->format('M j, Y') }}</td>
                                        <td>{{ $s->ended_by ?? '—' }}</td>
                                        <td class="num">{{ $played[$t->id.'-'.$s->number] ?? 0 }}</td>
                                        <td><a href="{{ route('titles.show', [$t, 'season' => $s->number]) }}#leaderboard" style="color:var(--cyan)">Leaderboard →</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @endif
        </div>
    @endforeach

    <div class="panel">
        <h2>From the command line</h2>
        <p class="hint">
            <code>php artisan reset:leaderboard</code> resets every game's current season.
            <code>php artisan reset:leaderboard s1</code> resets only the games on S1.
            Add <code>--game=cs2</code> for one game, and <code>--force</code> to skip the confirmation.
        </p>
    </div>
@endsection
