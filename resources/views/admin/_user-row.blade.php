{{-- One editable row of the admin users table. $u = User --}}
<tr data-user-row="{{ $u->id }}" data-name="{{ $u->name }}">
    <td class="user-cell">
        <div class="who">
            @if ($u->avatar)
                <img src="{{ $u->avatar }}" alt="" referrerpolicy="no-referrer">
            @else
                <div class="initial">{{ strtoupper(mb_substr($u->name, 0, 1)) }}</div>
            @endif
            <div class="who-text">
                <div class="who-name">
                    <a class="player-link" href="{{ route('players.show', $u) }}" title="{{ $u->name }}">{{ $u->name }}</a>
                    @if ($u->is_admin) <span class="tag admin">Admin</span> @endif
                    @if ($u->is_moderator) <span class="tag mod">Mod</span> @endif
                    @if ($u->isSuspended()) <span class="tag live" title="Suspended until {{ $u->suspended_until->format('M j') }}">Suspended</span> @endif
                </div>
                <small class="who-email" title="{{ $u->email }}">{{ $u->email ?? 'no email' }}</small>
                <small>joined {{ $u->created_at->format('M j, Y') }}</small>
            </div>
        </div>
    </td>
    <td>
        <input type="hidden" name="users[{{ $u->id }}][is_moderator]" value="0">
        <label class="check"><input type="checkbox" name="users[{{ $u->id }}][is_moderator]" value="1" data-field="mod" data-original="{{ (int) $u->is_moderator }}" @checked($u->is_moderator)> Mod</label>
    </td>
    <td>
        @if ($u->is_admin)
            <span class="tag admin" title="Admin rights can only be changed on the server">🔒<span class="admin-word"> Admin</span></span>
        @else
            <span class="hint">—</span>
        @endif
    </td>
</tr>
