{{-- One editable row of the admin users table. $u = User, $teams --}}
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
        <input type="text" name="users[{{ $u->id }}][discord_id]" value="{{ $u->discord_id }}" data-field="discord" data-original="{{ $u->discord_id }}"
               inputmode="numeric" pattern="\d{15,22}" maxlength="22" placeholder="not linked" aria-label="Discord ID for {{ $u->name }}" class="discord-id">
    </td>
    <td>
        <input type="hidden" name="users[{{ $u->id }}][is_moderator]" value="0">
        <label class="check"><input type="checkbox" name="users[{{ $u->id }}][is_moderator]" value="1" data-field="mod" data-original="{{ (int) $u->is_moderator }}" @checked($u->is_moderator)> Mod</label>
    </td>
    <td>
        @if ($u->is_admin)
            <span class="tag admin" title="Admin rights can only be changed on the server">🔒 Admin</span>
        @else
            <span class="hint">—</span>
        @endif
    </td>
</tr>
