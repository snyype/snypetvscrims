{{-- $t = GameTitle, $season = int (default: its current season). A past season shows without the live dot. --}}
@if ($t)
    @php
        $n = $season ?? $t->season;
        $current = $n === $t->season;
    @endphp
    <span @class(['season-badge', 'past' => ! $current]) style="--tc: {{ $t->color }}" title="{{ $t->name }} leaderboard {{ $current ? 'season running now' : 'season (ended)' }}">
        @if ($current)<span class="season-dot" aria-hidden="true"></span>@endif
        Season {{ $n }}
    </span>
@endif
