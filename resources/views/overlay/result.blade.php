@extends('overlay._base')
{{-- OBS: end-of-match card — winner, final score, MVP and each team's K/D/A. --}}
@section('overlay-title', 'Result')

@section('overlay-css')
    body { display: grid; place-items: center; }
    .card { display: grid; gap: .9em; padding: 1.3em 1.6em; min-width: 34em; }
    .top { display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; gap: .8em; }
    .top .n { font-size: 1.9em; } .top .n.a { text-align: right; }
    .score { font-size: 2.6em; font-variant-numeric: tabular-nums; }
    .winner { text-align: center; font-size: 1em; font-weight: 800; letter-spacing: .2em; text-transform: uppercase; color: #ffe08a; }
    .mvp { display: flex; align-items: center; justify-content: center; gap: .6em; padding: .5em .9em; border-radius: .6em; background: rgba(255,224,138,.1); border: 1px solid rgba(255,224,138,.35); font-weight: 700; }
    .mvp .anton { font-size: 1.3em; }
    .cols { display: grid; grid-template-columns: 1fr 1fr; gap: 1em; }
    table { width: 100%; border-collapse: collapse; font-size: .85em; }
    th { text-align: left; font-size: .7em; letter-spacing: .14em; text-transform: uppercase; color: var(--muted); padding: .3em .4em; }
    td { padding: .3em .4em; border-top: 1px solid rgba(255,255,255,.08); font-weight: 600; }
    td.n, th.n { text-align: center; font-variant-numeric: tabular-nums; }
    .waiting { text-align: center; color: var(--muted); font-weight: 700; }
    .card { animation: pop .5s ease both; }
@endsection

@section('overlay-body')
    <div class="card glass" data-card>
        <div class="top">
            <span class="n a anton ca shadow" data-a></span>
            <span class="score anton shadow" data-score></span>
            <span class="n b anton cb shadow" data-b></span>
        </div>
        <div class="winner" data-winner></div>
        <div class="mvp" data-mvp hidden></div>
        <div class="cols" data-cols></div>
        <div class="waiting" data-waiting hidden>Result coming up…</div>
    </div>
@endsection

@push('overlay-js')
<script>
window.overlayRender = (s) => {
    const q = sel => document.querySelector(sel);
    q('[data-a]').textContent = s.a.name;
    q('[data-b]').textContent = s.b.name;
    q('[data-score]').textContent = `${s.a.score} : ${s.b.score}`;
    const r = s.result;
    q('[data-waiting]').hidden = !!r;
    q('[data-winner]').textContent = r ? `🏆 ${s.winner === 'a' ? s.a.name : s.b.name} wins${r.forfeit ? ' by forfeit' : ''}` : '';
    const mvp = q('[data-mvp]');
    mvp.hidden = !(r && r.mvp);
    if (r && r.mvp) mvp.innerHTML = `⭐ MVP <span class="anton">${esc(r.mvp.name)}</span> ${r.mvp.k} / ${r.mvp.d} / ${r.mvp.a}`;
    const table = (rows, side) => `<table><thead><tr><th class="${side === 'a' ? 'ca' : 'cb'}">${esc(side === 'a' ? s.a.name : s.b.name)}</th><th class="n">K</th><th class="n">D</th><th class="n">A</th></tr></thead><tbody>`
        + rows.map(p => `<tr><td>${esc(p.name)}</td><td class="n">${p.k}</td><td class="n">${p.d}</td><td class="n">${p.a}</td></tr>`).join('')
        + `</tbody></table>`;
    q('[data-cols]').innerHTML = r && (r.a.length || r.b.length) ? table(r.a, 'a') + table(r.b, 'b') : '';
};
</script>
@endpush
