@extends('layouts.app')

@section('title', 'Settings')

@section('content')
<div class="wrap page">
    <div class="page-head">
        <h1><span class="script">Your</span><span class="block">Settings</span></h1>
        <p>Signed in as <b>{{ $me->name }}</b>. <a href="{{ route('players.show', $me) }}" style="color:var(--cyan);font-weight:700">View your profile →</a></p>
    </div>

    <div class="stack">
        <section class="panel settings-panel" id="redeem">
            <h2>🎟️ Redeem a code</h2>
            <form method="POST" action="{{ route('redeem') }}" class="redeem-form" data-redeem>
                @csrf
                <label for="redeem-code"><span class="hint">Badge codes look like <code>bdg-k-</code> followed by 12 letters and numbers. What you unlock shows up on your profile and in the lobby.</span></label>
                <div class="form-row">
                    <input id="redeem-code" type="text" name="code" value="{{ old('code') }}" required maxlength="60"
                           placeholder="bdg-k-xxxxxxxxxxxx" autocomplete="off" autocapitalize="off" spellcheck="false" autofocus>
                    <button type="submit" class="btn btn-primary">Redeem</button>
                </div>
                <p class="redeem-msg" data-redeem-msg role="status" aria-live="polite"></p>
            </form>
        </section>

        <section class="panel" id="badges">
            <h2>Your badges <small data-badge-count>{{ $me->badges->count() }}</small></h2>
            <div class="pbadges" data-badge-list>
                @foreach ($me->badges as $badge)
                    @include('partials.player-badge', ['badge' => $badge])
                @endforeach
                <p class="hint pbadges-empty" @if ($me->badges->isNotEmpty()) hidden @endif>No badges yet. Redeem a code above to get one.</p>
            </div>
        </section>
    </div>
</div>

@push('scripts')
<script>
(() => {
    // Redeem without leaving the page: the new badge flies in with an unlock reveal.
    const form = document.querySelector('[data-redeem]');
    if (!form) return;
    const input = form.querySelector('input[name=code]');
    const btn = form.querySelector('button');
    const msg = form.querySelector('[data-redeem-msg]');
    const list = document.querySelector('[data-badge-list]');
    const count = document.querySelector('[data-badge-count]');
    const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

    const say = (text, ok) => { msg.textContent = text; msg.classList.toggle('ok', ok); msg.classList.toggle('bad', !ok); };

    // The shared reveal from the layout (partials/badge-reveal), with the badge's rarity.
    const reveal = (data) => window.scrimsBadgeReveal
        ? window.scrimsBadgeReveal({ icon: data.icon, name: data.badge.name, kicker: 'Badge unlocked', rarity: data.badge.rarity, color: data.badge.color })
        : Promise.resolve();

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        btn.disabled = true;
        say('Checking…', true);
        try {
            const r = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(form),
            });
            const data = await r.json().catch(() => ({ ok: false, message: r.status === 429 ? 'Too many tries. Wait a minute and try again.' : 'Something went wrong. Try again.' }));
            if (!r.ok || !data.ok) {
                say(data.message || data.errors?.code?.[0] || (r.status === 429 ? 'Too many tries. Wait a minute and try again.' : 'That didn\'t work.'), false);
                form.classList.remove('shake'); void form.offsetWidth; form.classList.add('shake');
                return;
            }
            input.value = '';
            say(data.message, true);
            await reveal(data);
            list.querySelector('.pbadges-empty')?.setAttribute('hidden', '');
            list.insertAdjacentHTML('beforeend', data.html);
            const added = list.lastElementChild;
            added.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'center' });
            if (count) count.textContent = String(list.querySelectorAll('.pbadge').length);
        } catch (_) {
            say('Couldn\'t reach the server. Check your connection and try again.', false);
        } finally {
            btn.disabled = false;
        }
    });
})();
</script>
@endpush
@endsection
