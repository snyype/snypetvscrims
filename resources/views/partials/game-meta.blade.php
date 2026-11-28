{{-- Start time + check-in + where to watch, for a game card. $game (streams loaded) --}}
@include('partials.checkin-status', ['game' => $game])
@php($watch = $game->streams->filter->isSupported())
@if ($game->scheduled_at || $watch->isNotEmpty())
    <div class="game-meta">
        @if ($game->scheduled_at)
            <div class="when">
                <span class="when-icon" aria-hidden="true">🕒</span>
                <time datetime="{{ $game->scheduled_at->toIso8601String() }}" data-local-time>
                    {{ $game->scheduled_at->format('D, M j · g:i A') }} ({{ $game->scheduled_at->format('T') }})
                </time>
                @if ($game->status !== 'finished')
                    <span class="countdown" data-countdown="{{ $game->scheduled_at->toIso8601String() }}"></span>
                @endif
            </div>
        @endif
        @if ($watch->isNotEmpty())
            <div class="watch">
                <span class="hint">Watch:</span>
                @foreach ($watch as $s)
                    @include('partials.stream-button', ['s' => $s, 'sm' => true])
                @endforeach
            </div>
        @endif
    </div>
@endif

@include('partials.local-time-script')
