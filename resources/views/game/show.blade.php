@extends('layouts.app')

@section('title', 'Game')

@section('content')
@include('game._tabs')
<div class="wrap live-bar">
    <button type="button" class="btn btn-ghost btn-xs" data-check-status>↻ Check game status</button>
    <span class="hint" data-live-status>Checking…</span>
</div>
<div class="wrap page" id="game-live" aria-live="polite">
    @include('game._live')
</div>

@if ($game && $game->hasTeams())
    {{-- Outside the live box so it isn't re-rendered (the preview would reload every 3s). --}}
    <div class="wrap" style="padding-bottom:60px">
        @include('mod._overlay')
    </div>
@endif

@push('scripts')
<script>
(() => {
    // 1) Ask once whether the game is still running. 2) Only then poll the pick/ban section every 3s.
    // 3) Stop polling as soon as the game is finished.
    const box = document.getElementById('game-live');
    const liveUrl = @json(route('game.live'));
    const stateUrl = @json(route('api.game-state', $game ? ['game' => $game->id] : []));
    const RUNNING = ['setup', 'veto', 'live'];
    let hash = @json($liveHash);
    let busy = false;
    let timer = null;

    const label = document.querySelector('[data-live-status]');
    const btn = document.querySelector('[data-check-status]');
    const LABELS = { setup: 'Setting up', veto: 'Map pick/ban', live: 'Live', finished: 'Finished' };
    const show = (status, extra = '') => {
        const running = RUNNING.includes(status);
        label.textContent = (status ? LABELS[status] ?? status : 'No game')
            + (running ? ' · live updates every 3s' : ' · live updates paused')
            + (extra ? ` · ${extra}` : '');
        label.classList.toggle('on', running);
    };

    const stop = () => { clearInterval(timer); timer = null; };

    const refresh = async (force = false) => {
        if (busy || (!force && document.hidden)) return null;
        // Don't wipe something being typed (e.g. the captain renaming the team).
        if (!force && box.contains(document.activeElement) && document.activeElement.matches('input, select, textarea')) return null;
        busy = true;
        try {
            const r = await fetch(`${liveUrl}?hash=${encodeURIComponent(hash)}`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (r.redirected || !r.headers.get('content-type')?.includes('json')) { location.reload(); return null; }
            if (!r.ok) return null;
            const data = await r.json();
            if (!data.unchanged) {
                hash = data.hash;
                const tossBefore = box.querySelector('[data-toss-winner]')?.dataset.tossWinner;
                box.innerHTML = data.html;
                window.scrimsHydrate?.();
                // The toss just happened (or changed): play the coin flip for the players watching.
                const toss = box.querySelector('[data-toss-winner]');
                if (toss && toss.dataset.tossWinner !== tossBefore && window.scrimsCoinFlip) {
                    const d = toss.dataset;
                    window.scrimsCoinFlip({ a: d.coinA, aColor: d.coinAColor, b: d.coinB, bColor: d.coinBColor }).land(d.tossWinner);
                }
            }
            if (!RUNNING.includes(data.status)) stop();   // finished (or no game): no more polling
            show(data.status);
            return data;
        } catch (_) {
            return null;
        } finally {
            busy = false;
        }
    };

    const start = () => { if (!timer) timer = setInterval(refresh, 3000); };
    window.scrimsRefresh = () => refresh(true);

    fetch(stateUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' })
        .then(r => r.json())
        .then(s => { show(s.status); if (RUNNING.includes(s.status)) start(); })
        .catch(() => { label.textContent = 'Live updates every 3s'; start(); }); // if the check fails, fall back to polling

    // Manual check: refresh now, and resume polling if a game is running again (e.g. a new game was created).
    btn.addEventListener('click', async () => {
        btn.disabled = true;
        const data = await refresh(true);
        if (data) {
            if (RUNNING.includes(data.status)) start();
            show(data.status, `checked ${new Date().toLocaleTimeString()}`);
        }
        btn.disabled = false;
    });
})();
</script>
@endpush
@endsection
