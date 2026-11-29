{{--
    The "Badge unlocked" reveal, shared by the whole site (signed-in pages only).
    window.scrimsBadgeReveal({ icon, name, kicker, rarity, color }) shows one and resolves when it closes.
    $unseen = badges that dropped (or were given) since the player's last page: revealed one after another on load.
--}}
@foreach ($unseen as $b)
    <template data-badge-reveal
              data-name="{{ $b->name }}"
              data-kicker="{{ $b->pivot_source === 'drop' ? 'Badge drop!' : 'You got a badge' }}"
              data-rarity="{{ $b->rarityLabel() }}"
              data-color="{{ $b->rarityColor() }}">@include($b->iconView(), ['size' => 140])</template>
@endforeach
<script>
(() => {
    const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

    window.scrimsBadgeReveal = ({ icon, name, kicker = 'Badge unlocked', rarity = '', color = '#ffb347' }) => new Promise(done => {
        const box = document.createElement('div');
        box.className = 'unlock';
        box.style.setProperty('--rc', color);
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-label', kicker + ': ' + name);
        box.innerHTML = '<div class="unlock-burst"></div><div class="unlock-card"><span class="unlock-kicker"></span>'
            + '<div class="unlock-icon">' + icon + '</div><b class="unlock-name"></b><span class="unlock-rarity"></span>'
            + '<span class="unlock-hint">Tap to continue</span></div>';
        box.querySelector('.unlock-kicker').textContent = kicker;
        box.querySelector('.unlock-name').textContent = name;
        const r = box.querySelector('.unlock-rarity');
        rarity ? (r.textContent = rarity) : r.remove();
        document.body.appendChild(box);

        let closed = false;
        const close = () => {
            if (closed) return;
            closed = true;
            box.classList.add('out');
            setTimeout(() => { box.remove(); done(); }, reduce ? 0 : 350);
        };
        box.addEventListener('click', close);
        document.addEventListener('keydown', function esc(e) { if (e.key === 'Escape') { document.removeEventListener('keydown', esc); close(); } });
        setTimeout(close, reduce ? 4000 : 3200);
    });

    // Drops waiting from the last game: one after another.
    const queued = [...document.querySelectorAll('template[data-badge-reveal]')];
    if (!queued.length) return;
    window.addEventListener('load', async () => {
        for (const t of queued) {
            await window.scrimsBadgeReveal({
                icon: t.innerHTML, name: t.dataset.name, kicker: t.dataset.kicker, rarity: t.dataset.rarity, color: t.dataset.color,
            });
        }
    });
})();
</script>
