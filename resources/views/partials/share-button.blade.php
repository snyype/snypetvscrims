{{--
    Share a match. Phones: the system share sheet. Desktop: a small menu (copy link, Discord, X, WhatsApp, Facebook, Reddit).
    The shared link is the public match page, which carries the rich preview (title, summary, match image).
    $game (teamA, teamB loaded)
--}}
@php
    // ?s=<version>: a new link whenever the card changes, so Discord & co. fetch a fresh preview instead of a cached one.
    $shareUrl = route('matches.show', ['game' => $game, 's' => \App\Support\MatchCard::version($game)]);
    $shareTitle = $game->teamA->name.' vs '.$game->teamB->name.' — '.$game->title;
    $shareText = \App\Support\MatchCard::summary($game);
    $enc = fn ($s) => rawurlencode($s);
@endphp
<div class="share" data-share data-url="{{ $shareUrl }}" data-title="{{ $shareTitle }}" data-text="{{ $shareText }}">
    <button type="button" class="btn btn-ghost btn-xs share-btn" aria-haspopup="true" aria-expanded="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 8l5-5 5 5M5 14v5a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Share
    </button>
    <div class="share-menu" role="menu" hidden>
        <div class="share-preview">
            <img src="{{ route('matches.card', ['game' => $game, 'v' => \App\Support\MatchCard::version($game)]) }}" alt="" loading="lazy" width="1200" height="630">
            <span>This is what people see when you post the link.</span>
        </div>
        <button type="button" role="menuitem" data-share-copy>🔗 <span>Copy link</span></button>
        <button type="button" role="menuitem" data-share-copy="discord">{!! $icons['discord'] !!} <span>Copy for Discord</span></button>
        <a role="menuitem" target="_blank" rel="noopener" href="https://twitter.com/intent/tweet?text={{ $enc($shareTitle) }}&url={{ $enc($shareUrl) }}">𝕏 <span>Post on X</span></a>
        <a role="menuitem" target="_blank" rel="noopener" href="https://wa.me/?text={{ $enc($shareTitle.' '.$shareUrl) }}">💬 <span>WhatsApp</span></a>
        <a role="menuitem" target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u={{ $enc($shareUrl) }}">ⓕ <span>Facebook</span></a>
        <a role="menuitem" target="_blank" rel="noopener" href="https://www.reddit.com/submit?url={{ $enc($shareUrl) }}&title={{ $enc($shareTitle) }}">👽 <span>Reddit</span></a>
        <span class="share-done" data-share-done hidden>Copied!</span>
    </div>
</div>

@once
    @push('scripts')
    <script>
    (() => {
        const closeAll = except => document.querySelectorAll('[data-share] .share-menu:not([hidden])').forEach(m => {
            if (m === except) return;
            m.hidden = true;
            m.closest('[data-share]').querySelector('.share-btn').setAttribute('aria-expanded', 'false');
        });

        document.addEventListener('click', async e => {
            const box = e.target.closest('[data-share]');
            if (!box) return closeAll();
            const menu = box.querySelector('.share-menu');
            const { url, title, text } = box.dataset;

            if (e.target.closest('.share-btn')) {
                // Phones / tablets: the system share sheet (Discord, WhatsApp, Instagram… whatever is installed).
                if (navigator.share && matchMedia('(hover: none)').matches) {
                    try { await navigator.share({ title, text, url }); } catch (_) {}
                    return;
                }
                closeAll(menu);
                menu.hidden = !menu.hidden;
                e.target.closest('.share-btn').setAttribute('aria-expanded', String(!menu.hidden));
                return;
            }

            const copy = e.target.closest('[data-share-copy]');
            if (copy) {
                // Discord: the link on its own line so the rich preview shows, with a short line above it.
                const value = copy.dataset.shareCopy === 'discord' ? `**${title}**\n${text}\n${url}` : url;
                try { await navigator.clipboard.writeText(value); } catch (_) {
                    const t = Object.assign(document.createElement('textarea'), { value });
                    document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove();
                }
                const done = box.querySelector('[data-share-done]');
                done.hidden = false;
                setTimeout(() => { done.hidden = true; closeAll(); }, 1200);
            }
        });
        document.addEventListener('keydown', e => { if (e.key === 'Escape') closeAll(); });
    })();
    </script>
    @endpush
@endonce
