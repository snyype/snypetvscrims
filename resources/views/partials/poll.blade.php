{{-- Reloads the page when the current game changes (veto step, toss, scores…). $stamp = Game::stamp() --}}
@push('scripts')
<script>
(() => {
    const url = @json(route('game.state', ($pinned ?? false) && ($gameId ?? null) ? ['game' => $gameId] : []));
    let last = @json(($gameId ?? null) . ':' . ($stamp ?? ''));
    setInterval(async () => {
        if (document.hidden || document.activeElement?.matches('input, select, textarea')) return;
        try {
            const r = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!r.ok) return;
            const s = await r.json();
            const now = `${s.id ?? ''}:${s.stamp ?? ''}`;
            if (last && now !== last) location.reload();
        } catch (_) {}
    }, 3000);
})();
</script>
@endpush
