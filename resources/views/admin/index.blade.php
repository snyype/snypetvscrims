@extends('layouts.app')

@section('title', 'Admin')

@section('content')
<div class="wrap page">
    <div class="page-head">
        <h1><span class="script">Admin</span><span class="block">Control room</span></h1>
        <p>Draft registered players onto teams, hand out moderator and admin rights, and manage the map pool. Captains, games and scores live in <a href="{{ route('mod.index') }}" style="color:var(--cyan);font-weight:700">/mod</a>.</p>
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
            <h2>Registered users <small>{{ $users->count() }} total</small></h2>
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
                                    <th>Moderator</th>
                                    <th>Admin</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($users as $u)
                                    <tr data-user-row="{{ $u->id }}" data-name="{{ $u->name }}">
                                        <td>
                                            <div class="who">
                                                @if ($u->avatar)
                                                    <img src="{{ $u->avatar }}" alt="" referrerpolicy="no-referrer">
                                                @else
                                                    <div class="initial">{{ strtoupper(mb_substr($u->name, 0, 1)) }}</div>
                                                @endif
                                                <div>
                                                    {{ $u->name }}
                                                    @if ($u->is_admin) <span class="tag admin">Admin</span> @endif
                                                    @if ($u->is_moderator) <span class="tag mod">Mod</span> @endif
                                                    @if ($u->team?->captain_id === $u->id) <span class="tag cap">Captain</span> @endif
                                                    <small>{{ $u->email ?? 'no email' }} · joined {{ $u->created_at->format('M j') }}</small>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <select name="users[{{ $u->id }}][team_id]" aria-label="Team for {{ $u->name }}" data-field="team"
                                                    data-original="{{ $u->team_id }}" class="team-select {{ $u->team?->side }}">
                                                <option value="" data-side="">— No team —</option>
                                                @foreach ($teams as $team)
                                                    <option value="{{ $team->id }}" data-side="{{ $team->side }}" @selected($u->team_id === $team->id)>{{ $team->sideLabel() }} · {{ $team->name }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            <input type="hidden" name="users[{{ $u->id }}][is_moderator]" value="0">
                                            <label class="check"><input type="checkbox" name="users[{{ $u->id }}][is_moderator]" value="1" data-field="mod" data-original="{{ (int) $u->is_moderator }}" @checked($u->is_moderator)> Mod</label>
                                        </td>
                                        <td>
                                            <input type="hidden" name="users[{{ $u->id }}][is_admin]" value="{{ auth()->id() === $u->id ? 1 : 0 }}">
                                            <label class="check" @if (auth()->id() === $u->id) title="You can't remove your own admin rights" @endif>
                                                <input type="checkbox" name="users[{{ $u->id }}][is_admin]" value="1" data-field="admin" data-original="{{ (int) $u->is_admin }}" @checked($u->is_admin) @disabled(auth()->id() === $u->id)>
                                                Admin
                                            </label>
                                        </td>
                                    </tr>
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
    const rows = [...form.querySelectorAll('[data-user-row]')];

    const teamName = (sel, val) => sel.querySelector(`option[value="${val}"]`)?.textContent.trim() || '— No team —';
    const onOff = v => (v ? 'on' : 'off');

    const tint = sel => {
        sel.classList.remove('red', 'blue');
        const side = sel.selectedOptions[0]?.dataset.side;
        if (side) sel.classList.add(side);
    };

    const changesFor = row => {
        const out = [];
        const team = row.querySelector('[data-field="team"]');
        const mod = row.querySelector('[data-field="mod"]');
        const admin = row.querySelector('[data-field="admin"]');
        if (team.value !== team.dataset.original) out.push(`Team: ${teamName(team, team.dataset.original)} → <b>${teamName(team, team.value)}</b>`);
        if (+mod.checked !== +mod.dataset.original) out.push(`Mod: ${onOff(+mod.dataset.original)} → <b>${onOff(mod.checked)}</b>`);
        if (!admin.disabled && +admin.checked !== +admin.dataset.original) out.push(`Admin: ${onOff(+admin.dataset.original)} → <b>${onOff(admin.checked)}</b>`);
        return out;
    };

    const escape = s => s.replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const render = () => {
        let n = 0;
        list.innerHTML = '';
        rows.forEach(row => {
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

    form.addEventListener('change', e => {
        if (e.target.matches('[data-field="team"]')) tint(e.target);
        render();
    });

    form.querySelector('[data-discard]').addEventListener('click', () => {
        rows.forEach(row => {
            const team = row.querySelector('[data-field="team"]');
            team.value = team.dataset.original; tint(team);
            row.querySelectorAll('input[type=checkbox][data-field]').forEach(cb => { if (!cb.disabled) cb.checked = cb.dataset.original === '1'; });
        });
        render();
    });

    // Only send rows that actually changed.
    form.addEventListener('submit', () => {
        rows.forEach(row => {
            if (changesFor(row).length) return;
            row.querySelectorAll('[name^="users["]').forEach(el => el.disabled = true);
        });
    });

    window.addEventListener('beforeunload', e => { if (!box.hidden && !form.dataset.submitting) e.preventDefault(); });
    form.addEventListener('submit', () => form.dataset.submitting = '1');

    render();
})();
</script>
@endpush
@endsection
