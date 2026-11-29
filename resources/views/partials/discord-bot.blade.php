{{-- Bot invite links + which servers the bot has joined. --}}
@php
    $invite = \App\Services\Discord::inviteUrl();
    $servers = \App\Services\Discord::serverStatus();
@endphp
@if (! $invite)
    <p class="hint">Add <code>DISCORD_BOT_TOKEN</code> to the server's <code>.env</code> to get the bot's invite link.</p>
@else
    <h3>Invite the bot to a server</h3>
    @include('partials.copy-link', ['url' => $invite, 'label' => 'Bot invite link'])
    <p class="hint" style="margin-top:6px">Asks for exactly what it needs: View Channel, Manage Channels, Connect, Move Members and Manage Roles (for the per-game role that locks the team channels). You must have Manage Server on the server you add it to.</p>

    @if ($servers)
        <h3>Game servers</h3>
        <div class="bot-servers">
            @foreach ($servers as $s)
                <div @class(['bot-server', 'ok' => $s['joined'] === true, 'missing' => $s['joined'] === false])>
                    <div>
                        <b>{{ $s['label'] }}</b>
                        <small class="hint">{{ $s['id'] }}</small>
                    </div>
                    <span class="tag {{ $s['joined'] ? 'finished' : ($s['joined'] === false ? 'live' : '') }}">
                        {{ $s['joined'] === true ? '✓ Bot joined' : ($s['joined'] === false ? 'Bot not in server' : 'Status unknown') }}
                    </span>
                    @unless ($s['joined'])
                        @include('partials.copy-link', ['url' => $s['invite'], 'label' => 'Invite to '.$s['label']])
                    @endunless
                </div>
            @endforeach
        </div>
        @include('partials.contact-dev')
    @endif
@endif
