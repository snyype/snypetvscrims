{{-- One game on /calendar. $g (gameTitle, teamA, teamB, signups_count), $mine --}}
<div class="cal-row">
    <div class="cal-time">
        @if ($g->scheduled_at)
            <time datetime="{{ $g->scheduled_at->toIso8601String() }}" data-local-time="time">{{ $g->scheduled_at->format('g:i A') }}</time>
            <span class="countdown" data-countdown="{{ $g->scheduled_at->toIso8601String() }}"></span>
        @else
            <span class="hint">TBA</span>
        @endif
    </div>
    <div class="cal-main">
        <div class="cal-title">
            @if ($g->hasTeams())
                <a href="{{ route('matches.show', $g) }}">{{ $g->title }}</a>
            @else
                <b>{{ $g->title }}</b>
            @endif
            @include('partials.title-badge', ['t' => $g->gameTitle])
            <span class="tag">BO{{ $g->best_of }}</span>
        </div>
        <div class="su-match">
            @if ($g->hasTeams())
                <b style="color: {{ $g->teamA->color }}">{{ $g->teamA->name }}</b> <span>vs</span> <b style="color: {{ $g->teamB->color }}">{{ $g->teamB->name }}</b>
            @else
                <span class="hint">Teams not picked yet</span>
            @endif
        </div>
    </div>
    <div class="cal-actions">
        @include('partials.signup-button', ['g' => $g, 'mine' => $mine])
        @if ($g->scheduled_at)
            <a href="{{ \App\Http\Controllers\CalendarController::googleUrl($g) }}" target="_blank" rel="noopener" class="btn btn-ghost btn-xs">+ Google Calendar</a>
            <a href="{{ route('calendar.game', $g) }}" class="btn btn-ghost btn-xs" download>.ics</a>
        @endif
    </div>
</div>
