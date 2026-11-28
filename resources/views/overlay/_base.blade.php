<!DOCTYPE html>
{{-- Shared shell for OBS overlays: transparent page, our fonts, polls the game state every 2s and calls window.overlayRender(state, previous). --}}
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('overlay-title') — overlay</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anton&family=Inter:wght@600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --a: {{ $state['a']['color'] }}; --b: {{ $state['b']['color'] }}; --ink: #fff7ec; --muted: #c9b8e6; --scale: {{ $opts['scale'] }}; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { background: transparent; overflow: hidden; }
        body { font-family: 'Inter', system-ui, sans-serif; color: var(--ink); min-height: 100vh; padding: calc(16px * var(--scale)); font-size: calc(16px * var(--scale)); -webkit-font-smoothing: antialiased; }
        .glass { background: linear-gradient(135deg, rgba(14,8,30,.9), rgba(32,12,56,.84)); border: 1px solid rgba(255,255,255,.14); box-shadow: 0 .9em 2.2em -.8em rgba(0,0,0,.85), inset 0 1px 0 rgba(255,255,255,.08); border-radius: .9em; }
        .no-bg .glass { background: none; border-color: transparent; box-shadow: none; }
        .anton { font-family: 'Anton', sans-serif; font-weight: 400; text-transform: uppercase; letter-spacing: .02em; }
        .ca { color: var(--a); } .cb { color: var(--b); }
        .shadow { text-shadow: 0 2px 12px rgba(0,0,0,.6); }
        [hidden] { display: none !important; }
        @keyframes pop { 0% { transform: scale(.85); opacity: 0; } 60% { transform: scale(1.05); opacity: 1; } 100% { transform: scale(1); } }
        @media (prefers-reduced-motion: reduce) { * { animation: none !important; transition: none !important; } }
        @yield('overlay-css')
    </style>
</head>
<body class="{{ $opts['bg'] ? '' : 'no-bg' }}">
    @yield('overlay-body')
<script>
(() => {
    const url = @json(route('overlay.data', ['game' => $game, 'score' => $opts['mode']]));
    const root = document.documentElement.style;
    window.esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    let last = @json($state);
    const apply = (s, prev) => {
        root.setProperty('--a', s.a.color); root.setProperty('--b', s.b.color);
        window.overlayRender?.(s, prev);
        last = s;
    };
    window.addEventListener('DOMContentLoaded', () => apply(last, null));
    let delay = 2000;
    async function tick() {
        try {
            const r = await fetch(url, { cache: 'no-store', headers: { Accept: 'application/json' } });
            if (r.ok) { const s = await r.json(); if (JSON.stringify(s) !== JSON.stringify(last)) apply(s, last); delay = 2000; } else { delay = 10000; }
        } catch (_) { delay = 10000; }
        setTimeout(tick, delay);
    }
    setTimeout(tick, delay);
})();
</script>
@stack('overlay-js')
</body>
</html>
