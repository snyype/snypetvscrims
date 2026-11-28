{{-- Start times in the viewer's timezone (data-local-time, ="time" for time only) + live countdowns (data-countdown). Include once per page. --}}
@once
    @push('scripts')
    <script>
    (() => {
        // Start times in the viewer's own timezone + a live countdown. Re-run safely after live updates.
        const fmt = new Intl.DateTimeFormat(undefined, { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short' });
        const timeOnly = new Intl.DateTimeFormat(undefined, { hour: 'numeric', minute: '2-digit', timeZoneName: 'short' });
        const localTimes = () => document.querySelectorAll('[data-local-time]:not([data-done])').forEach(el => {
            const d = new Date(el.getAttribute('datetime'));
            if (!isNaN(d)) el.textContent = (el.dataset.localTime === 'time' ? timeOnly : fmt).format(d);
            el.dataset.done = '1';
        });
        const tick = () => document.querySelectorAll('[data-countdown]').forEach(el => {
            const diff = new Date(el.dataset.countdown) - Date.now();
            const abs = Math.abs(diff), m = Math.round(abs / 60000), h = Math.floor(m / 60), d = Math.floor(h / 24);
            const span = d ? `${d}d ${h % 24}h` : h ? `${h}h ${m % 60}m` : `${m}m`;
            el.textContent = diff > 60000 ? `starts in ${span}` : diff > -60000 ? 'starting now' : `started ${span} ago`;
            el.classList.toggle('soon', diff > 0 && diff < 3600000);
        });
        const prev = window.scrimsHydrate;
        window.scrimsHydrate = () => { prev?.(); localTimes(); tick(); };
        localTimes(); tick();
        setInterval(tick, 30000);
    })();
    </script>
    @endpush
@endonce
