@extends('layouts.admin')

@section('title', 'Admin · Users')
@section('admin-title', 'Users')
@section('admin-lede', 'Everyone who has signed in. Hand out moderator rights here; players are put on teams from each game page.')

@section('admin')
        <div class="panel" id="suspensions">
            <h2>⛔ Suspensions <small>suspended players can't sign up or be put on a team</small></h2>
            <form method="POST" action="{{ route('admin.users.suspend') }}" class="form-row">
                @csrf
                <select name="user_id" aria-label="Player to suspend" required>
                    <option value="" disabled selected>Choose a player…</option>
                    @foreach ($users->reject->is_admin as $u)
                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                    @endforeach
                </select>
                <select name="days" aria-label="How long">
                    @foreach ([1 => '1 day', 3 => '3 days', 7 => '1 week', 14 => '2 weeks', 30 => '1 month', 90 => '3 months', 365 => '1 year'] as $d => $label)
                        <option value="{{ $d }}" @selected($d === 7)>{{ $label }}</option>
                    @endforeach
                </select>
                <input type="text" name="reason" maxlength="200" placeholder="Reason (shown to the player)" style="flex: 2 1 220px">
                <button type="submit" class="btn btn-danger btn-xs" onclick="return confirm('Suspend this player? They are also taken off teams of games that haven\'t finished.')">Suspend</button>
            </form>
            @if ($suspended->isNotEmpty())
                <ul class="susp-list">
                    @foreach ($suspended as $s)
                        <li>
                            <b>{{ $s->name }}</b>
                            <span class="hint">until {{ $s->suspended_until->format('M j, g:i A') }}{{ $s->suspension_reason ? ' · '.$s->suspension_reason : '' }}</span>
                            <form method="POST" action="{{ route('admin.users.unsuspend', $s) }}" class="inline">
                                @csrf
                                <button type="submit" class="btn btn-ghost btn-xs">Lift</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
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

                                    <th><span class="w-full">Moderator</span><span class="w-short">Mod</span></th>
                                    <th>Admin</th>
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
@endsection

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

    const onOff = v => (v ? 'on' : 'off');

    const escape = s => s.replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const changesFor = row => {
        const out = [];
        const mod = row.querySelector('[data-field="mod"]');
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

    form.addEventListener('change', render);

    form.querySelector('[data-discard]').addEventListener('click', () => {
        rowsNow().forEach(row => {
            row.querySelectorAll('input[type=checkbox][data-field]').forEach(cb => { cb.checked = cb.dataset.original === '1'; });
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
