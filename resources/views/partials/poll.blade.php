{{--
    Polls /api/game-state and refreshes the page when the game changes (in place on mod/admin pages, via soft-forms.js;
    a full reload elsewhere): veto step, scores, check-in result… The API call also applies check-in deadlines,
    so no server scheduler/cron is needed.
    Every 5s while a game is running or check-in is open; every 30s otherwise; paused while the tab is hidden
    and checked right away when it becomes visible again.
    $gameId = game to watch (null = current game), $stamp = Game::stamp(), $pinned = watch $gameId specifically
--}}
@push('scripts')
<script data-key="poll">
(() => {
    const url = @json(route('api.game-state', ($pinned ?? false) && ($gameId ?? null) ? ['game' => $gameId] : []));
    // $all = Game::happeningStamp(): watch every happening game (homepage). Otherwise one game.
    const watchAll = @json(isset($all));
    let last = watchAll ? @json($all ?? '') : @json(($gameId ?? '') . ':' . ($stamp ?? ''));
    const ACTIVE = ['setup', 'veto', 'live'];
    const FAST = 5000, SLOW = 30000;
    let timer = null;
    let delay = FAST;

    const schedule = () => { clearTimeout(timer); timer = document.hidden ? null : setTimeout(poll, delay); };

    async function poll() {
        try {
            const r = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (r.ok) {
                const s = await r.json();
                delay = (ACTIVE.includes(s.status) || s.checkin?.open || (watchAll && s.happening > 0)) ? FAST : SLOW;
                const now = watchAll ? (s.all ?? '') : `${s.id ?? ''}:${s.stamp ?? ''}`;
                // Don't wipe something the user is typing; try again next tick.
                if (now !== last && !document.activeElement?.matches('input, select, textarea') && !window.scrimsHasUnsaved?.()) {
                    // Mod/admin pages update in place (soft-forms.js); everywhere else, reload.
                    if (window.scrimsSoftRefresh) {
                        if (await window.scrimsSoftRefresh() !== false) last = now; // false: skipped, try next tick
                    } else {
                        location.reload();
                        return;
                    }
                }
            } else if (r.status === 429) {
                delay = SLOW;
            }
        } catch (_) {}
        schedule();
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) { clearTimeout(timer); timer = null; } else { poll(); }
    });
    schedule();
})();
</script>
@endpush
