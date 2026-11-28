<!DOCTYPE html>
{{-- OBS browser source. Transparent page, scoreboard only. See OverlayController for options. --}}
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $state['a']['name'] }} vs {{ $state['b']['name'] }} — overlay</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anton&family=Inter:wght@600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --a: {{ $state['a']['color'] }};
            --b: {{ $state['b']['color'] }};
            --ink: #fff7ec;
            --muted: #c9b8e6;
            --scale: {{ $opts['scale'] }};
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { background: transparent; overflow: hidden; }
        body {
            font-family: 'Inter', system-ui, sans-serif; color: var(--ink);
            display: grid; place-items: start center; min-height: 100vh; padding: calc(16px * var(--scale));
            -webkit-font-smoothing: antialiased;
        }
        .board { display: grid; justify-items: center; gap: calc(6px * var(--scale)); font-size: calc(16px * var(--scale)); }
        .title {
            font-family: 'Anton', sans-serif; font-size: .95em; letter-spacing: .14em; text-transform: uppercase;
            color: var(--muted); text-shadow: 0 2px 10px rgba(0,0,0,.6);
        }
        .bar {
            display: grid; grid-template-columns: minmax(0, 1fr) auto auto auto minmax(0, 1fr); align-items: center;
            gap: .7em; padding: .45em .55em; border-radius: .9em; min-width: 30em;
        }
        .with-bg .bar {
            background: linear-gradient(135deg, rgba(14,8,30,.88), rgba(32,12,56,.82));
            border: 1px solid rgba(255,255,255,.14);
            box-shadow: 0 .9em 2.2em -.8em rgba(0,0,0,.85), inset 0 1px 0 rgba(255,255,255,.08);
        }
        .team {
            font-family: 'Anton', sans-serif; font-weight: 400; font-size: 1.9em; line-height: 1.05;
            text-transform: uppercase; letter-spacing: .02em;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 12em;
            text-shadow: 0 2px 12px rgba(0,0,0,.55);
        }
        .team.a { text-align: right; color: var(--a); }
        .team.b { text-align: left; color: var(--b); }
        .score {
            font-family: 'Anton', sans-serif; font-size: 2.3em; line-height: 1; min-width: 1.5em;
            padding: .12em .32em; border-radius: .22em; text-align: center; color: #fff;
            font-variant-numeric: tabular-nums;
            transition: transform .25s ease;
        }
        .score.a { background: color-mix(in srgb, var(--a) 78%, #000); box-shadow: 0 0 1em color-mix(in srgb, var(--a) 55%, transparent); }
        .score.b { background: color-mix(in srgb, var(--b) 78%, #000); box-shadow: 0 0 1em color-mix(in srgb, var(--b) 55%, transparent); }
        .score.bump { animation: bump .6s ease; }
        @keyframes bump { 0% { transform: scale(1); } 30% { transform: scale(1.28); filter: brightness(1.6); } 100% { transform: scale(1); } }
        .vs { font-family: 'Anton', sans-serif; font-size: 1.1em; color: var(--muted); letter-spacing: .08em; }
        .meta { display: flex; gap: .5em; align-items: center; font-size: .78em; font-weight: 800; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); text-shadow: 0 1px 8px rgba(0,0,0,.7); }
        .meta .live { color: #fff; background: #ff2e88; padding: .15em .5em; border-radius: .3em; }
        .meta .live::before { content: "● "; }
        .meta .done { color: #c9ffb3; }
        .meta [hidden] { display: none; }
        .win .team.a, .win .team.b { opacity: .55; }
        .win-a .team.a, .win-b .team.b { opacity: 1; }
        @media (prefers-reduced-motion: reduce) { .score.bump { animation: none; } }
    </style>
</head>
<body class="{{ $opts['bg'] ? 'with-bg' : '' }}">
    <div class="board" id="board" aria-live="polite">
        @if ($opts['title'])
            <div class="title" data-f="title">{{ $state['title'] }}</div>
        @endif
        <div class="bar">
            <div class="team a" data-f="a.name">{{ $state['a']['name'] }}</div>
            <div class="score a" data-f="a.score">{{ $state['a']['score'] }}</div>
            <div class="vs">VS</div>
            <div class="score b" data-f="b.score">{{ $state['b']['score'] }}</div>
            <div class="team b" data-f="b.name">{{ $state['b']['name'] }}</div>
        </div>
        <div class="meta">
            <span data-f="format">{{ $state['format'] }}</span>
            <span data-f="detail" @if (! $state['detail']) hidden @endif>{{ $state['detail'] }}</span>
            <span class="live" data-f="live" @if ($state['status'] !== 'live') hidden @endif>Live</span>
            <span class="done" data-f="done" @if ($state['status'] !== 'finished') hidden @endif>Final</span>
        </div>
    </div>

<script>
(() => {
    const url = @json(route('overlay.data', ['game' => $game, 'score' => $opts['mode']]));
    const board = document.getElementById('board');
    const root = document.documentElement.style;
    const $ = f => board.querySelector(`[data-f="${f}"]`);
    let last = @json($state);

    const set = (f, v) => { const el = $(f); if (el && el.textContent !== String(v)) el.textContent = v; };
    const bump = f => { const el = $(f); el.classList.remove('bump'); void el.offsetWidth; el.classList.add('bump'); };

    function apply(s) {
        set('a.name', s.a.name); set('b.name', s.b.name);
        set('title', s.title); set('format', s.format);
        if (s.a.score !== last.a.score) { set('a.score', s.a.score); bump('a.score'); }
        if (s.b.score !== last.b.score) { set('b.score', s.b.score); bump('b.score'); }
        const detail = $('detail'); detail.hidden = !s.detail; set('detail', s.detail ?? '');
        $('live').hidden = s.status !== 'live';
        $('done').hidden = s.status !== 'finished';
        root.setProperty('--a', s.a.color); root.setProperty('--b', s.b.color);
        board.classList.toggle('win', !!s.winner);
        board.classList.toggle('win-a', s.winner === 'a');
        board.classList.toggle('win-b', s.winner === 'b');
        last = s;
    }
    apply(last);

    // Poll every 2s; back off to 10s after errors (e.g. the site is briefly down) so OBS keeps running.
    let delay = 2000;
    async function tick() {
        try {
            const r = await fetch(url, { cache: 'no-store', headers: { Accept: 'application/json' } });
            if (r.ok) { apply(await r.json()); delay = 2000; } else { delay = 10000; }
        } catch (_) { delay = 10000; }
        setTimeout(tick, delay);
    }
    setTimeout(tick, delay);
})();
</script>
</body>
</html>
