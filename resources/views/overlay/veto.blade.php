@extends('overlay._base')
{{-- OBS: live map veto — bans, picks and maps left, with whose turn it is. --}}
@section('overlay-title', 'Map veto')

@section('overlay-css')
    .wrap { display: grid; gap: .7em; justify-items: center; }
    .head { display: flex; align-items: center; gap: .8em; padding: .5em 1em; }
    .head .t { font-size: 1.5em; }
    .turn { font-size: .85em; font-weight: 800; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); }
    .turn b { padding: .15em .5em; border-radius: .3em; color: #fff; }
    .turn b.a { background: color-mix(in srgb, var(--a) 75%, #000); } .turn b.b { background: color-mix(in srgb, var(--b) 75%, #000); }
    .maps { display: flex; gap: .6em; flex-wrap: wrap; justify-content: center; max-width: 60em; }
    .map { position: relative; width: 8.5em; height: 5.2em; border-radius: .6em; overflow: hidden; background: #1a1030 center/cover; border: 2px solid rgba(255,255,255,.14); animation: pop .4s ease both; }
    .map::after { content: ""; position: absolute; inset: 0; background: linear-gradient(180deg, rgba(0,0,0,.05), rgba(0,0,0,.75)); }
    .map .name { position: absolute; left: .5em; right: .5em; bottom: .35em; z-index: 1; font-size: 1.05em; }
    .map .tag { position: absolute; top: .35em; left: .4em; z-index: 1; font-size: .62em; font-weight: 800; letter-spacing: .1em; text-transform: uppercase; padding: .2em .45em; border-radius: .3em; background: rgba(0,0,0,.6); }
    .map.ban { filter: grayscale(1) brightness(.6); }
    .map.ban .name { text-decoration: line-through; text-decoration-thickness: .12em; }
    .map.pick.a, .map.ban.a { border-color: var(--a); } .map.pick.b, .map.ban.b { border-color: var(--b); }
    .map.decider { border-color: #ffe08a; box-shadow: 0 0 1.2em rgba(255,224,138,.45); }
    .map.left { opacity: .8; border-style: dashed; }
@endsection

@section('overlay-body')
    <div class="wrap">
        <div class="head glass">
            <span class="t anton ca shadow" data-a>{{ $state['a']['name'] }}</span>
            <span class="anton" style="color:var(--muted)">VS</span>
            <span class="t anton cb shadow" data-b>{{ $state['b']['name'] }}</span>
        </div>
        <div class="turn" data-turn></div>
        <div class="maps" data-maps></div>
    </div>
@endsection

@push('overlay-js')
<script>
window.overlayRender = (s) => {
    document.querySelector('[data-a]').textContent = s.a.name;
    document.querySelector('[data-b]').textContent = s.b.name;
    const v = s.veto, name = side => side === 'a' ? s.a.name : side === 'b' ? s.b.name : '';
    const turn = document.querySelector('[data-turn]');
    turn.innerHTML = v.turn
        ? `<b class="${v.turn.side}">${esc(name(v.turn.side))}</b> to ${v.turn.action} · step ${v.turn.step} of ${v.turn.of}`
        : (v.done.length ? (v.open ? '' : 'Maps locked in') : 'Map veto starts soon');
    const card = (m, cls, tag) => `<div class="map ${cls}" style="${m.image ? `background-image:url('${encodeURI(m.image)}')` : ''}">`
        + (tag ? `<span class="tag">${esc(tag)}</span>` : '') + `<span class="name anton">${esc(m.map)}</span></div>`;
    document.querySelector('[data-maps]').innerHTML =
        v.done.map(m => card(m, `${m.action} ${m.side ?? ''}`, m.action === 'decider' ? 'Decider' : `${m.action} · ${name(m.side)}`)).join('')
        + v.left.map(m => card(m, 'left', '')).join('');
};
</script>
@endpush
