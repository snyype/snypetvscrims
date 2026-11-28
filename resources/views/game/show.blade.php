@extends('layouts.app')

@section('title', 'Game')

@section('content')
<div class="wrap page" id="game-live" aria-live="polite">
    @include('game._live')
</div>

@push('scripts')
<script>
(() => {
    // Captains / players: fetch the latest pick-ban state every 3 seconds and swap it in (no full reload).
    const box = document.getElementById('game-live');
    const url = @json(route('game.live'));
    let hash = @json($liveHash);
    let busy = false;

    const refresh = async () => {
        if (busy || document.hidden) return;
        // Don't wipe something being typed (e.g. the captain renaming the team).
        if (box.contains(document.activeElement) && document.activeElement.matches('input, select, textarea')) return;
        busy = true;
        try {
            const r = await fetch(`${url}?hash=${encodeURIComponent(hash)}`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (r.redirected || !r.headers.get('content-type')?.includes('json')) { location.reload(); return; }
            if (!r.ok) return;
            const data = await r.json();
            if (data.unchanged) return;
            hash = data.hash;
            box.innerHTML = data.html;
            window.scrimsHydrate?.();
        } catch (_) {
        } finally {
            busy = false;
        }
    };

    window.scrimsRefresh = refresh;
    setInterval(refresh, 3000);
})();
</script>
@endpush
@endsection
