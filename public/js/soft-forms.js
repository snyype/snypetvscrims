/*
 * Soft forms: mod and admin actions without a page reload.
 *
 * Any POST form inside [data-soft-root] is sent in the background. The page that comes back
 * (Laravel redirects back after every action) is morphed into the current one with idiomorph,
 * so only what changed is touched: scroll position, open <details>, focus and anything being typed
 * stay put, and scripts attached to elements keep working. Flash messages become toasts, and the
 * section you clicked in glows briefly so you can see what changed.
 *
 * Falls back to a normal navigation whenever something is off (another page, not HTML, no idiomorph).
 * Opt a form out with data-hard. Confirm prompts (onsubmit / onclick "return confirm(...)") still run first.
 *
 * Also exposes window.scrimsSoftRefresh(): re-fetch the current page and morph it in (used by the poller).
 */
(() => {
    const root = () => document.querySelector('[data-soft-root]');
    if (!window.Idiomorph || !root()) return;

    const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---------- toasts ---------- */
    const toasts = (() => {
        let box = document.querySelector('.toasts');
        if (!box) {
            box = document.createElement('div');
            box.className = 'toasts';
            box.setAttribute('aria-live', 'polite');
            document.body.appendChild(box);
        }
        return box;
    })();

    const toast = (text, kind = 'ok', html = null) => {
        const t = document.createElement('div');
        t.className = 'toast ' + kind;
        t.setAttribute('role', kind === 'err' ? 'alert' : 'status');
        html ? t.append(...html) : (t.textContent = text);
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'toast-x';
        close.setAttribute('aria-label', 'Dismiss');
        close.textContent = '×';
        close.addEventListener('click', () => dismiss(t));
        t.appendChild(close);
        toasts.appendChild(t);
        setTimeout(() => dismiss(t), kind === 'err' ? 8000 : 4500);
    };
    const dismiss = (t) => {
        if (!t.isConnected) return;
        t.classList.add('out');
        setTimeout(() => t.remove(), reduceMotion ? 0 : 250);
    };

    /* ---------- page scripts pushed with @push('scripts') ---------- */
    // Run any that the new page has and this one hasn't (e.g. the team board after "Create teams").
    const keyOf = (s) => s.dataset.key || s.textContent.trim();
    const ran = new Set([...document.querySelectorAll('[data-page-scripts] script')].map(keyOf));
    const runNewScripts = (doc) => {
        doc.querySelectorAll('[data-page-scripts] script').forEach((s) => {
            const key = keyOf(s);
            if (ran.has(key)) return;
            ran.add(key);
            const n = document.createElement('script');
            n.textContent = s.textContent;
            document.querySelector('[data-page-scripts]')?.appendChild(n);
        });
    };

    /* ---------- fields the user has edited but not sent ---------- */
    const isDirty = (el) => {
        if (el.nodeType !== 1) return false;
        if (el.tagName === "TEXTAREA") return el.value !== el.defaultValue;
        if (el.tagName === "SELECT") return [...el.options].some((o) => o.selected !== o.defaultSelected);
        if (el.tagName !== "INPUT" || ["hidden", "submit", "button", "file", "reset", "image"].includes(el.type)) return false;
        return el.type === "checkbox" || el.type === "radio" ? el.checked !== el.defaultChecked : el.value !== el.defaultValue;
    };

    /* ---------- morph a fetched page in ---------- */
    // sent = the form that was just submitted (its fields take the server's fresh values); any other
    // field the user has changed and not sent yet is left exactly as it is.
    // quiet = a background refresh: its flash messages belong to an action's own response, so don't show them.
    const apply = (html, sent = null, quiet = false) => {
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const next = doc.querySelector('[data-soft-root]');
        if (!next) return false;

        // Flash messages become toasts instead of appearing at the top, out of sight.
        const flashes = [...next.querySelectorAll('.flash')];
        flashes.forEach((f) => f.remove());

        // Custom dropdowns (select.js) wrap each <select> in their own markup. Give the incoming
        // selects the same wrapper so the morph keeps the existing dropdown (and its listeners).
        const nowSelects = [...root().querySelectorAll('select')];
        const newSelects = [...next.querySelectorAll('select')];
        newSelects.forEach((ns, i) => {
            const cur = nowSelects[i];
            const wrap = cur?.parentElement;
            if (!cur || cur.name !== ns.name || !wrap?.classList.contains('cs')) return;
            const w = document.createElement('span');
            w.className = wrap.className;
            if (wrap.style.cssText) w.style.cssText = wrap.style.cssText;
            ns.replaceWith(w);
            ns.classList.add('cs-native');
            ns.setAttribute('tabindex', '-1');
            ns.setAttribute('aria-hidden', 'true');
            w.append(ns, ...[...wrap.children].filter((c) => c !== cur).map((c) => c.cloneNode(true)));
        });

        const y = window.scrollY;
        Idiomorph.morph(root(), next, {
            morphStyle: 'innerHTML',
            ignoreActiveValue: true, // don't overwrite what's being typed
            restoreFocus: true,
            callbacks: {
                // Keep open/closed state of <details> (menus, "Past seasons", …) the way the user left it.
                beforeAttributeUpdated: (name, el) => !(name === 'open' && el.tagName === 'DETAILS'),
                beforeNodeMorphed: (oldNode) => !(isDirty(oldNode) && !(sent && sent.contains(oldNode))),
            },
        });
        window.scrollTo({ top: y, behavior: 'instant' }); // not smooth: the page shouldn't visibly move
        if (doc.title) document.title = doc.title;

        // Redraw each custom dropdown's label from its (possibly updated) <select>.
        root().querySelectorAll('select.cs-native').forEach((s) => window.scrimsSelect?.refresh(s));

        runNewScripts(doc);
        window.scrimsHydrate?.();

        if (!quiet) flashes.forEach((f) => {
            const kind = f.classList.contains('err') ? 'err' : 'ok';
            const extra = f.classList.contains('flash-action') ? [...f.childNodes] : null;
            toast(f.textContent.trim(), kind, extra);
        });
        return { errors: flashes.filter((f) => f.classList.contains('err')).length };
    };

    // Background refresh (the game poller). It waits while an action is being sent: a page request in
    // between would take that action's one-time flash message (so its toast would never show), and a
    // refresh that started before the action could land after it and put the old content back.
    // Returns false when it skipped, so the caller tries again on its next tick.
    let busy = false;
    let actions = 0;
    window.scrimsSoftRefresh = async () => {
        if (busy) return false;
        const startedAt = actions;
        const r = await fetch(location.href, { headers: { Accept: 'text/html', 'X-Soft-Refresh': '1' }, cache: 'no-store', credentials: 'same-origin' });
        if (busy || actions !== startedAt) return false; // an action started meanwhile: its result wins
        if (!r.ok || r.redirected || !(r.headers.get('content-type') || '').includes('text/html') || !apply(await r.text(), null, true)) {
            location.reload();
        }
        return true;
    };

    /* ---------- button states: Saving… → ✓ Saved / Failed ---------- */
    // "Save teams" → "Saving…", "Delete game" → "Deleting…". Override per button with data-busy-text / data-done-text.
    const VERBS = {
        save: ['Saving…', 'Saved'], delete: ['Deleting…', 'Deleted'], remove: ['Removing…', 'Removed'],
        add: ['Adding…', 'Added'], create: ['Creating…', 'Created'], make: ['Making…', 'Done'],
        start: ['Starting…', 'Started'], set: ['Setting…', 'Set'], move: ['Moving…', 'Moved'],
        reset: ['Resetting…', 'Reset'], restart: ['Restarting…', 'Restarted'], cancel: ['Cancelling…', 'Cancelled'],
        restore: ['Restoring…', 'Restored'], copy: ['Copying…', 'Copied'], ban: ['Banning…', 'Banned'],
        pick: ['Picking…', 'Picked'], rename: ['Renaming…', 'Renamed'], suspend: ['Suspending…', 'Suspended'],
        unsuspend: ['Lifting…', 'Lifted'], change: ['Changing…', 'Changed'], update: ['Updating…', 'Updated'],
        toss: ['Tossing…', 'Done'], undo: ['Undoing…', 'Undone'], clear: ['Clearing…', 'Cleared'],
        mark: ['Saving…', 'Saved'], declare: ['Saving…', 'Saved'], give: ['Giving…', 'Given'], redeem: ['Redeeming…', 'Redeemed'],
        flip: ['Flipping…', 'Flipped'], joined: ['Checking in…', 'Checked in'], random: ['Rolling…', 'Done'],
    };
    const labelsFor = (btn) => {
        const words = (btn.textContent || btn.value || '').trim().toLowerCase().replace(/[^a-z\s]/g, ' ').split(/\s+/).filter(Boolean);
        const verb = words.find((w) => VERBS[w]);
        const [busy, done] = verb ? VERBS[verb] : ['Working…', 'Done'];
        return { busy: btn.dataset.busyText || busy, done: btn.dataset.doneText || done };
    };
    const BUTTON = 'button, input[type=submit]';
    const setText = (btn, text) => { btn.tagName === 'INPUT' ? (btn.value = text) : (btn.textContent = text); };
    const getHtml = (btn) => (btn.tagName === 'INPUT' ? btn.value : btn.innerHTML);
    const putHtml = (btn, html) => { btn.tagName === 'INPUT' ? (btn.value = html) : (btn.innerHTML = html); };

    // Where a button sits, so we can find it again if the morph replaced it with a new element.
    const locate = (btn) => {
        const form = btn?.form;
        if (!form) return () => null;
        const action = form.getAttribute("action");
        const forms = [...root().querySelectorAll("form")].filter((f) => f.getAttribute("action") === action);
        const formIndex = forms.indexOf(form);
        const buttonIndex = [...form.querySelectorAll(BUTTON)].indexOf(btn);
        return () => {
            const again = [...root().querySelectorAll("form")].filter((f) => f.getAttribute("action") === action)[formIndex];
            return again ? again.querySelectorAll(BUTTON)[buttonIndex] || null : null;
        };
    };

    const buttonState = (first) => {
        let btn = first;
        const find = locate(first);
        const current = () => (btn?.isConnected ? btn : (btn = find() || btn));
        if (!btn || !btn.matches?.(BUTTON)) return { done() {}, failed() {}, reset() {} };
        const original = getHtml(btn);
        const labels = labelsFor(btn);
        const width = btn.getBoundingClientRect().width;
        btn.style.minWidth = width + 'px';           // keep the layout still while the label changes
        btn.classList.add('btn-state', 'is-busy');
        btn.setAttribute('aria-busy', 'true');
        btn.disabled = true;
        setText(btn, labels.busy);

        const restore = (html) => {
            const b = current();
            if (!b?.isConnected) return;
            b.classList.remove('is-busy', 'is-done', 'is-failed');
            b.removeAttribute('aria-busy');
            b.style.minWidth = '';
            putHtml(b, html);
            b.disabled = false;
        };
        // Show a result for a moment, then the label it should have now. After a morph that's the
        // server's fresh label (it may have changed); if the morph left our "Saving…" text, the original.
        // (If the morph swapped the button for a new element, this follows it to the new one.)
        const flash = (cls, text, ms) => {
            const b = current();
            if (!b?.isConnected) return;
            const now = getHtml(b);
            const after = now === labels.busy ? original : now;
            b.classList.add('btn-state', cls);
            b.classList.remove('is-busy');
            b.removeAttribute('aria-busy');
            if (!b.style.minWidth) b.style.minWidth = b.getBoundingClientRect().width + 'px';
            setText(b, text);
            setTimeout(() => restore(after), ms);
        };
        return {
            done: () => flash('is-done', '✓ ' + labels.done, 1300),
            failed: () => flash('is-failed', 'Failed', 1600),
            reset: () => restore(original),
        };
    };

    /* ---------- loading bar across the top while a request runs ---------- */
    const bar = (() => {
        const el = document.createElement('div');
        el.className = 'soft-progress';
        el.setAttribute('aria-hidden', 'true');
        document.body.appendChild(el);
        let t = null;
        return {
            start() { clearTimeout(t); el.classList.remove('done'); el.classList.add('on'); },
            stop() { el.classList.add('done'); t = setTimeout(() => el.classList.remove('on', 'done'), 350); },
        };
    })();

    /* ---------- highlight what was clicked ---------- */
    const SECTION = '.panel, .game-card, tr, .badge-admin-row, .season-panel, li';
    const glow = (el) => {
        if (!el?.isConnected || reduceMotion) return;
        el.classList.remove('soft-updated');
        void el.offsetWidth;
        el.classList.add('soft-updated');
        setTimeout(() => el.classList.remove('soft-updated'), 1400);
    };

    /* ---------- the submit handler ---------- */

    document.addEventListener('submit', async (e) => {
        const form = e.target;
        if (e.defaultPrevented || !(form instanceof HTMLFormElement)) return;
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
        if (form.hasAttribute('data-hard') || (form.target && form.target !== '_self') || !root()?.contains(form)) return;

        e.preventDefault();
        if (busy) return;
        busy = true;
        actions++;

        // The button that was clicked (or, for Enter in a field, the form's first submit button).
        const submitter = e.submitter && form.contains(e.submitter) ? e.submitter : form.querySelector('button:not([type=button]), input[type=submit]');
        let data;
        try {
            data = new FormData(form, e.submitter && form.contains(e.submitter) ? e.submitter : undefined);
        } catch (_) { // older browsers: no submitter argument
            data = new FormData(form);
            if (e.submitter?.name) data.append(e.submitter.name, e.submitter.value);
        }
        const section = form.closest(SECTION) || form;

        const state = buttonState(submitter);   // "Saving…", spinner, disabled
        // Coin toss: start the coin spinning right away; it lands on the winner once the result is in.
        const coin = form.hasAttribute("data-coin") && window.scrimsCoinFlip
            ? window.scrimsCoinFlip({ a: form.dataset.coinA, aColor: form.dataset.coinAColor, b: form.dataset.coinB, bColor: form.dataset.coinBColor })
            : null;
        form.classList.add('soft-busy');
        form.setAttribute('aria-busy', 'true');
        bar.start();
        let outcome = 'failed';                  // done | failed | leaving

        try {
            const r = await fetch(form.action, {
                method: 'POST',
                body: data,
                headers: { Accept: 'text/html' },
                credentials: 'same-origin',
            });

            if (r.status === 419) { // session or CSRF token expired
                toast('Your session expired. Reloading…', 'err');
                outcome = 'leaving';
                setTimeout(() => location.reload(), 900);
                return;
            }
            if (r.status === 429) {
                toast('Too many actions at once. Wait a moment and try again.', 'err');
                return;
            }

            const finalUrl = new URL(r.url || form.action, location.href);
            const html = (r.headers.get('content-type') || '').includes('text/html');

            // The action took us somewhere else (deleted the game, made a copy, …): go there for real.
            if (finalUrl.pathname !== location.pathname || !html) {
                outcome = 'leaving';
                location.assign(finalUrl.href);
                return;
            }
            if (!r.ok && r.status >= 500) {
                toast('Something went wrong on the server. Nothing was changed on this page.', 'err');
                return;
            }
            const result = apply(await r.text(), form);
            if (!result) {
                outcome = 'leaving';
                location.assign(finalUrl.href);
                return;
            }
            // A red message (validation error, "can't do that") means it didn't go through.
            outcome = result.errors ? 'failed' : 'done';
            if (outcome === 'done') glow(section);
            const won = root().querySelector("[data-toss-winner]")?.dataset.tossWinner;
            if (coin) outcome === "done" && won ? coin.land(won) : coin.cancel();
        } catch (_) {
            toast('Couldn\'t reach the server. Check your connection and try again.', 'err');
        } finally {
            busy = false;
            bar.stop();
            form.classList.remove('soft-busy');
            form.removeAttribute('aria-busy');
            if (coin && outcome !== "done") coin.cancel();
            if (outcome === 'done') state.done();
            else if (outcome === 'failed') state.failed();
            // leaving: keep "Saving…" on screen until the next page loads
        }
    });
})();
