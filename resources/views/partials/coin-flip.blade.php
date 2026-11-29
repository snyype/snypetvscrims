{{--
    Coin toss animation, shared by the mod game page and the player Match page.

    const coin = window.scrimsCoinFlip({ a, aColor, b, bColor });   // starts spinning straight away
    coin.land('a' | 'b');                                           // lands on that team (after at least ~1s of spin)
    coin.cancel();                                                  // e.g. the request failed

    Team A is heads, team B tails. With reduced motion there's no spin: it just shows the winner.
--}}
<script>
(() => {
    const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const initial = (name) => {
        const words = String(name || '?').replace(/^team\s+/i, '').trim().split(/\s+/);
        return (words[0]?.[0] || '?').toUpperCase() + (words[1]?.[0] || '').toUpperCase();
    };
    const face = (cls, name, color) => {
        const f = document.createElement('div');
        f.className = 'coin3d-face ' + cls;
        f.style.setProperty('--fc', color || '#ffb347');
        const i = document.createElement('b');
        i.textContent = initial(name);
        const n = document.createElement('span');
        n.textContent = String(name || '').replace(/^team\s+/i, ''); // "Team Mercyless" → "Mercyless": room on the coin
        f.append(i, n);
        return f;
    };

    window.scrimsCoinFlip = ({ a, aColor, b, bColor } = {}) => {
        const box = document.createElement('div');
        box.className = 'coinflip';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-label', 'Coin toss');
        const stage = document.createElement('div');
        stage.className = 'coin3d-stage';
        const coin = document.createElement('div');
        coin.className = 'coin3d spinning';
        coin.append(face('heads', a, aColor), face('tails', b, bColor));
        const edge = document.createElement('div');
        edge.className = 'coin3d-shadow';
        stage.append(coin, edge);
        const title = document.createElement('p');
        title.className = 'coinflip-title';
        title.textContent = 'Flipping…';
        const hint = document.createElement('span');
        hint.className = 'coinflip-hint';
        box.append(stage, title, hint);
        document.body.appendChild(box);

        const started = performance.now();
        let closed = false;
        const close = () => {
            if (closed) return;
            closed = true;
            box.classList.add('out');
            setTimeout(() => box.remove(), 300);
        };
        box.addEventListener('click', () => box.classList.contains('landed') && close());
        const onKey = (e) => { if (e.key === 'Escape') { document.removeEventListener('keydown', onKey); close(); } };
        document.addEventListener('keydown', onKey);

        return {
            land(side) {
                const wait = reduce ? 0 : Math.max(0, 1100 - (performance.now() - started));
                setTimeout(() => {
                    if (closed) return;
                    const name = side === 'a' ? a : b;
                    const color = side === 'a' ? aColor : bColor;
                    // Swap the endless spin for a few last turns that settle on the winning face (heads = A, tails = B).
                    coin.style.setProperty('--land', (side === 'a' ? 1800 : 1980) + 'deg');
                    coin.classList.remove('spinning');
                    if (reduce) coin.style.transform = `rotateY(${side === 'a' ? 0 : 180}deg)`;
                    else coin.classList.add('landing');
                    setTimeout(() => {
                        box.classList.add('landed');
                        box.style.setProperty('--wc', color || '#ffb347');
                        title.textContent = '';
                        const w = document.createElement('b');
                        w.textContent = name;
                        title.append(w, ' wins the toss!');
                        hint.textContent = 'Tap to close';
                        setTimeout(close, 2600);
                    }, reduce ? 0 : 1150);
                }, wait);
            },
            cancel: close,
        };
    };
})();
</script>
