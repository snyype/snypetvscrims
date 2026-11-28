{{--
    Drag players into the game's two teams. $game (teamA/teamB with players + captain), $roster = ['users' => ..., 'side' => [user_id => a|b]]
    Works without dragging too: every card has a small "team" dropdown (keyboard, touch screens).
--}}
@php
    $locked = $game->status === 'finished';
    $sides = ['' => null, 'a' => $game->teamA, 'b' => $game->teamB];
    $cardsFor = fn ($side) => $roster['users']->filter(fn ($u) => ($roster['side'][$u->id] ?? '') === $side);
@endphp
<section class="panel" id="teams">
    <div class="panel-head">
        <h2>👥 Teams &amp; players <small>{{ count($roster['side']) }} playing · {{ count($roster['signedUp']) }} signed up{{ $roster['busy'] ? ' · '.count($roster['busy']).' busy in other games' : '' }}</small></h2>
        @unless ($locked)<span class="hint">Drag players between columns, then save.</span>@endunless
    </div>

    {{-- Name, colour and captain for each team --}}
    <div class="grid-2 team-settings">
        @foreach ([$game->teamA, $game->teamB] as $team)
            <form method="POST" action="{{ route('mod.teams.update', $team) }}" class="team-edit {{ $team->side }}">
                @csrf @method('PATCH')
                <span class="side-chip {{ $team->side }}">{{ $team->sideLabel() }}</span>
                <div class="form-row">
                    <input type="text" name="name" value="{{ $team->name }}" required maxlength="40" aria-label="{{ $team->sideLabel() }} name">
                    <input type="color" name="color" value="{{ $team->color }}" aria-label="{{ $team->sideLabel() }} colour">
                    <select name="captain_id" aria-label="Captain for {{ $team->name }}">
                        <option value="">— No captain —</option>
                        @foreach ($team->players as $p)
                            <option value="{{ $p->id }}" @selected($team->captain_id === $p->id)>{{ $p->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-xs {{ $team->side === 'red' ? 'btn-red' : 'btn-blue' }}">Save</button>
                </div>
                @if ($team->players->isEmpty())
                    <p class="hint" style="margin-top:6px">Add players below to pick a captain.</p>
                @endif
            </form>
        @endforeach
    </div>

    @if ($locked)
        <p class="hint" style="margin:14px 0 4px">🔒 This game is finished, so its teams are locked.</p>
    @endif

    <form method="POST" action="{{ route('mod.games.roster', $game) }}" id="roster-form" @class(['roster-board', 'locked' => $locked])>
        @csrf
        @foreach ($sides as $side => $team)
            <div @class(['dz', 'dz-pool' => $side === '', $team?->side]) data-side="{{ $side }}" style="{{ $team ? '--tc: '.$team->color : '' }}">
                <div class="dz-head">
                    <b>{{ $team?->name ?? 'Available players' }}</b>
                    <span class="dz-count" data-count>{{ $cardsFor($side)->count() }}</span>
                </div>
                @if ($side === '')
                    <input type="search" class="dz-search" placeholder="Search players…" aria-label="Search players" data-search>
                    @if ($roster['signedUp'])
                        <label class="check dz-filter"><input type="checkbox" data-only-signed> Signed up only ({{ count($roster['signedUp']) }})</label>
                    @endif
                @endif
                <ul class="dz-list" data-list aria-label="{{ $team ? $team->name.' players' : 'Available players' }}">
                    @foreach ($cardsFor($side) as $u)
                        @php
                            $busyIn = $roster['busy'][$u->id] ?? null;
                            $susp = $roster['suspended'][$u->id] ?? null;
                            $blocked = $busyIn || ($susp && $side === '');
                            $signed = isset($roster['signedUp'][$u->id]);
                        @endphp
                        <li @class(['pcard', 'busy' => $blocked, 'signed' => $signed]) draggable="{{ $locked || $blocked ? 'false' : 'true' }}"
                            data-user="{{ $u->id }}" data-name="{{ mb_strtolower($u->name) }}" data-sr="{{ $roster['ratings'][$u->id] ?? 0 }}" data-signed="{{ $signed ? 1 : 0 }}"
                            @if ($busyIn) title="Already playing in {{ $busyIn->title }}" @elseif ($susp) title="Suspended until {{ $susp->suspended_until->format('M j') }}" @endif>
                            <span class="grip" aria-hidden="true">⠿</span>
                            @if ($u->avatar)
                                <img src="{{ $u->avatar }}" alt="" referrerpolicy="no-referrer" loading="lazy">
                            @else
                                <span class="initial">{{ strtoupper(mb_substr($u->name, 0, 1)) }}</span>
                            @endif
                            <span class="pname" title="{{ $u->name }}">{{ $u->name }}</span>
                            @if ($team && $team->captain_id === $u->id)<span class="tag cap">C</span>@endif
                            @if ($busyIn)
                                <a class="busy-tag" href="{{ route('mod.games.show', $busyIn) }}#teams" title="Already playing in {{ $busyIn->title }}">In {{ \Illuminate\Support\Str::limit($busyIn->title, 18) }}</a>
                            @elseif ($susp)
                                <span class="busy-tag susp">Suspended</span>
                            @elseif ($signed && $side === '')
                                <span class="signed-tag" title="Signed up for this game">✋ In</span>
                            @endif
                            @if (($roster['ratings'][$u->id] ?? 0) > 0)<span class="sr-tag" title="Scrim Rating">{{ $roster['ratings'][$u->id] }}</span>@endif
                            <select name="roster[{{ $u->id }}]" class="pside" data-original="{{ $side }}" aria-label="Team for {{ $u->name }}" @disabled($locked || $blocked)>
                                <option value="" @selected($side === '')>Not playing</option>
                                <option value="a" @selected($side === 'a')>{{ $game->teamA->name }}</option>
                                <option value="b" @selected($side === 'b')>{{ $game->teamB->name }}</option>
                            </select>
                        </li>
                    @endforeach
                    <li class="dz-empty" aria-hidden="true">{{ $side === '' ? 'Everyone is on a team' : 'Drop players here' }}</li>
                </ul>
            </div>
        @endforeach

        @unless ($locked)
            <div class="roster-bar" data-roster-bar>
                <span data-roster-status class="hint">No changes yet.</span>
                <button type="button" class="btn btn-cyan btn-xs" data-balance
                        title="Split everyone on the two teams{{ $roster['signedUp'] ? ' plus the signed-up players' : '' }} into two even teams by Scrim Rating. Nothing is saved until you click Save teams.">⚖️ Auto-balance</button>
                <button type="button" class="btn btn-ghost btn-xs" data-roster-undo hidden>Undo changes</button>
                @if ($game->roster_undo)
                    <button type="submit" form="roster-undo" class="btn btn-ghost btn-xs" title="Put the teams back the way they were before the last save"
                            onclick="return confirm('Put the teams back the way they were before the last save?')">↶ Undo last save</button>
                @endif
                <button type="submit" class="btn btn-primary btn-xs" data-roster-save disabled>Save teams</button>
            </div>
            <p class="hint balance-hint" data-balance-hint hidden></p>
        @endunless
    </form>
    @if ($game->roster_undo && ! $locked)
        <form method="POST" action="{{ route('mod.games.roster.undo', $game) }}" id="roster-undo" hidden>@csrf</form>
    @endif
</section>

@unless ($locked)
@push('scripts')
<script>
(() => {
    const form = document.getElementById('roster-form');
    if (!form) return;
    const zones = [...form.querySelectorAll('.dz')];
    const statusEl = form.querySelector('[data-roster-status]');
    const saveBtn = form.querySelector('[data-roster-save]');
    const undoBtn = form.querySelector('[data-roster-undo]');
    const zoneFor = side => zones.find(z => z.dataset.side === side);
    let dragged = null;

    // Keep each column alphabetical, with the "drop here" hint last.
    const place = (card, side) => {
        const list = zoneFor(side).querySelector('[data-list]');
        const next = [...list.querySelectorAll('.pcard')].find(c => c !== card && c.dataset.name > card.dataset.name);
        list.insertBefore(card, next || list.querySelector('.dz-empty'));
        card.querySelector('.pside').value = side;
    };

    const refresh = () => {
        let changed = 0;
        zones.forEach(z => {
            const cards = z.querySelectorAll('.pcard:not([hidden])');
            z.querySelector('[data-count]').textContent = z.querySelectorAll('.pcard').length;
            z.classList.toggle('is-empty', cards.length === 0);
        });
        form.querySelectorAll('.pcard').forEach(c => {
            const sel = c.querySelector('.pside');
            const moved = sel.value !== sel.dataset.original;
            c.classList.toggle('moved', moved);
            changed += moved;
        });
        saveBtn.disabled = changed === 0;
        undoBtn.hidden = changed === 0;
        statusEl.textContent = changed ? `${changed} unsaved ${changed === 1 ? 'move' : 'moves'}` : 'No changes yet.';
        statusEl.classList.toggle('pending', changed > 0);
    };

    form.addEventListener('dragstart', e => {
        const card = e.target.closest('.pcard');
        if (!card || card.classList.contains('busy')) return;
        dragged = card;
        card.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', card.dataset.user);
    });
    form.addEventListener('dragend', () => {
        dragged?.classList.remove('dragging');
        dragged = null;
        zones.forEach(z => z.classList.remove('over'));
    });
    zones.forEach(z => {
        z.addEventListener('dragover', e => { if (dragged) { e.preventDefault(); z.classList.add('over'); } });
        z.addEventListener('dragleave', e => { if (!z.contains(e.relatedTarget)) z.classList.remove('over'); });
        z.addEventListener('drop', e => {
            e.preventDefault();
            z.classList.remove('over');
            if (!dragged) return;
            place(dragged, z.dataset.side);
            refresh();
        });
    });

    // Dropdown on each card: same as dragging (keyboard and touch screens).
    form.addEventListener('change', e => {
        if (!e.target.matches('.pside')) return;
        const card = e.target.closest('.pcard');
        place(card, e.target.value);
        refresh();
        card.querySelector('.pside').focus();
    });

    const search = form.querySelector('[data-search]');

    search?.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });

    // "Signed up only" filter for the Available column.
    const onlySigned = form.querySelector('[data-only-signed]');
    const applyFilters = () => {
        const q = (search?.value || '').trim().toLowerCase();
        zoneFor('').querySelectorAll('.pcard').forEach(c => {
            c.hidden = (q !== '' && !c.dataset.name.includes(q)) || (onlySigned?.checked && c.dataset.signed !== '1');
        });
        refresh();
    };
    onlySigned?.addEventListener('change', applyFilters);
    search?.addEventListener('input', applyFilters);

    // Auto-balance: everyone already on a team plus the signed-up players (or, if nobody signed up,
    // just the players on the teams) are split into two teams with the closest total Scrim Rating.
    // Strongest first, each to the side with the lower total (and never more than one player apart).
    const balanceHint = form.querySelector('[data-balance-hint]');
    form.querySelector('[data-balance]')?.addEventListener('click', () => {
        const usable = c => !c.classList.contains('busy');
        const onTeams = [...zoneFor('a').querySelectorAll('.pcard'), ...zoneFor('b').querySelectorAll('.pcard')].filter(usable);
        const signed = [...zoneFor('').querySelectorAll('.pcard[data-signed="1"]')].filter(usable);
        const pool = [...onTeams, ...signed];
        if (pool.length < 2) {
            balanceHint.hidden = false;
            balanceHint.textContent = 'Put at least two players on the teams (or have players sign up) to auto-balance.';
            return;
        }
        // Highest SR first; unrated players shuffled so they spread out.
        pool.sort((x, y) => (+y.dataset.sr - +x.dataset.sr) || (Math.random() - .5));
        const sum = { a: 0, b: 0 }, n = { a: 0, b: 0 };
        const half = Math.ceil(pool.length / 2);
        pool.forEach(card => {
            let side = sum.a <= sum.b ? 'a' : 'b';
            if (n[side] >= half) side = side === 'a' ? 'b' : 'a';
            sum[side] += +card.dataset.sr; n[side]++;
            place(card, side);
        });
        if (search) search.value = '';
        applyFilters();
        balanceHint.hidden = false;
        balanceHint.textContent = `Balanced ${pool.length} players: ${n.a} (SR ${sum.a}) vs ${n.b} (SR ${sum.b}). Check it, then Save teams.`;
    });

    undoBtn.addEventListener('click', () => {
        form.querySelectorAll('.pcard').forEach(c => place(c, c.querySelector('.pside').dataset.original));
        refresh();
    });

    // Tell the auto-refresh (partials/poll) not to reload over unsaved moves.
    window.scrimsHasUnsaved = () => !submitting && !saveBtn.disabled;

    let submitting = false;
    form.addEventListener('submit', () => { submitting = true; });
    window.addEventListener('beforeunload', e => { if (!submitting && !saveBtn.disabled) e.preventDefault(); });

    refresh();
})();
</script>
@endpush
@endunless
