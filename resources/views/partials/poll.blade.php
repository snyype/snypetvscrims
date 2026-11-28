{{--
    Polls /api/game-state every 5 seconds and reloads the page when the game changes
    (veto step, scores, check-in result…). The API call also applies check-in deadlines,
    so no server scheduler/cron is needed.
    $gameId = game to watch (null = current game), $stamp = Game::stamp(), $pinned = watch $gameId specifically
--}}
@push('scripts')
<script>
(() => {
    const url = @json(route('api.game-state', ($pinned ?? false) && ($gameId ?? null) ? ['game' => $gameId] : []));
    const last = @json(($gameId ?? '') . ':' . ($stamp ?? ''));
    const poll = async () => {
        if (document.hidden) return;
        try {
            const r = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!r.ok) return;
            const s = await r.json();
            const now = `${s.id ?? ''}:${s.stamp ?? ''}`;
            if (now === last) return;
            // Don't wipe something the user is typing; try again next tick.
            if (document.activeElement?.matches('input, select, textarea')) return;
            location.reload();
        } catch (_) {}
    };
    setInterval(poll, 5000);
})();
</script>
@endpush
