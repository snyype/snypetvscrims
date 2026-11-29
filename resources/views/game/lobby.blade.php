@extends('layouts.app')

@section('title', 'Lobby')

@section('content')
@include('game._tabs')
<div class="wrap page" id="lobby-live" aria-live="polite">
    @include('game._lobby')
</div>

@push('scripts')
<script>
(() => {
    // Re-render the cards every 5s while the tab is visible (players joining, captain changes, check-in).
    const box = document.getElementById('lobby-live');
    const url = @json(route('game.lobby.live'));
    let hash = @json($lobbyHash);
    let busy = false;

    const refresh = async () => {
        if (busy || document.hidden) return;
        busy = true;
        try {
            const r = await fetch(`${url}?hash=${encodeURIComponent(hash)}`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (r.redirected || !r.headers.get('content-type')?.includes('json')) { location.reload(); return; }
            if (!r.ok) return;
            const data = await r.json();
            if (!data.unchanged) {
                hash = data.hash;
                box.innerHTML = data.html;
                window.scrimsHydrate?.();
            }
        } catch (_) {
            // try again next tick
        } finally {
            busy = false;
        }
    };

    setInterval(refresh, 5000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
})();
</script>
@endpush
@endsection
