{{-- Public check-in / DQ status for a game card. $game --}}
@if ($game->wonByForfeit())
    <div class="checkin-status dq">
        ⚠️ <b>{{ $game->forfeitTeam?->name }}</b> didn't join in time — <b>{{ $game->winner?->name }}</b> wins by disqualification.
    </div>
@elseif ($game->checkinOpen())
    <div class="checkin-status open">
        <span class="ci-label">Check-in</span>
        @foreach ([$game->teamA, $game->teamB] as $t)
            <span @class(['ci-team', $t->side, 'in' => $game->hasJoined($t->id)])>
                {{ $game->hasJoined($t->id) ? '✓' : '…' }} {{ $t->name }}
            </span>
        @endforeach
        <span class="ci-timer" data-deadline="{{ $game->checkin_deadline->toIso8601String() }}">{{ max(0, now()->diffInSeconds($game->checkin_deadline, false)) }}s</span>
    </div>
@endif

@once
    @push('scripts')
    <script>
    (() => {
        // mm:ss countdown for check-in windows; reload when time is up so the server applies the result.
        const timers = document.querySelectorAll('[data-deadline]');
        if (!timers.length) return;
        let reloaded = false;
        const tick = () => timers.forEach(el => {
            const left = Math.round((new Date(el.dataset.deadline) - Date.now()) / 1000);
            const s = Math.max(0, left);
            el.textContent = `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')} left`;
            el.classList.toggle('urgent', left <= 60);
            if (left <= 0 && !reloaded) {
                reloaded = true;
                fetch(@json(route('api.game-state', ['game' => $game->id])), { headers: { Accept: 'application/json' }, cache: 'no-store' })
                    .finally(() => setTimeout(() => location.reload(), 500));
            }
        });
        tick(); setInterval(tick, 1000);
    })();
    </script>
    @endpush
@endonce
