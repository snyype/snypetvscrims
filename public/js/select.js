/*
 * Custom dropdowns for every <select> on the site.
 *
 * The real <select> stays in the page (hidden) and remains the source of truth: forms submit it,
 * `change` / `input` events fire on it, and scripts can keep setting `select.value`. We only draw
 * our own trigger button and option list on top, and keep them in sync.
 *
 * Skipped: <select multiple>, <select size="…"> and anything with data-native.
 */
(() => {
    'use strict';

    const SEARCH_FROM = 10;      // show a search box when a list has this many options
    const MAX_HEIGHT = 300;      // px
    const enhanced = new WeakMap();
    let uid = 0;
    let openState = null;        // { sel, ui, list, items, active, search }

    const chevron = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    const check = '<svg class="cs-check" viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';

    const proto = HTMLSelectElement.prototype;
    const valueDesc = Object.getOwnPropertyDescriptor(proto, 'value');
    const indexDesc = Object.getOwnPropertyDescriptor(proto, 'selectedIndex');

    const skip = sel => sel.multiple || sel.size > 1 || sel.hasAttribute('data-native') || enhanced.has(sel);

    function labelFor(sel) {
        if (sel.id) {
            const l = document.querySelector(`label[for="${CSS.escape(sel.id)}"]`);
            if (l) return { labelledby: l.id || (l.id = `cs-label-${++uid}`) };
        }
        const wrap = sel.closest('label');
        if (wrap) return { labelledby: wrap.id || (wrap.id = `cs-label-${++uid}`) };
        return { label: sel.getAttribute('aria-label') || sel.getAttribute('title') || sel.name || 'Choose' };
    }

    function enhance(sel) {
        if (skip(sel)) return;

        // A page update (soft-forms.js) may bring a select already sitting in our markup, copied from
        // the dropdown it replaces: adopt that wrapper and button instead of wrapping it a second time.
        const adopted = sel.parentElement?.classList.contains('cs') && sel.parentElement.querySelector(':scope > .cs-trigger')
            ? sel.parentElement : null;

        const wrap = adopted || document.createElement('span');
        if (!adopted) {
            wrap.className = 'cs';
            // Size hints from the select's own classes (e.g. the small team picker on player cards).
            sel.classList.forEach(c => wrap.classList.add(`cs-of-${c}`));
            if (sel.style.cssText) wrap.style.cssText = sel.style.cssText;
        }

        const btn = adopted ? adopted.querySelector(':scope > .cs-trigger') : document.createElement('button');
        btn.type = 'button';
        btn.className = 'cs-trigger';
        btn.setAttribute('role', 'combobox');
        btn.setAttribute('aria-haspopup', 'listbox');
        btn.setAttribute('aria-expanded', 'false');
        const listId = `cs-list-${++uid}`;
        btn.setAttribute('aria-controls', listId);
        const l = labelFor(sel);
        if (l.labelledby) btn.setAttribute('aria-labelledby', l.labelledby); else btn.setAttribute('aria-label', l.label);
        if (sel.title) btn.title = sel.title;
        btn.innerHTML = `<span class="cs-value"></span><span class="cs-chevron">${chevron}</span>`;

        if (!adopted) {
            sel.parentNode.insertBefore(wrap, sel);
            wrap.append(sel, btn);
        }
        sel.classList.add('cs-native');
        sel.tabIndex = -1;
        sel.setAttribute('aria-hidden', 'true');

        const ui = { wrap, btn, listId, typed: '', typedAt: 0 };
        enhanced.set(sel, ui);

        // Keep scripts that set .value / .selectedIndex in sync with what we show.
        for (const [prop, desc] of [['value', valueDesc], ['selectedIndex', indexDesc]]) {
            Object.defineProperty(sel, prop, {
                configurable: true,
                get() { return desc.get.call(this); },
                set(v) { desc.set.call(this, v); render(sel); },
            });
        }

        btn.addEventListener('click', () => (openState?.sel === sel ? close() : open(sel)));
        btn.addEventListener('keydown', e => onTriggerKey(e, sel));
        // A <label for> click focuses the hidden select: hand focus to our button instead.
        sel.addEventListener('focus', () => btn.focus());
        sel.addEventListener('change', () => render(sel));
        sel.form?.addEventListener('reset', () => setTimeout(() => render(sel)));
        new MutationObserver(() => render(sel)).observe(sel, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'label'] });

        render(sel);
    }

    function render(sel) {
        const ui = enhanced.get(sel);
        if (!ui) return;
        const opt = sel.options[indexDesc.get.call(sel)];
        const text = opt ? (opt.label || opt.textContent).trim() : '';
        const valueEl = ui.btn.querySelector('.cs-value');
        valueEl.textContent = text || '—';
        ui.btn.title = sel.title || text;
        ui.wrap.classList.toggle('cs-placeholder', !opt || opt.value === '' || opt.disabled);
        ui.btn.disabled = sel.disabled;
        ui.wrap.classList.toggle('cs-disabled', sel.disabled);
        if (openState?.sel === sel) buildList(); // options changed while open
    }

    /* ---------------- list ---------------- */

    function open(sel) {
        close();
        const ui = enhanced.get(sel);
        if (!ui || sel.disabled) return;

        const list = document.createElement('div');
        list.className = 'cs-pop';
        list.innerHTML = `<div class="cs-search-wrap" hidden><input type="search" class="cs-search" placeholder="Search…" aria-label="Search options" autocomplete="off"></div><ul class="cs-list" role="listbox" id="${ui.listId}"></ul>`;
        document.body.appendChild(list);

        openState = { sel, ui, list, items: [], active: -1, search: list.querySelector('.cs-search') };
        buildList();

        ui.btn.setAttribute('aria-expanded', 'true');
        ui.wrap.classList.add('cs-open');
        position();
        requestAnimationFrame(() => list.classList.add('cs-in'));

        const current = openState.items.findIndex(it => it.opt.selected);
        setActive(current >= 0 ? current : nextEnabled(-1, 1), true);

        if (!list.querySelector('.cs-search-wrap').hidden) openState.search.focus({ preventScroll: true });

        list.addEventListener('mousedown', e => e.preventDefault()); // keep focus on the trigger/search
        list.addEventListener('click', e => {
            const li = e.target.closest('[role=option]');
            if (li && li.getAttribute('aria-disabled') !== 'true') choose(+li.dataset.index);
        });
        list.addEventListener('mousemove', e => {
            const li = e.target.closest('[role=option]');
            if (li && li.getAttribute('aria-disabled') !== 'true') setActive(+li.dataset.index, false);
        });
        openState.search.addEventListener('input', () => { buildList(); setActive(nextEnabled(-1, 1), true); });
        openState.search.addEventListener('keydown', e => onListKey(e));
    }

    function buildList() {
        const { sel, list, search } = openState;
        const ul = list.querySelector('.cs-list');
        const q = search.value.trim().toLowerCase();
        list.querySelector('.cs-search-wrap').hidden = sel.options.length < SEARCH_FROM;
        ul.innerHTML = '';
        openState.items = [];

        let lastGroup = null;
        [...sel.options].forEach((opt, optIndex) => {
            const text = (opt.label || opt.textContent).trim();
            if (q && !text.toLowerCase().includes(q)) return;

            const group = opt.parentElement.tagName === 'OPTGROUP' ? opt.parentElement : null;
            if (group && group !== lastGroup) {
                const gl = document.createElement('li');
                gl.className = 'cs-group';
                gl.setAttribute('role', 'presentation');
                gl.textContent = group.label;
                ul.appendChild(gl);
            }
            lastGroup = group;

            const i = openState.items.length;
            const li = document.createElement('li');
            li.id = `${openState.ui.listId}-o${optIndex}`;
            li.className = 'cs-option';
            li.setAttribute('role', 'option');
            li.dataset.index = i;
            li.setAttribute('aria-selected', opt.selected ? 'true' : 'false');
            const disabled = opt.disabled || (group && group.disabled);
            if (disabled) li.setAttribute('aria-disabled', 'true');
            if (opt.value === '') li.classList.add('cs-empty');
            li.innerHTML = `<span class="cs-text"></span>${check}`;
            li.querySelector('.cs-text').textContent = text;
            ul.appendChild(li);
            openState.items.push({ opt, li, disabled });
        });

        if (!openState.items.length) {
            const none = document.createElement('li');
            none.className = 'cs-none';
            none.textContent = 'No matches';
            ul.appendChild(none);
        }
    }

    function position() {
        if (!openState) return;
        const { ui, list } = openState;
        const r = ui.btn.getBoundingClientRect();
        if (!ui.btn.isConnected || (r.width === 0 && r.height === 0)) return close();

        // At least as wide as the button, wider if an option needs it (capped to the screen).
        list.style.minWidth = `${Math.min(Math.max(r.width, 180), window.innerWidth - 16)}px`;
        list.style.maxWidth = `${Math.min(420, window.innerWidth - 16)}px`;
        list.style.maxHeight = '';
        const below = window.innerHeight - r.bottom - 8;
        const above = r.top - 8;
        const wanted = Math.min(list.scrollHeight, MAX_HEIGHT);
        const up = below < wanted && above > below;
        const room = Math.max(120, Math.min(MAX_HEIGHT, up ? above - 6 : below - 6));
        list.style.maxHeight = `${room}px`;
        list.classList.toggle('cs-up', up);
        list.style.top = up ? `${Math.max(8, r.top - Math.min(list.scrollHeight, room) - 6)}px` : `${r.bottom + 6}px`;
        list.style.left = `${Math.min(Math.max(8, r.left), window.innerWidth - list.offsetWidth - 8)}px`;
    }

    function close(refocus = false) {
        if (!openState) return;
        const { ui, list } = openState;
        ui.btn.setAttribute('aria-expanded', 'false');
        ui.btn.removeAttribute('aria-activedescendant');
        ui.wrap.classList.remove('cs-open');
        list.remove();
        openState = null;
        if (refocus) ui.btn.focus({ preventScroll: true });
    }

    function setActive(i, scroll) {
        if (!openState) return;
        const { items, ui, search } = openState;
        items[openState.active]?.li.classList.remove('cs-active');
        openState.active = i;
        const it = items[i];
        if (!it) return;
        it.li.classList.add('cs-active');
        ui.btn.setAttribute('aria-activedescendant', it.li.id);
        search.setAttribute('aria-activedescendant', it.li.id);
        if (scroll) it.li.scrollIntoView({ block: 'nearest' });
    }

    function nextEnabled(from, dir) {
        const items = openState.items;
        for (let i = from + dir; i >= 0 && i < items.length; i += dir) if (!items[i].disabled) return i;
        return from;
    }

    function choose(i) {
        const { sel, items } = openState;
        const it = items[i];
        if (!it || it.disabled) return;
        const changed = !it.opt.selected;
        valueDesc.set.call(sel, it.opt.value);
        it.opt.selected = true;
        close(true);
        render(sel);
        if (changed) {
            sel.dispatchEvent(new Event('input', { bubbles: true }));
            sel.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    /* ---------------- keyboard ---------------- */

    function onTriggerKey(e, sel) {
        if (openState?.sel === sel) return onListKey(e);
        if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(e.key)) {
            e.preventDefault();
            open(sel);
        } else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey) {
            open(sel);
            typeAhead(e.key);
        }
    }

    function onListKey(e) {
        if (!openState) return;
        const { items, active } = openState;
        switch (e.key) {
            case 'ArrowDown': e.preventDefault(); setActive(nextEnabled(active, 1), true); break;
            case 'ArrowUp': e.preventDefault(); setActive(nextEnabled(active, -1), true); break;
            case 'Home': if (e.target.matches('.cs-search')) break; e.preventDefault(); setActive(nextEnabled(-1, 1), true); break;
            case 'End': if (e.target.matches('.cs-search')) break; e.preventDefault(); setActive(nextEnabled(items.length, -1), true); break;
            case 'PageDown': e.preventDefault(); setActive(Math.min(items.length - 1, active + 8), true); break;
            case 'PageUp': e.preventDefault(); setActive(Math.max(0, active - 8), true); break;
            case 'Enter': e.preventDefault(); choose(active); break;
            case ' ': if (e.target.matches('.cs-search')) break; e.preventDefault(); choose(active); break;
            case 'Escape': e.preventDefault(); e.stopPropagation(); close(true); break;
            case 'Tab': close(); break;
            default:
                if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.target.matches('.cs-search')) typeAhead(e.key);
        }
    }

    // Type a few letters to jump to the first matching option.
    function typeAhead(key) {
        const ui = openState.ui;
        const now = Date.now();
        ui.typed = now - ui.typedAt > 700 ? key.toLowerCase() : ui.typed + key.toLowerCase();
        ui.typedAt = now;
        const i = openState.items.findIndex(it => !it.disabled && (it.opt.label || it.opt.textContent).trim().toLowerCase().startsWith(ui.typed));
        if (i >= 0) setActive(i, true);
    }

    /* ---------------- global wiring ---------------- */

    document.addEventListener('mousedown', e => {
        if (openState && !openState.list.contains(e.target) && !openState.ui.wrap.contains(e.target)) close();
    });
    window.addEventListener('resize', () => position());
    document.addEventListener('scroll', e => {
        if (openState && !openState.list.contains(e.target)) position();
    }, true);

    const scan = root => {
        if (root.matches?.('select')) enhance(root);
        root.querySelectorAll?.('select').forEach(enhance);
    };
    const start = () => {
        scan(document);
        // Pages swap HTML in (live game page, auto-refreshing tables): enhance new selects too.
        new MutationObserver(muts => {
            for (const m of muts) m.addedNodes.forEach(n => n.nodeType === 1 && scan(n));
            if (openState && !openState.ui.btn.isConnected) close();
        }).observe(document.body, { childList: true, subtree: true });
    };
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();

    window.scrimsSelect = { enhance, refresh: sel => render(sel) };
})();
