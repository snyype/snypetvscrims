{{-- "I'm in" / "Leave" for an upcoming game. $g = Game (signups_count optional), $mine = array of game ids the viewer signed up for --}}
@if ($g->status !== 'finished')
    @php($in = in_array($g->id, $mine ?? [], true))
    <div class="signup">
        @auth
            @if (auth()->user()->isSuspended())
                <span class="hint">Suspended until {{ auth()->user()->suspended_until->format('M j') }}</span>
            @elseif (\App\Support\CurrentGame::teamFor(auth()->id()) && \App\Support\CurrentGame::gameFor(auth()->id())?->is($g))
                <span class="tag finished">✓ You're on {{ auth()->user()->team->name }}</span>
            @else
                <form method="POST" action="{{ route('games.signup', $g) }}">
                    @csrf
                    @if ($in)
                        <input type="hidden" name="leave" value="1">
                        <button type="submit" class="btn btn-ghost btn-xs signup-in" title="Click to leave the list">✓ You're in · Leave</button>
                    @else
                        <button type="submit" class="btn btn-primary btn-xs">✋ I'm in</button>
                    @endif
                </form>
            @endif
        @else
            <a href="{{ route('sso.redirect') }}" class="btn btn-ghost btn-xs">Sign in to join</a>
        @endauth
        @isset($g->signups_count)
            <span class="hint">{{ $g->signups_count }} signed up</span>
        @endisset
    </div>
@endif
