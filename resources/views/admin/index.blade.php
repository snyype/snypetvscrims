@extends('layouts.app')

@section('title', 'Admin')

@section('content')
<div class="wrap page">
    <div class="page-head">
        <h1><span class="script">Admin</span><span class="block">Control room</span></h1>
        <p>Draft registered players onto teams, hand out moderator rights, and manage the map pool. Captains, games and scores live in <a href="{{ route('mod.index') }}" style="color:var(--cyan);font-weight:700">/mod</a>.</p>
    </div>

    <div class="stack">
        {{-- Teams summary --}}
        <div class="grid-2">
            @foreach ($teams as $team)
                <div class="panel" style="border-color: {{ $team->color }}55">
                    <span class="side-chip {{ $team->side }}">{{ $team->sideLabel() }}</span>
                    <h2 style="color: {{ $team->color }}; margin-top:10px">{{ $team->name }} <small>{{ $team->players_count }} {{ Str::plural('player', $team->players_count) }}</small></h2>
                    <p class="hint">Captain: <b style="color:var(--ink)">{{ $team->captain?->name ?? 'none yet' }}</b> — rename the team or change captain in <a href="{{ route('mod.index') }}#captains" style="color:var(--cyan)">/mod</a>.</p>
                </div>
            @endforeach
        </div>

        {{-- Users --}}
        <div class="panel">
            <div class="panel-head">
                <h2>Registered users <small><span data-user-count>{{ $users->count() }}</span> total</small></h2>
                <div class="refresh-ctl">
                    <label class="check"><input type="checkbox" data-auto-refresh> Auto-refresh (10s)</label>
                    <span class="hint" data-refresh-status></span>
                </div>
            </div>
            @if ($users->isEmpty())
                <p class="hint">Nobody has registered yet. Users appear here after their first sign-in.</p>
            @else
                <form id="bulk-users" method="POST" action="{{ route('admin.users.bulk') }}">
                    @csrf @method('PATCH')
                    <div class="table-wrap">
                        <table class="data users-table">
                            <thead>
                                <tr>
                                    <th>Player</th>
                                    <th>Team</th>
                                    <th>Discord ID</th>
                                    <th>Moderator</th>
                                    <th>Admin <span class="hint" style="text-transform:none;letter-spacing:0;font-weight:500" title="Admin rights can only be changed on the server with: php artisan scrims:admin">ⓘ</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($users as $u)
                                    @include('admin._user-row', ['u' => $u])
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="pending" data-pending hidden>
                        <h3>Pending changes <span class="tag" data-pending-count>0</span></h3>
                        <ul data-pending-list></ul>
                        <div class="form-row">
                            <button type="submit" class="btn btn-primary">Save all changes</button>
                            <button type="button" class="btn btn-ghost btn-xs" data-discard>Discard</button>
                        </div>
                    </div>
                    <noscript><button type="submit" class="btn btn-primary" style="margin-top:14px">Save all changes</button></noscript>
                </form>
            @endif
        </div>

        {{-- Discord bot --}}
        <div class="panel" id="discord-bot">
            <h2>🤖 Discord bot <small>moves players into team voice channels</small></h2>
            @include('partials.discord-bot')
        </div>

        {{-- Game backups --}}
        <div class="panel" id="backups">
            <h2>♻️ Game backups <small>latest 20 · saved on every restart / restore</small></h2>
            @include('partials.backup-list', ['backups' => $backups, 'showGame' => true])
        </div>

        {{-- Maps, grouped by game title --}}
        <div class="panel" id="maps">
            <h2>Map pools <small>each game has its own maps · used for pick/ban</small></h2>

            <form method="POST" action="{{ route('admin.maps.store') }}" class="form-row" style="margin-bottom: 18px">
                @csrf
                <select name="game_title_id" aria-label="Game" required>
                    @foreach ($titles as $t)
                        <option value="{{ $t->id }}" @selected(old('game_title_id') == $t->id)>{{ $t->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="name" placeholder="Map name (e.g. Overpass)" required maxlength="60" value="{{ old('name') }}">
                <input type="url" name="image_url" placeholder="Image URL (optional)" maxlength="500" value="{{ old('image_url') }}">
                <button class="btn btn-cyan btn-xs" type="submit">+ Add map</button>
            </form>

            @foreach ($titles as $t)
                <div class="map-group">
                    <h3>@include('partials.title-badge', ['t' => $t, 'full' => true]) <span class="hint" style="text-transform:none;letter-spacing:0">{{ $t->maps->where('is_active', true)->count() }} active</span></h3>
                    <div class="table-wrap">
                        <table class="data">
                            <thead>
                                <tr><th>Map</th><th>Image URL</th><th>Active</th><th></th></tr>
                            </thead>
                            <tbody>
                                @forelse ($t->maps as $map)
                                    <tr>
                                        <td>
                                            <form id="m{{ $map->id }}" method="POST" action="{{ route('admin.maps.update', $map) }}">@csrf @method('PATCH')</form>
                                            <input type="text" name="name" value="{{ $map->name }}" form="m{{ $map->id }}" required maxlength="60" aria-label="Map name">
                                        </td>
                                        <td><input type="url" name="image_url" value="{{ $map->image_url }}" form="m{{ $map->id }}" placeholder="https://…" maxlength="500" aria-label="Image URL" style="width:100%;min-width:180px"></td>
                                        <td>
                                            <input type="hidden" name="is_active" value="0" form="m{{ $map->id }}">
                                            <label class="check"><input type="checkbox" name="is_active" value="1" form="m{{ $map->id }}" @checked($map->is_active)> In pool</label>
                                        </td>
                                        <td style="white-space:nowrap">
                                            <button type="submit" form="m{{ $map->id }}" class="btn btn-primary btn-xs">Save</button>
                                            <form method="POST" action="{{ route('admin.maps.destroy', $map) }}" class="inline" onsubmit="return confirm('Delete {{ $map->name }}? It will also disappear from past vetoes.')">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-danger btn-xs">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="hint">No maps for {{ $t->name }} yet — add one above.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
            <p class="hint" style="margin-top:14px">New games (titles) are added by mods in <a href="{{ route('mod.index') }}#titles" style="color:var(--cyan)">/mod</a>.</p>
        </div>
    </div>
</div>

@push('scripts')
<script>
(() => {
    const form = document.getElementById('bulk-users');
    if (!form) return;
    const box = form.querySelector('[data-pending]');
    const list = form.querySelector('[data-pending-list]');
    const count = form.querySelector('[data-pending-count]');
    const tbody = form.querySelector('tbody');
    const rowsNow = () => [...form.querySelectorAll('[data-user-row]')];

    const teamName = (sel, val) => sel.querySelector(`option[value="${val}"]`)?.textContent.trim() || '— No team —';
    const onOff = v => (v ? 'on' : 'off');

    const tint = sel => {
        sel.classList.remove('red', 'blue');
        const side = sel.selectedOptions[0]?.dataset.side;
        if (side) sel.classList.add(side);
    };

    const escape = s => s.replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const changesFor = row => {
        const out = [];
        const team = row.querySelector('[data-field="team"]');
        const mod = row.querySelector('[data-field="mod"]');
        const discord = row.querySelector('[data-field="discord"]');
        if (team.value !== team.dataset.original) out.push(`Team: ${teamName(team, team.dataset.original)} → <b>${teamName(team, team.value)}</b>`);
        if (discord && discord.value.trim() !== discord.dataset.original) out.push(`Discord ID: ${escape(discord.dataset.original || 'none')} → <b>${escape(discord.value.trim() || 'none')}</b>`);
        if (+mod.checked !== +mod.dataset.original) out.push(`Mod: ${onOff(+mod.dataset.original)} → <b>${onOff(mod.checked)}</b>`);
        return out;
    };


    const render = () => {
        let n = 0;
        list.innerHTML = '';
        rowsNow().forEach(row => {
            const changes = changesFor(row);
            row.classList.toggle('changed', changes.length > 0);
            if (!changes.length) return;
            n++;
            const li = document.createElement('li');
            li.innerHTML = `<span class="pc-name">${escape(row.dataset.name)}</span> <span class="pc-what">${changes.join(' · ')}</span>`;
            list.appendChild(li);
        });
        count.textContent = `${n} ${n === 1 ? 'user' : 'users'}`;
        box.hidden = n === 0;
    };

    form.addEventListener('input', e => { if (e.target.matches('[data-field="discord"]')) render(); });
    form.addEventListener('change', e => {
        if (e.target.matches('[data-field="team"]')) tint(e.target);
        render();
    });

    form.querySelector('[data-discard]').addEventListener('click', () => {
        rowsNow().forEach(row => {
            const team = row.querySelector('[data-field="team"]');
            team.value = team.dataset.original; tint(team);
            row.querySelectorAll('input[type=checkbox][data-field]').forEach(cb => { cb.checked = cb.dataset.original === '1'; });
            const d = row.querySelector('[data-field="discord"]'); if (d) d.value = d.dataset.original;
        });
        render();
    });

    // Only send rows that actually changed.
    form.addEventListener('submit', () => {
        rowsNow().forEach(row => {
            if (changesFor(row).length) return;
            row.querySelectorAll('[name^="users["]').forEach(el => el.disabled = true);
        });
    });

    window.addEventListener('beforeunload', e => { if (!box.hidden && !form.dataset.submitting) e.preventDefault(); });
    form.addEventListener('submit', () => form.dataset.submitting = '1');

    render();

    /* ---- Auto-refresh: re-fetch only the user rows every 10s, keep rows with unsaved edits ---- */
    const toggle = document.querySelector('[data-auto-refresh]');
    const status = document.querySelector('[data-refresh-status]');
    const counter = document.querySelector('[data-user-count]');
    const KEY = 'scrims:admin-users-autorefresh';
    let timer = null;

    const refresh = async () => {
        if (document.hidden || form.dataset.submitting) return;
        try {
            const r = await fetch(@json(route('admin.users.rows')), { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!r.ok) throw new Error(r.status);
            const data = await r.json();
            const tpl = document.createElement('template');
            const seen = new Set();
            let kept = 0;

            data.rows.forEach(({ id, html }) => {
                seen.add(String(id));
                tpl.innerHTML = html.trim();
                const fresh = tpl.content.firstElementChild;
                const current = form.querySelector(`[data-user-row="${id}"]`);
                if (!current) { tbody.appendChild(fresh); return; }
                if (changesFor(current).length) { kept++; return; }   // don't clobber unsaved edits
                current.replaceWith(fresh);
            });
            rowsNow().forEach(row => {
                if (!seen.has(row.dataset.userRow) && !changesFor(row).length) row.remove();
            });

            counter.textContent = data.count;
            render();
            status.textContent = `updated ${new Date().toLocaleTimeString()}` + (kept ? ` · ${kept} edited row${kept > 1 ? 's' : ''} kept` : '');
        } catch (_) {
            status.textContent = 'refresh failed — retrying';
        }
    };

    const setAuto = on => {
        clearInterval(timer);
        timer = on ? setInterval(refresh, 10000) : null;
        status.textContent = on ? 'on' : '';
        try { localStorage.setItem(KEY, on ? '1' : '0'); } catch (_) {}
        if (on) refresh();
    };

    toggle.addEventListener('change', () => setAuto(toggle.checked));
    try { toggle.checked = localStorage.getItem(KEY) === '1'; } catch (_) {}
    if (toggle.checked) setAuto(true);
})();
</script>
@endpush
@endsection
