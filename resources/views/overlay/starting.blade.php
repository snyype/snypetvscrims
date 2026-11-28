@extends('overlay._base')
{{-- OBS: "starting soon" screen with a countdown to the start time. --}}
@section('overlay-title', 'Starting soon')

@section('overlay-css')
    body { display: grid; place-items: center; }
    .card { display: grid; justify-items: center; gap: .6em; padding: 1.4em 2.4em; text-align: center; }
    .kicker { font-size: .9em; font-weight: 800; letter-spacing: .3em; text-transform: uppercase; color: #ff2e88; }
    .title { font-size: 1.3em; color: var(--muted); }
    .vs { display: flex; gap: .7em; align-items: baseline; font-size: 2.6em; line-height: 1.05; }
    .vs i { font-style: normal; font-size: .45em; color: var(--muted); }
    .clock { font-size: 4.4em; line-height: 1; font-variant-numeric: tabular-nums; background: linear-gradient(90deg, var(--a), var(--b)); -webkit-background-clip: text; background-clip: text; color: transparent; }
    .when { font-size: .9em; font-weight: 700; color: var(--muted); }
@endsection

@section('overlay-body')
    <div class="card glass">
        <span class="kicker">Starting soon</span>
        <span class="title anton" data-title>{{ $state['title'] }}</span>
        <div class="vs anton shadow"><span class="ca" data-a>{{ $state['a']['name'] }}</span><i>vs</i><span class="cb" data-b>{{ $state['b']['name'] }}</span></div>
        <div class="clock anton" data-clock>--:--</div>
        <div class="when" data-when></div>
    </div>
@endsection

@push('overlay-js')
<script>
(() => {
    let at = null;
    const clock = document.querySelector('[data-clock]'), when = document.querySelector('[data-when]');
    const fmt = new Intl.DateTimeFormat(undefined, { weekday: 'short', hour: 'numeric', minute: '2-digit' });
    const tick = () => {
        if (!at) { clock.textContent = 'SOON'; when.textContent = ''; return; }
        const s = Math.max(0, Math.round((at - Date.now()) / 1000));
        const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), sec = s % 60;
        clock.textContent = s === 0 ? 'LIVE NOW' : (h ? `${h}:${String(m).padStart(2, '0')}:${String(sec).padStart(2, '0')}` : `${m}:${String(sec).padStart(2, '0')}`);
        when.textContent = fmt.format(at);
    };
    window.overlayRender = (s) => {
        document.querySelector('[data-title]').textContent = s.title;
        document.querySelector('[data-a]').textContent = s.a.name;
        document.querySelector('[data-b]').textContent = s.b.name;
        at = s.scheduled_at ? new Date(s.scheduled_at) : null;
        tick();
    };
    setInterval(tick, 1000);
})();
</script>
@endpush
